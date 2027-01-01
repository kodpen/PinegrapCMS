<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Design template "Boutique": a small shop of jewellery, bags, eyewear and
 * watches, and gifts, in a quiet editorial style. A home page that opens
 * on the season's edit (the Boutique family's Edit Hero: two laid pictures
 * and the pieces as a numbered index), the new arrivals in a sideways
 * strip, the categories as a mosaic, three product layouts and the
 * boutique's story on a dark band; a lookbook, a gift guide in tabs with
 * the ring size guide and the gift wrapping, the shop with its filters, one product
 * page for every product, the cart, checkout and the order summary, the
 * sign-in and account pages, an about page with the opening hours and a
 * care guide, a journal (the blog) with its post page, a contact page whose
 * messages become conversations (the inbox and the conversation page), a
 * staff area (the journal's form, the staff directory), a support center
 * that searches the whole site and a newsletter. The header's search looks
 * through the products; the support center's looks through everything.
 * Built on Bootstrap 5. Read
 * by pg_design_templates() (includes/fn/designer.php).
 *
 * Opening the template gives the site the catalog the pages list ('catalog':
 * a Boutique group with four categories and their products, and a Gift
 * Cards group of gift card products sent by e-mail with their code, the
 * pictures from includes/design_templates/pinegrap-boutique/) and the newsletter's
 * contact group ('contact_groups'), each made once and found again by its
 * name the next time (_pg_tpl_catalog(), _pg_tpl_contact_groups()). The new
 * arrivals are placed in the Boutique group itself as well as in their
 * category: a listing that does not drill down shows only the products of
 * its own group, so one listing of the Boutique group is the "New in"
 * strip across every category.
 *
 * The home page carries the boutique's reviews on Google (the Google Reviews
 * widget), which show once Google Reviews is set up under Site Settings and
 * Google returns reviews; until then the section draws nothing. Publish
 * switches on what the template needs ('features'): the forms and the shop.
 *
 * The newsletter is one form: the newsletter page owns it (its fields, its
 * contact group, its welcome e-mail) and the band at the foot of the other
 * pages is a widget that shows that same form.
 *
 * Placeholders, filled when the template is opened (pg_design_template_prepare()):
 *   {{page:<key>}}                  address of the template page with that key
 *   {{tab:<key>}}                   that page in a widget setting; its id once published
 *   {{folder:<key>}}                id of that template folder
 *   {{product_group:<key>}}         id of a group of the catalog below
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
// node its id when the tabs open. $name is the node's label in the layers
// tree (_label): it is shown beside the element's own name, so the tree
// still says which element it is.
$el = function ($tag, $class, $name, $children = array(), $extra = array()) {
    $props = array('tag' => $tag, 'cssClass' => $class, '_label' => $name);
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
$attr = function ($name, $value) {
    return array('name' => $name, 'value' => $value);
};
$icon = function ($name, $class) use ($el, $attr) {
    return $el('i', trim('bi ' . $name . ' ' . $class), lang('Icon'), array(), array('_attrs' => array($attr('aria-hidden', 'true'))));
};
$span = function ($text, $class, $name, $extra = array()) use ($el) {
    return $el('span', $class, $name, array(), array_merge(array('text' => $text), $extra));
};
$container = function ($children, $class = '', $fluid = false) {
    return array('type' => 'container', 'props' => array('fluid' => $fluid, 'cssClass' => $class), 'children' => $children);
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
// A part of a page the site search can point a result at (Search and SERP in
// the editor's options): its anchor, the switch, and the topics a visitor
// may search for that the part does not say itself.
$searchable = function ($id, $topics = '') {
    $props = array('id' => $id, 'searchSection' => true);
    if ($topics !== '') $props['searchKeywords'] = $topics;
    return $props;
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
    return $fx(array('type' => 'semantic', 'props' => array('tag' => 'div', 'cssClass' => '', '_label' => lang('Products')), 'children' => array($widget_node)),
        array('effect' => 'fade', 'trigger' => 'view', 'duration' => 600));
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
$lazy = array('_attrs' => array(array('name' => 'loading', 'value' => 'lazy')));
// A Bootstrap button component.
$button = function ($text, $variant, $class = '', $extra = array()) {
    return array('type' => 'component', 'props' => array_merge(array('componentType' => 'btn', 'btnElement' => 'button', 'btnType' => 'submit',
        'variant' => $variant, 'text' => $text, 'cssClass' => $class), $extra), 'children' => array());
};
// The product card's Add to cart: the listing wraps the card in the form
// that adds the product.
$add_to_bag = function ($class = '') use ($button) {
    return $button(lang('Add to cart'), 'secondary', $class, array('size' => 'sm', 'outline' => true, '_bindings' => array('action' => 'catalog_add_to_cart')));
};
// The favourite heart in the corner of a product card, above the card's
// stretched link: the listing marks it with the card's product and draws it
// hidden, the page's script shows it, filled for a product the visitor
// saved. A product group's card has none.
$heart = function () use ($button, $icon, $span) {
    $node = $button('', 'secondary', 'position-absolute top-0 end-0 m-2 z-2 rounded-circle',
        array('btnType' => 'button', 'size' => 'sm', 'customName' => lang('Favourite'), '_bindings' => array('action' => 'catalog_wishlist')));
    $node['children'] = array(
        $icon('bi-heart', ''),
        $span(lang('Add to favourites'), 'visually-hidden', lang('Screen Reader Text')),
    );
    return $node;
};

// The sample picture a product card shows until the widget fills it in.
$sample_product = 'https://picsum.photos/seed/pinegrap-boutique-product/600/600';

// ── The categories ──────────────────────────────────────────────────────

// The categories of the catalog below, in the order the menus list them.
$categories = array(
    'jewellery' => array('title' => lang('Jewellery'), 'text' => lang('Rings, necklaces and earrings, made to be worn every day.')),
    'bags'      => array('title' => lang('Bags'), 'text' => lang('Handbags, totes and backpacks in soft leather and canvas.')),
    'eyewear'   => array('title' => lang('Eyewear & Watches'), 'text' => lang('Sunglasses, optical frames and watches with a quiet face.')),
    'gifts'     => array('title' => lang('Gifts'), 'text' => lang('Small things, wrapped with care, for every occasion.')),
);
$category_url = function ($key) {
    return '{{page:shop}}/{{product_group_path:' . $key . '}}';
};
// The links of the main menu, in the header and in its phone drawer.
$menu_links = array();
foreach ($categories as $key => $c) $menu_links[] = array($c['title'], $category_url($key));
$menu_links[] = array(lang('Lookbook'), '{{page:lookbook}}');
$menu_links[] = array(lang('Gift Guide'), '{{page:gift_guide}}');
$menu_links[] = array(lang('Journal'), '{{page:blog}}');
$menu_links[] = array(lang('About'), '{{page:about}}');

// ── The parts every page repeats ────────────────────────────────────────

// The thin line at the very top: gift wrapping and returns. A shared
// component, written once for every page.
$announcement = function () use ($el, $icon, $span) {
    return $el('p', 'd-flex align-items-center justify-content-center justify-content-md-start gap-2 mb-0', lang('Announcement'), array(
        $icon('bi-gift', ''),
        $span(lang('Free gift wrapping · Easy returns'), '', lang('Text')),
    ));
};

// The dark bar above the header: the announcement, the language switcher,
// the cart link and the login region. A shared component like the header
// under it: the two system widgets and the announcement are placed inside
// it.
$account_bar = function () use ($el, $widget, $shared, $container, $row, $col, $attr, $lang_switcher) {
    return $el('div', 'py-2 small bg-body text-body', lang('Account Bar'), array(
        $container(array(
            $row(array(
                $col(array($shared('announcement')), '', '', '', '12', 'col-md'),
                $col(array(
                    $el('div', 'd-flex flex-wrap align-items-center justify-content-center column-gap-2 column-gap-sm-3 row-gap-1', lang('Account Links'), array(
                        $lang_switcher('text-nowrap'), $widget('cart_link'), $widget('login_region'),
                    )),
                ), 'auto'),
            ), '2', '', 'align-items-center'),
        )),
    ), array('_attrs' => array($attr('data-bs-theme', 'dark'))));
};
// Every page places the bar as one shared component, so a change to it is
// made once for the whole site. The builder above is the component's tree.
$account_bar_tree = $account_bar;
$account_bar = function () use ($shared) {
    return $shared('account_bar');
};

// The header: the boutique's name in the middle, the menu centred under it,
// a search that opens in a row of its own, and on a phone a drawer with the
// menu. The link to the current page is marked active on the server (smart
// active state), which is what lets one header serve every page.
$header = function () use ($el, $link, $icon, $span, $container, $row, $col, $attr, $menu_links) {
    $wide = array();
    $drawer = array();
    foreach ($menu_links as $l) {
        $wide[] = $el('li', 'nav-item', lang('Nav Item'), array($link($l[0], $l[1], 'nav-link link-body-emphasis')));
        $drawer[] = $el('li', 'nav-item border-bottom', lang('Nav Item'), array($link($l[0], $l[1], 'nav-link link-body-emphasis px-0 py-3')));
    }
    $drawer[] = $el('li', 'nav-item border-bottom', lang('Nav Item'), array($link(lang('Shop all'), '{{page:shop}}', 'nav-link link-body-emphasis px-0 py-3')));
    $drawer[] = $el('li', 'nav-item border-bottom', lang('Nav Item'), array($link(lang('Contact us'), '{{page:contact}}', 'nav-link link-body-emphasis px-0 py-3')));
    $drawer[] = $el('li', 'nav-item', lang('Nav Item'), array($link(lang('Support Center'), '{{page:search}}', 'nav-link link-body-emphasis px-0 py-3')));

    return $el('header', 'bg-body border-bottom', lang('Site Header'), array(
        $container(array(
            $row(array(
                $col(array(
                    $el('button', 'btn btn-link link-body-emphasis p-0 d-lg-none', lang('Menu Button'), array(
                        $icon('bi-list', 'fs-3'),
                    ), array('_attrs' => array(
                        $attr('type', 'button'),
                        $attr('data-bs-toggle', 'offcanvas'),
                        $attr('data-bs-target', '#bq-menu'),
                        $attr('aria-controls', 'bq-menu'),
                        $attr('aria-label', lang('Open the menu')),
                    ))),
                    $el('a', 'd-none d-lg-inline-flex align-items-center gap-2 small link-body-emphasis text-decoration-none', lang('Visit Link'), array(
                        $icon('bi-geo-alt', ''),
                        $span(lang('Visit the boutique'), '', lang('Text')),
                    ), array('href' => '{{page:about}}#bq-visit')),
                ), '', '', '', 'col'),
                $col(array(
                    $link('{{site_name}}', '{{page:home}}', 'd-block fs-3 fw-light text-uppercase text-center text-decoration-none link-body-emphasis'),
                ), '', '', '', 'auto'),
                $col(array(
                    $el('button', 'btn btn-link link-body-emphasis p-0', lang('Search Button'), array(
                        $icon('bi-search', 'fs-5'),
                    ), array('_attrs' => array(
                        $attr('type', 'button'),
                        $attr('data-bs-toggle', 'collapse'),
                        $attr('data-bs-target', '#bq-search'),
                        $attr('aria-controls', 'bq-search'),
                        $attr('aria-expanded', 'false'),
                        $attr('aria-label', lang('Search the shop')),
                    ))),
                ), '', '', '', 'col', 'text-end'),
            ), '', '', 'align-items-center py-3 py-lg-4'),
            $el('nav', 'd-none d-lg-block pb-3', lang('Main Navigation'), array(
                $el('ul', 'nav nav-underline justify-content-center gap-4', lang('Nav Menu'), $wide),
            ), array('smartActive' => true, '_attrs' => array($attr('aria-label', lang('Main navigation'))))),
        )),
        // The shop page's own search: its listing reads ?query=.
        $el('div', 'collapse border-top bg-body-tertiary', lang('Search Row'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $el('form', '', lang('Search Form'), array(
                            $el('div', 'input-group', lang('Search Box'), array(
                                $el('label', 'visually-hidden', lang('Label'), array(), array('text' => lang('Search for a product'), '_attrs' => array($attr('for', 'bq-search-query')))),
                                $el('input', 'form-control', lang('Input'), array(), array('id' => 'bq-search-query', '_attrs' => array(
                                    $attr('type', 'search'),
                                    $attr('name', 'query'),
                                    $attr('placeholder', lang('Rings, totes, sunglasses…')),
                                ))),
                                $el('button', 'btn btn-secondary', lang('Submit Button'), array(), array('text' => lang('Search'), '_attrs' => array($attr('type', 'submit')))),
                            )),
                        ), array('_attrs' => array($attr('action', '{{page:shop}}'), $attr('method', 'get'), $attr('role', 'search')))),
                        // The box above looks through the products; the
                        // support center looks through the whole site.
                        $el('p', 'small text-center mt-2 mb-0', lang('More Link'), array(
                            $link(lang('Search the whole site'), '{{page:search}}', 'link-body-emphasis link-offset-2'),
                        )),
                    ), '', '6'),
                ), '', 'center', 'py-3'),
            )),
        ), array('id' => 'bq-search')),
        // The phone menu: a drawer from the left.
        $el('div', 'offcanvas offcanvas-start', lang('Menu Drawer'), array(
            $el('div', 'offcanvas-header border-bottom', lang('Drawer Header'), array(
                $el('h2', 'offcanvas-title fs-5 fw-light text-uppercase', lang('Drawer Title'), array(), array('id' => 'bq-menu-title', 'text' => '{{site_name}}')),
                $el('button', 'btn-close', lang('Close Button'), array(), array('_attrs' => array(
                    $attr('type', 'button'),
                    $attr('data-bs-dismiss', 'offcanvas'),
                    $attr('aria-label', lang('Close')),
                ))),
            )),
            $el('div', 'offcanvas-body', lang('Drawer Body'), array(
                $el('nav', '', lang('Drawer Navigation'), array(
                    $el('ul', 'nav flex-column', lang('Nav Menu'), $drawer),
                ), array('smartActive' => true, '_attrs' => array($attr('aria-label', lang('Main navigation'))))),
            )),
        ), array('id' => 'bq-menu', '_attrs' => array($attr('tabindex', '-1'), $attr('aria-labelledby', 'bq-menu-title')))),
    ));
};

// The footer, on a light ground: the name and the social links centred,
// four columns of links and the copyright line.
// The guest parcel lookup (track_shipment.php in the software folder):
// the order number and the billing e-mail show an order's parcels without
// signing in.
$track_url = (defined('OUTPUT_PATH') ? OUTPUT_PATH : '/') . (defined('OUTPUT_SOFTWARE_DIRECTORY') ? OUTPUT_SOFTWARE_DIRECTORY : 'pinegrap') . '/track_shipment.php';
$footer = function () use ($el, $para, $link, $icon, $span, $heading, $container, $row, $col, $categories, $category_url, $attr, $track_url) {
    $plain = 'link-body-emphasis text-decoration-none';
    // A list link only a signed-in or only a signed-out visitor gets.
    $signed_in = function ($l) { return array('show_if' => 'not_empty', 'link' => $l); };
    $signed_out = function ($l) { return array('show_if' => 'empty', 'link' => $l); };
    $list = function ($title, $links) use ($el, $heading, $col) {
        $items = array();
        foreach ($links as $l) {
            $items[] = isset($l['show_if'])
                ? $el('li', 'mb-2', lang('List Item'), array($l['link']), array(
                    '_bindings'   => array('show_if' => '__visit_signed_in'),
                    '_bindParams' => array('show_if' => array('op' => $l['show_if'])),
                ))
                : $el('li', 'mb-2', lang('List Item'), array($l));
        }
        return $col(array(
            $heading('h2', $title, 'small text-uppercase fw-normal text-body-secondary mb-3'),
            $el('ul', 'list-unstyled small mb-0', lang('Links'), $items),
        ), '3', '', '', '6');
    };
    $shop_links = array();
    foreach ($categories as $key => $c) $shop_links[] = $link($c['title'], $category_url($key), $plain);
    $shop_links[] = $link(lang('Gift Cards'), $category_url('gift_cards'), $plain);
    $shop_links[] = $link(lang('Shop all'), '{{page:shop}}', $plain);
    $social = function ($name, $label) use ($el, $icon, $attr) {
        return $el('a', 'd-inline-flex p-2 lh-1 border rounded-circle link-body-emphasis', lang('Social Link'), array($icon($name, '')),
            array('href' => '#', '_attrs' => array($attr('aria-label', $label))));
    };

    return $el('footer', 'mt-auto pt-5 pb-4 bg-body-tertiary border-top', lang('Site Footer'), array(
        $container(array(
            $el('div', 'text-center mb-4', lang('Footer Brand'), array(
                $link('{{site_name}}', '{{page:home}}', 'd-inline-block mb-2 fs-4 fw-light text-uppercase text-decoration-none link-body-emphasis'),
                $para(lang('Jewellery, bags, eyewear and gifts, chosen one by one and wrapped by hand.'), 'small text-body-secondary mb-3'),
                $el('div', 'd-flex justify-content-center gap-2', lang('Social Links'), array(
                    $social('bi-instagram', 'Instagram'),
                    $social('bi-pinterest', 'Pinterest'),
                    $social('bi-facebook', 'Facebook'),
                    $social('bi-tiktok', 'TikTok'),
                )),
            )),
            $el('div', 'py-4 border-top border-bottom', lang('Footer Links'), array(
                $row(array(
                    $list(lang('Shop'), $shop_links),
                    $list(lang('The Boutique'), array(
                        $link(lang('Our story'), '{{page:about}}', $plain),
                        $link(lang('Lookbook'), '{{page:lookbook}}', $plain),
                        $link(lang('Gift Guide'), '{{page:gift_guide}}', $plain),
                        $link(lang('Journal'), '{{page:blog}}', $plain),
                        $link(lang('Visit the boutique'), '{{page:about}}#bq-visit', $plain),
                    )),
                    $list(lang('Customer Care'), array(
                        $link(lang('Support Center'), '{{page:search}}', $plain),
                        $link(lang('Care guide'), '{{page:about}}#bq-care', $plain),
                        $link(lang('Track Your Shipment'), $track_url, $plain),
                        $link(lang('Contact us'), '{{page:contact}}', $plain),
                        $link(lang('Newsletter'), '{{page:newsletter}}', $plain),
                        $link('hello@example.com', 'mailto:hello@example.com', $plain . ' text-break'),
                    )),
                    $list(lang('My Account'), array(
                        $signed_out($link(lang('Log In'), '{{page:login}}', $plain)),
                        $signed_out($link(lang('Sign Up'), '{{page:register}}', $plain)),
                        $signed_in($link(lang('My Account'), '{{page:my_account}}', $plain)),
                        $signed_in($link(lang('My Orders'), '{{page:my_account}}', $plain)),
                        $link(lang('Inbox'), '{{page:inbox}}', $plain),
                        $link(lang('Shopping Cart'), '{{page:cart}}', $plain),
                        $link(lang('Favourites'), '{{page:favourites}}', $plain),
                        $signed_in($link(lang('Log out'), '{{page:logout}}', $plain)),
                    )),
                ), '4'),
            )),
            // No payment marks: the text is written once, the shop's methods change.
            $el('p', 'small text-body-secondary text-center pt-4 mb-0', lang('Copyright'), array(
                array('type' => 'content', 'props' => array('contentType' => 'span', 'text' => '© {{year}} {{site_name}}', 'customName' => lang('Text')), 'children' => array()),
                $span(' · ', '', lang('Separator')),
                $span(lang('All rights reserved.'), '', lang('Text')),
            )),
        )),
    ));
};

// A page of the boutique: the account bar, the shared header, the page's
// own content, the newsletter band (left off where it would be in the way:
// the cart, checkout, the account pages) and the shared footer.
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

// The staff pages' own menu, a quiet line under the header: one shared
// component.
$staff_bar = function () use ($el, $link, $span, $container) {
    $item = function ($key, $text) use ($link) {
        return $link($text, '{{page:' . $key . '}}', 'nav-link link-body-emphasis px-0');
    };
    return $el('div', 'bg-body-tertiary border-bottom small', lang('Staff Bar'), array(
        $container(array(
            $el('div', 'd-flex flex-wrap align-items-center justify-content-center gap-4 py-2', lang('Staff Bar Container'), array(
                $span(lang('Staff'), 'text-uppercase text-body-secondary', lang('Staff Badge')),
                $el('nav', 'nav nav-underline gap-4', lang('Staff Links'), array(
                    $item('staff', lang('Staff Area')),
                    $item('blog_new', lang('New Journal Entry')),
                    $item('staff_entry', lang('Add to the Staff Directory')),
                    $item('inbox', lang('Inbox')),
                ), array('smartActive' => true)),
            )),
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

// The top of the inner pages: a small line, the title and a sentence,
// centred.
$page_header = function ($eyebrow, $title, $lead) use ($el, $heading, $para, $container, $row, $col) {
    return $el('header', 'py-5 text-center border-bottom', lang('Page Header'), array(
        $container(array(
            $row(array(
                $col(array(
                    $para($eyebrow, 'small text-uppercase text-body-secondary mb-2'),
                    $heading('h1', $title, 'display-5 mb-3'),
                    $para($lead, 'lead text-body-secondary mb-0'),
                ), '10', '7'),
            ), '', 'center'),
        ), 'py-lg-3'),
    ));
};

// The heading over a section, centred: a small line, the title and an
// optional link under it.
$section_header = function ($eyebrow, $title, $more_text = '', $more_href = '') use ($el, $heading, $para, $link) {
    $children = array(
        $para($eyebrow, 'small text-uppercase text-body-secondary mb-2'),
        $heading('h2', $title, 'display-6 mb-0'),
    );
    if ($more_text !== '') {
        $children[] = $el('p', 'mt-3 mb-0', lang('More Link'), array($link($more_text, $more_href, 'link-body-emphasis link-offset-2')));
    }
    return $el('div', 'text-center mb-4 mb-lg-5', lang('Section Header'), $children);
};

// The boutique's three promises, under the products.
$service_notes = function ($class = 'py-5 border-top') use ($el, $heading, $para, $icon, $container, $rise) {
    $item = function ($icon_name, $title, $text) use ($el, $para, $icon) {
        return $el('li', 'col-12 col-md-4 text-center', lang('Service Note'), array(
            $icon($icon_name, 'd-block fs-2 mb-2 text-primary'),
            $para($title, 'fw-semibold mb-1'),
            $para($text, 'small text-body-secondary mb-0'),
        ));
    };
    return $el('section', $class, lang('Service Notes'), array(
        $container(array(
            $heading('h2', lang('Our promises'), 'visually-hidden'),
            $rise($el('ul', 'list-unstyled row g-4 mb-0', lang('Notes List'), array(
                $item('bi-gift', lang('Free gift wrapping'), lang('Every order leaves in our paper and ribbon, with a handwritten card if you like.')),
                $item('bi-arrow-counterclockwise', lang('Easy returns'), lang('Changed your mind? Send it back unworn for a full refund.')),
                $item('bi-credit-card', lang('Ways to pay'), lang('The checkout lists every way you can pay before you place your order.')),
            ))),
        )),
    ));
};

// ── Product cards ───────────────────────────────────────────────────────
// The name links to the product; the card is the positioned box, so the
// link covers the whole card (the heading is position-static, otherwise
// the renderer makes it the link's box).

$product_title = function ($tag, $class) use ($el, $link) {
    return $el($tag, trim($class . ' position-static'), lang('Product Name'), array(
        $link(lang('Solitaire Ring'), '#', 'stretched-link link-body-emphasis text-decoration-none', array(),
            array('_bindings' => array('text' => '__short_description', 'href' => '__detail_url'))),
    ));
};
$product_picture = function ($frame) use ($el, $image, $sample_product, $attr) {
    return $el('div', $frame, lang('Picture Frame'), array(
        $image($sample_product, lang('Product'), 'object-fit-cover', array(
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
        $span(lang('$145.00'), '', lang('Price'), $bind('__price_formatted')),
        $el('div', 'pg-hide-if-empty small fw-normal text-body-secondary', lang('Reference Price'), array(
            $span(lang('Lowest price of the last 30 days'), 'me-1', lang('Label'), $bind('__reference_label')),
            $span(lang('$145.00'), '', lang('Price'), $bind('__reference_price')),
        )),
        pg_sw_stock_note(),
    ));
};

// New in: a tall card in a sideways strip, the "New" mark on the picture.
$card_new = function () use ($el, $col, $span, $product_title, $product_picture, $price, $heart) {
    return $col(array(
        $el('article', 'position-relative h-100', lang('Product Card'), array(
            $el('div', 'position-relative mb-3', lang('Picture Area'), array(
                $product_picture('ratio ratio-1x1 bg-body-tertiary'),
                $span(lang('New'), 'badge position-absolute top-0 start-0 m-3 fw-normal text-uppercase bg-body text-body-emphasis', lang('Badge')),
                $heart(),
            )),
            $product_title('h3', 'h6 fw-normal mb-1'),
            $price('small text-body-secondary'),
        )),
    ), '4', '3', '5', '8');
};

// Minimal: the picture, the name and the price, centred, nothing else.
$card_minimal = function () use ($el, $col, $product_title, $product_picture, $price, $heart) {
    return $col(array(
        $el('article', 'position-relative h-100 text-center', lang('Product Card'), array(
            $product_picture('ratio ratio-1x1 mb-3 bg-body-tertiary'),
            $heart(),
            $product_title('h3', 'h6 fw-normal mb-1'),
            $price('small text-body-secondary'),
        )),
    ), '3', '', '', '6');
};

// Editorial: a large picture with the words and the button beside it.
$card_editorial = function () use ($el, $col, $row, $span, $bind, $product_title, $product_picture, $price, $add_to_bag, $heart) {
    return $col(array(
        $el('article', 'position-relative h-100 border', lang('Product Card'), array(
            $heart(),
            $row(array(
                $col(array($product_picture('ratio ratio-1x1 h-100 bg-body-tertiary')), '', '', '6'),
                $col(array(
                    $el('div', 'd-flex flex-column h-100 p-4', lang('Details'), array(
                        $span(lang('Bags'), 'small text-uppercase text-body-secondary mb-2', lang('Category'), $bind('__category_name')),
                        $product_title('h3', 'h4 mb-2'),
                        $price('mb-4 text-body-secondary'),
                        $el('div', 'mt-auto position-relative z-2', lang('Button'), array($add_to_bag())),
                    )),
                ), '', '', '6'),
            ), '', '', 'g-0 h-100'),
        )),
    ), '', '6');
};

// Collage: two square pictures side by side, the name and the price under
// each.
$card_collage = function () use ($el, $col, $product_title, $product_picture, $price, $heart) {
    return $col(array(
        $el('article', 'position-relative', lang('Product Card'), array(
            $product_picture('ratio ratio-1x1 mb-2 bg-body-tertiary'),
            $heart(),
            $el('div', 'd-flex flex-wrap justify-content-between gap-1 small', lang('Caption'), array(
                $product_title('h3', 'fs-6 fw-normal mb-0'),
                $price('text-body-secondary'),
            )),
        )),
    ), '', '', '', '6');
};

// Gift: the minimal card with the button under it.
$card_gift = function () use ($el, $col, $product_title, $product_picture, $price, $add_to_bag, $heart) {
    return $col(array(
        $el('article', 'position-relative d-flex flex-column h-100 text-center', lang('Product Card'), array(
            $product_picture('ratio ratio-1x1 mb-3 bg-body-tertiary'),
            $heart(),
            $product_title('h3', 'h6 fw-normal mb-1'),
            $price('small mb-3 text-body-secondary'),
            $el('div', 'mt-auto position-relative z-2', lang('Button'), array($add_to_bag('w-100'))),
        )),
    ), '3', '', '', '6');
};

// A listing of one group in one of the layouts above: a few products,
// without the search, the sorting or the pages.
$listing = function ($page_key, $group, $card, $max, $row_class = '', $gutter = '4') use ($widget_root, $row, $loop) {
    return array(
        'page'     => $page_key,
        'requires' => 'ecommerce',
        'slug'     => lang('catalog'),
        'config'   => array(
            'regionType'               => 'catalog_listing',
            'product_group_id'         => '{{product_group:' . $group . '}}',
            'group_navigation'         => 'variant_sets',
            'items_per_page'           => $max,
            'max_results'              => $max,
            'order_by_field'           => 'sort_order',
            'order_by_direction'       => 'ASC',
            'detail_page_id'           => '{{tab:product}}',
            'add_to_cart_stay_on_page' => true,
            // The notice after an add names this boutique's cart, not the
            // one the visitor happened to see last on a site with two shops.
            'add_to_cart_next_page_id' => '{{tab:cart}}',
            'empty_message'            => lang('Product not found.'),
        ),
        'tree'     => $widget_root($card ? array(
            $row(array($loop(array($card()))), $gutter, '', $row_class),
        ) : array()),
    );
};

// The home page's numbered index: the pieces of the edit's group as lines,
// each opening its product. The line under the name says the category of the
// pieces the template picked (by SKU, so a line never names another piece's);
// a product the operator adds has none. The whole index, its heading too,
// goes when the group is empty.
$edit_index = function ($pieces) use ($el, $heading, $span, $bind, $fx, $loop, $listing, $categories) {
    $kinds = array();
    foreach ($pieces as $sku => $category) {
        $kinds[] = $el('p', 'small text-body-secondary mb-0', lang('Category'), array(), array_merge(
            array('text' => $categories[$category]['title']),
            array('_bindings' => array('show_if' => '__name'), '_bindParams' => array('show_if' => array('op' => 'eq', 'value' => $sku)))));
    }
    $line = $el('li', '', lang('Piece'), array(
        $el('a', 'd-flex align-items-baseline gap-3 py-3 text-decoration-none link-body-emphasis tpl-large-wrap', lang('Piece Link'), array(
            $el('span', 'pg-boutique-no d-inline-flex small fw-semibold', lang('Number'), array(
                $span('0', '', lang('Text')),
                $span('1', '', lang('Number'), $bind('__loop_index')),
            )),
            $el('div', 'flex-grow-1 min-w-0', lang('Text'), array_merge(array(
                $el('h3', 'h6 fw-semibold mb-0', lang('Product Name'), array(), array_merge(array('text' => lang('Moon & Stars Necklace')), $bind('__short_description'))),
            ), $kinds)),
            $el('div', 'small text-end', lang('Price'), array(
                $span(lang('$145.00'), 'pg-boutique-price fw-semibold', lang('Price'), $bind('__price_formatted')),
                $el('div', 'pg-hide-if-empty fw-normal text-body-secondary', lang('Reference Price'), array(
                    $span(lang('Lowest price of the last 30 days'), 'me-1', lang('Label'), $bind('__reference_label')),
                    $span(lang('$145.00'), '', lang('Price'), $bind('__reference_price')),
                )),
                pg_sw_stock_note(),
            )),
        ), array('href' => '#', '_bindings' => array('href' => '__detail_url'))),
    ));
    $widget = $listing('home', 'edit', null, 4);
    $widget['slug'] = lang('home-edit');
    $widget['config']['empty_message'] = ' ';
    $widget['tree']['children'] = array(
        $el('div', 'mt-5', lang('Edit Index'), array(
            $heading('h2', lang('In this edit'), 'small text-uppercase fw-semibold text-body-secondary mb-3'),
            $fx($el('ol', 'pg-boutique-index', lang('Pieces'), array($loop(array($line)))),
                array('effect' => 'fade', 'trigger' => 'load', 'duration' => 600, 'delay' => 500, 'stagger' => 100)),
        ), array('_bindings' => array('show_if' => '__result_count'), '_bindParams' => array('show_if' => array('op' => 'gt', 'value' => '0')))),
    );
    return $widget;
};

// ── Form fields ─────────────────────────────────────────────────────────
$field = function ($id, $label, $control, $class = 'mb-3') use ($el, $attr) {
    return $el('div', $class, lang('Field'), array(
        $el('label', 'form-label', lang('Label'), array(), array('text' => $label, '_attrs' => array($attr('for', $id)))),
        $control,
    ));
};
$input = function ($id, $type, $name, $autocomplete = '', $required = true, $cf = array()) use ($el, $attr) {
    $attrs = array($attr('type', $type), $attr('name', $name));
    if ($required) $attrs[] = $attr('required', '');
    if ($autocomplete !== '') $attrs[] = $attr('autocomplete', $autocomplete);
    $props = array('id' => $id, '_attrs' => $attrs);
    if ($cf) $props['_cf'] = $cf;
    return $el('input', 'form-control', lang('Input'), array(), $props);
};
$textarea = function ($id, $name, $rows, $cf = array()) use ($el, $attr) {
    $props = array('id' => $id, '_attrs' => array(
        $attr('name', $name), $attr('rows', (string)$rows), $attr('required', ''),
    ));
    if ($cf) $props['_cf'] = $cf;
    return $el('textarea', 'form-control', lang('Input'), array(), $props);
};
$submit = function ($text, $class = 'btn btn-secondary') use ($el, $attr) {
    return $el('button', $class, lang('Submit Button'), array(), array('text' => $text, '_attrs' => array($attr('type', 'submit'))));
};
$captcha = function () use ($el) {
    return $el('div', 'mb-3', lang('CAPTCHA'), array(), array('_bindings' => array('section' => 'captcha')));
};
// The consent box under the newsletter's e-mail field: what was agreed to
// is stored with the sign-up.
$consent = function ($id) use ($el, $attr) {
    return $el('div', 'form-check small text-start mb-3', lang('Consent'), array(
        $el('input', 'form-check-input', lang('Input'), array(), array('id' => $id, '_attrs' => array(
            $attr('type', 'checkbox'), $attr('name', 'consent'), $attr('value', 'yes'), $attr('required', ''),
        ))),
        $el('label', 'form-check-label', lang('Label'), array(), array(
            'text'   => lang('I would like to receive e-mails about new arrivals and gift ideas. I can unsubscribe at any time.'),
            '_attrs' => array($attr('for', $id)),
        )),
    ));
};
// The newsletter's e-mail field and button, in one line. The address is the
// contact's, so the sign-up becomes a contact of the newsletter's group.
$newsletter_line = function ($id) use ($el, $attr, $submit) {
    return $el('div', 'input-group mb-3', lang('E-mail and Button'), array(
        $el('label', 'visually-hidden', lang('Label'), array(), array('text' => lang('Email'), '_attrs' => array($attr('for', $id)))),
        $el('input', 'form-control', lang('Input'), array(), array('id' => $id, '_cf' => array('contact_field' => 'email_address'), '_attrs' => array(
            $attr('type', 'email'), $attr('name', 'email'), $attr('required', ''), $attr('autocomplete', 'email'),
            $attr('placeholder', lang('Your e-mail address')),
        ))),
        $submit(lang('Subscribe')),
    ));
};

// A file field; what is sent is kept in the template folder named. One
// that takes only pictures is a collection's image kind.
$file = function ($id, $name, $folder, $accept = 'image/*') use ($el, $attr) {
    return $el('input', 'form-control', lang('Input'), array(), array('id' => $id, '_attrs' => array(
        $attr('type', 'file'), $attr('name', $name), $attr('accept', $accept),
    ), '_cf' => array('upload_folder_id' => '{{folder:' . $folder . '}}')
            + ($accept === 'image/*' ? array('kind' => 'image') : array())));
};
// A text area that may stay empty.
$note_area = function ($id, $name, $rows) use ($el, $attr) {
    return $el('textarea', 'form-control', lang('Input'), array(), array('id' => $id, '_attrs' => array(
        $attr('name', $name), $attr('rows', (string)$rows),
    )));
};

// ── Journal, inbox and staff parts ──────────────────────────────────────

// A picture that leaves with its row when the record has none (the
// pg-hide-if-empty row of the form widgets).
$optional_image = function ($token, $alt_token, $class, $frame, $sample, $alt, $extra = array()) use ($el, $image) {
    return $el('div', 'pg-hide-if-empty', lang('Picture'), array(
        $el('span', 'pg-field-value d-block ' . $frame, lang('Picture Frame'), array(
            $image($sample, $alt, $class, array_merge(array('_bindings' => array('src' => $token, 'alt' => $alt_token)), $extra)),
        )),
    ));
};

// A journal entry of the lists (the journal and the home page): the picture,
// the date, the title and the summary; the title's link covers the card.
$post_card = function () use ($el, $para, $link, $col, $optional_image, $bind) {
    return $col(array(
        $el('article', 'position-relative h-100', lang('Post Card'), array(
            $optional_image('cover_image', 'title', 'object-fit-cover', 'ratio ratio-4x3 bg-body-tertiary mb-3',
                'https://picsum.photos/seed/pinegrap-boutique-post/800/600', lang('Cover Image')),
            $para(lang('Date'), 'small text-uppercase text-body-secondary mb-2', $bind('submitted_date_and_time')),
            $el('h3', 'h5 fw-normal mb-2 position-static', lang('Post Title'), array(
                $link(lang('How to care for silver jewellery'), '#', 'stretched-link link-body-emphasis text-decoration-none', array(),
                    array('_bindings' => array('text' => 'title', 'href' => 'form_item_view'))),
            )),
            $para(lang('A short summary of the post. It is what makes a visitor open it, so two sentences are enough.'),
                'small text-body-secondary mb-0', $bind('summary')),
        )),
    ), '6', '4');
};

// The record's Edit button, shown to whoever may edit the submissions of
// its form; it opens the record in the control panel and comes back.
$edit_button = function () use ($link) {
    return $link(lang('Edit'), '#', 'btn btn-sm btn-outline-secondary', array(),
        array('_bindings' => array('href' => '__edit_url', 'eo_visible_if' => 'can_edit')));
};

// Summarize the entry with AI: with the visitor's own assistant (each link
// opens it with a question about the entry's address) or with the browser's
// built-in model, whose button the browser shows only where it can
// summarize and whose points come into the box below. Shown for an entry
// anybody may open.
$ai_summary = function () use ($el, $link, $icon, $span, $attr, $bind, $show_when) {
    $assistant = function ($text, $token) use ($link, $attr) {
        return $link($text, '#', 'btn btn-sm btn-outline-secondary', array($attr('rel', 'noopener nofollow')),
            array('target' => '_blank', '_bindings' => array('href' => $token)));
    };
    return $el('aside', 'border p-3 p-lg-4 mb-4', lang('AI Summary'), array(
        $el('div', 'd-flex flex-wrap align-items-center gap-2', lang('AI Buttons'), array(
            $icon('bi-stars', 'text-primary'),
            $span(lang('Summarize this post with AI'), 'small text-uppercase text-body-secondary me-1', lang('Label')),
            $assistant('ChatGPT', '__ai_chatgpt_url'),
            $assistant('Claude', '__ai_claude_url'),
            $assistant('Perplexity', '__ai_perplexity_url'),
            $assistant('Google AI', '__ai_google_url'),
            $el('button', 'btn btn-sm btn-secondary', lang('Summarize Here Button'), array(), array(
                'text' => lang('Summarize here'), '_bindings' => array('action' => 'ai_summarize'))),
        )),
        $el('div', 'small mt-3', lang('Summary Box'), array(), array_merge(
            array('text' => lang('The main points of the post, written by the visitor\'s browser.')), $bind('__ai_summary'))),
    ), $show_when('has_ai_links'));
};

// The comments of a record page (an entry's comments, a conversation's
// replies), in the reading column: the page's Comments widget, which reads
// the record the page's view above it shows.
$comments_section = function ($name, $widget_key) use ($el, $container, $row, $col, $widget) {
    return $el('section', 'pb-5', $name, array(
        $container(array(
            $row(array(
                $col(array($widget($widget_key)), '10', '7'),
            ), '', 'center'),
        )),
    ));
};

// A Messages node: the notices and errors of the form it sits in.
$messages = function ($class = '') {
    return array('type' => 'content', 'props' => array('contentType' => 'messages', 'cssClass' => $class), 'children' => array());
};

// A thread of the Comments widget: the comments in the widget's order, each
// a quiet panel with its writer, badges, date, the comment it answers where
// the thread stops going deeper, its words, its file and its links; the
// page links; the form (its notices first, the comment being answered, the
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
        $actions[] = $link(lang('Reply'), '#', 'link-body-emphasis', array(), array('_bindings' => array('action' => 'comment_reply')));
        $actions[] = $link(lang('Share'), '#', 'link-secondary', array(), array('_bindings' => array('action' => 'comment_share')));
    }
    // Bound to the comment's edit screen, so the list adds no pencil of its own.
    $actions[] = $link(lang('Edit'), '#', 'link-secondary', array(), array('_bindings' => array('href' => '__comment_edit_url', 'eo_visible_if' => 'comment_can_edit')));

    $badges = array(
        $span(lang('Jane Cooper'), 'fw-semibold', lang('Name'), $bind('__comment_name')),
        $span('jane', 'small text-body-secondary', lang('User Name'), array('_bindings' => array('text' => '__comment_staff_name', 'eo_visible_if' => 'is_staff'))),
        $span(lang('Badge'), 'badge text-bg-secondary', lang('Badge'), array('_bindings' => array('text' => '__comment_badge', 'eo_visible_if' => 'comment_has_badge'))),
    );
    if ($w['reply']) {
        $badges[] = $span(lang('Featured'), 'badge text-bg-secondary', lang('Featured'), $show_when('comment_is_featured'));
    }
    $card = $el('div', 'p-4 bg-body-tertiary flex-grow-1', lang('Comment Card'), array(
        $el('p', 'small fw-semibold text-danger-emphasis mb-2 pg-hide-if-empty', lang('Comment Status'), array(),
            array('text' => lang('Awaiting approval'), '_bindings' => array('text' => '__comment_status', 'eo_visible_if' => 'comment_is_pending'))),
        $el('div', 'text-warning mb-1', lang('Stars'), pg_sw_part_comment_stars(), $show_when('comment_has_rating')),
        $el('div', 'd-flex flex-wrap align-items-center gap-2', lang('Name Line'), $badges),
        $span(lang('2 days ago'), 'd-block small text-body-secondary pg-hide-if-empty', lang('Time'), $bind('__comment_date')),
        $el('blockquote', 'border-start ps-3 my-2 small text-body-secondary', lang('Quote'), array(
            $el('p', 'mb-1', lang('In reply to'), array(
                $span(lang('In reply to'), 'me-1', lang('Label')),
                $link(lang('Jane Cooper'), '#', 'fw-semibold link-body-emphasis', array(), array('_bindings' => array('href' => '__comment_parent_url', 'text' => '__comment_parent_name'))),
            )),
            $el('p', 'mb-0 pg-hide-if-empty', lang('Quoted text'), array(), array('text' => lang('Quoted text'), '_bindings' => array('text' => '__comment_quote'))),
        ), $show_when('comment_has_quote')),
        $el('div', 'mt-2 lh-lg', lang('Message'), array(), array('text' => lang('Comment text'), '_bindings' => array('text' => '__comment_message_html'))),
        $el('div', 'mt-3', lang('Photo'), array(
            $image('', lang('Photo'), 'img-thumbnail', array('loading' => 'lazy', 'maxWidth' => '160px', 'maxHeight' => '160px',
                '_bindings' => array('src' => '__comment_file_url'))),
        ), $show_when('comment_has_image')),
        $el('p', 'small mt-3 mb-0', lang('Attachment'), array(
            $link('file.pdf', '#', 'link-body-emphasis me-2', array(), array('target' => '_blank', 'rel' => 'noopener', '_bindings' => array('href' => '__comment_file_url', 'text' => '__comment_file_name'))),
            $span('12 KB', 'text-body-secondary', lang('Value'), $bind('__comment_file_size')),
        ), $show_when('comment_has_file')),
        $el('div', 'd-flex flex-wrap gap-3 mt-3 small', lang('Comment Actions'), $actions),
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
        $el('button', 'btn btn-secondary px-4', lang('Send Button'), array(), array('text' => $w['submit'], '_attrs' => array($attr('type', 'submit')), '_bindings' => array('action' => 'comment_submit'))),
    ));

    $small_button = function ($text, $action) use ($el, $attr) {
        return $el('button', 'btn btn-sm btn-outline-secondary', lang('Send Button'), array(), array('text' => $text, '_attrs' => array($attr('type', 'submit')), '_bindings' => array('action' => $action)));
    };

    $children = array(
        $heading('h2', $w['title'], 'h4 mb-4', array('_bindings' => array('text' => '__comments_title', 'eo_visible_if' => 'has_comments'))),
        $el('div', 'pg-hide-if-empty', lang('Comment List'), array(
            $loop(array($el('div', 'd-flex mb-3', lang('Comment'), array(
                $el('div', 'flex-shrink-0 border-start ms-2 me-3', lang('Reply Indent'), array(), $show_when('comment_is_reply')),
                $card,
            )))),
            $el('div', 'mt-3', lang('Pagination'), array(), array('_bindings' => array('section' => 'comment_pagination'))),
        )),
        $para($w['empty'], 'text-body-secondary', $show_when('no_comments')),
        $el('div', 'mt-5', lang('Add a comment'), array(
            $heading('h3', $w['heading'], 'h5 fw-normal mb-2', $show_when('comments_open')),
            $el('p', 'small text-body-secondary mb-3 pg-hide-if-empty', lang('Text'), array(), array('_bindings' => array('text' => '__comments_intro', 'eo_visible_if' => 'comments_open'))),
            $el('div', 'alert alert-secondary', lang('Closed'), array(), array('_bindings' => array('text' => '__comments_closed_message', 'eo_visible_if' => 'comments_closed'))),
            $el('div', 'alert alert-secondary d-flex flex-wrap align-items-center gap-2', lang('Sign in'), array(
                $span($w['sign_in'], '', lang('Text')),
                $link(lang('Sign in'), '#', 'alert-link', array(), array('rel' => 'nofollow', '_bindings' => array('href' => '__login_url'))),
            ), $show_when('must_sign_in')),
            $el('form', 'border p-4', lang('Comment Form'), $fields, array('_bindings' => array('action' => 'comment_form', 'eo_visible_if' => 'can_comment'))),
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

// ── The Boutique blocks ─────────────────────────────────────────────────
// The trees of the Boutique palette family (style_designer_blocks_boutique.js)
// filled with the boutique's own content; their rules ship in User Styles
// from that file (pg_design_template_user_styles() below).

// A small line over a heading, in the body's second text colour, so it
// reads on the page and on a grey band alike.
$eyebrow = function ($text) use ($para) {
    return $para($text, 'small text-uppercase fw-semibold mb-2 text-body-secondary');
};

// Boutique: Edit Hero (boutique-edit). The words and the season's pieces as
// a numbered index beside a tall picture with a square one laid over its
// corner. The index is a listing of the edit's group (home_edit), so its
// names and prices are the shop's own. The words rise on load, the pictures
// and then the index lines fade in.
$edit_hero = function () use ($el, $heading, $para, $link, $image, $container, $row, $col, $fx, $eyebrow, $categories, $widget) {
    $words = $el('div', '', lang('Text'), array(
        $eyebrow(lang('The autumn edit')),
        $heading('h1', lang('Small pieces, chosen to be kept for years'), 'display-4 mb-4'),
        $para(lang('Jewellery, bags and gifts from independent makers, wrapped by hand in our boutique.'), 'lead text-body-secondary mb-4'),
        $el('div', 'd-flex flex-wrap align-items-center gap-3', lang('Buttons'), array(
            $link(lang('Shop the edit'), '{{page:shop}}', 'btn btn-primary btn-lg px-4'),
            $link(lang('See the lookbook'), '{{page:lookbook}}', 'btn btn-link px-0 link-body-emphasis'),
        )),
    ));
    $stack = $el('figure', 'pg-boutique-stack', lang('Picture Stack'), array(
        $image('{{product_group_image:jewellery}}', $categories['jewellery']['title'], 'pg-boutique-tall'),
        $el('div', 'pg-boutique-small', lang('Small Picture'), array(
            $image('{{product_group_image:gifts}}', $categories['gifts']['title'], ''),
        )),
    ));
    return $el('section', 'py-5', lang('Boutique (Edit Hero)'), array(
        $container(array(
            $row(array(
                $col(array(
                    $fx($words, array('effect' => 'slide-up', 'trigger' => 'load', 'duration' => 800)),
                    $widget('home_edit'),
                ), '6', '5'),
                $col(array(
                    $fx($stack, array('effect' => 'fade', 'trigger' => 'load', 'duration' => 900, 'delay' => 200)),
                ), '6', '7'),
            ), '4', '', 'g-4 g-lg-5 align-items-center'),
        )),
    ));
};

// Boutique: Gift Wrapping (boutique-wrap). Three wraps beside what every
// gift parcel holds. Wrapping is free at the boutique, so every wrap says
// so; the box is the one most chosen. The wraps rise one after another, the
// parcel fades in.
$gift_wrapping = function () use ($el, $heading, $para, $link, $image, $span, $icon, $container, $row, $col, $fx, $rise, $eyebrow, $lazy) {
    $wrap = function ($seed, $title, $text, $badge = '') use ($el, $heading, $para, $image, $span, $col, $lazy) {
        $head = array($heading('h3', $title, 'h5 fw-semibold mb-0'));
        if ($badge !== '') $head[] = $span($badge, 'badge text-bg-primary', lang('Badge'));
        return $col(array(
            $el('article', 'card h-100 border-0 shadow-sm overflow-hidden flex-row flex-sm-column', $title, array(
                $el('div', 'pg-boutique-wrap-pic', lang('Picture'), array(
                    $el('div', 'ratio ratio-1x1 bg-body-tertiary', lang('Picture Frame'), array(
                        $image('https://picsum.photos/seed/' . $seed . '/600/600', $title, 'object-fit-cover', $lazy),
                    )),
                )),
                $el('div', 'card-body d-flex flex-column', lang('Card Body'), array(
                    $el('div', 'd-flex flex-wrap align-items-center gap-2 mb-2', lang('Title'), $head),
                    $para($text, 'small text-body-secondary mb-3'),
                    $span(lang('Free'), 'pg-boutique-price fw-bold mt-auto', lang('Price')),
                )),
            )),
        ), '4', '4');
    };
    $item = function ($icon_name, $text) use ($el, $span, $icon) {
        return $el('li', 'd-flex align-items-start gap-2', $text, array(
            $icon($icon_name, 'text-body-secondary'),
            $span($text, '', lang('Text')),
        ));
    };
    $parcel = $el('aside', 'card border-0 shadow-sm p-4 h-100', lang('In Every Parcel'), array(
        $para(lang('In every gift parcel'), 'fw-semibold text-body-emphasis mb-3'),
        $el('ul', 'list-unstyled d-grid gap-2 small mb-4', lang('Parcel Contents'), array(
            $item('bi-pencil', lang('A handwritten card with your message')),
            $item('bi-droplet', lang('A care card for the piece inside')),
            $item('bi-truck', lang('Gift-wrapped for free and sent within one working day.')),
            $item('bi-arrow-repeat', lang('An easy exchange if it does not suit them')),
        )),
        $link(lang('Send as a gift'), '{{page:shop}}', 'btn btn-primary w-100'),
    ));
    return $el('section', 'py-5 bg-body-tertiary', lang('Boutique (Gift Wrapping)'), array(
        $container(array(
            $el('div', 'mb-4', lang('Section Header'), array(
                $eyebrow(lang('Gift wrapping')),
                $heading('h2', lang('Every piece, wrapped by hand'), 'h2 mb-2'),
                $para(lang('Pick a wrap for each piece: we tie it in the boutique the day it leaves.'), 'text-body-secondary mb-0'),
            )),
            $row(array(
                $col(array(
                    $rise($row(array(
                        $wrap('boutique-wrap-paper', lang('Paper and twine'), lang('Our recycled paper, tied with cotton twine and a sprig of dried lavender.')),
                        $wrap('boutique-wrap-box', lang('Gift box and ribbon'), lang('A rigid box lined with tissue, closed with a silk ribbon in the season\'s colour.'), lang('Most chosen')),
                        $wrap('boutique-wrap-pouch', lang('Linen pouch'), lang('A drawstring pouch that keeps the piece safe long after the gift is opened.')),
                    ), '4', '', 'g-3 g-lg-4'), 120),
                ), '', '8'),
                $col(array(
                    $fx($parcel, array('effect' => 'fade', 'trigger' => 'view', 'duration' => 700, 'delay' => 200)),
                ), '', '4'),
            ), '4', '', 'g-4 align-items-stretch'),
        )),
    ));
};

// Boutique: Ring Size Guide (boutique-sizes). Six rings drawn at their
// inside diameter (hidden from a screen reader, which reads the figures),
// each with its US and EU size, diameter and circumference, beside how to
// measure a finger. The rings scale in one after another.
$ring_sizes = function () use ($el, $heading, $para, $link, $span, $container, $row, $col, $fx, $eyebrow, $attr) {
    $ring = function ($us, $eu, $diameter, $circumference) use ($el, $heading, $para, $span, $attr) {
        $size = str_replace('{var}', $us, lang('Size {var}'));
        return $el('li', 'col', $size, array(
            $el('div', 'h-100 rounded-3 border p-3 text-center', lang('Size Card'), array(
                $el('div', 'pg-boutique-ring-box mb-3', lang('Ring Drawing'), array(
                    $span('', 'pg-boutique-ring pg-boutique-ring-' . $us, lang('Ring'), array('_attrs' => array($attr('aria-hidden', 'true')))),
                )),
                $heading('h3', $size, 'h6 fw-semibold mb-1'),
                $para(str_replace('{var}', $eu, lang('EU {var}')), 'small text-body-secondary mb-1'),
                $span($diameter, 'pg-boutique-price small d-block', lang('Diameter')),
                $span($circumference, 'pg-boutique-price small d-block text-body-secondary', lang('Circumference')),
            )),
        ));
    };
    $step = function ($text) use ($el, $span) {
        return $el('li', 'mb-2', $text, array($span($text, '', lang('Text'))));
    };
    $measure = $el('aside', 'rounded-3 bg-body-tertiary p-4 h-100', lang('How to Measure'), array(
        $para(lang('No ring to hand?'), 'fw-semibold text-body-emphasis mb-3'),
        $el('ol', 'small ps-3 mb-4', lang('Steps'), array(
            $step(lang('Wrap a strip of paper around the base of your finger.')),
            $step(lang('Mark where the paper meets and measure the length in millimetres.')),
            $step(lang('Find the nearest circumference above: that is your size.')),
        )),
        $link(lang('Write to us'), '{{page:contact}}', 'btn btn-outline-secondary w-100'),
    ));
    return $el('section', 'py-5', lang('Boutique (Ring Size Guide)'), array(
        $container(array(
            $row(array(
                $col(array(
                    $eyebrow(lang('Ring sizes')),
                    $heading('h2', lang('Find your ring size'), 'h2 mb-2'),
                    $para(lang('Lay a ring that fits on the circles: the one that fills its inside edge is your size. Between two sizes, take the larger.'), 'text-body-secondary mb-1'),
                    $para(lang('Check the scale first: lay the short side of a bank card on this line. If the two are not the same length, use a strip of paper instead.'), 'small text-body-secondary mb-2'),
                    $span('', 'pg-boutique-ring-check', lang('Scale Check Line'), array('_attrs' => array($attr('aria-hidden', 'true')))),
                ), '', '8'),
            ), '4', '', 'mb-4'),
            $row(array(
                $col(array(
                    $fx($el('ol', 'row row-cols-2 row-cols-sm-3 g-3 list-unstyled mb-0', lang('Ring Sizes'), array(
                        $ring('5', '49', lang('15.7 mm'), lang('49.3 mm')),
                        $ring('6', '52', lang('16.5 mm'), lang('51.8 mm')),
                        $ring('7', '54', lang('17.3 mm'), lang('54.4 mm')),
                        $ring('8', '57', lang('18.1 mm'), lang('56.9 mm')),
                        $ring('9', '60', lang('19.0 mm'), lang('59.7 mm')),
                        $ring('10', '62', lang('19.8 mm'), lang('62.2 mm')),
                    )), array('effect' => 'scale', 'trigger' => 'view', 'stagger' => 100)),
                ), '', '8'),
                $col(array(
                    $fx($measure, array('effect' => 'fade', 'trigger' => 'view', 'duration' => 700, 'delay' => 200)),
                ), '', '4'),
            ), '4', '', 'g-4 align-items-stretch'),
        )),
    ), array('id' => 'bq-ring-sizes'));
};

// ── Pages ───────────────────────────────────────────────────────────────

$pages = array();

// Home: the hero, the new arrivals, the categories, three categories in
// three layouts, the story and the promises.
$tile = function ($key, $lg, $ratio) use ($el, $span, $icon, $image, $categories, $category_url, $lazy) {
    $c = $categories[$key];
    return $el('a', 'col-12 col-md-6 col-lg-' . $lg . ' d-block text-decoration-none link-body-emphasis', lang('Category Tile'), array(
        $el('div', 'position-relative h-100 overflow-hidden', lang('Tile'), array(
            // h-100: the shorter picture of a row grows to the taller one.
            $el('div', 'ratio ratio-' . $ratio . ' h-100 bg-body-tertiary', lang('Picture Frame'), array(
                $image('{{product_group_image:' . $key . '}}', $c['title'], 'object-fit-cover', $lazy),
            )),
            $el('span', 'position-absolute bottom-0 start-0 d-inline-flex align-items-center gap-2 m-3 px-3 py-2 small text-uppercase bg-body bg-opacity-75', lang('Label'), array(
                $span($c['title'], '', lang('Name')),
                $icon('bi-arrow-right', ''),
            )),
        )),
    ), array('href' => $category_url($key)));
};
$stat = function ($number, $text) use ($col, $para) {
    return $col(array(
        $para($number, 'display-6 mb-1'),
        $para($text, 'small text-body-secondary mb-0'),
    ), '', '', '', '4');
};

$pages[] = array(
    'key'              => 'home',
    'name'             => lang('home'),
    'folder'           => 'public',
    'title'            => lang('Home Page'),
    'meta_description' => lang('Jewellery, bags, eyewear, watches and gifts, chosen one by one and wrapped with care.'),
    'tree'             => $page(array(
        // Boutique: Edit Hero: the season's edit, one piece of each
        // category in its index.
        $edit_hero(),

        // New in: the new arrivals of every category, scrolled sideways.
        $el('section', 'py-5 border-top', lang('New In'), array(
            $container(array(
                $el('div', 'd-flex flex-wrap align-items-end justify-content-between gap-2 mb-4', lang('Section Header'), array(
                    $el('div', '', lang('Text'), array(
                        $para(lang('Just arrived'), 'small text-uppercase text-body-secondary mb-2'),
                        $heading('h2', lang('New in'), 'display-6 mb-0'),
                    )),
                    $link(lang('Shop all new pieces'), '{{page:shop}}', 'link-body-emphasis link-offset-2'),
                )),
                $listing_in($widget('home_new')),
            )),
        )),

        // The categories: a large and a small picture, then the other way
        // round.
        $el('section', 'py-5', lang('Categories'), array(
            $container(array(
                $section_header(lang('The boutique'), lang('Shop by category')),
                $rise($row(array(
                    $tile('jewellery', '7', '16x9'),
                    $tile('bags', '5', '4x3'),
                    $tile('eyewear', '5', '4x3'),
                    $tile('gifts', '7', '16x9'),
                ), '3', '', 'g-lg-4')),
            )),
        )),

        // Jewellery: minimal cards.
        $el('section', 'py-5 bg-body-tertiary', lang('Jewellery'), array(
            $container(array(
                $section_header($categories['jewellery']['title'], lang('Everyday pieces that sparkle quietly'), lang('Shop jewellery'), $category_url('jewellery')),
                $listing_in($widget('home_jewellery')),
            )),
        )),

        // The story: a quote and three numbers on a dark band.
        $el('section', 'py-5 bg-body text-body', lang('Our Story'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $heading('h2', lang('Our story'), 'small text-uppercase text-body-secondary mb-4'),
                        $el('figure', 'mb-0', lang('Quote'), array(
                            $el('blockquote', 'blockquote mb-3', lang('Quote Text'), array(
                                $para(lang('“We opened the boutique to sell the things we would give our own friends: made with care, fairly priced and wrapped as if it mattered. It still does.”'), 'fs-4 mb-0'),
                            )),
                            $el('figcaption', 'blockquote-footer text-body-secondary mb-0', lang('Quote Author'), array(), array('text' => lang(array('string' => '{var:1}, founder of the boutique', 'vars' => array(lang('Jane Cooper')))))),
                        )),
                    ), '', '7'),
                    $col(array(
                        $rise($row(array(
                            $stat('12', lang('years on the same street')),
                            $stat('40+', lang('independent makers')),
                            $stat('6', lang('days open each week')),
                        ), '3', '', 'text-center'), 120),
                    ), '', '5'),
                ), '4', '', 'g-lg-5 align-items-center py-lg-4'),
            )),
        ), array('_attrs' => array($attr('data-bs-theme', 'dark')))),

        // Bags: the editorial layout.
        $el('section', 'py-5', lang('Bags'), array(
            $container(array(
                $section_header($categories['bags']['title'], lang('Carried every day, made to last'), lang('Shop bags'), $category_url('bags')),
                $listing_in($widget('home_bags')),
            )),
        )),

        // Eyewear & watches: the words beside a collage of two.
        $el('section', 'py-5 border-top', lang('Eyewear & Watches'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $rise($el('div', '', lang('Text'), array(
                            $para($categories['eyewear']['title'], 'small text-uppercase text-body-secondary mb-2'),
                            $heading('h2', lang('A clear view, a quiet face'), 'display-6 mb-3'),
                            $para(lang('Frames in light acetate and titanium, and watches with nothing on the dial that does not need to be there.'), 'text-body-secondary mb-4'),
                            $link(lang('Shop eyewear & watches'), $category_url('eyewear'), 'btn btn-outline-secondary'),
                        ))),
                    ), '', '4'),
                    $col(array($listing_in($widget('home_eyewear'))), '', '8'),
                ), '4', '', 'g-lg-5 align-items-center'),
            )),
        )),

        // The boutique's reviews on Google: the section is the widget's own,
        // so nothing is drawn until Google Reviews is set up and Google
        // returns reviews.
        $el('div', '', lang('Google Reviews'), array($widget('google_reviews'))),

        // The journal's three newest entries.
        $el('section', 'py-5 border-top', lang('From the Journal'), array(
            $container(array(
                $section_header(lang('Journal'), lang('Notes from the boutique'), lang('Read the journal'), '{{page:blog}}'),
                $listing_in($widget('home_posts')),
            ), 'py-lg-3'),
        )),

        $service_notes(),
    )),
);

// The shop: every category, opened in place, with the search, the sorting
// and the filters; the new arrivals listed beside the categories.
$pages[] = array(
    'key'              => 'shop',
    'requires'         => 'ecommerce',
    'name'             => lang('shop'),
    'folder'           => 'public',
    'title'            => lang('Shop'),
    'meta_description' => lang('Every piece of the boutique, by category, ready to order online.'),
    'tree'             => $page(array(
        $page_header(lang('The shop'), lang('Everything in the boutique'), lang('Search, sort and filter, or open a category to see what is in it.')),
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
        $service_notes('py-5 border-top bg-body-tertiary'),
    )),
);

// The lookbook: full-width bands of pictures and words, and the pieces to
// shop at the end.
$split_band = function ($picture_key, $number, $title, $text, $link_text, $href, $picture_last = false, $dark = false)
    use ($el, $heading, $para, $link, $image, $container, $row, $col, $categories, $attr, $lazy, $fx) {
    $words_class = 'd-flex flex-column justify-content-center h-100 p-4 p-lg-5 bg-body text-body';
    // The words slide up as the band scrolls in; the picture fades in.
    $words = $col(array(
        $el('div', $words_class, lang('Words'), array(
            $fx($el('div', '', lang('Text'), array(
                $para($number, 'small text-uppercase text-body-secondary mb-2'),
                $heading('h2', $title, 'display-6 mb-3'),
                $para($text, 'text-body-secondary mb-4'),
                $el('p', 'mb-0', lang('More Link'), array($link($link_text, $href, 'link-body-emphasis link-offset-2'))),
            )), array('effect' => 'slide-up', 'trigger' => 'view', 'duration' => 700, 'delay' => 150)),
        ), $dark ? array('_attrs' => array($attr('data-bs-theme', 'dark'))) : array()),
    ), '6', '', '', '12', $picture_last ? 'order-md-first' : '');
    $picture = $col(array(
        $fx($el('div', 'ratio ratio-1x1 bg-body-tertiary', lang('Picture Frame'), array(
            $image('{{product_group_image:' . $picture_key . '}}', $categories[$picture_key]['title'], 'object-fit-cover', $lazy),
        )), array('effect' => 'fade', 'trigger' => 'view', 'duration' => 900)),
    ), '6');
    return $el('section', 'border-top', lang('Look'), array(
        $container(array(
            $row(array($picture, $words), '', '', 'g-0'),
        ), 'px-0', true),
    ));
};
$pages[] = array(
    'key'              => 'lookbook',
    'requires'         => 'ecommerce',
    'name'             => lang('lookbook'),
    'folder'           => 'public',
    'title'            => lang('Lookbook'),
    'meta_description' => lang('The season in pictures: how we wear the pieces of the boutique.'),
    'tree'             => $page(array(
        $page_header(lang('Lookbook'), lang('The autumn lookbook'), lang('Four looks for the shorter days, put together from the shelves of the boutique.')),
        $split_band('jewellery', lang('Look 01'), lang('Gold at golden hour'),
            lang('Fine chains and a single ring, worn with a white shirt and nothing else to compete with them.'),
            lang('Shop jewellery'), $category_url('jewellery')),
        $split_band('bags', lang('Look 02'), lang('One bag, every day'),
            lang('A structured leather bag that goes from the office to dinner, with room for a book and an umbrella.'),
            lang('Shop bags'), $category_url('bags'), true, true),
        // Two pictures side by side, the width of the screen; they rise one
        // after the other.
        $el('section', 'border-top', lang('Look'), array(
            $container(array(
                $rise($row(array(
                    $col(array(
                        $el('div', 'position-relative', lang('Picture Area'), array(
                            $el('div', 'ratio ratio-1x1 bg-body-tertiary', lang('Picture Frame'), array(
                                $image('{{product_group_image:eyewear}}', $categories['eyewear']['title'], 'object-fit-cover', $lazy),
                            )),
                            $span(lang('Look 03'), 'badge position-absolute top-0 start-0 m-3 fw-normal text-uppercase bg-body text-body-emphasis', lang('Badge')),
                        )),
                    ), '', '', '', '6'),
                    $col(array(
                        $el('div', 'position-relative', lang('Picture Area'), array(
                            $el('div', 'ratio ratio-1x1 bg-body-tertiary', lang('Picture Frame'), array(
                                $image('{{product_group_image:gifts}}', $categories['gifts']['title'], 'object-fit-cover', $lazy),
                            )),
                            $span(lang('Look 04'), 'badge position-absolute top-0 start-0 m-3 fw-normal text-uppercase bg-body text-body-emphasis', lang('Badge')),
                        )),
                    ), '', '', '', '6'),
                ), '', '', 'g-0'), 150),
            ), 'px-0', true),
            $container(array(
                $row(array(
                    $col(array(
                        $heading('h2', lang('Sunglasses in October, a card for every reason'), 'h3 mb-3'),
                        $para(lang('Light frames for the low autumn sun, and the small things we tuck into a parcel to make someone smile.'), 'text-body-secondary mb-0'),
                    ), '10', '7'),
                ), '', 'center', 'text-center'),
            ), 'py-5'),
        )),
        // The pieces of the looks.
        $el('section', 'py-5 bg-body-tertiary', lang('Shop the Look'), array(
            $container(array(
                $section_header(lang('Shop the look'), lang('Pieces from these pages'), lang('Shop all'), '{{page:shop}}'),
                $listing_in($widget('lookbook_products')),
            )),
        )),
    )),
);

// The gift guide: four ideas in tabs, each listing a category; the last
// one the gift cards.
$gift_tabs = array(
    array('jewellery', 'gift_jewellery', lang('Something that sparkles'), lang('For birthdays and anniversaries: a piece of jewellery is worn long after the day itself.'), lang('See all jewellery')),
    array('eyewear', 'gift_eyewear', lang('Everyday classics'), lang('A watch or a pair of sunglasses, chosen to go with everything they already own.'), lang('See all eyewear & watches')),
    array('gifts', 'gift_gifts', lang('Little treats'), lang('Thank-yous, host gifts and small surprises, wrapped for free.'), lang('See all gifts')),
    array('gift_cards', 'gift_cards', lang('A gift card'), lang('When only they can choose: a card sent by e-mail with its code, on the day you pick, to spend on anything in the boutique.'), lang('See all gift cards')),
);
$tab_buttons = array();
$tab_panes = array();
foreach ($gift_tabs as $i => $t) {
    $n = $i + 1;
    $tab_buttons[] = $el('li', 'nav-item', lang('Tab Item'), array(
        $el('button', 'nav-link link-body-emphasis' . ($n === 1 ? ' active' : ''), lang('Tab Button'), array(), array(
            'id'     => 'bq-gift-tab-' . $n,
            'text'   => $t[2],
            '_attrs' => array(
                $attr('type', 'button'),
                $attr('role', 'tab'),
                $attr('data-bs-toggle', 'tab'),
                $attr('data-bs-target', '#bq-gift-pane-' . $n),
                $attr('aria-controls', 'bq-gift-pane-' . $n),
                $attr('aria-selected', $n === 1 ? 'true' : 'false'),
            ),
        )),
    ), array('_attrs' => array($attr('role', 'presentation'))));
    $tab_panes[] = $el('div', 'tab-pane fade' . ($n === 1 ? ' show active' : ''), lang('Tab Pane'), array(
        $para($t[3], 'text-center text-body-secondary mb-4'),
        $widget($t[1]),
        $el('p', 'text-center mt-4 mb-0', lang('More Link'), array($link($t[4], $category_url($t[0]), 'link-body-emphasis link-offset-2'))),
    ), array('id' => 'bq-gift-pane-' . $n, '_attrs' => array(
        $attr('role', 'tabpanel'),
        $attr('aria-labelledby', 'bq-gift-tab-' . $n),
        $attr('tabindex', '0'),
    )));
}
$pages[] = array(
    'key'              => 'gift_guide',
    'requires'         => 'ecommerce',
    'name'             => lang('gift-guide'),
    'folder'           => 'public',
    'title'            => lang('Gift Guide'),
    'meta_description' => lang('Gift ideas from the boutique, wrapped for free and sent the next working day.'),
    'tree'             => $page(array(
        $page_header(lang('Gift Guide'), lang('Gifts they will keep'), lang('Four ideas to start from. Every order is wrapped by hand, with a card if you like, and a gift card arrives by e-mail.')),
        $el('section', 'py-5', lang('Gift Ideas'), array(
            $container(array(
                $el('ul', 'nav nav-underline justify-content-center gap-4 mb-4 mb-lg-5', lang('Tabs'), $tab_buttons, array('_attrs' => array($attr('role', 'tablist')))),
                $fx($el('div', 'tab-content', lang('Tab Content'), $tab_panes), array('effect' => 'fade', 'trigger' => 'view', 'duration' => 600)),
            )),
        )),
        // A ring as a gift: its size on the paper strip, and how the parcel
        // leaves the boutique (it holds the promises the band did here).
        $ring_sizes(),
        $gift_wrapping(),
    )),
);

// About: the boutique's story, where to find it and how to look after what
// was bought there.
$hours = function ($day, $time) use ($el, $span) {
    return $el('li', 'd-flex justify-content-between gap-3 py-2 border-bottom', lang('Opening Hours Line'), array(
        $span($day, '', lang('Day')),
        $span($time, 'text-body-secondary', lang('Hours')),
    ));
};
// A question of the care guide and the support center: a search section of
// its own, so a search that matches it opens the page at the question (the
// marking opens the answer).
$care = function ($n, $question, $answer, $topics = '', $parent = 'bq-care-list') use ($el, $para, $attr, $searchable) {
    $id = 'bq-care-' . $n;
    return $el('div', 'accordion-item', lang('Care Item'), array(
        $el('h3', 'accordion-header', lang('Care Item Header'), array(
            $el('button', 'accordion-button collapsed', lang('Care Item Button'), array(), array(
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
        $el('div', 'accordion-collapse collapse', lang('Care Item Panel'), array(
            $el('div', 'accordion-body text-body-secondary', lang('Care Item Body'), array($para($answer, 'mb-0'))),
        ), array('id' => $id, '_attrs' => array($attr('data-bs-parent', '#' . $parent)))),
    ), $searchable($id . '-item', $topics));
};
$pages[] = array(
    'key'              => 'about',
    'name'             => lang('about'),
    'folder'           => 'public',
    'title'            => lang('About'),
    'meta_description' => lang('The story of the boutique, its opening hours and how to look after what you buy.'),
    'tree'             => $page(array(
        $page_header(lang('Our story'), lang('A small shop on a quiet street'), lang('Since 2014 we have chosen every piece ourselves, from makers we know by name.')),
        $el('section', 'py-5', lang('Story'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $el('div', 'ratio ratio-4x3 bg-body-tertiary', lang('Picture Frame'), array(
                            $image('{{product_group_image:gifts}}', $categories['gifts']['title'], 'object-fit-cover', $lazy),
                        )),
                    ), '', '6'),
                    $col(array(
                        $heading('h2', lang('How it started'), 'display-6 mb-4'),
                        $para(lang('The boutique began as a table of rings and cards at a Sunday market. People came back for the wrapping as much as for the rings, so we found a shop with a window and kept wrapping.'), 'mb-3'),
                        $para(lang('Today we work with more than forty small workshops. We visit most of them, we know how each piece is made, and we only sell what we would happily give ourselves.'), 'text-body-secondary mb-4'),
                        $para(lang(array('string' => '{var:1}, founder', 'vars' => array(lang('Jane Cooper')))), 'fst-italic mb-0'),
                    ), '', '6'),
                ), '4', '', 'g-lg-5 align-items-center'),
            )),
        )),
        $el('section', 'py-5 bg-body-tertiary', lang('Visit and Care'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $el('div', 'card h-100 border-0 shadow-sm', lang('Visit Card'), array(
                            $el('div', 'card-body p-4 p-lg-5', lang('Card Body'), array(
                                $heading('h2', lang('Visit the boutique'), 'h3 mb-4'),
                                $el('p', 'd-flex align-items-start gap-2 mb-2', lang('Address'), array(
                                    $icon('bi-geo-alt', 'mt-1 text-primary'),
                                    $span(lang('Sample Street 1, 34000 Istanbul, Türkiye'), '', lang('Text')),
                                )),
                                $el('p', 'd-flex align-items-center gap-2 mb-2', lang('Phone'), array(
                                    $icon('bi-telephone', 'text-primary'),
                                    $link('+90 555 000 00 00', 'tel:+905550000000', 'link-body-emphasis text-decoration-none'),
                                )),
                                $el('p', 'd-flex align-items-center gap-2 mb-4', lang('Email'), array(
                                    $icon('bi-envelope', 'text-primary'),
                                    $link('hello@example.com', 'mailto:hello@example.com', 'link-body-emphasis text-decoration-none text-break'),
                                )),
                                $heading('h3', lang('Opening hours'), 'h6 text-uppercase fw-normal text-body-secondary mb-2'),
                                $el('ul', 'list-unstyled small mb-4', lang('Opening Hours'), array(
                                    $hours(lang('Monday – Friday'), '10:00 – 19:00'),
                                    $hours(lang('Saturday'), '10:00 – 18:00'),
                                    $hours(lang('Sunday'), lang('Closed')),
                                )),
                                $link(lang('Write to us'), '{{page:contact}}', 'btn btn-outline-secondary'),
                            )),
                        ), array('id' => 'bq-visit')),
                    ), '', '5'),
                    $col(array(
                        $el('div', '', lang('Care Guide'), array(
                            $heading('h2', lang('Care guide'), 'h3 mb-3'),
                            $para(lang('A little care keeps a piece looking the way it did on the day you unwrapped it.'), 'text-body-secondary mb-4'),
                            $el('div', 'accordion', lang('Care Questions'), array(
                                $care(1, lang('Silver and gold jewellery'), lang('Put jewellery on after perfume and lotion, and take it off to swim or shower. Wipe it with a soft cloth and keep each piece in its own pouch so the chains do not tangle.')),
                                $care(2, lang('Leather bags'), lang('Keep leather out of strong sun and away from heaters. Stuff the bag with paper when you store it, and treat it with a neutral leather balm twice a year.')),
                                $care(3, lang('Sunglasses and frames'), lang('Clean the lenses with lukewarm water and the cloth in the case, never with a paper towel. Fold them before you put them down, lenses up.')),
                                $care(4, lang('Watches'), lang('Wind a mechanical watch at the same time every day. Keep it away from magnets and phones, and have it serviced every four to five years.')),
                            ), array('id' => 'bq-care-list')),
                        ), array('id' => 'bq-care')),
                    ), '', '7'),
                ), '4', '', 'g-lg-5'),
            )),
        )),
    )),
);

// Contact: a message to the boutique; the staff are told, the sender gets
// a reply.
$pages[] = array(
    'key'              => 'contact',
    'name'             => lang('contact-us'),
    'folder'           => 'public',
    'title'            => lang('Contact us'),
    'meta_description' => lang('A question about a piece, an order or a gift? Write to the boutique.'),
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
        $page_header(lang('Contact us'), lang('Write to the boutique'), lang('A question about a piece, an order or a gift? We answer every message ourselves, on the same working day.')),
        $el('section', 'py-5', lang('Content'), array(
            $container(array(
                $row(array(
                    $col(array($widget('contact_form')), '', '7'),
                    $col(array(
                        $el('aside', 'p-4 p-lg-5 h-100 bg-body-tertiary', lang('Contact Details'), array(
                            $heading('h2', lang('The boutique'), 'h4 mb-4'),
                            $el('p', 'd-flex align-items-start gap-2 mb-3', lang('Address'), array(
                                $icon('bi-geo-alt', 'mt-1 text-primary'),
                                $span(lang('Sample Street 1, 34000 Istanbul, Türkiye'), '', lang('Text')),
                            )),
                            $el('p', 'd-flex align-items-center gap-2 mb-3', lang('Phone'), array(
                                $icon('bi-telephone', 'text-primary'),
                                $link('+90 555 000 00 00', 'tel:+905550000000', 'link-body-emphasis text-decoration-none'),
                            )),
                            $el('p', 'd-flex align-items-center gap-2 mb-4', lang('Email'), array(
                                $icon('bi-envelope', 'text-primary'),
                                $link('hello@example.com', 'mailto:hello@example.com', 'link-body-emphasis text-decoration-none text-break'),
                            )),
                            $para(lang('Open Monday to Saturday from 10:00, closed on Sundays.'), 'small text-body-secondary mb-4'),
                            $el('p', 'small mb-0', lang('More Link'), array(
                                $link(lang('How to look after your pieces'), '{{page:about}}#bq-care', 'link-body-emphasis link-offset-2'),
                            )),
                            $el('div', 'border-top mt-4 pt-4', lang('Inbox Note'), array(
                                $el('p', 'd-flex align-items-center gap-2 mb-2', lang('Title'), array(
                                    $icon('bi-inbox', 'text-primary'),
                                    $span(lang('Follow the answer in your inbox'), '', lang('Text')),
                                )),
                                $para(lang('Your message becomes a conversation: the page that opens after you send it, and your inbox, show our answers, and you can write back there. If you have no account yet, one is opened for you.'), 'small text-body-secondary mb-3'),
                                $link(lang('Open my inbox'), '{{page:inbox}}', 'btn btn-sm btn-secondary'),
                            )),
                        )),
                    ), '', '5'),
                ), '4', '', 'g-lg-5'),
            )),
        )),
    )),
);

// The newsletter: its page owns the form. What is sent adds the address to
// the newsletter's contact group, and the subscriber gets the welcome
// e-mail.
$perk = function ($icon_name, $text) use ($el, $icon, $span) {
    return $el('li', 'd-flex align-items-start gap-2 mb-2', lang('List Item'), array(
        $icon($icon_name, 'text-primary'),
        $span($text, '', lang('Text')),
    ));
};
$pages[] = array(
    'key'              => 'newsletter',
    'name'             => lang('newsletter'),
    'folder'           => 'public',
    'title'            => lang('Newsletter'),
    'meta_description' => lang('New arrivals and gift ideas from the boutique, in your inbox first.'),
    'form'             => array(
        'form_name'            => lang('Newsletter'),
        'confirmation_message' => lang('Thank you! You are now subscribed to our newsletter.'),
        'contact_group_id'     => '{{contact_group:newsletter}}',
        'confirm_email'        => 1,
        'confirm_subject'      => lang('Welcome to our newsletter'),
        'confirm_page_id'      => '{{tab:email_welcome}}',
    ),
    'tree'             => $page(array(
        $page_header(lang('Newsletter'), lang('Letters from the boutique'), lang('New arrivals, gift ideas and the odd invitation, once or twice a month.')),
        $el('section', 'py-5', lang('Content'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $el('div', 'p-4 p-lg-5 border', lang('Form Box'), array($widget('newsletter_form'))),
                        $el('ul', 'list-unstyled small text-body-secondary mt-4 mb-0', lang('Check List'), array(
                            $perk('bi-stars', lang('The new pieces before they reach the window')),
                            $perk('bi-calendar-heart', lang('An invitation to our evenings in the boutique')),
                            $perk('bi-envelope-check', lang('Two e-mails a month at most, never your address to anyone else')),
                        )),
                    ), '10', '6'),
                ), '', 'center'),
            )),
        )),
    ), false),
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
    'tree'     => $page(array($widget('cart')), false),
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

// The journal: every entry, newest first, with a search.
$pages[] = array(
    'key'              => 'blog',
    'name'             => lang('blog'),
    'folder'           => 'public',
    'title'            => lang('Journal'),
    'meta_description' => lang('Care guides, style notes and stories from the boutique.'),
    'tree'             => $page(array(
        $page_header(lang('Journal'), lang('Notes from the boutique'), lang('Care guides, style notes and stories from the boutique.')),
        $el('section', 'py-5', lang('Posts'), array(
            $container(array($widget('blog_list'))),
        )),
    )),
);

// A journal entry: the entry the list linked to (?r=), and its comments.
$pages[] = array(
    'key'              => 'blog_post',
    'name'             => lang('blog-post'),
    'folder'           => 'public',
    'title'            => lang('Journal Entry'),
    'meta_description' => lang('An entry from the journal of the boutique.'),
    'sitemap'          => false,
    'comments'         => array('label' => lang('Comment'), 'allow_new' => true, 'auto_publish' => true, 'show_date' => true, 'login' => true,
                                'email_page' => '{{tab:email_reply}}', 'email_subject' => pg_comment_mail_subject(lang('New comment on the journal'), 'title'),
                                'notify_email' => '{{site_email}}'),
    'tree'             => $page(array(
        $widget('blog_post'),
        $comments_section(lang('Comments'), 'post_comments'),
    )),
);

// Signing in and out.
$sign_page = function ($key, $name, $title, $widget_key, $folder = 'public') use ($page, $widget) {
    return array(
        'key'     => $key,
        'name'    => $name,
        'folder'  => $folder,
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
$pages[] = array_merge($sign_page('my_account', lang('my-account'), lang('My Account'), 'my_account', 'registration'),
    array('tree' => $page(array($widget('my_account'), $widget('account_invoices'), $widget('account_security')), false)));
$pages[] = $sign_page('profile', lang('my-profile'), lang('My Profile'), 'profile', 'registration');
$pages[] = $sign_page('change_password', lang('change-password'), lang('Change Password'), 'change_password', 'registration');
$pages[] = $sign_page('email_preferences', lang('email-preferences'), lang('Email Preferences'), 'email_preferences', 'registration');
$pages[] = array_merge($sign_page('address_book', lang('address-book'), lang('Address Book'), 'address_book', 'registration'), array('requires' => 'ecommerce'));
// Favourites: open to every visitor, signed in or not. noindex like the
// cart: each visitor sees only their own list, a crawler the empty state.
$pages[] = array_merge($sign_page('favourites', lang('favourites'), lang('Favourites'), 'wishlist'), array('requires' => 'ecommerce', 'noindex' => true));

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
        $page_header(lang('My Account'), lang('Inbox'), lang('The messages you sent us from the contact page, and our answers.')),
        $el('section', 'py-5', lang('Content'), array(
            $container(array(
                $row(array(
                    $col(array($widget('inbox_list')), '', '8'),
                    $col(array(
                        $el('aside', 'p-4 bg-body-tertiary', lang('Inbox Note'), array(
                            $heading('h2', lang('A question about a piece?'), 'h5 fw-normal mb-2'),
                            $para(lang('Write to us from the contact page; your message and our answers stay here, in one conversation.'), 'small text-body-secondary mb-3'),
                            $link(lang('New message'), '{{page:contact}}', 'btn btn-sm btn-secondary'),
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
        $page_header(lang('The Boutique'), lang('Staff Directory'), lang('The people of the boutique, and how to reach them.')),
        $el('section', 'py-5', lang('Directory'), array(
            $container(array($widget('staff_directory'))),
        )),
    ), false),
);

// The staff area, behind the private folder.
$staff_shortcut = function ($icon_name, $title, $text, $href) use ($el, $heading, $para, $icon, $col) {
    return $col(array(
        $el('a', 'd-block h-100 p-4 bg-body-tertiary text-decoration-none link-body-emphasis', $title, array(
            $icon($icon_name, 'd-block fs-3 mb-3 text-primary'),
            $heading('h3', $title, 'h5 fw-normal mb-2'),
            $para($text, 'small text-body-secondary mb-0'),
        ), array('href' => $href)),
    ), '6', '4');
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
        $el('section', 'py-5 text-center border-bottom', lang('Staff Welcome'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $para(lang('Staff only'), 'small text-uppercase text-body-secondary mb-2'),
                        $heading('h1', lang('Welcome to the staff area'), 'display-5 mb-3'),
                        $para(lang('Orders, products and customers are handled in the control panel. The journal, the staff directory and the conversations with customers are kept here.'), 'lead text-body-secondary mb-4'),
                        $el('div', 'd-flex flex-wrap justify-content-center gap-2', lang('Buttons'), array(
                            $link(lang('Open the control panel'), $panel_url, 'btn btn-secondary px-4'),
                            $link(lang('New Journal Entry'), '{{page:blog_new}}', 'btn btn-outline-secondary px-4'),
                        )),
                    ), '10', '7'),
                ), '', 'center'),
            ), 'py-lg-3'),
        )),
        $el('section', 'py-5', lang('Shortcuts'), array(
            $container(array(
                $row(array(
                    $staff_shortcut('bi-journal-plus', lang('New Journal Entry'), lang('Write an entry; it appears in the journal as soon as you send it.'), '{{page:blog_new}}'),
                    $staff_shortcut('bi-person-plus', lang('Add to the Staff Directory'), lang('Add a colleague to the directory members see.'), '{{page:staff_entry}}'),
                    $staff_shortcut('bi-chat-left-text', lang('All Conversations'), lang('Every message from the contact page. Answer below each one.'), '{{page:inbox}}'),
                ), '4'),
                $el('p', 'd-flex justify-content-center gap-2 small text-body-secondary text-center mt-4 mb-0', lang('Access Note'), array(
                    $icon('bi-info-circle', 'mt-1'),
                    $span(lang('Only the site staff and the users given access to the private folder see these pages. To let someone in, open their account under Users and tick the folder in Private Content Access.'), '', lang('Text')),
                )),
            )),
        )),
    )),
);

// The journal's first entries, written into its form when the form is made:
// the template carries them, so they are there on every site. Each is
// edited or deleted like any other entry.
$post_body = function ($paragraphs) {
    return implode("\n\n", $paragraphs);
};
$sample_posts = array(
    array(
        'title'       => lang('How to care for silver jewellery'),
        'summary'     => lang('Silver darkens when it is left alone. Worn often and stored well, it keeps its quiet shine for years.'),
        'content'     => $post_body(array(
            lang('The best thing you can do for a silver ring is to wear it. The skin\'s natural oils keep the surface bright; it is the piece left in a drawer that turns dark.'),
            lang('Put your jewellery on last, after perfume and cream, and take it off before swimming or washing up. Wipe it with a soft cloth when you take it off.'),
            lang('Store each piece on its own, in a small pouch or a lined box, so the chains do not tangle and the stones do not scratch each other.'),
        )),
        'cover_image' => 'https://picsum.photos/seed/pinegrap-boutique-post-1/1200/675.jpg',
    ),
    array(
        'title'       => lang('Choosing sunglasses for your face'),
        'summary'     => lang('A few simple rules help you find frames that flatter, whatever the shape of your face.'),
        'content'     => $post_body(array(
            lang('The easiest rule is contrast. A round face looks good in frames with corners; a face with strong lines softens in round or oval frames.'),
            lang('Look at the top of the frame: it should follow your eyebrows rather than cut across them. And the frame should be no wider than the widest part of your face.'),
            lang('When in doubt, come to the boutique. Trying on five pairs in front of a good mirror tells you more than any rule.'),
        )),
        'cover_image' => 'https://picsum.photos/seed/pinegrap-boutique-post-2/1200/675.jpg',
    ),
    array(
        'title'       => lang('The story behind a handmade bag'),
        'summary'     => lang('From a sheet of leather to the bag on your shoulder: a day in the small workshop that makes our totes.'),
        'content'     => $post_body(array(
            lang('Our totes are made in a small workshop by three people who have worked together for years. Each bag starts as a hide, chosen by hand for its colour and feel.'),
            lang('The pieces are cut one by one, the edges are painted and polished, and every seam is stitched slowly so it holds for a lifetime.'),
            lang('It takes a day to make one bag. That is why no two are exactly alike, and why we think they are worth the wait.'),
        )),
        'cover_image' => 'https://picsum.photos/seed/pinegrap-boutique-post-3/1200/675.jpg',
    ),
    array(
        'title'       => lang('The art of wrapping a gift'),
        'summary'     => lang('A gift is opened twice: once with the eyes, once with the hands. Here is how we wrap ours.'),
        'content'     => $post_body(array(
            lang('Start with a box that fits: a gift that rattles inside a big box feels smaller than it is.'),
            lang('Use thick paper in a quiet colour and fold the edges under before you tape them, so no cut edge shows. A real ribbon, tied by hand, does the rest.'),
            lang('Finish with a card written by hand. Two honest lines mean more than a long printed message.'),
        )),
        'cover_image' => 'https://picsum.photos/seed/pinegrap-boutique-post-4/1200/675.jpg',
    ),
);

// The staff's forms: the journal and the staff directory.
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
            $page_header(lang('Staff only'), $title, $lead),
            $el('section', 'py-5', lang('Content'), array(
                $container(array(
                    $row(array(
                        $col(array(
                            $el('div', 'p-4 p-lg-5 border', lang('Form Card'), array($widget($widget_key))),
                        ), '10', '7'),
                    ), '', 'center'),
                )),
            )),
        )),
    );
};
$pages[] = $staff_form_page('blog_new', lang('new-blog-post'), lang('New Journal Entry'),
    lang('Write the entry; it appears in the journal as soon as you send it.'), 'blog_form',
    array(
        'form_name'            => lang('Journal Entries'),
        'collection'           => 1,
        'confirmation_message' => lang('The entry is published.'),
        'confirmation_page_id' => '{{tab:blog}}',
        // The template's sample entries are written in when the form is
        // made, so the journal and the home page do not open empty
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

// The support center: a search over the whole site - pages, journal
// entries' pages, the parts of pages marked as search sections and the
// products - with the common questions under it, each a search section of
// its own.
$help_topic = function ($icon_name, $text, $href) use ($el, $icon, $span) {
    return $el('a', 'list-group-item list-group-item-action d-flex align-items-center gap-3 px-0 py-3 bg-transparent', lang('Topic'), array(
        $icon($icon_name, 'fs-5 text-primary'),
        $span($text, 'flex-grow-1', lang('Text')),
        $icon('bi-chevron-right', 'small text-body-secondary'),
    ), array('href' => $href));
};
$pages[] = array(
    'key'              => 'search',
    'name'             => lang('support-center'),
    'folder'           => 'public',
    'title'            => lang('Support Center'),
    'meta_description' => lang('Search the boutique: pieces, the care guide and answers about orders, gifts and returns.'),
    'tree'             => $page(array(
        $page_header(lang('Customer Care'), lang('Support Center'), lang('Search the whole boutique: pieces, the care guide, the journal and the answers to the questions we hear most.')),
        $el('section', 'py-5', lang('Content'), array(
            $container(array(
                $row(array(
                    $col(array($widget('site_search')), '', '8'),
                    $col(array(
                        $el('aside', 'p-4 bg-body-tertiary mb-4', lang('Popular Topics'), array(
                            $heading('h2', lang('Popular topics'), 'h5 fw-normal mb-2'),
                            $el('div', 'list-group list-group-flush', lang('Topics'), array(
                                $help_topic('bi-stars', lang('Care guide'), '{{page:about}}#bq-care'),
                                $help_topic('bi-geo-alt', lang('Visit the boutique'), '{{page:about}}#bq-visit'),
                                $help_topic('bi-receipt', lang('My Orders'), '{{page:my_account}}'),
                                $help_topic('bi-inbox', lang('Inbox'), '{{page:inbox}}'),
                                $help_topic('bi-envelope', lang('Contact us'), '{{page:contact}}'),
                            )),
                        )),
                        $el('aside', 'p-4 border', lang('Still Need Help'), array(
                            $heading('h2', lang('Still need help?'), 'h5 fw-normal mb-2'),
                            $para(lang('Write to us from the contact page; the answer comes to your inbox on this site.'), 'small text-body-secondary mb-3'),
                            $link(lang('Write to Us'), '{{page:contact}}', 'btn btn-sm btn-secondary'),
                        )),
                    ), '', '4'),
                ), '4', '', 'g-lg-5'),
            )),
        )),
        $el('section', 'py-5 border-top', lang('Frequently Asked Questions'), array(
            $container(array(
                $section_header(lang('Customer Care'), lang('Frequently asked questions')),
                $row(array(
                    $col(array(
                        $el('div', 'accordion accordion-flush border-top', lang('FAQ'), array(
                            $care(11, lang('Can you engrave a piece?'), lang('Most rings and bracelets can carry up to two initials. Write to us before you order and we confirm what fits on the piece you have chosen.'), lang('engraving, initials, personalise, name'), 'bq-help-faq'),
                            $care(12, lang('Do you wrap gifts?'), lang('Every order leaves in our paper and ribbon, with a handwritten card if you ask for one. Gift wrapping is free.'), lang('gift wrapping, present, card, ribbon'), 'bq-help-faq'),
                            $care(13, lang('How do I return a piece?'), lang('Send it back unworn. Write to us from the contact page with your order number and we tell you how; the money goes back the way you paid.'), lang('return, refund, exchange, send back'), 'bq-help-faq'),
                            $care(14, lang('Where do I find your answer to my message?'), lang('In your inbox: sign in and open Inbox from the menu under your name. Every reply is on the conversation page, and you can write back there.'), lang('inbox, reply, answer, conversation'), 'bq-help-faq'),
                        ), array('id' => 'bq-help-faq')),
                    ), '10', '8'),
                ), '', 'center'),
            ), 'py-lg-3'),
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
            $el('div', 'mx-auto bg-body border', lang('E-mail Card'), array(
                $shared('email_header'),
                $el('div', 'p-4', lang('E-mail Body'), $children, $mail_style('padding:28px')),
                $shared('email_footer'),
            ), $mail_style('max-width:600px;margin:0 auto;background:#ffffff;border:1px solid #eadfd8')),
        ), array('_attrs' => array($attr('data-bs-theme', 'light'), $attr('style', 'background:#f7f1ec;padding:24px 12px;font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,Helvetica,Arial,sans-serif;font-size:15px;line-height:1.6;color:#2b2326')))),
    ));
};
$mail_heading = function ($text) use ($heading, $attr) {
    return $heading('h1', $text, 'h4 fw-normal mb-3', array('_attrs' => array($attr('style', 'font-family:Georgia,Times New Roman,serif;font-size:24px;font-weight:400;margin:0 0 16px;color:#2b2326'))));
};
$mail_para = function ($text, $class = 'mb-3', $style = 'margin:0 0 16px') use ($para, $attr) {
    return $para($text, $class, array('_attrs' => array($attr('style', $style))));
};
$mail_button = function ($text, $href, $extra = array()) use ($el, $link, $mail_style, $attr) {
    return $el('p', 'my-4', lang('Button'), array(
        $link($text, $href, 'btn btn-secondary px-4', array($attr('style',
            'display:inline-block;padding:12px 26px;font-size:13px;letter-spacing:.12em;text-transform:uppercase;text-decoration:none;'
            . 'background-color:#2b2326;color:#ffffff')), $extra),
    ), $mail_style('margin:24px 0'));
};
// A row of the details table: the label in one cell, the value in the
// other; the row is dropped when the value comes out empty.
$mail_line = function ($label, $values) use ($el, $span, $mail_style) {
    return $el('tr', 'pg-hide-if-empty', lang('Line'), array(
        $el('td', 'pe-3 py-1 text-body-secondary', lang('Label'), array($span($label, '', lang('Text'))),
            $mail_style('padding:4px 16px 4px 0;color:#7a6b70;vertical-align:top')),
        $el('td', 'pg-field-value py-1 fw-semibold', lang('Value'), $values, $mail_style('padding:4px 0;font-weight:600')),
    ));
};
$mail_box = function ($children, $name) use ($el, $mail_style) {
    return $el('div', 'bg-body-tertiary p-3 my-3', $name, $children,
        $mail_style('background:#f7f1ec;padding:16px;margin:16px 0'));
};
$mail_table = function ($rows) use ($el, $mail_style) {
    return $el('table', 'mb-0', lang('Details'), array($el('tbody', '', lang('Rows'), $rows)),
        $mail_style('border-collapse:collapse'));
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
// written on the element for mail programs that drop the stylesheet.
$mail_comment_tree = $widget_root(array(
    $el('div', '', lang('Comment List'), array(
        pg_sw_part_comment_mail_about(),
        $loop(array(
            $mail_box(array(
                $el('p', 'mb-1', lang('Name Line'), array(
                    $span(lang('Jane Cooper'), 'fw-semibold', lang('Name'), array_merge($bind('__comment_name'), $mail_style('font-weight:600;color:#2b2326'))),
                    $span('·', '', lang('Separator'), array('_attrs' => array($attr('aria-hidden', 'true'), $attr('style', 'color:#7a6b70;margin:0 6px')))),
                    $span(lang('Date'), 'text-body-secondary', lang('Date'), array_merge($bind('__comment_date'), $mail_style('color:#7a6b70'))),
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
                    $mail_style('margin:0 0 12px;padding:0 0 0 12px;border-left:2px solid #eadfd8;color:#7a6b70'))),
                $el('div', '', lang('Message'), array(), array('text' => lang('Comment text'), '_bindings' => array('text' => '__comment_message_html'))),
                $el('p', 'small mt-2 mb-0', lang('Attachment'), array(
                    $link('file.pdf', '#', '', array($attr('style', 'color:#2b2326;text-decoration:underline')),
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
        $mail_para(lang('Thank you for signing up. From now on you hear about new arrivals, gift ideas and our evenings in the boutique first, once or twice a month.')),
        $mail_para(lang('Changed your mind? Every e-mail we send has a link to unsubscribe.'), 'small text-body-secondary mb-3'),
        $mail_button(lang('See what is new'), '{{page:shop}}'),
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
// The account page's links: a list beside the orders. $flag shows the
// link only while that widget flag is on.
$account_link = function ($icon_name, $title, $href, $href_token = '', $flag = '') use ($el, $icon, $span) {
    $extra = array('href' => $href);
    if ($href_token !== '') $extra['_bindings'] = array('href' => $href_token);
    if ($flag !== '') $extra['_bindings']['eo_visible_if'] = $flag;
    return $el('a', 'list-group-item list-group-item-action d-flex align-items-center gap-3 px-0 py-3 bg-transparent', lang('Account Link'), array(
        $icon($icon_name, 'fs-5 text-primary'),
        $span($title, 'flex-grow-1', lang('Text')),
        $icon('bi-chevron-right', 'small text-body-secondary'),
    ), $extra);
};

$widgets = array(

    // The bar's view of the session.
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
            $el('div', 'd-flex align-items-center gap-2 gap-sm-3', lang('Signed Out'), array(
                $link(lang('Log In'), '#', 'text-nowrap link-body-emphasis text-decoration-none', array(), array('_bindings' => array('href' => '__login_url'))),
                $link(lang('Sign Up'), '#', 'text-nowrap link-body-emphasis link-offset-2', array(), array('_bindings' => array('href' => '__register_url'))),
            ), $show_when('is_signed_out')),
            $el('div', 'dropdown', lang('Signed In'), array(
                $el('button', 'btn btn-link d-flex align-items-center gap-2 p-0 border-0 link-body-emphasis text-decoration-none text-nowrap dropdown-toggle', lang('Account Button'), array(
                    $icon('bi-person-circle', ''),
                    $span(lang('Jane'), '', lang('First Name'), $bind('__user_first_name')),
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

    // The way to the shopping cart, beside the login region.
    'cart_link' => array(
        'page'     => '',
        'requires' => 'ecommerce',
        'slug'     => lang('cart-link'),
        'config'   => array('regionType' => 'cart_link', 'cart_page_id' => '{{tab:cart}}'),
        'tree'     => 'starter',
    ),

    // The home page: the edit's index in the first section, the new arrivals
    // (the Boutique group's own products),
    // then three categories, each in its own layout.
    'home_edit'      => $edit_index(array('PGB-1004' => 'jewellery', 'PGB-2003' => 'bags', 'PGB-3001' => 'eyewear', 'PGB-4001' => 'gifts')),
    'home_new'       => $listing('home', 'boutique', $card_new, 8, 'flex-nowrap overflow-x-auto pb-3'),
    'home_jewellery' => $listing('home', 'jewellery', $card_minimal, 4),
    'home_bags'      => $listing('home', 'bags', $card_editorial, 2),
    'home_eyewear'   => $listing('home', 'eyewear', $card_collage, 2, '', '3'),

    // The lookbook's pieces and the gift guide's four tabs.
    'lookbook_products' => $listing('lookbook', 'boutique', $card_minimal, 4),
    'gift_jewellery'    => $listing('gift_guide', 'jewellery', $card_gift, 4),
    'gift_eyewear'      => $listing('gift_guide', 'eyewear', $card_gift, 4),
    'gift_gifts'        => $listing('gift_guide', 'gifts', $card_gift, 4),
    'gift_cards'        => $listing('gift_guide', 'gift_cards', $card_gift, 4),

    // The boutique's rating and newest reviews on Google, a section of the
    // home page. The widget draws nothing until a Places key and the
    // boutique's Place ID are saved, and this layout shows only while Google
    // returns reviews. Google asks for each review's author and its link,
    // and for "Google Maps" beside what is shown without a map.
    'google_reviews' => array(
        'page'   => 'home',
        'slug'   => lang('google-reviews'),
        'config' => array('regionType' => 'google_reviews'),
        'tree'   => $widget_root(array(
            $el('section', 'py-5 border-top', lang('Google Reviews'), array(
                $container(array(
                    $el('div', 'text-center mb-4 mb-lg-5', lang('Section Header'), array(
                        $para(lang('Kind words'), 'small text-uppercase text-body-secondary mb-2'),
                        $heading('h2', lang('Reviews on Google'), 'display-6 mb-3'),
                        $el('p', 'd-flex flex-wrap justify-content-center align-items-center gap-2 mb-0', lang('Rating'), array(
                            $icon('bi-star-fill', 'text-primary'),
                            $span('4.9', 'fs-5', lang('Average Rating'), $bind('__place_rating')),
                            $el('span', 'small text-body-secondary', lang('Number of ratings'), array(
                                $span('120', '', lang('Number'), $bind('__place_review_count')),
                                $span(' ' . lang('ratings'), '', lang('Label')),
                            )),
                        )),
                    )),
                    $row(array($loop(array($col(array(
                        $el('article', 'd-flex flex-column h-100 p-4 bg-body-tertiary', lang('Review'), array(
                            $el('p', 'small mb-3', lang('Review rating'), array(
                                $icon('bi-star-fill', 'text-primary'),
                                $span('5', 'ms-1', lang('Rating'), $bind('__review_rating')),
                                $span('/5', 'text-body-secondary', lang('Out of')),
                            )),
                            $el('p', 'mb-4', lang('Review text'), array(), array('text' => lang('Review text'),
                                '_bindings' => array('text' => '__review_text', 'eo_visible_if' => 'review_has_text'))),
                            $el('div', 'd-flex align-items-center gap-2 mt-auto', lang('Author'), array(
                                $image('', '', 'rounded-circle flex-shrink-0 object-fit-cover', array('width' => '40', 'height' => '40',
                                    '_attrs' => array($attr('referrerpolicy', 'no-referrer')),
                                    '_bindings' => array('src' => '__review_author_photo', 'eo_visible_if' => 'review_has_photo'))),
                                $el('div', 'small', lang('Name and time'), array(
                                    $link(lang('Author name'), '#', 'd-block link-body-emphasis text-decoration-none', array(),
                                        array('target' => '_blank', 'rel' => 'noopener', '_bindings' => array('href' => '__review_author_url', 'text' => '__review_author_name'))),
                                    $span(lang('2 weeks ago'), 'text-body-secondary', lang('When'), $bind('__review_relative_time')),
                                )),
                            )),
                            $el('p', 'small mt-3 mb-0', lang('More Link'), array(
                                $link(lang('Read on Google Maps'), '#', 'link-body-emphasis link-offset-2', array(),
                                    array('target' => '_blank', 'rel' => 'noopener', '_bindings' => array('href' => '__review_url'))),
                            )),
                        )),
                    ), '6', '4')))), '4'),
                    $el('div', 'd-flex flex-wrap justify-content-between align-items-center gap-2 mt-4 small', lang('Attribution'), array(
                        $link(lang('See all reviews on Google Maps'), '#', 'link-body-emphasis link-offset-2', array(),
                            array('target' => '_blank', 'rel' => 'noopener', '_bindings' => array('href' => '__place_maps_url'))),
                        $span('Google Maps', 'text-body-secondary notranslate', lang('Google attribution'),
                            array('_attrs' => array($attr('translate', 'no')), '_bindings' => array('text' => '__google_attribution'))),
                    )),
                )),
            ), $show_when('has_reviews')),
        )),
    ),

    // The shop: the boutique's categories open in place; the filters
    // (price, in stock, the products' attributes) sit in the side panel.
    'shop_catalog' => array(
        'page'     => 'shop',
        'requires' => 'ecommerce',
        'slug'     => lang('catalog'),
        'config'   => array(
            'regionType'               => 'catalog_listing',
            'product_group_id'         => '{{product_group:boutique}}',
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
            $heading('h2', lang('Subscribe to our newsletter'), 'h4 mb-2'),
            $para(lang('Leave your e-mail address; we write when there is something worth reading.'), 'text-body-secondary mb-4'),
            $newsletter_line('bq-newsletter-email'),
            $consent('bq-newsletter-consent'),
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
            $el('section', 'py-5 bg-primary-subtle', lang('Newsletter'), array(
                $container(array(
                    $row(array(
                        $col(array(
                            $el('div', 'text-center', lang('Text'), array(
                                $icon('bi-envelope-heart', 'fs-2 text-primary-emphasis'),
                                $heading('h2', lang('Letters from the boutique'), 'h3 mt-2 mb-2'),
                                $para(lang('New arrivals, gift ideas and the odd invitation, once or twice a month.'), 'text-body-secondary mb-4'),
                            )),
                            $newsletter_line('bq-band-email'),
                            $consent('bq-band-consent'),
                            $captcha(),
                        ), '10', '6'),
                    ), '', 'center'),
                ), 'py-lg-3'),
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
                $col(array($field('bq-contact-first-name', lang('First Name'), $input('bq-contact-first-name', 'text', 'first_name', 'given-name', true, array('contact_field' => 'first_name')))), '6'),
                $col(array($field('bq-contact-last-name', lang('Last Name'), $input('bq-contact-last-name', 'text', 'last_name', 'family-name', false, array('contact_field' => 'last_name')))), '6'),
            ), '3'),
            $field('bq-contact-email', lang('Email'), $input('bq-contact-email', 'email', 'email', 'email', true, array('contact_field' => 'email_address'))),
            $field('bq-contact-subject', lang('Subject'), $input('bq-contact-subject', 'text', 'subject', 'off')),
            $field('bq-contact-message', lang('Your Message'), $textarea('bq-contact-message', 'message', 6)),
            $captcha(),
            $submit(lang('Send Message')),
            $loop(array()),
        )),
    ),

    // The journal's three newest entries on the home page.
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
            'empty_message'       => lang('No entries yet.'),
        ),
        'tree'   => $widget_root(array(
            $row(array($loop(array($post_card()))), '4', '', 'g-lg-5'),
        )),
    ),

    // The journal: every entry, newest first, with a search over them.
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
            'search_width'        => 'half',
            'search_label'        => lang('Search the journal...'),
            'empty_message'       => lang('No entries yet.'),
        ),
        'tree'   => $widget_root(array(
            $row(array($loop(array($post_card()))), '4', '', 'g-lg-5'),
        )),
    ),

    // One entry: the title centred over the picture, the text in a narrow
    // column.
    'blog_post' => array(
        'page'   => 'blog_post',
        'slug'   => lang('form-detail'),
        'config' => array(
            'regionType'          => 'form_item_view',
            'custom_form_page_id' => '{{tab:blog_new}}',
            'access_control'      => 'public',
            'not_found_message'   => lang('This entry could not be found. It may have been removed.'),
        ),
        'tree'   => $widget_root(array(
            $container(array(
                $row(array(
                    $col(array(
                        $el('div', 'text-center py-5', lang('Not Found'), array(
                            $icon('bi-journal-x', 'd-block display-5 text-body-tertiary'),
                            $heading('h2', lang('Entry not found'), 'h3 fw-normal mt-3'),
                            $para(lang('This entry could not be found. It may have been removed.'), 'text-body-secondary mb-4', $bind('not_found')),
                            $link(lang('Back to the journal'), '{{page:blog}}', 'btn btn-secondary px-4'),
                        ), $show_when('record_not_found')),
                        $el('article', '', lang('Post'), array(
                            $el('div', 'd-flex flex-wrap align-items-center justify-content-between gap-2 mb-4', lang('Toolbar'), array(
                                $link(lang('All posts'), '{{page:blog}}', 'small link-body-emphasis link-offset-2'),
                                $edit_button(),
                            )),
                            $el('header', 'text-center mb-4', lang('Post Header'), array(
                                $para(lang('Date'), 'small text-uppercase text-body-secondary mb-2', $bind('submitted_date_and_time')),
                                $heading('h1', lang('How to care for silver jewellery'), 'display-6 mb-3', $bind('title')),
                                // The author line leaves when the record has no contact name.
                                $el('p', 'pg-hide-if-empty small text-body-secondary mb-0', lang('Author'), array(
                                    $span(lang('Jane Cooper'), 'pg-field-value', lang('Value'), $bind('submitter_name')),
                                )),
                            )),
                            $optional_image('cover_image', 'title', 'object-fit-cover', 'ratio ratio-16x9 bg-body-tertiary mb-4',
                                'https://picsum.photos/seed/pinegrap-boutique-post/1200/675', lang('Cover Image')),
                            $ai_summary(),
                            $para(lang('A short summary of the post. It is what makes a visitor open it, so two sentences are enough.'), 'lead mb-4', $bind('summary')),
                            $el('div', 'lh-lg', lang('Post Content'), array(), array_merge(
                                array('text' => lang('The body of the post. Write it on the staff page; headings, links, tables and pictures are kept.')), $bind('content'))),
                        ), $show_when('record_found')),
                    ), '10', '7'),
                ), '', 'center'),
            ), 'py-5'),
        )),
    ),

    // An entry's comments: the entry page's own Comments widget, under the
    // entry view (whose record the comments belong to). Oldest first, an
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

    // The staff page's journal form: what an entry is made of.
    'blog_form' => array(
        'page'   => 'blog_new',
        'slug'   => 'form',
        'config' => array('regionType' => 'custom_form', 'form_source' => 'page'),
        'tree'   => $widget_root(array(
            $field('bq-post-title', lang('Title'), pg_cf_with_role($input('bq-post-title', 'text', 'title', 'off'), 'title')),
            $field('bq-post-summary', lang('Summary'), pg_cf_with_role($textarea('bq-post-summary', 'summary', 3), 'description')),
            $field('bq-post-cover', lang('Cover Image'), pg_cf_with_role($file('bq-post-cover', 'cover_image', 'public'), 'media')),
            $field('bq-post-content', lang('Content'), $textarea('bq-post-content', 'content', 14, array('wysiwyg' => true))),
            $submit(lang('Publish')),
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
                $col(array($field('bq-staff-name', lang('Full Name'), $input('bq-staff-name', 'text', 'full_name', 'off'))), '6'),
                $col(array($field('bq-staff-title', lang('Job Title'), $input('bq-staff-title', 'text', 'job_title', 'off'))), '6'),
                $col(array($field('bq-staff-department', lang('Department'), $input('bq-staff-department', 'text', 'department', 'off', false))), '6'),
                $col(array($field('bq-staff-photo', lang('Photo'), $file('bq-staff-photo', 'photo', 'public'))), '6'),
                $col(array($field('bq-staff-email', lang('Email'), $input('bq-staff-email', 'email', 'email', 'off', false))), '6'),
                $col(array($field('bq-staff-phone', lang('Phone'), $input('bq-staff-phone', 'tel', 'phone', 'off', false))), '6'),
            ), '3'),
            $field('bq-staff-bio', lang('A few words'), $note_area('bq-staff-bio', 'bio', 3)),
            $submit(lang('Add')),
            $loop(array()),
        )),
    ),

    // The directory members see: a portrait and the details, centred.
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
                    $el('div', 'h-100 p-4 text-center bg-body-tertiary', lang('Person Card'), array(
                        $optional_image('photo', 'full_name', 'rounded-circle object-fit-cover', 'mx-auto mb-3',
                            'https://picsum.photos/seed/pinegrap-boutique-person/128/128', lang('Photo'), array('width' => '64', 'height' => '64')),
                        $heading('h2', lang('Jane Cooper'), 'h5 fw-normal mb-1', $bind('full_name')),
                        $para(lang('Customer Support'), 'small text-uppercase text-body-secondary mb-3', $bind('job_title')),
                        $el('p', 'pg-hide-if-empty small mb-1', lang('Department'), array(
                            $span(lang('Operations'), 'pg-field-value', lang('Value'), $bind('department')),
                        )),
                        $el('p', 'pg-hide-if-empty small mb-1 text-break', lang('Email'), array(
                            $span(lang('jane.cooper@example.com'), 'pg-field-value', lang('Value'), $bind('email')),
                        )),
                        $el('p', 'pg-hide-if-empty small mb-1', lang('Phone'), array(
                            $span('+90 555 000 00 00', 'pg-field-value', lang('Value'), $bind('phone')),
                        )),
                        $el('p', 'pg-hide-if-empty small text-body-secondary mt-3 mb-0', lang('A few words'), array(
                            $span(lang('Happy to help with orders and accounts.'), 'pg-field-value', lang('Value'), $bind('bio')),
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
            $el('div', 'list-group list-group-flush border-top', lang('Conversation List'), array(
                $loop(array(
                    $el('a', 'list-group-item list-group-item-action px-0 py-3 bg-transparent', lang('Conversation'), array(
                        $el('div', 'd-flex w-100 justify-content-between gap-3', lang('Top Line'), array(
                            $span(lang('A ring for an anniversary'), 'text-truncate', lang('Subject'), $bind('subject')),
                            $span(lang('Date'), 'small text-body-secondary text-nowrap', lang('Date'), $bind('submitted_date_and_time')),
                        )),
                        $el('div', 'd-flex align-items-center gap-2 small text-body-secondary mt-1', lang('Replies'), array(
                            $icon('bi-chat-left-text', ''),
                            $span('0', '', lang('Reply Count'), $bind('number_of_comments')),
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
                            $icon('bi-chat-left-dots', 'd-block display-5 text-body-tertiary'),
                            $heading('h2', lang('Conversation not found'), 'h3 fw-normal mt-3'),
                            $para(lang('This conversation could not be found, or it is not yours to read.'), 'text-body-secondary mb-4', $bind('not_found')),
                            $link(lang('Back to the inbox'), '{{page:inbox}}', 'btn btn-secondary px-4'),
                        ), $show_when('record_not_found')),
                        $el('div', '', lang('Conversation'), array(
                            $el('div', 'alert alert-success d-flex gap-2 rounded-0', lang('Sent Notice'), array(
                                $icon('bi-check-circle', 'mt-1'),
                                $span(lang('Thank you, your message has reached us. Our answers appear on this page and in your inbox, and you can write back below.'), '', lang('Text')),
                            ), array_merge(array('_attrs' => array($attr('role', 'status'))), $show_when('submitted_this_session'))),
                            $el('div', 'alert alert-secondary rounded-0', lang('New Account'), array(
                                $el('p', 'fw-semibold mb-2', lang('Title'), array(), array('text' => lang('We opened an account for you'))),
                                $el('p', 'mb-1', lang('Sign-in Email'), array(
                                    $span(lang('Email') . ': ', '', lang('Label')),
                                    $span('sample@example.com', 'fw-semibold', lang('Value'), $bind('__new_account_email')),
                                )),
                                // The single-use set password link, for the person who sent the form
                                // while it is live; the sentence below covers a used or expired link.
                                $link(lang('Set your password'), '#', 'btn btn-sm btn-secondary', array(),
                                    array('_bindings' => array('href' => '__new_account_set_password_url', 'eo_visible_if' => 'has_set_password_link'))),
                                $para(lang('You can set a password with "Forgot password" on the sign-in page.'), 'small mt-2 mb-0'),
                            ), $show_when('has_new_account')),
                            $el('div', 'd-flex flex-wrap align-items-center justify-content-between gap-2 mb-4', lang('Toolbar'), array(
                                $link(lang('Inbox'), '{{page:inbox}}', 'small link-body-emphasis link-offset-2'),
                                $edit_button(),
                            )),
                            $heading('h1', lang('A ring for an anniversary'), 'h2 fw-normal mb-2', $bind('subject')),
                            $el('p', 'd-flex flex-wrap align-items-center gap-2 small text-body-secondary mb-4', lang('Conversation Details'), array(
                                $span(lang('Date'), '', lang('Date'), $bind('submitted_date_and_time')),
                                $span('·', '', lang('Separator')),
                                $span('ABC123', '', lang('Reference Code'), $bind('reference_code')),
                            )),
                            $el('div', 'p-4 bg-body-tertiary', lang('First Message'), array(
                                $el('p', 'd-flex align-items-center gap-2 fw-semibold mb-2', lang('Sender'), array(
                                    $icon('bi-person-circle', 'fs-5 text-primary'),
                                    $span(lang('Jane'), '', lang('First Name'), $bind('first_name')),
                                    $span(lang('Cooper'), '', lang('Last Name'), $bind('last_name')),
                                )),
                                $el('div', 'small mb-3', lang('Contact Details'), array(
                                    $el('p', 'pg-hide-if-empty mb-1', lang('Email'), array($span(lang('Email') . ': ', 'text-body-secondary', lang('Label')), $span('jane.cooper@example.com', 'pg-field-value text-break', lang('Email'), $bind('email')))),
                                )),
                                $el('div', 'lh-lg', lang('Message'), array(), array_merge(
                                    array('text' => lang('Hello, could you engrave two initials inside the Solitaire Ring before you send it?')), $bind('message'))),
                            )),
                        ), $show_when('record_found')),
                    ), '10', '7'),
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

    // The member's account: the orders, and the account's pages in a list
    // beside them.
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
                $el('div', 'text-center border-bottom pb-4 mb-5', lang('Account Header'), array(
                    $para(lang('Welcome back'), 'small text-uppercase text-body-secondary mb-2'),
                    $heading('h1', lang('Jane Cooper'), 'display-6 mb-1', $bind('__display_name')),
                    $para(lang('jane.cooper@example.com'), 'text-body-secondary mb-0', $bind('email_address')),
                )),
                $row(array(
                    $col(array(
                        $heading('h2', lang('My Orders'), 'h4 mb-3'),
                        $el('div', '', lang('Order History'), array(), array('_bindings' => array('section' => 'order_history'))),
                        $el('div', 'p-4 p-lg-5 text-center bg-body-tertiary', lang('No Orders'), array(
                            $icon('bi-bag-heart', 'd-block fs-2 mb-2 text-primary'),
                            $para(lang('You have not ordered anything yet.'), 'mb-3'),
                            $link(lang('Start Shopping'), '{{page:shop}}', 'btn btn-secondary'),
                        ), $show_when('no_orders')),
                    ), '', '8'),
                    $col(array(
                        $heading('h2', lang('My Account'), 'h4 mb-3'),
                        $el('div', 'list-group list-group-flush border-top', lang('Account Links'), array(
                            $account_link('bi-inbox', lang('Inbox'), '{{page:inbox}}'),
                            $account_link('bi-person', lang('My Profile'), '#', '__profile_url'),
                            $account_link('bi-journal-bookmark', lang('Address Book'), '#', '__address_book_url'),
                            $account_link('bi-heart', lang('Favourites'), '#', '__my_account_wishlist_url'),
                            $account_link('bi-shield-lock', lang('Change Password'), '#', '__change_password_url'),
                            $account_link('bi-envelope-paper', lang('Email Preferences'), '#', '__email_preferences_url'),
                            $account_link('bi-people', lang('Staff Directory'), '{{page:staff_directory}}'),
                            $account_link('bi-bag', lang('Continue Shopping'), '{{page:shop}}'),
                            // Drawn only for the members the staff area's private folder lets in.
                            $account_link('bi-person-badge', lang('Staff Area'), '#', '__staff_url', 'is_staff'),
                        )),
                        $link(lang('Log out'), '#', 'btn btn-outline-secondary w-100 mt-4', array(), array('_bindings' => array('href' => '__logout_url'))),
                    ), '', '4'),
                ), '4', '', 'g-lg-5'),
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
                $mail_para(lang('Opened in the browser where you signed up, the link confirms your address and nothing else changes.'), 'small text-body-secondary mb-3', 'font-size:13px;color:#7a6b70;margin:0 0 16px'),
                $mail_para(lang('Opened anywhere else, it asks you for a new password, signs out every device and removes the passkeys, two-step sign-in and connected sign-in providers of the account.'), 'small text-body-secondary mb-3', 'font-size:13px;color:#7a6b70;margin:0 0 16px'),
            ), $show_when('can_confirm_address')),
            $mail_para(lang('Thank you for joining us.'), 'small text-body-secondary mb-0', 'font-size:13px;color:#7a6b70;margin:0'),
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
            $mail_para(lang('The link works for 24 hours. If you did not ask for it, ignore this e-mail; your password stays the same.'), 'small text-body-secondary mb-0', 'font-size:13px;color:#7a6b70;margin:0'),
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
    // The support center's search: the whole boutique for ?query=, ten
    // results a page. A result that matches a search section links to that
    // part of its page (^^__result_section^^ names it).
    'site_search' => array(
        'page'   => 'search',
        'slug'   => lang('search'),
        'config' => array(
            'regionType'             => 'search_results',
            'search_scope'           => 'all',
            'result_order'           => 'pages',
            'results_per_page'       => 10,
            'empty_message'          => lang('Nothing matched your search. Try fewer or different words.'),
            'product_group_id'       => '{{product_group:boutique}}',
            'catalog_detail_page_id' => '{{tab:product}}',
        ),
        'tree'   => $widget_root(array(
            $el('form', 'mb-4', lang('Search Form'), array(
                $el('div', 'input-group input-group-lg', lang('Search Box'), array(
                    $el('input', 'form-control', lang('Input'), array(), array(
                        '_attrs'    => array($attr('type', 'search'), $attr('placeholder', lang('Search the site…')), $attr('aria-label', lang('Search the site'))),
                        '_bindings' => array('value' => 'search_query'),
                    )),
                    $el('button', 'btn btn-secondary px-4', lang('Submit Button'), array(), array(
                        'text'      => lang('Search'),
                        '_attrs'    => array($attr('type', 'submit')),
                        '_bindings' => array('action' => 'submit_search'),
                    )),
                )),
            ), array('_bindings' => array('action' => 'search_form'))),
            $para(lang('Results heading'), 'small text-uppercase text-body-secondary mb-2', $bind('__results_heading')),
            $el('div', 'list-group list-group-flush border-top', lang('Results'), array(
                $loop(array(
                    $el('article', 'list-group-item px-0 py-4 bg-transparent position-relative', lang('Result Row'), array(
                        $para(lang('Page'), 'small text-uppercase text-body-secondary mb-1', $bind('__result_type_label')),
                        $el('h2', 'h5 fw-normal mb-1 position-static', lang('Result Title'), array(
                            $link(lang('Title'), '#', 'stretched-link link-body-emphasis text-decoration-none', array(),
                                array('_bindings' => array('href' => '__result_url', 'text' => '__result_title'))),
                        )),
                        $para(lang('Shipping and returns'), 'small text-primary mb-1', array_merge(array('customName' => lang('Result Section')), $bind('__result_section'))),
                        $para(lang('Excerpt'), 'small text-body-secondary mb-1', $bind('__result_excerpt')),
                        $para(lang('Price'), 'small mb-0', $bind('__result_price')),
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
                $mail_table(array(
                    $mail_line(lang('Sender'), array(
                        $span(lang('Jane'), '', lang('First Name'), $bind('first_name')),
                        $span(lang('Cooper'), '', lang('Last Name'), $bind('last_name')),
                    )),
                    $mail_line(lang('Email'), array($span('jane.cooper@example.com', '', lang('Email'), $bind('email')))),
                    $mail_line(lang('Subject'), array($span(lang('A ring for an anniversary'), '', lang('Subject'), $bind('subject')))),
                )),
            ), lang('Sender')),
            $el('div', 'lh-lg', lang('Message'), array(), array_merge(
                array('text' => lang('Hello, could you engrave two initials inside the Solitaire Ring before you send it?')), $bind('message'))),
            $mail_button(lang('Open the conversation'), '{{page:conversation}}?r=^^reference_code^^'),
            $el('p', 'small text-body-secondary mt-4 mb-0', lang('Reference'), array(
                $span(lang('Reference Code'), '', lang('Label')),
                $span('ABC123', 'fw-semibold', lang('Reference Code'), $bind('reference_code')),
            ), $mail_style('font-size:13px;color:#7a6b70;margin:24px 0 0')),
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
                $span(lang('Hello'), '', lang('Text')),
                $span(lang('Jane'), '', lang('First Name'), $bind('first_name')),
            ), $mail_style('margin:0 0 16px')),
            $mail_para(lang('Thank you for writing to us. Our answer will be on the conversation page and in your inbox, and we will let you know by e-mail when it is there.')),
            $mail_box(array(
                $el('p', 'fw-semibold mb-2', lang('Subject'), array(), array_merge(
                    array('text' => lang('A ring for an anniversary'), '_attrs' => array($attr('style', 'font-weight:600;margin:0 0 8px'))), $bind('subject'))),
                $el('div', 'lh-lg', lang('Message'), array(), array_merge(
                    array('text' => lang('Hello, could you engrave two initials inside the Solitaire Ring before you send it?')), $bind('message'))),
            ), lang('Your Message')),
            $mail_button(lang('Open the conversation'), '{{page:conversation}}?r=^^reference_code^^'),
            // The account the form opened for a visitor who had none: the
            // address it signs in with, and how to choose a password (the
            // set password link is shown on the conversation page, not mailed).
            $el('div', 'border-top pt-3', lang('New Account'), array(
                $el('p', 'mb-2', lang('Sign-in Email'), array(
                    $span(lang('We opened an account for you with this address:') . ' ', '', lang('Label')),
                    $span('sample@example.com', 'fw-semibold', lang('Value'), $bind('__new_account_email')),
                ), $mail_style('margin:0 0 8px')),
                $el('p', 'mb-0', lang('Password'), array(
                    $span(lang('To choose your password, use') . ' ', '', lang('Label')),
                    $link(lang('Forgot Password'), '{{page:forgot_password}}', ''),
                ), $mail_style('margin:0')),
            ), array_merge($mail_style('border-top:1px solid #eadfd8;padding-top:16px'), $show_when('has_new_account'))),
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
            $mail_para(lang('We are wrapping it now. You will hear from us again when it leaves the boutique.')),
            $el('p', 'mb-3', lang('Order Details'), array(
                $span(lang('Order Number'), 'text-body-secondary', lang('Label')),
                $span('PGB-12345', 'fw-semibold', lang('Order Number'), $bind('__order_no')),
                $span(' · ', 'text-body-secondary', lang('Separator')),
                $span('27.09.2026', '', lang('Date'), $bind('__order_date')),
            ), $mail_style('margin:0 0 16px')),
            $el('table', 'table align-middle mb-3', lang('Order Items'), array(
                $el('tbody', '', lang('Rows'), array(
                    $loop(array(
                        $el('tr', '', lang('Row'), array(
                            $el('td', 'ps-0', lang('Product'), array(
                                $span(lang('Solitaire Ring'), 'fw-semibold', lang('Product Name'), $bind('__item_short_description')),
                                $span(' × ', 'text-body-secondary', lang('Separator')),
                                $span('1', '', lang('Quantity'), $bind('__item_qty')),
                                pg_sw_order_event_lines(true),
                            ), $mail_style('padding:10px 0;border-bottom:1px solid #eadfd8')),
                            $el('td', 'pe-0 text-end', lang('Line Total'), array(
                                $span(lang('$145.00'), '', lang('Amount'), $bind('__item_total')),
                            ), $mail_style('padding:10px 0;border-bottom:1px solid #eadfd8;text-align:right')),
                        )),
                    )),
                )),
            ), $mail_style('width:100%;border-collapse:collapse;margin:0 0 16px')),
            $el('table', 'table table-sm mb-4', lang('Totals'), array(
                $el('tbody', '', lang('Rows'), array(
                    $el('tr', '', lang('Subtotal'), array(
                        $el('td', 'ps-0 text-body-secondary', lang('Label'), array($span(lang('Subtotal'), '', lang('Text')))),
                        $el('td', 'pe-0 text-end', lang('Value'), array($span(lang('$145.00'), '', lang('Subtotal'), $bind('__order_subtotal'))), $mail_style('text-align:right')),
                    )),
                    $el('tr', '', lang('Discount'), array(
                        $el('td', 'ps-0 text-body-secondary', lang('Label'), array($span(lang('Discount'), '', lang('Text')))),
                        $el('td', 'pe-0 text-end', lang('Value'), array($span(lang('$145.00'), '', lang('Discount'), $bind('__order_discount'))), $mail_style('text-align:right')),
                    ), $show_when('has_discount')),
                    $el('tr', '', lang('Shipping'), array(
                        $el('td', 'ps-0 text-body-secondary', lang('Label'), array($span(lang('Shipping'), '', lang('Text')))),
                        $el('td', 'pe-0 text-end', lang('Value'), array($span(lang('$145.00'), '', lang('Shipping'), $bind('__order_shipping'))), $mail_style('text-align:right')),
                    ), $show_when('has_shipping_cost')),
                    $el('tr', '', lang('Tax'), array(
                        $el('td', 'ps-0 text-body-secondary', lang('Label'), array($span(lang('VAT'), '', lang('Text')))),
                        $el('td', 'pe-0 text-end', lang('Value'), array($span(lang('$145.00'), '', lang('VAT'), $bind('__order_tax'))), $mail_style('text-align:right')),
                    ), $show_when('has_tax')),
                    $el('tr', 'fw-bold', lang('Total'), array(
                        $el('td', 'ps-0', lang('Label'), array($span(lang('Total'), '', lang('Text')))),
                        $el('td', 'pe-0 text-end', lang('Value'), array($span(lang('$145.00'), '', lang('Total'), $bind('__order_total'))), $mail_style('text-align:right;font-weight:700')),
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
// Prices in the base currency, USD for any currency not listed; the
// pictures are in includes/design_templates/pinegrap-boutique/.
$product = function ($sku, $image, $title, $description, $usd, $try, $flags = array()) {
    return array_merge(array(
        'sku'         => $sku,
        'image'       => $image,
        'title'       => $title,
        'description' => $description,
        'price'       => array('USD' => $usd, 'EUR' => $usd, 'GBP' => $usd, 'TRY' => $try),
    ), $flags);
};
$jewellery = array(
    $product('PGB-1001', 'bq-jewellery-gem.jpg', lang('Solitaire Ring'), lang('A single faceted stone on a fine band of recycled sterling silver.'), 145, 5499, array('new' => true, 'featured' => true)),
    $product('PGB-1002', 'bq-jewellery-hourglass.jpg', lang('Hourglass Pendant'), lang('A small hourglass charm on a 45 cm chain, plated in 18k gold.'), 85, 3199),
    $product('PGB-1003', 'bq-jewellery-flower1.jpg', lang('Daisy Earrings'), lang('Enamel daisies on hypoallergenic studs, light enough to forget you are wearing them.'), 55, 2099, array('new' => true)),
    $product('PGB-1004', 'bq-jewellery-moon-stars.jpg', lang('Moon & Stars Necklace'), lang('A crescent and two tiny stars that sit just below the collarbone.'), 95, 3599, array('featured' => true)),
    $product('PGB-1005', 'bq-jewellery-suit-heart.jpg', lang('Heart Signet Ring'), lang('A slim signet ring with an engraved heart, to wear alone or stacked.'), 75, 2799),
);
$bags = array(
    $product('PGB-2001', 'bq-bags-handbag.jpg', lang('Leather Top-Handle Bag'), lang('Structured calf leather with a suede lining and a strap that comes off.'), 245, 9299, array('new' => true, 'featured' => true)),
    $product('PGB-2002', 'bq-bags-bag.jpg', lang('Canvas Tote'), lang('Heavy cotton canvas with leather handles and an inner pocket for your keys.'), 65, 2499),
    $product('PGB-2003', 'bq-bags-bag-heart.jpg', lang('Heart Clutch'), lang('A small evening clutch with a heart clasp and a chain to wear it over the shoulder.'), 110, 4199, array('new' => true)),
    $product('PGB-2004', 'bq-bags-backpack2.jpg', lang('City Backpack'), lang('Waxed canvas, a padded laptop sleeve and a magnetic flap.'), 155, 5899),
);
$eyewear = array(
    $product('PGB-3001', 'bq-eyewear-sunglasses.jpg', lang('Cat-Eye Sunglasses'), lang('Acetate frames with polarised lenses and full UV400 protection.'), 120, 4599, array('new' => true)),
    $product('PGB-3002', 'bq-eyewear-eyeglasses.jpg', lang('Round Optical Frames'), lang('Light titanium frames, ready for your own prescription lenses.'), 135, 5099),
    $product('PGB-3003', 'bq-eyewear-watch.jpg', lang('Classic Leather Watch'), lang('A 36 mm steel case, a sapphire crystal and an Italian leather strap.'), 210, 7999, array('featured' => true)),
    $product('PGB-3004', 'bq-eyewear-smartwatch.jpg', lang('Minimal Smart Watch'), lang('Counts your steps and your sleep behind a plain face that looks like an ordinary watch.'), 189, 7199),
);
$gifts = array(
    $product('PGB-4001', 'bq-gifts-gift.jpg', lang('Gift Box'), lang('A candle, a silk scrunchie and a card in a box, wrapped and ready to give.'), 59, 2299, array('featured' => true)),
    $product('PGB-4002', 'bq-gifts-balloon-heart.jpg', lang('Celebration Card Set'), lang('Six letterpress cards with envelopes, for birthdays and good news.'), 24, 899),
    $product('PGB-4003', 'bq-gifts-feather.jpg', lang('Feather Bookmark'), lang('A brass feather that slips between the pages without a crease.'), 19, 699, array('new' => true)),
    $product('PGB-4004', 'bq-gifts-cup-hot.jpg', lang('Porcelain Cup & Saucer'), lang('Fine white porcelain with a gilded rim, for slow mornings.'), 42, 1599),
    $product('PGB-4005', 'bq-gifts-postcard.jpg', lang('Illustrated Postcards'), lang('Twelve postcards of city streets, printed on thick recycled card.'), 16, 599),
);
// The gift cards: a gift card product ('gift_card') sends the recipient an
// e-mail with its code when the order completes; ^^amount^^ is the bare
// figure, so the e-mail writes the currency sign itself, as a character, not
// the entity the setting may hold (&#8378;): the e-mail is plain text.
$card_symbol = html_entity_decode(defined('BASE_CURRENCY_SYMBOL') ? (string)BASE_CURRENCY_SYMBOL : '$', ENT_QUOTES, 'UTF-8');
$card_email = array(
    'subject' => sprintf(lang('Your %s gift card for the boutique'), pg_money_placed('^^amount^^', $card_symbol)),
    'body'    => implode("\n\n", array(
        sprintf(lang('Someone thought of you: a %s gift card for the boutique.'), pg_money_placed('^^amount^^', $card_symbol)),
        lang('From') . ': ^^from_name^^' . "\n" . lang('Message') . ': ^^message^^',
        lang('Your code') . ': ^^code^^',
        lang('Enter the code at the checkout of our online shop, or show it when you pay in the boutique.'),
    )),
);
$gift_cards = array(
    $product('PGB-5001', 'bq-gifts-gift-card.jpg', lang('Boutique Gift Card'), lang('A gift card for anything in the boutique, sent by e-mail with its code on the day you choose.'), 50, 2000,
        array('gift_card' => $card_email, 'keywords' => lang('gift card, gift, voucher, present, boutique'))),
    $product('PGB-5002', 'bq-gifts-gift-card.jpg', lang('Celebration Gift Card'), lang('A larger gift card for a birthday or an anniversary, sent by e-mail with its code on the day you choose.'), 100, 4000,
        array('gift_card' => $card_email, 'featured' => true, 'keywords' => lang('gift card, gift, voucher, present, birthday, anniversary'))),
);
// The new arrivals of every category, in the Boutique group itself too.
$new_in = array();
foreach (array($jewellery, $bags, $eyewear, $gifts) as $list) {
    foreach ($list as $p) {
        if (!empty($p['new'])) $new_in[] = $p;
    }
}
$catalog = array(
    'folder'  => 'pinegrap_boutique_catalog',
    // The Details tab of every product page.
    'details' => array(
        lang('Gift-wrapped for free and sent within one working day.'),
        lang('Easy returns if you change your mind.'),
    ),
    'groups' => array(
        'boutique' => array(
            'parent'      => 'root',
            'title'       => lang('Boutique'),
            'description' => lang('Jewellery, bags, eyewear and gifts, chosen one by one.'),
            'products'    => $new_in,
        ),
        'jewellery' => array(
            'parent' => 'boutique', 'sort_order' => 1,
            'title' => $categories['jewellery']['title'], 'description' => $categories['jewellery']['text'],
            'image' => 'bq-category-jewellery.jpg',
            'products' => $jewellery,
        ),
        'bags' => array(
            'parent' => 'boutique', 'sort_order' => 2,
            'title' => $categories['bags']['title'], 'description' => $categories['bags']['text'],
            'image' => 'bq-category-bags.jpg',
            'products' => $bags,
        ),
        'eyewear' => array(
            'parent' => 'boutique', 'sort_order' => 3,
            'title' => $categories['eyewear']['title'], 'description' => $categories['eyewear']['text'],
            'image' => 'bq-category-eyewear.jpg',
            'products' => $eyewear,
        ),
        'gifts' => array(
            'parent' => 'boutique', 'sort_order' => 4,
            'title' => $categories['gifts']['title'], 'description' => $categories['gifts']['text'],
            'image' => 'bq-category-gifts.jpg',
            'products' => $gifts,
        ),
        // Not one of the menu's categories: the gift guide's last tab and the
        // footer's shop links show it.
        'gift_cards' => array(
            'parent' => 'boutique', 'sort_order' => 5,
            'title' => lang('Gift Cards'), 'description' => lang('Gift cards for the boutique, sent by e-mail with their code.'),
            'image' => 'bq-gifts-gift-card.jpg',
            'products' => $gift_cards,
        ),
        // The home page's numbered index: a piece of each category.
        'edit' => array(
            'parent' => 'boutique', 'sort_order' => 6,
            'title' => lang('The autumn edit'), 'description' => lang('Small pieces, chosen to be kept for years'),
            'image' => 'bq-jewellery-moon-stars.jpg',
            'products' => array($jewellery[3], $bags[2], $eyewear[0], $gifts[0]),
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
    'about' => array(
        lang('Story') => array('our-story', lang('about us, our story, makers, since 2014')),
        '#bq-visit'   => array('bq-visit', lang('address, opening hours, location, visit, directions')),
        '#bq-care'    => array('bq-care', lang('care, cleaning, storage, jewellery care, leather care')),
    ),
    'contact' => array(
        lang('Contact Details') => array('contact-details', lang('address, phone, e-mail, opening hours, location')),
    ),
    'gift_guide' => array(
        '#bq-ring-sizes'                  => array('bq-ring-sizes', lang('ring size, size guide, measure a finger, US size, EU size')),
        lang('Boutique (Gift Wrapping)')  => array('bq-gift-wrapping', lang('gift wrapping, present, card, ribbon')),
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

// ── The template's own rules ────────────────────────────────────────────
// In User Styles, so they hold under any look and palette.
$boutique_css = implode("\n", array(
    // Grey sections (the account bar, page headers, grey bands) and cards
    // tinted with the primary (the account card): the palette's primary and
    // second colours are made readable on the page background only, and
    // across all palettes they fell to 3.9:1 there in the dark theme and to
    // 4.4:1 in the light one. Links, eyebrows, section menus and outline
    // buttons there take a tint of the primary: on grey, the primary a
    // little closer to the text colour (in the dark theme its emphasis tint,
    // as some palettes' primary is too dark there); on the primary's own
    // tint, and where the browser does not mix colours, the emphasis tint.
    // The second colour gives way to the body's second text colour.
    ':is(.bg-body-tertiary,.bg-primary-subtle){--tpl-tinted-fg:var(--bs-primary-text-emphasis)}',
    '@supports (color:color-mix(in srgb,red 50%,blue)){'
        . '.bg-body-tertiary{--tpl-tinted-fg:color-mix(in srgb,var(--pg-primary-fg,var(--bs-primary)) 85%,var(--bs-emphasis-color))}'
        . '[data-bs-theme=dark] .bg-body-tertiary{--tpl-tinted-fg:color-mix(in srgb,var(--bs-primary-text-emphasis) 80%,var(--bs-emphasis-color))}}',
    ':is(.bg-body-tertiary,.bg-primary-subtle) :is(.text-primary,.link-primary){color:var(--tpl-tinted-fg)!important}',
    ':is(.bg-body-tertiary,.bg-primary-subtle) .btn-outline-primary{--bs-btn-color:var(--tpl-tinted-fg)}',
    ':is(.bg-body-tertiary,.bg-primary-subtle) .nav{--bs-nav-link-color:var(--tpl-tinted-fg);--bs-nav-link-hover-color:var(--bs-emphasis-color)}',
    ':is(.bg-body-tertiary,.bg-primary-subtle) :is(.text-secondary,.link-secondary){color:var(--bs-secondary-color)!important}',
    ':is(.bg-body-tertiary,.bg-primary-subtle) .btn-outline-secondary{--bs-btn-color:var(--bs-secondary-color)}',
));

return array(
    'name'        => lang('Boutique'),
    'version'     => '1.6.12',
    'framework'   => 'bootstrap5',
    'order'       => 30,
    'icon'        => 'bi-gem',
    // The picture on the template's card and beside the designs made from
    // it: an editorial shop front (pg_design_thumb_svg()).
    'thumb'       => 'boutique',
    'requires'    => 'ecommerce',
    // Turned on by Publish when they are off (pg_design_template_features()).
    'features'    => array('forms', 'commerce'),
    'description' => lang('A boutique: an editorial home page with its Google reviews, a lookbook, a gift guide with gift cards, a journal, the shop with filters, product, cart, checkout and account pages with an inbox, a staff area and a support center that searches the whole site.'),

    // The theme the template is made for; the operator can pick another
    // before opening it, and change it later in the editor.
    'look'        => 'elegant',
    'palette'     => 'burgundy',
    'palettes'    => array('rosewood', 'plum', 'burgundy'),
    'looks'       => array('elegant', 'pill'),

    // What the installer lists on the template's card, after the points
    // every template shares.
    'highlights'  => array(
        lang('A catalog to start from: jewellery, bags, eyewear & watches and gifts, with pictures.'),
        lang('A lookbook and a gift guide in tabs, both showing products from the catalog.'),
        lang('Gift cards on sale, sent by e-mail with their code, and the boutique\'s Google reviews on the home page once Google Reviews is set up.'),
        lang('A journal with sample entries, an inbox for the conversations with customers and a staff area come ready.'),
        lang('A newsletter form on the pages: every address joins one contact group, ready for e-mail campaigns.'),
    ),

    // Made (or found again) when the template is opened; see _pg_tpl_folders().
    'folders'     => array(
        'root'         => array('name' => 'pinegrap_boutique', 'access' => 'public'),
        'public'       => array('name' => 'public', 'parent' => 'root', 'access' => 'public'),
        'registration' => array('name' => 'registration', 'parent' => 'root', 'access' => 'registration'),
        'private'      => array('name' => 'private', 'parent' => 'root', 'access' => 'private'),
    ),

    'catalog'        => $catalog,

    'contact_groups' => array(
        'newsletter' => array(
            'name'         => lang('Boutique Newsletter'),
            'description'  => lang('Our news by e-mail. You can leave this list at any time.'),
            'subscription' => true,
        ),
    ),

    'pages'       => $pages,

    // The sector's own pages, compared beside home by the likeness test
    // (pg_design_template_likeness_pages()).
    'signature_pages' => array('lookbook', 'gift_guide'),

    'widgets'     => $widgets,

    'shared'      => array(
        'account_bar'  => array('name' => lang('Boutique Account Bar'), 'tree' => $account_bar_tree()),
        'announcement' => array('name' => lang('Boutique Announcement'), 'tree' => $announcement()),
        'header'       => array('name' => lang('Boutique Header'), 'tree' => $header()),
        'footer'       => array('name' => lang('Boutique Footer'), 'tree' => $footer()),
        'staff_bar'    => array('name' => lang('Boutique Staff Bar'), 'tree' => $staff_bar()),
        'email_header' => array('name' => lang('Boutique E-mail Header'), 'tree' =>
            $el('div', 'px-4 py-4 text-center border-bottom', lang('E-mail Header'), array(
                $link('{{site_name}}', '{{page:home}}', 'fs-5 fw-light text-uppercase text-decoration-none link-body-emphasis',
                    array($attr('style', 'font-family:Georgia,Times New Roman,serif;font-size:20px;letter-spacing:.18em;text-transform:uppercase;color:#2b2326;text-decoration:none'))),
            ), $mail_style('padding:22px 24px;text-align:center;border-bottom:1px solid #eadfd8'))),
        'email_footer' => array('name' => lang('Boutique E-mail Footer'), 'tree' =>
            $el('div', 'px-4 py-3 text-center border-top small text-body-secondary', lang('E-mail Footer'), array(
                $para('© {{year}} {{site_name}}', 'mb-1', array('_attrs' => array($attr('style', 'margin:0 0 4px')))),
                $link(lang('Visit the boutique'), '{{page:home}}', 'link-secondary',
                    array($attr('style', 'color:#7a6b70'))),
            ), $mail_style('padding:16px 24px;text-align:center;border-top:1px solid #eadfd8;font-size:13px;color:#7a6b70'))),
    ),

    // The template's own rules in one User Styles entry.
    'assets'      => array(
        'css' => pg_design_template_user_styles(array('boutique-edit', 'boutique-wrap', 'boutique-sizes'), $boutique_css),
    ),
);
