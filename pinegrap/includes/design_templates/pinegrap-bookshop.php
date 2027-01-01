<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Design template "Bookshop": a bookshop and stationery store. A home page
 * with the staff picks of the week, the bestsellers, new arrivals, a
 * stationery corner, the coming events and a gift card band; a header with a
 * wide search and a category bar, the shop with its filters, one product
 * page for every product, the cart, checkout and the order summary, an
 * events page, a book club page whose sign-up form welcomes the new member
 * by e-mail, the about page, a blog with its post page, a contact page whose
 * messages become conversations (the inbox and the conversation page), the
 * sign-in and account pages, a staff area (the blog's form, the staff
 * directory), a support center that searches the whole site and a
 * newsletter that collects e-mail addresses. The header's search looks
 * through the books and stationery; the support center's looks through
 * everything. Built on Bootstrap 5.
 * Read by pg_design_templates() (includes/fn/designer.php).
 *
 * Opening the template gives the site the catalog the pages list ('catalog':
 * a bookshop group with four categories and their products, and a Gift
 * Cards group of gift card products sent by e-mail with their code, the
 * pictures from includes/design_templates/pinegrap-bookshop/) and the newsletter's
 * contact group ('contact_groups'), each made once and found again by its
 * name the next time (_pg_tpl_catalog(), _pg_tpl_contact_groups()).
 *
 * The home page carries the bookshop's reviews on Google (the Google Reviews
 * widget), which show once Google Reviews is set up under Site Settings and
 * Google returns reviews; until then the section draws nothing. Publish
 * switches on what the template needs ('features'): the forms and the shop.
 *
 * Three pages own a form: the newsletter (its page, and the band at the foot
 * of the other pages that shows the same form), the contact page and the
 * book club. Each sends its own e-mail pages from the private folder.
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
 * Every structural node carries its role in '_label' (the designer's own
 * label, shown beside the element's tag in the layer tree).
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
// node its id when the tabs open. $name is the node's label in the layer
// tree ('_label'): the tag stays visible beside it.
$el = function ($tag, $class, $name, $children = array(), $extra = array()) {
    $props = array('tag' => $tag, 'cssClass' => $class);
    if ($name !== '') $props['_label'] = $name;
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
// A decorative icon: the words beside it say what it means.
$icon = function ($name, $class = '') use ($el, $attr) {
    return $el('i', trim('bi ' . $name . ' ' . $class), lang('Icon'), array(), array('_attrs' => array($attr('aria-hidden', 'true'))));
};
$span = function ($text, $class, $name, $extra = array()) use ($el) {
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
// Motion: a node's interaction (props._fx, played by pg_fx.src.js, which
// keeps the node still under reduced motion). $rise lets the items of a row
// slide up one after another as they scroll in; $fade_in fades a widget in
// from a plain wrapper, as a widget's own tree is the widget's.
$fx = function ($node, $effect) {
    $node['props']['_fx'] = $effect;
    return $node;
};
$rise = function ($node, $stagger = 100) use ($fx) {
    return $fx($node, array('effect' => 'slide-up', 'trigger' => 'view', 'stagger' => $stagger));
};
$fade_in = function ($child, $name) use ($fx) {
    return $fx(array('type' => 'semantic', 'props' => array('tag' => 'div', 'cssClass' => '', '_label' => $name), 'children' => array($child)),
        array('effect' => 'fade', 'trigger' => 'view', 'duration' => 600));
};
// A bound date with its format (month and day names would print in English,
// so the formats are numbers).
$bind_date = function ($token, $format) {
    return array('_bindings' => array('text' => $token), '_bindFormats' => array('text' => $format));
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
// A Bootstrap button component.
$button = function ($text, $variant, $class = '', $extra = array()) {
    return array('type' => 'component', 'props' => array_merge(array('componentType' => 'btn', 'btnElement' => 'button', 'btnType' => 'submit',
        'variant' => $variant, 'text' => $text, 'cssClass' => $class), $extra), 'children' => array());
};
// The product card's Add to basket: the listing wraps the card in the form
// that adds the product. Lifted above the card's stretched link.
$add_to_basket = function ($variant, $class = '', $outline = false) use ($button) {
    return $button(lang('Add to basket'), $variant, trim('position-relative z-2 ' . $class),
        array('size' => 'sm', 'outline' => $outline, '_bindings' => array('action' => 'catalog_add_to_cart')));
};
// The favourite heart in the corner of a product card, above the card's
// stretched link: the listing marks it with the card's product and draws it
// hidden, the page's script shows it, filled for a product the visitor
// saved. A product group's card has none.
$heart = function () use ($button, $icon, $span) {
    $node = $button('', 'secondary', 'position-absolute top-0 end-0 m-2 z-2 rounded-circle shadow-sm',
        array('btnType' => 'button', 'size' => 'sm', 'customName' => lang('Favourite'), '_bindings' => array('action' => 'catalog_wishlist')));
    $node['children'] = array(
        $icon('bi-heart'),
        $span(lang('Add to favourites'), 'visually-hidden', lang('Screen Reader Text')),
    );
    return $node;
};

// The sample picture a product card shows until the widget fills it in.
$sample_product = 'https://picsum.photos/seed/pinegrap-bookshop-product/600/600';

// ── The shop's categories and events ────────────────────────────────────

// The categories of the catalog below, in the order the menus list them,
// each with the tint of its tile on the home page: theme surfaces only, so
// the tiles follow the palette and the colour mode (the fourth is the page
// itself, outlined: its primary link stays readable there in every palette).
$categories = array(
    'books'     => array('title' => lang('Books'), 'icon' => 'bi-book', 'tint' => 'bg-primary-subtle',
                         'text' => lang('Novels, poetry, cookbooks and audiobooks, picked by people who read them.')),
    'notebooks' => array('title' => lang('Notebooks & Journals'), 'icon' => 'bi-journal', 'tint' => 'bg-secondary-subtle',
                         'text' => lang('Dotted, lined and plain pages, planners and reading journals.')),
    'pens'      => array('title' => lang('Pens & Art'), 'icon' => 'bi-palette', 'tint' => 'bg-body-tertiary',
                         'text' => lang('Fountain pens, pencils, brushes and paints for every kind of hand.')),
    'cards'     => array('title' => lang('Cards & Gifts'), 'icon' => 'bi-gift', 'tint' => 'bg-body border',
                         'text' => lang('Greeting cards, wrapping and small things for the desk.')),
);
$category_url = function ($key) {
    return '{{page:shop}}/{{product_group_path:' . $key . '}}';
};

// The events are records of the events form (the New Event staff page): the
// home page shows the next three, the events page every one from today on;
// a past event leaves both lists. The form's first events are written in
// when the form is made (pg_cf_seed_sample_records()), each dated from the
// day the template is opened: $event_on() is the first day after today with
// that ISO weekday (1 = Monday), plus $weeks weeks, so the readings fall on
// Thursday evenings and the signing and workshop on Saturdays.
$event_on = function ($weekday, $weeks = 0) {
    $day = new DateTime(pg_design_template_today());
    do {
        $day->modify('+1 day');
    } while ((int)$day->format('N') !== $weekday);
    if ($weeks > 0) $day->modify('+' . (7 * $weeks) . ' days');
    return $day->format('Y-m-d');
};
$event_kinds = array(lang('Reading night'), lang('Signing'), lang('Book club'), lang('Workshop'));
$sample_events = array(
    array('title' => lang('Poems after Dark'), 'event_date' => $event_on(4), 'event_time' => '19:00', 'kind' => lang('Reading night'),
          'summary' => lang('An evening of poems read aloud by local writers, with tea and an open microphone for anyone brave enough.'),
          'place' => lang('The reading room, upstairs')),
    array('title' => lang('Jane Cooper signs The Lighthouse Year'), 'event_date' => $event_on(6), 'event_time' => '14:00', 'kind' => lang('Signing'),
          'summary' => lang('Meet the author, have your copy signed and hear how the book was written.'),
          'place' => lang('At the front counter')),
    array('title' => lang('Book club: The Lighthouse Year'), 'event_date' => $event_on(4, 1), 'event_time' => '19:00', 'kind' => lang('Book club'),
          'summary' => lang('This month\'s book, talked over with coffee and cake. New members are always welcome.'),
          'place' => lang('The reading room, upstairs')),
    array('title' => lang('Brush lettering for beginners'), 'event_date' => $event_on(6, 1), 'event_time' => '10:30', 'kind' => lang('Workshop'),
          'summary' => lang('Learn the basic strokes with brush pens in two hours; pens and paper are provided.'),
          'place' => lang('The workshop table')),
    array('title' => lang('Short stories by candlelight'), 'event_date' => $event_on(4, 2), 'event_time' => '19:00', 'kind' => lang('Reading night'),
          'summary' => lang('Three short stories, three readers and the lights turned low.'),
          'place' => lang('The reading room, upstairs')),
);

// The date of an event as a small calendar leaf: the day over the month
// and year.
$date_box = function ($class = '') use ($el, $span, $bind_date) {
    return $el('div', trim('d-flex flex-column align-items-center justify-content-center flex-shrink-0 rounded-3 px-3 py-2 bg-primary-subtle text-primary-emphasis ' . $class), lang('Date Leaf'), array(
        $span('15', 'fs-3 fw-bold lh-1', lang('Day'), $bind_date('event_date', 'd')),
        $span('10.2026', 'small fw-semibold mt-1', lang('Month'), $bind_date('event_date', 'm.Y')),
    ));
};

// ── The parts every page repeats ────────────────────────────────────────

// The line in the account bar: when the shop is open. A shared component.
$notice = function () use ($el, $icon, $span) {
    return $el('p', 'd-flex align-items-center gap-2 mb-0 text-primary-emphasis', lang('Notice'), array(
        $icon('bi-clock'),
        $span(lang('Open every day · Order online and collect in the shop'), '', lang('Text')),
    ));
};

// The bar above the header: the notice on the left, the language switcher,
// the basket and the login region on the right. A shared component like the
// header under it: the two system widgets and the notice are placed inside
// it.
$account_bar = function () use ($el, $widget, $shared, $lang_switcher) {
    return $el('div', 'border-bottom small bg-primary-subtle', lang('Account Bar'), array(
        $el('div', 'container d-flex flex-wrap align-items-center justify-content-between gap-2 py-1', lang('Account Area'), array(
            $el('div', 'd-none d-md-block', lang('Announcement Area'), array($shared('notice'))),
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

// The header: the shop's name, a wide search over the catalog, the way to
// the shop's door, and under them the category bar whose first item opens
// every category. The links to the current page are marked active on the
// server (smart active state), which is what lets one header serve every
// page.
$header = function () use ($el, $link, $icon, $span, $categories, $category_url, $attr) {
    $browse = array();
    foreach ($categories as $key => $c) {
        $browse[] = $el('li', '', lang('Menu Item'), array(
            $el('a', 'dropdown-item d-flex align-items-center gap-2', lang('Category Link'), array(
                $icon($c['icon'], 'text-primary'),
                $span($c['title'], '', lang('Category Name')),
            ), array('href' => $category_url($key))),
        ));
    }
    $browse[] = $el('li', '', lang('Divider'), array($el('hr', 'dropdown-divider', lang('Divider Line'))));
    $browse[] = $el('li', '', lang('Menu Item'), array($link(lang('Everything in the shop'), '{{page:shop}}', 'dropdown-item fw-semibold')));

    $items = array(
        $el('li', 'nav-item dropdown', lang('Dropdown'), array(
            $el('a', 'nav-link dropdown-toggle fw-semibold d-flex align-items-center gap-2', lang('Dropdown Toggle'), array(
                $icon('bi-grid-3x3-gap'),
                $span(lang('Browse'), '', lang('Text')),
            ), array('href' => '#', '_attrs' => array(
                $attr('role', 'button'),
                $attr('data-bs-toggle', 'dropdown'),
                $attr('aria-expanded', 'false'),
            ))),
            $el('ul', 'dropdown-menu shadow-sm', lang('Dropdown Menu'), $browse),
        )),
    );
    foreach ($categories as $key => $c) {
        $items[] = $el('li', 'nav-item', lang('Nav Item'), array($link($c['title'], $category_url($key), 'nav-link')));
    }
    $items[] = $el('li', 'nav-item ms-lg-auto', lang('Nav Item'), array($link(lang('Events'), '{{page:events}}', 'nav-link')));
    $items[] = $el('li', 'nav-item', lang('Nav Item'), array($link(lang('Book Club'), '{{page:book_club}}', 'nav-link')));
    $items[] = $el('li', 'nav-item', lang('Nav Item'), array($link(lang('Blog'), '{{page:blog}}', 'nav-link')));
    $items[] = $el('li', 'nav-item', lang('Nav Item'), array($link(lang('About'), '{{page:about}}', 'nav-link')));

    $quick = function ($icon_name, $text, $href) use ($el, $icon, $span) {
        return $el('a', 'd-inline-flex align-items-center gap-1 link-body-emphasis text-decoration-none', lang('Link'), array(
            $icon($icon_name, 'text-primary'),
            $span($text, '', lang('Link Text')),
        ), array('href' => $href));
    };

    return $el('header', 'bg-body', lang('Site Header'), array(
        $el('div', 'container d-flex flex-wrap align-items-center column-gap-4 row-gap-3 py-3', lang('Header Top'), array(
            $el('a', 'd-flex align-items-center gap-2 text-decoration-none link-body-emphasis', lang('Brand'), array(
                $el('span', 'd-inline-flex p-2 rounded-3 text-bg-primary lh-1', lang('Icon Box'), array($icon('bi-book-half', 'fs-5'))),
                $span('{{site_name}}', 'fs-4 fw-bold', lang('Name')),
            ), array('href' => '{{page:home}}')),
            // The shop page's own search: its listing reads ?query=.
            $el('form', 'col-12 col-lg order-last order-lg-0', lang('Search Form'), array(
                $el('label', 'visually-hidden', lang('Label'), array(), array('text' => lang('Search the shop'), '_attrs' => array($attr('for', 'bk-search')))),
                $el('div', 'input-group', lang('Search Box'), array(
                    $el('span', 'input-group-text bg-body border-end-0 text-body-secondary', lang('Search Icon'), array($icon('bi-search'))),
                    $el('input', 'form-control border-start-0 ps-0', lang('Field'), array(), array('id' => 'bk-search', '_attrs' => array(
                        $attr('type', 'search'),
                        $attr('name', 'query'),
                        $attr('placeholder', lang('Title, author or keyword…')),
                    ))),
                    $el('button', 'btn btn-primary px-4', lang('Search Button'), array(), array('text' => lang('Search'), '_attrs' => array($attr('type', 'submit')))),
                )),
            ), array('_attrs' => array($attr('action', '{{page:shop}}'), $attr('method', 'get'), $attr('role', 'search')))),
            $el('nav', 'd-none d-lg-flex align-items-center gap-3 small', lang('Quick Links'), array(
                $quick('bi-life-preserver', lang('Support Center'), '{{page:search}}'),
                $quick('bi-geo-alt', lang('Find the shop'), '{{page:contact}}'),
                $quick('bi-telephone', '+90 555 000 00 00', 'tel:+905550000000'),
            ), array('_attrs' => array($attr('aria-label', lang('Visit the shop'))))),
            // Outside the navbar, so an icon of its own rather than
            // .navbar-toggler-icon, whose picture the navbar supplies.
            $el('button', 'btn btn-outline-secondary d-lg-none ms-auto', lang('Toggler'), array(
                $icon('bi-list', 'fs-5'),
            ), array('_attrs' => array(
                $attr('type', 'button'),
                $attr('data-bs-toggle', 'collapse'),
                $attr('data-bs-target', '#bk-nav'),
                $attr('aria-controls', 'bk-nav'),
                $attr('aria-expanded', 'false'),
                $attr('aria-label', lang('Toggle navigation')),
            ))),
        )),
        $el('nav', 'navbar navbar-expand-lg py-0 border-top border-bottom bg-body-tertiary', lang('Category Bar'), array(
            $el('div', 'container', lang('Category Bar Container'), array(
                $el('div', 'collapse navbar-collapse', lang('Nav Links'), array(
                    $el('ul', 'navbar-nav w-100 column-gap-lg-3 py-2 py-lg-0', lang('Nav Menu'), $items),
                ), array('id' => 'bk-nav')),
            )),
        ), array('smartActive' => true, '_attrs' => array($attr('aria-label', lang('Shop categories'))))),
    ));
};

// The opening hours, as a definition list: the day, then the hours.
$hours = function ($class = 'row small mb-0') use ($el) {
    $days = array(
        array(lang('Monday–Friday'), '09:00–20:00'),
        array(lang('Saturday'), '10:00–20:00'),
        array(lang('Sunday'), '11:00–18:00'),
    );
    $children = array();
    foreach ($days as $d) {
        $children[] = $el('dt', 'col-6 fw-normal text-body-secondary', lang('Day'), array(), array('text' => $d[0]));
        $children[] = $el('dd', 'col-6 mb-2', lang('Time'), array(), array('text' => $d[1]));
    }
    return $el('dl', $class, lang('List'), $children);
};

// The footer, on a dark band: the opening hours, the links, how to reach
// the shop; under them the copyright, centred.
// The guest parcel lookup (track_shipment.php in the software folder):
// the order number and the billing e-mail show an order's parcels without
// signing in.
$track_url = (defined('OUTPUT_PATH') ? OUTPUT_PATH : '/') . (defined('OUTPUT_SOFTWARE_DIRECTORY') ? OUTPUT_SOFTWARE_DIRECTORY : 'pinegrap') . '/track_shipment.php';
$footer = function () use ($el, $para, $link, $icon, $span, $heading, $hours, $categories, $category_url, $attr, $track_url) {
    $plain = 'link-body-emphasis text-decoration-none';
    $list = function ($links) use ($el) {
        $items = array();
        foreach ($links as $l) $items[] = $el('li', 'mb-2', lang('List Item'), array($l));
        return $el('ul', 'list-unstyled small mb-0', lang('Links'), $items);
    };
    $shop_links = array();
    foreach ($categories as $key => $c) $shop_links[] = $link($c['title'], $category_url($key), $plain);
    $shop_links[] = $link(lang('Gift Cards'), $category_url('gift_cards'), $plain);
    $shop_links[] = $link(lang('Everything in the shop'), '{{page:shop}}', $plain);
    $social = function ($name, $label) use ($el, $icon, $attr) {
        return $el('a', 'link-body-emphasis fs-5', $label, array($icon($name)), array('href' => '#', '_attrs' => array($attr('aria-label', $label))));
    };
    $contact_line = function ($icon_name, $child, $name) use ($el, $icon) {
        return $el('p', 'd-flex align-items-start gap-2 small mb-2', $name, array($icon($icon_name, 'text-primary'), $child));
    };

    return $el('footer', 'mt-auto pt-5 pb-4 bg-body text-body', lang('Site Footer'), array(
        $el('div', 'container', lang('Footer Container'), array(
            $el('div', 'row g-4', lang('Footer Columns'), array(
                $el('div', 'col-12 col-md-6 col-lg-4', lang('Opening hours'), array(
                    $heading('h2', lang('Opening hours'), 'h6 text-uppercase small fw-bold mb-3'),
                    $hours(),
                    $para(lang('Late opening until 21:00 on reading nights.'), 'small text-body-secondary mt-2 mb-0'),
                )),
                $el('div', 'col-12 col-md-6 col-lg-4', lang('Footer Links'), array(
                    $heading('h2', lang('Browse'), 'h6 text-uppercase small fw-bold mb-3'),
                    $el('div', 'row g-2', lang('Row'), array(
                        $el('div', 'col-6', lang('Column'), array($list($shop_links))),
                        $el('div', 'col-6', lang('Column'), array($list(array(
                            $link(lang('Events'), '{{page:events}}', $plain),
                            $link(lang('Book Club'), '{{page:book_club}}', $plain),
                            $link(lang('Blog'), '{{page:blog}}', $plain),
                            $link(lang('About'), '{{page:about}}', $plain),
                            $link(lang('Newsletter'), '{{page:newsletter}}', $plain),
                            $link(lang('My Account'), '{{page:my_account}}', $plain),
                            $link(lang('Favourites'), '{{page:favourites}}', $plain),
                            $link(lang('Inbox'), '{{page:inbox}}', $plain),
                            $link(lang('Track Your Shipment'), $track_url, $plain),
                            $link(lang('Support Center'), '{{page:search}}', $plain),
                        )))),
                    )),
                )),
                $el('div', 'col-12 col-lg-4', lang('Contact Details'), array(
                    $heading('h2', lang('Visit us'), 'h6 text-uppercase small fw-bold mb-3'),
                    $contact_line('bi-geo-alt', $span(lang('Sample Street 1, 34000 Istanbul, Türkiye'), '', lang('Text')), lang('Address')),
                    $contact_line('bi-telephone', $link('+90 555 000 00 00', 'tel:+905550000000', $plain), lang('Phone')),
                    $contact_line('bi-envelope', $link('hello@example.com', 'mailto:hello@example.com', $plain . ' text-break'), lang('Email')),
                    $el('div', 'd-flex gap-3 mt-3', lang('Social Links'), array(
                        $social('bi-instagram', 'Instagram'),
                        $social('bi-facebook', 'Facebook'),
                        $social('bi-youtube', 'YouTube'),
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

// The gift card band: a full-width band in the palette's colour. Shared, so
// the home, events and about pages carry the same offer.
$gift_band = function () use ($el, $heading, $para, $link, $icon, $container, $row, $col, $category_url) {
    return $el('section', 'py-5 text-bg-primary', lang('Call to Action'), array(
        $container(array(
            $row(array(
                $col(array(
                    $el('div', 'd-flex align-items-start gap-3', lang('Text'), array(
                        $icon('bi-gift', 'fs-1 lh-1'),
                        $el('div', '', lang('Words'), array(
                            $heading('h2', lang('Not sure what to give? Give a gift card.'), 'h3 fw-bold mb-2'),
                            $para(lang('A gift card sent by e-mail with its code on the day you choose, to spend on anything in the shop, online or at the counter.'), 'mb-0'),
                        )),
                    )),
                ), '', '8'),
                $col(array(
                    $link(lang('Choose a gift card'), $category_url('gift_cards'), 'btn btn-secondary btn-lg px-4'),
                ), '', '4', '', '12', 'text-lg-end'),
            ), '4', '', 'align-items-center'),
        )),
    ));
};

// A page of the shop: the account bar, the shared header, the page's own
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

// The staff pages' own menu, under the header's category bar: one shared
// component.
$staff_bar = function () use ($el, $link, $span) {
    $item = function ($key, $text) use ($link) {
        return $link($text, '{{page:' . $key . '}}', 'nav-link px-0');
    };
    return $el('div', 'border-bottom small', lang('Staff Bar'), array(
        $el('div', 'container d-flex flex-wrap align-items-center gap-4 py-2', lang('Staff Bar Container'), array(
            $span(lang('Staff'), 'badge text-bg-primary', lang('Staff Badge')),
            $el('nav', 'nav nav-underline gap-4', lang('Staff Links'), array(
                $item('staff', lang('Staff Area')),
                $item('blog_new', lang('New Blog Post')),
                $item('event_new', lang('New Event')),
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

// The top of the inner pages: where the page sits, its title and one
// sentence, and whatever the page adds under them.
$page_header = function ($title, $lead, $more = array()) use ($el, $heading, $para, $link, $container, $attr) {
    return $el('header', 'py-4 py-lg-5 border-bottom', lang('Page Header'), array(
        $container(array_merge(array(
            $el('nav', '', lang('Breadcrumb'), array(
                $el('ol', 'breadcrumb small mb-2', lang('Breadcrumb List'), array(
                    $el('li', 'breadcrumb-item', lang('Breadcrumb Item'), array($link(lang('Homepage'), '{{page:home}}', 'link-secondary text-decoration-none'))),
                    $el('li', 'breadcrumb-item active', lang('Breadcrumb Item'), array(), array('text' => $title, '_attrs' => array($attr('aria-current', 'page')))),
                )),
            ), array('_attrs' => array($attr('aria-label', lang('Breadcrumb'))))),
            $heading('h1', $title, 'display-6 fw-bold mb-2'),
            $para($lead, 'lead text-body-secondary mb-0'),
        ), $more)),
    ));
};

// The heading over a shelf of the home page: a small line above, the title,
// a link to the rest of the shelf, and a rule under them.
$shelf_header = function ($eyebrow, $title, $more_text = '', $more_href = '') use ($el, $heading, $para, $icon, $span) {
    $children = array($el('div', '', lang('Section Title'), array(
        $para($eyebrow, 'small text-uppercase fw-semibold text-primary mb-1'),
        $heading('h2', $title, 'h3 fw-bold mb-0'),
    )));
    if ($more_text !== '') {
        $children[] = $el('a', 'd-inline-flex align-items-center gap-1 fw-semibold link-primary text-decoration-none text-nowrap', lang('Link'), array(
            $span($more_text, '', lang('Link Text')),
            $icon('bi-arrow-right'),
        ), array('href' => $more_href));
    }
    return $el('div', 'd-flex flex-wrap align-items-end justify-content-between gap-2 pb-3 mb-4 border-bottom', lang('Section Header'), $children);
};

// ── Product cards: three layouts for the home page's shelves ────────────

// The product's name, linked to its page. position-static lets the link
// stretch over the whole card rather than the heading alone.
$product_name = function ($tag, $class) use ($el, $link) {
    return $el($tag, trim($class . ' position-static'), lang('Product Name'), array(
        $link(lang('Hardback Novel'), '#', 'stretched-link link-body-emphasis text-decoration-none', array(),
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
        $span(lang('$24.00'), '', lang('Price'), $bind('__price_formatted')),
        $el('div', 'pg-hide-if-empty small fw-normal text-body-secondary', lang('Reference Price'), array(
            $span(lang('Lowest price of the last 30 days'), 'me-1', lang('Label'), $bind('__reference_label')),
            $span(lang('$24.00'), '', lang('Price'), $bind('__reference_price')),
        )),
        pg_sw_stock_note(),
    ));
};

// Bestseller: a horizontal card, the cover on the left, the name, the price
// and the button on the right, two to a row.
$card_bestseller = function () use ($el, $col, $icon, $span, $product_name, $product_picture, $price, $add_to_basket, $heart) {
    return $col(array(
        $el('div', 'card h-100 border-0 shadow-sm overflow-hidden', lang('Product Card'), array(
            $heart(),
            $el('div', 'row g-0 h-100', lang('Card Row'), array(
                $el('div', 'col-4', lang('Cover'), array(
                    $product_picture('ratio ratio-1x1 h-100 bg-body-tertiary'),
                )),
                $el('div', 'col-8', lang('Details'), array(
                    $el('div', 'card-body d-flex flex-column h-100 p-3', lang('Card Body'), array(
                        $el('span', 'badge bg-secondary-subtle text-secondary-emphasis align-self-start d-inline-flex align-items-center gap-1 mb-2', lang('Badge'), array(
                            $icon('bi-star-fill'),
                            $span(lang('Bestseller'), '', lang('Text')),
                        )),
                        $product_name('h3', 'h6 card-title mb-2'),
                        $el('div', 'd-flex flex-wrap align-items-center justify-content-between gap-2 mt-auto', lang('Price and Button'), array(
                            $price('fw-bold'),
                            $add_to_basket('primary'),
                        )),
                    )),
                )),
            )),
        )),
    ), '6');
};

// New arrival: an upright card, a 4:3 picture over the words.
$card_new = function () use ($el, $col, $span, $product_name, $product_picture, $price, $add_to_basket, $heart) {
    return $col(array(
        $el('div', 'card h-100', lang('Product Card'), array(
            $product_picture('ratio ratio-4x3 bg-body-tertiary card-img-top overflow-hidden'),
            $heart(),
            $el('div', 'card-body d-flex flex-column', lang('Card Body'), array(
                $span(lang('New in'), 'badge text-bg-primary align-self-start mb-2', lang('Badge')),
                $product_name('h3', 'h6 card-title mb-1'),
                $price('fw-semibold text-body-secondary mb-3'),
                $add_to_basket('primary', 'mt-auto w-100', true),
            )),
        )),
    ), '6', '3', '', '6');
};

// Stationery corner: small square cards, six to a row on a wide screen.
$card_compact = function () use ($el, $col, $product_name, $product_picture, $price, $add_to_basket, $heart) {
    return $col(array(
        $el('div', 'card h-100 border-0 bg-transparent', lang('Product Card'), array(
            $product_picture('ratio ratio-1x1 rounded-3 overflow-hidden bg-body-tertiary mb-2'),
            $heart(),
            $product_name('h3', 'small fw-semibold text-truncate mb-1'),
            $price('small text-body-secondary mb-2'),
            $add_to_basket('secondary', 'mt-auto w-100', true),
        )),
    ), '4', '2', '', '6');
};

// A home page shelf: the products of one category, in one of the layouts
// above, without the search, the sorting or the pages.
$home_listing = function ($group, $card, $count, $gutter = '4') use ($widget_root, $row, $loop) {
    return array(
        'page'     => 'home',
        'requires' => 'ecommerce',
        'slug'     => lang('catalog'),
        'config'   => array(
            'regionType'               => 'catalog_listing',
            'product_group_id'         => '{{product_group:' . $group . '}}',
            'group_navigation'         => 'variant_sets',
            'items_per_page'           => $count,
            'max_results'              => $count,
            'order_by_field'           => 'sort_order',
            'order_by_direction'       => 'ASC',
            'detail_page_id'           => '{{tab:product}}',
            'add_to_cart_stay_on_page' => true,
            // The notice after an add names this shop's cart, not the one
            // the visitor happened to see last on a site with two shops.
            'add_to_cart_next_page_id' => '{{tab:cart}}',
            'empty_message'            => lang('Product not found.'),
        ),
        'tree'     => $widget_root(array(
            $row(array($loop(array($card()))), $gutter),
        )),
    );
};

// A staff pick, beside the book of the week: the cover, the name (linked to
// its page over the whole card), the product's description in a box that goes
// when it is empty, and the shelf and who picked it. Those two are the
// template's own words for the products it picked, tied to them by SKU: a
// product the operator adds to the group has neither.
$staff_picks = array(
    'PGK-2001' => array('notebooks', lang('Picked by Alex, stationery')),
    'PGK-3004' => array('pens', lang('Picked by Sam, workshops')),
    'PGK-4002' => array('cards', lang('Picked by Jane, the counter')),
);
$card_pick = function () use ($el, $col, $icon, $heart, $span, $image, $attr, $bind, $product_name, $sample_product, $categories, $staff_picks) {
    $shelves = $pickers = array();
    foreach ($staff_picks as $sku => $p) {
        $when = array('_bindings' => array('show_if' => '__name'), '_bindParams' => array('show_if' => array('op' => 'eq', 'value' => $sku)));
        $shelves[] = $el('p', 'small text-body-secondary mb-3', lang('Category'), array(), array_merge(array('text' => $categories[$p[0]]['title']), $when));
        $pickers[] = $el('p', 'small text-body-secondary mb-3', lang('Picked by'), array(), array_merge(array('text' => $p[1]), $when));
    }
    return $col(array(
        $el('article', 'card h-100 border-0 shadow-sm', lang('Product Card'), array(
            $heart(),
            $el('div', 'card-body d-flex flex-column', lang('Card Body'), array_merge(array(
                $el('div', 'col-5 col-sm-4 col-md-12 mb-3', lang('Cover'), array(
                    $image($sample_product, lang('Product'), 'pg-bookshop-cover', array(
                        '_attrs'    => array($attr('loading', 'lazy')),
                        '_bindings' => array('src' => '__image_url', 'alt' => '__short_description'),
                    )),
                )),
                $product_name('h3', 'h6 fw-bold mb-1'),
            ), $shelves, array(
                $el('div', 'bg-body-tertiary rounded px-3 py-2 pg-hide-if-empty small mb-2', lang('Description'), array(
                    $el('div', 'pbs-words', lang('Description'), array(), array_merge(
                        array('text' => lang('160 numbered pages of dotted paper that takes ink without bleeding through.')), $bind('__description'))),
                )),
            ), $pickers, array(
                $el('span', 'd-inline-flex align-items-center gap-1 fw-semibold small text-primary mt-auto', lang('Link Text'), array(
                    $span(lang('Browse'), '', lang('Text')),
                    $icon('bi-arrow-right'),
                )),
            ))),
        )),
    ), '', '4');
};
$picks_listing = function () use ($home_listing, $card_pick, $rise) {
    $widget = $home_listing('staff_picks', $card_pick, 3, '3');
    $widget['slug'] = lang('home-picks');
    $widget['config']['empty_message'] = ' ';
    $widget['tree']['children'][0] = $rise($widget['tree']['children'][0], 120);
    return $widget;
};

// ── Form fields ─────────────────────────────────────────────────────────
$field = function ($id, $label, $control, $class = 'mb-3') use ($el, $attr) {
    return $el('div', $class, $label, array(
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
    return $el('input', 'form-control', lang('Field'), array(), $props);
};
$textarea = function ($id, $name, $rows, $required = true, $cf = array()) use ($el, $attr) {
    $attrs = array($attr('name', $name), $attr('rows', (string)$rows));
    if ($required) $attrs[] = $attr('required', '');
    $props = array('id' => $id, '_attrs' => $attrs);
    if ($cf) $props['_cf'] = $cf;
    return $el('textarea', 'form-control', lang('Field'), array(), $props);
};
// A pick list: the first, empty option is the prompt, not an answer. Each
// answer's value is its own words, so the e-mails and the subject line read
// as the visitor chose.
$select = function ($id, $name, $prompt, $options, $required = true, $cf = array()) use ($el, $attr) {
    $children = array($el('option', '', lang('Option'), array(), array('text' => $prompt, '_attrs' => array($attr('value', '')))));
    foreach ($options as $text) {
        $children[] = $el('option', '', lang('Option'), array(), array('text' => $text, '_attrs' => array($attr('value', $text))));
    }
    $attrs = array($attr('name', $name));
    if ($required) $attrs[] = $attr('required', '');
    $props = array('id' => $id, '_attrs' => $attrs);
    if ($cf) $props['_cf'] = $cf;
    return $el('select', 'form-select', lang('Field'), $children, $props);
};
$submit = function ($text, $class = 'btn btn-primary px-4') use ($el, $attr) {
    return $el('button', $class, lang('Send Button'), array(), array('text' => $text, '_attrs' => array($attr('type', 'submit'))));
};
$captcha = function () use ($el) {
    return $el('div', 'mb-3', lang('CAPTCHA'), array(), array('_bindings' => array('section' => 'captcha')));
};
// The consent box under the newsletter's e-mail field: what was agreed to
// is stored with the sign-up.
$consent = function ($id) use ($el, $attr) {
    return $el('div', 'form-check small', lang('Consent'), array(
        $el('input', 'form-check-input', lang('Field'), array(), array('id' => $id, '_attrs' => array(
            $attr('type', 'checkbox'), $attr('name', 'consent'), $attr('value', 'yes'), $attr('required', ''),
        ))),
        $el('label', 'form-check-label', lang('Label'), array(), array(
            'text'   => lang('I would like to receive the bookshop letter by e-mail. I can unsubscribe at any time.'),
            '_attrs' => array($attr('for', $id)),
        )),
    ));
};
// The newsletter's e-mail field and button, in one line. The address is the
// contact's, so the sign-up becomes a contact of the newsletter's group.
$newsletter_line = function ($id) use ($el, $attr, $submit) {
    return $el('div', 'input-group mb-3', lang('E-mail and Button'), array(
        $el('label', 'visually-hidden', lang('Label'), array(), array('text' => lang('Email'), '_attrs' => array($attr('for', $id)))),
        $el('input', 'form-control', lang('Field'), array(), array('id' => $id, '_cf' => array('contact_field' => 'email_address'), '_attrs' => array(
            $attr('type', 'email'), $attr('name', 'email'), $attr('required', ''), $attr('autocomplete', 'email'),
            $attr('placeholder', lang('Your e-mail address')),
        ))),
        $submit(lang('Subscribe')),
    ));
};

// A file field; what is sent is kept in the template folder named. One
// that takes only pictures is a collection's image kind.
$file = function ($id, $name, $folder, $accept = 'image/*') use ($el, $attr) {
    return $el('input', 'form-control', '', array(), array('id' => $id, '_attrs' => array(
        $attr('type', 'file'), $attr('name', $name), $attr('accept', $accept),
    ), '_cf' => array('upload_folder_id' => '{{folder:' . $folder . '}}')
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
$post_card = function () use ($el, $para, $span, $link, $col, $optional_image, $bind) {
    return $col(array(
        $el('article', 'card h-100 overflow-hidden', lang('Post Card'), array(
            $optional_image('cover_image', 'title', 'card-img-top object-fit-cover', 'ratio ratio-16x9 bg-body-tertiary',
                'https://picsum.photos/seed/pinegrap-bookshop-post/800/450', lang('Cover Image')),
            $el('div', 'card-body d-flex flex-column', lang('Card Body'), array(
                $para(lang('Date'), 'small text-uppercase fw-semibold text-primary mb-2', $bind('submitted_date_and_time')),
                $el('h3', 'h5 card-title fw-bold position-static', lang('Post Title'), array(
                    $link(lang('Five books for a long weekend'), '#', 'stretched-link link-body-emphasis text-decoration-none', array(),
                        array('_bindings' => array('text' => 'title', 'href' => 'form_item_view'))),
                )),
                $para(lang('A short summary of the post. It is what makes a visitor open it, so two sentences are enough.'),
                    'card-text small text-body-secondary', $bind('summary')),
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
        return $link($text, '#', 'btn btn-sm btn-outline-primary', array($attr('rel', 'noopener nofollow')),
            array('target' => '_blank', '_bindings' => array('href' => $token)));
    };
    return $el('aside', 'p-3 rounded-4 bg-body-tertiary mb-4', lang('AI Summary'), array(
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
        $span(lang('Badge'), 'badge text-bg-secondary', lang('Badge'), array('_bindings' => array('text' => '__comment_badge', 'eo_visible_if' => 'comment_has_badge'))),
    );
    if ($w['reply']) {
        $badges[] = $span(lang('Featured'), 'badge text-bg-primary', lang('Featured'), $show_when('comment_is_featured'));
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

// Home: the staff picks, the shelves, the first page of the book of the
// week, the coming events and the gift cards. The picks and the first page
// are the Bookshop: Staff Picks and Bookshop: First Page blocks (their rules
// come from the block family, pg_designer_block_css()); the sample book of
// the week is not in the catalogue, so no price or basket button is drawn:
// the buttons open its shelf.

// A book's cover: the shape of a book with the theme's corner and shadow.
$cover = function ($src, $alt) use ($image, $attr) {
    return $image($src, $alt, 'pg-bookshop-cover', array('_attrs' => array($attr('loading', 'lazy'))));
};

// A fact of the book of the week: its label and value.
$fact = function ($term, $value) use ($el) {
    return array(
        $el('dt', '', lang('Term'), array(), array('text' => $term)),
        $el('dd', '', lang('Value'), array(), array('text' => $value)),
    );
};

$category_tiles = array();
foreach ($categories as $key => $c) {
    $category_tiles[] = $el('a', 'col-6 col-lg-3 text-decoration-none link-body-emphasis', $c['title'], array(
        $el('div', 'h-100 d-flex flex-column rounded-4 p-3 p-lg-4 ' . $c['tint'], lang('Category Card'), array(
            $icon($c['icon'], 'display-6 text-primary mb-3'),
            $heading('h3', $c['title'], 'h5 fw-bold mb-2'),
            $para($c['text'], 'small text-body-secondary mb-3'),
            $el('span', 'd-inline-flex align-items-center gap-1 fw-semibold small text-primary mt-auto', lang('Link Text'), array(
                $span(lang('Browse'), '', lang('Text')),
                $icon('bi-arrow-right'),
            )),
        )),
    ), array('href' => $category_url($key)));
}

// An event on the home page, as a small card: the date leaf, the kind, the
// title, the time and the place.
$event_card = function () use ($el, $span, $para, $col, $bind, $date_box) {
    return $col(array(
        $el('article', 'card h-100 border-0 shadow-sm', lang('Event Card'), array(
            $el('div', 'card-body d-flex gap-3', lang('Card Body'), array(
                $date_box('align-self-start'),
                $el('div', 'tpl-large-fit', lang('Event Details'), array(
                    $para(lang('Reading night'), 'small text-uppercase fw-semibold text-primary mb-1', $bind('kind')),
                    $el('h3', 'h6 fw-bold mb-2', lang('Event Title'), array(), array_merge(array('text' => lang('Poems after Dark')), $bind('title'))),
                    $el('p', 'd-flex flex-wrap column-gap-2 small text-body-secondary mb-0', lang('Meta'), array(
                        $span('19:00', 'fw-semibold', lang('Time'), $bind('event_time')),
                        $span(lang('The reading room, upstairs'), '', lang('Location'), $bind('place')),
                    )),
                )),
            )),
        )),
    ), '', '4');
};

$pages[] = array(
    'key'              => 'home',
    'name'             => lang('home'),
    'folder'           => 'public',
    'title'            => lang('Home Page'),
    'meta_description' => lang('Books, notebooks, pens and cards, picked by booksellers who read, with events and a book club.'),
    'tree'             => $page(array(
        // Staff picks (Bookshop: Staff Picks): the book of the week on the
        // primary panel with the bookseller's note, three more picks beside
        // it (the listing of the picks' group). The panel fades in, the picks rise.
        $el('section', 'py-4 py-lg-5', lang('Bookshop (Staff Picks)'), array(
            $container(array(
                $el('div', 'mb-4', lang('Section Header'), array(
                    $para(lang('Staff picks of the week'), 'small text-uppercase fw-semibold text-primary mb-2'),
                    $heading('h1', lang('Books we cannot stop talking about'), 'display-6 fw-bold mb-2'),
                    $para(lang('Every week the people behind the counter choose the books, notebooks and pens they would press into your hands.'), 'lead text-body-secondary mb-0'),
                )),
                $row(array(
                    $col(array(
                        $fx($el('article', 'h-100 rounded-4 p-4 p-lg-5 text-bg-primary', lang('Book of the week'), array(
                            $el('div', 'col-6 col-sm-4 col-lg-6 mb-4', lang('Cover'), array(
                                $cover('{{product_group_image:books}}', lang('The Lighthouse Year')),
                            )),
                            $span(lang('Book of the week'), 'badge text-bg-secondary mb-3', lang('Badge')),
                            $heading('h2', lang('The Lighthouse Year'), 'h2 fw-bold mb-1'),
                            $para(lang('by Jane Cooper'), 'mb-3'),
                            // On the primary panel the note takes the panel's
                            // own text colour: no grey, no opacity.
                            $el('blockquote', 'pg-bookshop-quote mb-2', lang('Shelf Talker'), array(
                                $para(lang('“Quiet, funny and impossible to put down.”'), 'lead fst-italic mb-0'),
                            )),
                            $para(lang('Picked by Jane, the counter'), 'small fw-semibold mb-4'),
                            $el('div', 'd-flex flex-wrap align-items-center gap-2', lang('Buttons'), array(
                                $link(lang('See the bestsellers'), $category_url('books'), 'btn btn-secondary px-4'),
                                $link(lang('Read the first page'), '#first-page', 'btn btn-link text-reset'),
                            )),
                        )), array('effect' => 'fade', 'trigger' => 'view', 'duration' => 700)),
                    ), '', '5'),
                    $col(array(
                        $widget('home_picks'),
                    ), '', '7'),
                ), '4'),
            )),
        )),

        // The four categories, as tinted boxes rising in turn.
        $el('section', 'pb-5', lang('Categories'), array(
            $container(array(
                $shelf_header(lang('The shelves'), lang('What are you looking for?'), lang('Everything in the shop'), '{{page:shop}}'),
                $rise($el('div', 'row g-3 g-lg-4', lang('Row'), $category_tiles)),
            )),
        )),

        // Books: the bestsellers, side by side.
        $el('section', 'py-5 bg-body-tertiary', lang('Bestsellers'), array(
            $container(array(
                $shelf_header(lang('Bestsellers'), lang('The books everyone is buying'), lang('All books'), $category_url('books')),
                $fade_in($widget('home_bestsellers'), lang('Products')),
            )),
        )),

        // The first page of the book of the week (Bookshop: First Page): the
        // cover over its facts beside the opening page to read. The staff
        // pick's "Read the first page" opens it here.
        $el('section', 'py-5', lang('Bookshop (First Page)'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $fx($el('div', '', lang('Book'), array(
                            $el('div', 'col-6 col-sm-5 col-lg-8 mx-auto mb-4', lang('Cover'), array(
                                $cover('{{product_group_image:books}}', lang('The Lighthouse Year')),
                            )),
                            $el('dl', 'pg-bookshop-facts small mb-0', lang('Book Facts'), array_merge(
                                $fact(lang('Author'), lang('Jane Cooper')),
                                $fact(lang('Format'), lang('Hardback')),
                                $fact(lang('Pages'), '312'),
                                $fact(lang('Reading time'), lang('About 9 hours'))
                            )),
                        )), array('effect' => 'fade', 'trigger' => 'view', 'duration' => 700)),
                    ), '', '4'),
                    $col(array(
                        $para(lang('Before you buy'), 'small text-uppercase fw-semibold text-primary mb-2'),
                        $heading('h2', lang('Read the first page'), 'h2 fw-bold mb-2'),
                        $para(lang('The opening of the book of the week, as it is printed. If it keeps you reading, the rest is on the shelf.'), 'text-body-secondary mb-4'),
                        $fx($el('article', 'pg-bookshop-page bg-body rounded-3 shadow-sm p-4 p-lg-5 mb-4', lang('Opening Page'), array(
                            $heading('h3', lang('Chapter One'), 'small text-uppercase fw-semibold text-body-secondary mb-3'),
                            $para(lang('The lamp went out on the first night of the year, and nobody on the island noticed but me.'), 'pg-bookshop-dropcap mb-3'),
                            $para(lang('I had come for the quiet. My aunt had kept the light for thirty winters, and when she left it to me I thought I would stay a season, write a little and leave before the storms.'), 'mb-3'),
                            $para(lang('Instead I climbed the hundred and twelve steps that evening with a torch in my teeth, and found a letter waiting at the top.'), 'mb-0'),
                        )), array('effect' => 'slide-up', 'trigger' => 'view', 'duration' => 800)),
                        $el('div', 'd-flex flex-wrap gap-2', lang('Buttons'), array(
                            $link(lang('Find it in the shop'), $category_url('books'), 'btn btn-primary px-4'),
                            $link(lang('Reserve a copy'), '{{page:contact}}', 'btn btn-outline-primary px-4'),
                        )),
                    ), '', '8'),
                ), '4', '', 'g-lg-5 align-items-center'),
            )),
        ), array('id' => 'first-page')),

        // Notebooks: the new arrivals, upright cards.
        $el('section', 'py-5 bg-body-tertiary', lang('New arrivals'), array(
            $container(array(
                $shelf_header(lang('New arrivals'), lang('Fresh notebooks and journals'), lang('All notebooks'), $category_url('notebooks')),
                $fade_in($widget('home_new'), lang('Products')),
            )),
        )),

        $shared('gift_band'),

        // Pens & Art: the stationery corner, small square cards.
        $el('section', 'py-5', lang('Stationery corner'), array(
            $container(array(
                $shelf_header(lang('Stationery corner'), lang('Pens, pencils and paints'), lang('All pens & art'), $category_url('pens')),
                $fade_in($widget('home_stationery'), lang('Products')),
            )),
        )),

        // The coming events, three of them, and the way to the rest.
        $el('section', 'py-5 bg-body-tertiary', lang('Events'), array(
            $container(array(
                $shelf_header(lang('In the shop'), lang('Upcoming events'), lang('All events'), '{{page:events}}'),
                $fade_in($widget('home_events'), lang('Events')),
            )),
        )),

        // The bookshop's reviews on Google: the section is the widget's own,
        // so nothing is drawn until Google Reviews is set up and Google
        // returns reviews.
        $el('div', '', lang('Google Reviews'), array($widget('google_reviews'))),

        // The blog's three newest posts.
        $el('section', 'py-5', lang('From the Blog'), array(
            $container(array(
                $shelf_header(lang('From the blog'), lang('Reading notes and news from the shop'), lang('All posts'), '{{page:blog}}'),
                $fade_in($widget('home_posts'), lang('Posts')),
            )),
        )),
    )),
);

// The shop: every category, opened in place, with the search, the sorting
// and the filters.
$chips = array();
foreach ($categories as $key => $c) {
    $chips[] = $el('li', '', lang('List Item'), array($link($c['title'], $category_url($key), 'btn btn-sm btn-outline-secondary')));
}
$chips[] = $el('li', '', lang('List Item'), array($link(lang('Gift Cards'), $category_url('gift_cards'), 'btn btn-sm btn-outline-secondary')));
$pages[] = array(
    'key'              => 'shop',
    'requires'         => 'ecommerce',
    'name'             => lang('shop'),
    'folder'           => 'public',
    'title'            => lang('Shop'),
    'meta_description' => lang('Every book, notebook, pen and card in the shop, ready to order online or collect.'),
    'tree'             => $page(array(
        $page_header(lang('Shop'), lang('Every book, notebook, pen and card in the shop. Search, sort and filter to find yours.'), array(
            $rise($el('ul', 'list-unstyled d-flex flex-wrap gap-2 mt-3 mb-0', lang('Categories'), $chips), 60),
        )),
        $fade_in($widget('shop_catalog'), lang('Products')),
    )),
);

// One product: the page every product's link opens, with the shop's
// promises under it.
$promise = function ($icon_name, $title, $text) use ($el, $icon, $para, $col) {
    return $col(array(
        $el('div', 'd-flex align-items-start gap-3', lang('Benefit'), array(
            $icon($icon_name, 'fs-3 lh-1 text-primary'),
            $el('div', '', lang('Text'), array(
                $para($title, 'fw-semibold mb-1'),
                $para($text, 'small text-body-secondary mb-0'),
            )),
        )),
    ), '4');
};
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
                    $col(array($fade_in($widget('product_reviews'), lang('Reviews'))), '', '8'),
                ), '', 'center'),
            )),
        )),
        $el('section', 'py-5 border-top', lang('Questions'), array(
            $container(array(
                $row(array(
                    $col(array($fade_in($widget('product_questions'), lang('Questions'))), '', '8'),
                ), '', 'center'),
            )),
        )),
        $el('section', 'py-5 border-top bg-body-tertiary', lang('Benefits'), array(
            $container(array(
                $rise($row(array(
                    $promise('bi-shop', lang('Click & collect'), lang('Order online and pick it up at the counter the same day.')),
                    $promise('bi-gift', lang('Gift wrapping'), lang('Ask at checkout and we wrap it in kraft paper with a ribbon.')),
                    $promise('bi-book', lang('Any book, ordered in'), lang('Not on our shelves? We order it for you, usually within three days.')),
                ), '4')),
            )),
        )),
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

// An event on the events page, as a row of the list: the date leaf, the
// kind, the title, the summary, the time and the place, and the way to
// reserve a seat (a message from the contact page). Reserve a seat opens the
// contact form with the reservation topic chosen and the event's title in
// the message (?topic=, ?event=: the fields' url_param); the topic is fixed
// text, the same option value the form's pick list draws.
$event_row = function () use ($el, $span, $para, $icon, $bind, $date_box) {
    return $el('div', 'list-group-item p-3 p-lg-4', lang('Event'), array(
        $el('div', 'd-flex flex-column flex-sm-row gap-3', lang('Event Row'), array(
            $date_box('align-self-start'),
            $el('div', 'flex-grow-1', lang('Event Details'), array(
                $span(lang('Reading night'), 'badge bg-secondary-subtle text-secondary-emphasis mb-2', lang('Badge'), $bind('kind')),
                $el('h3', 'h5 fw-bold mb-1', lang('Event Title'), array(), array_merge(array('text' => lang('Poems after Dark')), $bind('title'))),
                $para(lang('An evening of poems read aloud by local writers, with tea and an open microphone for anyone brave enough.'), 'text-body-secondary mb-2', $bind('summary')),
                $el('p', 'd-flex flex-wrap column-gap-3 row-gap-1 small mb-0', lang('Meta'), array(
                    $el('span', 'd-inline-flex align-items-center gap-1', lang('When'), array($icon('bi-clock', 'text-primary'), $span('19:00', '', lang('Time'), $bind('event_time')))),
                    $el('span', 'd-inline-flex align-items-center gap-1', lang('Location'), array($icon('bi-geo-alt', 'text-primary'), $span(lang('The reading room, upstairs'), '', lang('Text'), $bind('place')))),
                )),
            )),
            $el('div', 'flex-shrink-0 align-self-sm-center', lang('Action'), array(
                $el('a', 'btn btn-sm btn-outline-primary', lang('Link'), array(
                    $span(lang('Reserve a seat'), '', lang('Link Text')),
                    $span(lang('Poems after Dark'), 'visually-hidden', lang('Name'), $bind('title')),
                ), array(
                    'href'        => '{{page:contact}}',
                    '_bindings'   => array('href' => '__page_link'),
                    '_bindParams' => array('href' => array('page_id' => '{{tab:contact}}', 'params' => array(
                        array('name' => 'topic', 'text' => lang('Reserving a seat at an event')),
                        array('name' => 'event', 'token' => 'title'),
                    ))),
                )),
            )),
        )),
    ));
};
$pages[] = array(
    'key'              => 'events',
    'name'             => lang('events'),
    'folder'           => 'public',
    'title'            => lang('Events'),
    'meta_description' => lang('Reading nights, signings, workshops and the book club: what is on in the shop.'),
    'tree'             => $page(array(
        $page_header(lang('Events'), lang('Reading nights, signings, workshops and the book club. Seats are free; reserve one so we keep a chair for you.')),
        $el('section', 'py-5', lang('Content'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $heading('h2', lang('Coming up'), 'h4 fw-bold mb-3'),
                        $fade_in($widget('events_list'), lang('Events')),
                    ), '', '8'),
                    $col(array($rise($el('div', '', lang('Aside'), array(
                        $el('div', 'p-4 rounded-4 bg-body-tertiary mb-4', lang('Info'), array(
                            $heading('h2', lang('How to reserve a seat'), 'h5 fw-bold mb-3'),
                            $el('ol', 'small text-body-secondary ps-3 mb-0', lang('List'), array(
                                $el('li', 'mb-2', lang('Step'), array(), array('text' => lang('Press Reserve a seat beside the event.'))),
                                $el('li', 'mb-2', lang('Step'), array(), array('text' => lang('The form opens with the event filled in: add how many seats you need.'))),
                                $el('li', '', lang('Step'), array(), array('text' => lang('We answer by e-mail to confirm your seats.'))),
                            )),
                        )),
                        $el('div', 'p-4 rounded-4 border', lang('Call to Action'), array(
                            $heading('h2', lang('A reading of your own?'), 'h5 fw-bold mb-2'),
                            $para(lang('The reading room seats thirty. Schools, clubs and launches can book it in the evenings.'), 'small text-body-secondary mb-3'),
                            $link(lang('Ask about the room'), '{{page:contact}}', 'btn btn-sm btn-primary'),
                        )),
                    )), 150)), '', '4'),
                ), '4', '', 'g-lg-5'),
            )),
        )),
        $shared('gift_band'),
    )),

);
// The book club: the month's book read along week by week (the Bookshop:
// Read Along block), how the club works, the questions people ask and the
// sign-up. The form tells the staff and welcomes the new member with its
// own e-mail.
$step = function ($n, $title, $text) use ($el, $heading, $para, $span) {
    return $el('li', 'col-md-4 d-flex gap-3', lang('Step'), array(
        $span((string)$n, 'badge text-bg-primary fs-6 align-self-start', lang('Step Number')),
        $el('div', '', lang('Text'), array(
            $heading('h3', $title, 'h6 fw-bold mb-1'),
            $para($text, 'text-body-secondary mb-0'),
        )),
    ));
};
// A week of the reading: its number on the line (hidden from a screen
// reader, which reads the heading), the chapters, what to look for and the
// pages. The current week's number is in the palette's colour.
$week = function ($n, $title, $prompt, $pages, $current = false) use ($el, $heading, $para, $span, $attr) {
    $head = array($heading('h3', $title, 'h6 fw-bold mb-0'));
    if ($current) $head[] = $span(lang('This week'), 'badge text-bg-secondary', lang('Badge'));
    return $el('li', 'd-flex gap-3', lang('Week'), array(
        $span($n, 'pg-bookshop-week ' . ($current ? 'text-bg-primary' : 'bg-body-secondary text-body-emphasis'), lang('Week Number'),
            array('_attrs' => array($attr('aria-hidden', 'true')))),
        $el('div', 'pt-2', lang('Text'), array(
            $el('div', 'd-flex flex-wrap align-items-center gap-2 mb-1', lang('Week Heading'), $head),
            $para($prompt, 'text-body-secondary mb-1'),
            $para($pages, 'small fw-semibold text-body-emphasis mb-0'),
        )),
    ));
};
// A question: a search section of its own, so a search that matches it
// opens the page at the question (the marking opens the answer).
$faq = function ($n, $question, $answer, $topics = '', $parent = 'bk-faq') use ($el, $para, $attr, $searchable) {
    $id = 'bk-faq-' . $n;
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
            $el('div', 'accordion-body text-body-secondary', lang('Body'), array($para($answer, 'mb-0'))),
        ), array('id' => $id, '_attrs' => array($attr('data-bs-parent', '#' . $parent)))),
    ), $searchable($id . '-item', $topics));
};
$pages[] = array(
    'key'              => 'book_club',
    'name'             => lang('book-club'),
    'folder'           => 'public',
    'title'            => lang('Book Club'),
    'meta_description' => lang('One book a month, three groups to choose from and a discount on the book. Join the book club.'),
    'form'             => array(
        'form_name'            => lang('Book Club'),
        'confirmation_message' => lang('Welcome to the book club! Your membership request has reached us.'),
        'notify_email'         => '{{site_email}}',
        'notify_subject'       => lang('New book club member: ^^first_name^^ ^^last_name^^'),
        'confirm_email'        => 1,
        'confirm_subject'      => lang('Welcome to the book club'),
        'confirm_page_id'      => '{{tab:email_club}}',
    ),
    'tree'             => $page(array(
        $page_header(lang('Book Club'), lang('One book a month, read at your own pace and talked over together. Anyone can join.')),
        // Read along (Bookshop: Read Along): the month's book and the next
        // meeting beside its four weekly readings, which rise in turn.
        $el('section', 'py-5', lang('Bookshop (Read Along)'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $fx($el('div', '', lang('Club Book'), array(
                            $el('div', 'd-flex gap-3 align-items-center mb-4', lang('Book Row'), array(
                                $el('div', 'col-4 col-sm-3 col-lg-4', lang('Cover'), array(
                                    $cover('{{product_group_image:books}}', lang('The Lighthouse Year')),
                                )),
                                $el('div', 'flex-grow-1 min-w-0', lang('Details'), array(
                                    $para(lang('This month\'s pick'), 'small text-uppercase fw-semibold text-primary mb-2'),
                                    $heading('h2', lang('Read along with us'), 'h2 fw-bold mb-2'),
                                    $para(lang('This month we read The Lighthouse Year together, a few chapters a week, and talk it over on Thursday evenings.'), 'text-body-secondary mb-0'),
                                )),
                            )),
                            $el('div', 'd-flex gap-3 rounded-3 p-3 mb-4 bg-primary-subtle text-primary-emphasis', lang('Next meeting'), array(
                                $icon('bi-calendar-event', 'fs-4'),
                                $el('div', '', lang('Text'), array(
                                    $para(lang('Next meeting'), 'fw-bold mb-1'),
                                    $para(lang('We meet on Thursday evenings at 19:00; the next date is on the events page.'), 'mb-0'),
                                )),
                            )),
                            $el('div', 'd-flex flex-wrap gap-2', lang('Buttons'), array(
                                $link(lang('Join the book club'), '#join', 'btn btn-primary px-4'),
                                $link(lang('Find it in the shop'), $category_url('books'), 'btn btn-outline-primary px-4'),
                            )),
                        )), array('effect' => 'fade', 'trigger' => 'view', 'duration' => 700)),
                    ), '', '5'),
                    $col(array(
                        $rise($el('ol', 'pg-bookshop-weeks list-unstyled d-grid gap-4 mb-0', lang('Weekly Readings'), array(
                            $week('1', lang('Week 1: chapters 1 to 6'), lang('The island, the lamp and the letter. Who wrote it, do you think?'), lang('About 70 pages')),
                            $week('2', lang('Week 2: chapters 7 to 12'), lang('Winter comes in. Watch how the town talks about the aunt.'), lang('About 80 pages'), true),
                            $week('3', lang('Week 3: chapters 13 to 19'), lang('The storm chapters. Mark the line that stayed with you.'), lang('About 85 pages')),
                            $week('4', lang('Week 4: chapters 20 to the end'), lang('The last letter. Bring your theory to the meeting.'), lang('About 75 pages')),
                        ))),
                    ), '', '7'),
                ), '4', '', 'g-lg-5'),
            )),
        )),
        // How the club works: three steps on a line, rising in turn.
        $el('section', 'py-5 border-top', lang('How It Works'), array(
            $container(array(
                $heading('h2', lang('How the club works'), 'h3 fw-bold mb-4'),
                $rise($el('ol', 'list-unstyled row g-4 mb-0', lang('List'), array(
                    $step(1, lang('Choose a group'), lang('Thursday evenings or Saturday mornings in the shop, or the online group on a video call.')),
                    $step(2, lang('Read the month\'s book'), lang('We pick one book a month; members get 10% off it at the counter.')),
                    $step(3, lang('Come and talk it over'), lang('An hour and a half of conversation, coffee and cake. Finished the book or not, you are welcome.')),
                ))),
            )),
        )),
        $el('section', 'py-5 border-top', lang('Frequently Asked Questions'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $para(lang('Questions'), 'small text-uppercase fw-semibold text-primary mb-1'),
                        $heading('h2', lang('Before you join'), 'h3 fw-bold mb-3'),
                        $para(lang('Something else on your mind? Ask at the counter or write to us.'), 'text-body-secondary mb-0'),
                    ), '', '4'),
                    $col(array(
                        $el('div', 'accordion', lang('FAQ'), array(
                            $faq(1, lang('Does it cost anything to join?'), lang('No. The club is free; you only buy the book, with 10% off as a member.')),
                            $faq(2, lang('What if I have not finished the book?'), lang('Come anyway. We warn before the ending is talked about, and many members finish it afterwards.')),
                            $faq(3, lang('Can I change groups later?'), lang('Yes. Tell us at the counter or by e-mail and we move you to the other group.')),
                            $faq(4, lang('Who chooses the books?'), lang('The staff suggest three books each season and the members vote for the order.')),
                        ), array('id' => 'bk-faq')),
                    ), '', '8'),
                ), '4', '', 'g-lg-5'),
            )),
        )),
        $el('section', 'py-5 bg-body-tertiary', lang('Join'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $el('div', 'card border-0 shadow-sm', lang('Form Card'), array(
                            $el('div', 'card-body p-4 p-lg-5', lang('Card Body'), array(
                                $heading('h2', lang('Join the book club'), 'h3 fw-bold mb-2'),
                                $para(lang('Leave your name and choose a group; the welcome e-mail tells you when we meet.'), 'text-body-secondary mb-4'),
                                $widget('club_form'),
                            )),
                        )),
                    ), '', '8'),
                ), '', 'center'),
            )),
        ), array('id' => 'join')),
    )),
);

// About: the shop's story, what it offers and the people behind the counter.
$value = function ($icon_name, $title, $text) use ($el, $icon, $heading, $para, $col) {
    return $col(array(
        $el('div', 'h-100 p-4 rounded-4 border', lang('Feature'), array(
            $icon($icon_name, 'fs-2 text-primary d-block mb-3'),
            $heading('h3', $title, 'h5 fw-bold mb-2'),
            $para($text, 'text-body-secondary mb-0'),
        )),
    ), '', '4');
};
$person = function ($name, $role, $reading, $initials) use ($el, $heading, $para, $image, $col) {
    return $col(array(
        $el('div', 'd-flex align-items-center gap-3', lang('Person'), array(
            $image('https://placehold.co/96x96/f1f5f9/334155?text=' . $initials, $name, 'rounded-circle flex-shrink-0', array('width' => '72', 'height' => '72')),
            $el('div', '', lang('Text'), array(
                $heading('h3', $name, 'h6 fw-bold mb-0'),
                $para($role, 'small text-primary mb-1'),
                $para($reading, 'small text-body-secondary mb-0'),
            )),
        )),
    ), '6', '4');
};
$pages[] = array(
    'key'              => 'about',
    'name'             => lang('about'),
    'folder'           => 'public',
    'title'            => lang('About Us'),
    'meta_description' => lang('A neighbourhood bookshop and stationery store, run by people who read.'),
    'tree'             => $page(array(
        $page_header(lang('About Us'), lang('A neighbourhood bookshop and stationery store, run by people who read.')),
        $el('section', 'py-5', lang('Our Story'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $para(lang('Our story'), 'small text-uppercase fw-semibold text-primary mb-1'),
                        $heading('h2', lang('A shop on the corner, full of books, paper and pens'), 'h3 fw-bold mb-3'),
                        $para(lang('We opened with two walls of books and a drawer of fountain pens. The walls have multiplied, the drawer has become a corner, and we still read everything we recommend.'), 'text-body-secondary'),
                        $para(lang('Come in to browse, to sit in the reading room, or to ask for the book you half remember. If it exists, we will find it.'), 'text-body-secondary mb-0'),
                    ), '', '6'),
                    $col(array(
                        $el('div', 'ratio ratio-4x3 rounded-4 overflow-hidden bg-body-tertiary', lang('Picture Frame'), array(
                            $image('https://picsum.photos/seed/pinegrap-bookshop-shelves/1200/900', lang('Shelves of books in the shop'), 'object-fit-cover'),
                        )),
                    ), '', '6'),
                ), '4', '', 'g-lg-5 align-items-center'),
            )),
        )),
        $el('section', 'pb-5', lang('Features'), array(
            $container(array(
                $row(array(
                    $value('bi-chat-quote', lang('Booksellers who read'), lang('Ask what to read next; the answer comes from someone who has read it.')),
                    $value('bi-truck', lang('Any book, ordered in'), lang('Not on our shelves? We order it for you, usually within three days.')),
                    $value('bi-palette', lang('A table for workshops'), lang('Lettering, sketching and journaling evenings, with the materials on the table.')),
                ), '4'),
            )),
        )),
        $el('section', 'py-5 border-top', lang('Our Team'), array(
            $container(array(
                $heading('h2', lang('Behind the counter'), 'h3 fw-bold mb-4'),
                $row(array(
                    $person(lang('Jane Cooper'), lang('Owner, fiction'), lang('Reading now: a family saga in three volumes.'), 'JC'),
                    $person(lang('Alex Morgan'), lang('Notebooks and paper'), lang('Reading now: a history of the pencil.'), 'AM'),
                    $person(lang('Sam Lee'), lang('Workshops and art supplies'), lang('Reading now: a book of short poems.'), 'SL'),
                ), '4'),
            )),
        )),
        $shared('gift_band'),
    )),
);

// Contact: a message to the shop; the staff are told, the sender gets a
// reply. Seats for the events are reserved here too.
$pages[] = array(
    'key'              => 'contact',
    'name'             => lang('contact-us'),
    'folder'           => 'public',
    'title'            => lang('Contact us'),
    'meta_description' => lang('Questions about an order, a book or an event? Write to us or come by the shop.'),
    'form'             => array(
        'form_name'            => lang('Contact Form'),
        'confirmation_message' => lang('Thank you, your message has reached us. We will get back to you soon.'),
        // What is sent opens the conversation page: its first message is
        // this one, and the answers follow as comments. A visitor without an
        // account gets one (auto-registration), which that page tells them.
        'confirmation_page_id' => '{{tab:conversation}}',
        'auto_registration'    => 1,
        'notify_email'         => '{{site_email}}',
        'notify_subject'       => lang('New message: ^^topic^^'),
        'notify_page_id'       => '{{tab:email_new_message}}',
        'confirm_email'        => 1,
        'confirm_subject'      => lang('We received your message'),
        'confirm_page_id'      => '{{tab:email_message_received}}',
    ),
    'tree'             => $page(array(
        $page_header(lang('Contact us'), lang('A question about an order, a book you are looking for, a seat at an event: write to us.')),
        $el('section', 'py-5', lang('Content'), array(
            $container(array(
                $row(array(
                    $col(array($widget('contact_form')), '', '7'),
                    $col(array(
                        $el('div', 'p-4 rounded-4 bg-body-tertiary', lang('Contact Details'), array(
                            $heading('h2', lang('Visit the shop'), 'h5 fw-bold mb-3'),
                            $el('p', 'd-flex align-items-start gap-2 mb-2', lang('Address'), array(
                                $icon('bi-geo-alt', 'text-primary'),
                                $span(lang('Sample Street 1, 34000 Istanbul, Türkiye'), '', lang('Text')),
                            )),
                            $el('p', 'd-flex align-items-center gap-2 mb-2', lang('Phone'), array(
                                $icon('bi-telephone', 'text-primary'),
                                $link('+90 555 000 00 00', 'tel:+905550000000', 'link-body-emphasis text-decoration-none'),
                            )),
                            $el('p', 'd-flex align-items-center gap-2 mb-4', lang('Email'), array(
                                $icon('bi-envelope', 'text-primary'),
                                $link('hello@example.com', 'mailto:hello@example.com', 'link-body-emphasis text-decoration-none'),
                            )),
                            $heading('h3', lang('Opening hours'), 'h6 fw-bold mb-2'),
                            $hours(),
                        )),
                        $el('div', 'p-4 rounded-4 border mt-4', lang('Inbox Note'), array(
                            $el('p', 'd-flex align-items-center gap-2 fw-semibold mb-2', lang('Title'), array(
                                $icon('bi-inbox', 'text-primary'),
                                $span(lang('Follow the answer in your inbox'), '', lang('Text')),
                            )),
                            $para(lang('Your message becomes a conversation: the page that opens after you send it, and your inbox, show our answers, and you can write back there. If you have no account yet, one is opened for you.'), 'small text-body-secondary mb-3'),
                            $link(lang('Open my inbox'), '{{page:inbox}}', 'btn btn-sm btn-outline-primary'),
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
$pages[] = array(
    'key'              => 'newsletter',
    'name'             => lang('newsletter'),
    'folder'           => 'public',
    'title'            => lang('Newsletter'),
    'meta_description' => lang('New books, events and staff picks, once a month in your inbox.'),
    'form'             => array(
        'form_name'            => lang('Newsletter'),
        'confirmation_message' => lang('Thank you! You are now subscribed to our newsletter.'),
        'contact_group_id'     => '{{contact_group:newsletter}}',
        'confirm_email'        => 1,
        'confirm_subject'      => lang('Welcome to the bookshop letter'),
        'confirm_page_id'      => '{{tab:email_welcome}}',
    ),
    'tree'             => $page(array(
        $page_header(lang('Newsletter'), lang('New books, events and staff picks, once a month in your inbox.')),
        $el('section', 'py-5', lang('Content'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $el('div', 'p-4 p-lg-5 rounded-4 border border-2', lang('Form Card'), array($widget('newsletter_form'))),
                    ), '', '7'),
                    $col(array(
                        $el('div', 'p-4 rounded-4 bg-body-tertiary', lang('What You Get'), array(
                            $heading('h2', lang('In every letter'), 'h5 fw-bold mb-3'),
                            $el('ul', 'list-unstyled mb-0', lang('Check List'), array(
                                $el('li', 'd-flex gap-2 mb-2', lang('List Item'), array($icon('bi-bookmark-check', 'text-primary'), $span(lang('The staff picks of the month'), '', lang('Text')))),
                                $el('li', 'd-flex gap-2 mb-2', lang('List Item'), array($icon('bi-bookmark-check', 'text-primary'), $span(lang('The events, before the seats are gone'), '', lang('Text')))),
                                $el('li', 'd-flex gap-2 mb-0', lang('List Item'), array($icon('bi-bookmark-check', 'text-primary'), $span(lang('One e-mail a month, never your address to anyone else'), '', lang('Text')))),
                            )),
                        )),
                    ), '', '5'),
                ), '4', '', 'g-lg-5'),
            )),
        )),
    ), false),
);

// Blog: every post, newest first, with a search.
$pages[] = array(
    'key'              => 'blog',
    'name'             => lang('blog'),
    'folder'           => 'public',
    'title'            => lang('Blog'),
    'meta_description' => lang('Reading lists, author evenings and news from the shop.'),
    'tree'             => $page(array(
        $page_header(lang('Blog'), lang('Reading lists, author evenings and news from the shop.')),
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
                        $el('div', 'p-4 rounded-4 bg-body-tertiary', lang('Inbox Note'), array(
                            $el('p', 'd-flex align-items-center gap-2 fw-semibold mb-2', lang('Title'), array(
                                $icon('bi-chat-left-text', 'text-primary'),
                                $span(lang('Looking for a book?'), '', lang('Text')),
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
                        'email_page' => '{{tab:email_reply}}', 'email_subject' => pg_comment_mail_subject(lang('There is a new reply to your conversation'), 'topic'),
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
        $page_header(lang('Staff Directory'), lang('The booksellers behind the counter, and how to reach them.')),
        $el('section', 'py-5', lang('Directory'), array(
            $container(array($widget('staff_directory'))),
        )),
    ), false),
);

// The staff area, behind the private folder.
$staff_shortcut = function ($icon_name, $title, $text, $href) use ($el, $heading, $para, $icon, $col) {
    return $col(array(
        $el('a', 'd-flex align-items-start gap-3 h-100 p-4 rounded-4 bg-body-tertiary text-decoration-none link-body-emphasis', $title, array(
            $icon($icon_name, 'fs-3 text-primary'),
            $el('div', '', lang('Text'), array(
                $heading('h3', $title, 'h6 fw-bold mb-1'),
                $para($text, 'small text-body-secondary mb-0'),
            )),
        ), array('href' => $href)),
    ), '6', '3');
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
                        $span(lang('Staff only'), 'badge text-bg-primary mb-3', lang('Badge')),
                        $heading('h1', lang('Welcome to the staff area'), 'display-6 fw-bold mb-3'),
                        $para(lang('Orders, books and customers are handled in the control panel. The blog, the events, the staff directory and the conversations with readers are kept here.'), 'lead text-body-secondary mb-4'),
                        $el('div', 'd-flex flex-wrap gap-2', lang('Buttons'), array(
                            $link(lang('Open the control panel'), $panel_url, 'btn btn-primary px-4'),
                            $link(lang('New Blog Post'), '{{page:blog_new}}', 'btn btn-outline-primary'),
                        )),
                    ), '', '8'),
                )),
            )),
        )),
        $el('section', 'py-5', lang('Shortcuts'), array(
            $container(array(
                $shelf_header(lang('Staff'), lang('Shortcuts')),
                $row(array(
                    $staff_shortcut('bi-journal-plus', lang('New Blog Post'), lang('Write a post; it appears on the blog as soon as you send it.'), '{{page:blog_new}}'),
                    $staff_shortcut('bi-calendar-plus', lang('New Event'), lang('Add a reading, a signing or a workshop; it shows on the events page until its day has passed.'), '{{page:event_new}}'),
                    $staff_shortcut('bi-person-plus', lang('Add to the Staff Directory'), lang('Add a colleague to the directory members see.'), '{{page:staff_entry}}'),
                    $staff_shortcut('bi-chat-left-text', lang('All Conversations'), lang('Every message from the contact page. Answer below each one.'), '{{page:inbox}}'),
                ), '4'),
                $el('div', 'alert alert-secondary d-flex gap-2 mt-4 mb-0', lang('Access Note'), array(
                    $icon('bi-info-circle', 'mt-1'),
                    $span(lang('Only the site staff and the users given access to the private folder see these pages. To let someone in, open their account under Users and tick the folder in Private Content Access.'), '', lang('Text')),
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
        'title'       => lang('Five books for a long weekend'),
        'summary'     => lang('A thick novel, a short one, a book of essays and two you can share: our picks for three slow days.'),
        'content'     => $post_body(array(
            lang('A long weekend is the best time for the book that has been waiting on your shelf. Start with something big: a family saga you can sink into on the first evening.'),
            lang('For the train or the beach, pack a short novel you can finish in one sitting, and a book of essays to dip into between other things.'),
            lang('Travelling with someone? Take two books you both want to read and swap them halfway. The conversations on the way home are half the fun.'),
        )),
        'cover_image' => 'https://picsum.photos/seed/pinegrap-bookshop-post-1/1200/675.jpg',
    ),
    array(
        'title'       => lang('An evening with a first-time author'),
        'summary'     => lang('Forty chairs, one debut novel and a lot of questions: notes from our latest reading night.'),
        'content'     => $post_body(array(
            lang('Last Thursday the shop was full. Our guest read two chapters from her first novel, a story about a lighthouse keeper and the town that forgot him.'),
            lang('The questions afterwards went on for an hour: how she found the time to write, why the book took seven years, and whether the lighthouse is real. It is, and she told us where.'),
            lang('Signed copies are still on the counter. The next reading night is on the events page; seats go quickly, so reserve yours early.'),
        )),
        'cover_image' => 'https://picsum.photos/seed/pinegrap-bookshop-post-2/1200/675.jpg',
    ),
    array(
        'title'       => lang('Why we still write by hand'),
        'summary'     => lang('A notebook and a good pen slow you down, and that is exactly the point.'),
        'content'     => $post_body(array(
            lang('Typing is fast, and that is its problem. When you write by hand, you have to choose your words before they reach the page.'),
            lang('Many of us keep a notebook on the counter for book ideas, lists and the titles customers ask for. Looking back through it is like reading the shop\'s diary.'),
            lang('If you want to try, start small: a pocket notebook, a pen you like holding, and three lines at the end of each day.'),
        )),
        'cover_image' => 'https://picsum.photos/seed/pinegrap-bookshop-post-3/1200/675.jpg',
    ),
    array(
        'title'       => lang('The book club\'s picks for autumn'),
        'summary'     => lang('Three books for three months, chosen by the members: a mystery, a memoir and a novel in translation.'),
        'content'     => $post_body(array(
            lang('Every season the members vote on what to read next. This autumn the club starts with a quiet mystery set in a mountain village.'),
            lang('In the second month comes a memoir about growing up above a family bakery, and in the third a novel translated for the first time.'),
            lang('Members get ten per cent off the club\'s books. You are welcome to join at any meeting; the book club page has the dates.'),
        )),
        'cover_image' => 'https://picsum.photos/seed/pinegrap-bookshop-post-4/1200/675.jpg',
    ),
);

// The staff's forms: the blog, the events and the staff directory.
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
                            $el('div', 'p-4 rounded-4 border', lang('Form Card'), array($widget($widget_key))),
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
$pages[] = $staff_form_page('event_new', lang('new-event'), lang('New Event'),
    lang('The event appears on the events page and the home page until its day has passed.'), 'event_form',
    array(
        'form_name'            => lang('Event Calendar'),
        'collection'           => 1,
        'schema_type'          => 'ItemPage',
        'confirmation_message' => lang('The event is published.'),
        'confirmation_page_id' => '{{tab:events}}',
        'sample_records'       => $sample_events,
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

// The support center: a search over the whole site - pages, the parts of
// pages marked as search sections (the events, the book club's questions)
// and the books and stationery - with the common questions under it, each
// a search section of its own.
$help_topic = function ($icon_name, $text, $href) use ($el, $icon, $span) {
    return $el('a', 'list-group-item list-group-item-action d-flex align-items-center gap-2', lang('Topic'), array(
        $icon($icon_name, 'text-primary'),
        $span($text, '', lang('Link Text')),
    ), array('href' => $href));
};
$pages[] = array(
    'key'              => 'search',
    'name'             => lang('support-center'),
    'folder'           => 'public',
    'title'            => lang('Support Center'),
    'meta_description' => lang('Search the bookshop: books, events, the book club and answers about orders.'),
    'tree'             => $page(array(
        $page_header(lang('Support Center'), lang('Search the whole shop: books and stationery, events, the book club and the answers to the questions we hear most.')),
        $el('section', 'py-5', lang('Content'), array(
            $container(array(
                $row(array(
                    $col(array($widget('site_search')), '', '8'),
                    $col(array(
                        $el('div', 'p-4 rounded-4 bg-body-tertiary mb-4', lang('Popular Topics'), array(
                            $heading('h2', lang('Popular topics'), 'h5 fw-bold mb-3'),
                            $el('nav', 'list-group', lang('Topics'), array(
                                $help_topic('bi-calendar-event', lang('Events'), '{{page:events}}'),
                                $help_topic('bi-people', lang('Book Club'), '{{page:book_club}}'),
                                $help_topic('bi-receipt', lang('My Orders'), '{{page:my_account}}'),
                                $help_topic('bi-inbox', lang('Inbox'), '{{page:inbox}}'),
                                $help_topic('bi-envelope', lang('Contact us'), '{{page:contact}}'),
                            ), array('_attrs' => array($attr('aria-label', lang('Popular topics'))))),
                        )),
                        $el('div', 'p-4 rounded-4 border', lang('Still Need Help'), array(
                            $heading('h2', lang('Still need help?'), 'h5 fw-bold mb-2'),
                            $para(lang('Write to us from the contact page; the answer comes to your inbox on this site.'), 'small text-body-secondary mb-3'),
                            $link(lang('Write to Us'), '{{page:contact}}', 'btn btn-sm btn-primary'),
                        )),
                    ), '', '4'),
                ), '4', '', 'g-lg-5'),
            )),
        )),
        $el('section', 'py-5 border-top', lang('Frequently Asked Questions'), array(
            $container(array(
                $shelf_header(lang('Questions'), lang('Frequently asked questions')),
                $row(array(
                    $col(array(
                        $el('div', 'accordion', lang('FAQ'), array(
                            $faq(11, lang('Can you order a book you do not have?'), lang('Yes. Write the title from the contact page or ask at the counter; most books arrive within three days, and we tell you when yours is here.'), lang('special order, order a book, out of stock, not on the shelf'), 'bk-help-faq'),
                            $faq(12, lang('How do I reserve a seat at an event?'), lang('Press Reserve a seat beside the event on the events page, or write to us with the event and how many seats you need. Seats are free.'), lang('events, reservation, seat, reading night, workshop'), 'bk-help-faq'),
                            $faq(13, lang('Do you sell gift cards?'), lang('Yes. A gift card is sent by e-mail with its code on the day you choose, and can be used for anything in the shop, online or at the counter.'), lang('gift card, voucher, present'), 'bk-help-faq'),
                            $faq(14, lang('Where do I find your answer to my message?'), lang('In your inbox: sign in and open Inbox from the menu under your name. Every reply is on the conversation page, and you can write back there.'), lang('inbox, reply, answer, conversation'), 'bk-help-faq'),
                        ), array('id' => 'bk-help-faq')),
                    ), '', '9'),
                ), '', 'center'),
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
            ), $mail_style('max-width:600px;margin:0 auto;background:#ffffff;border:1px solid #e7e2d6;border-radius:10px;overflow:hidden')),
        ), array('_attrs' => array($attr('data-bs-theme', 'light'), $attr('style', 'background:#f6f2e9;padding:24px 12px;font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,Helvetica,Arial,sans-serif;font-size:15px;line-height:1.6;color:#1f2a1c')))),
    ));
};
$mail_heading = function ($text) use ($heading, $attr) {
    return $heading('h1', $text, 'h4 fw-bold mb-3', array('_attrs' => array($attr('style', 'font-size:22px;font-weight:700;margin:0 0 16px;color:#1f2a1c'))));
};
$mail_para = function ($text, $class = 'mb-3', $style = 'margin:0 0 16px') use ($para, $attr) {
    return $para($text, $class, array('_attrs' => array($attr('style', $style))));
};
$mail_button = function ($text, $href, $extra = array()) use ($el, $link, $mail_style, $attr) {
    return $el('p', 'my-4', lang('Button'), array(
        $link($text, $href, 'btn btn-primary px-4', array($attr('style',
            'display:inline-block;padding:10px 22px;border-radius:6px;font-weight:600;text-decoration:none;'
            . 'background-color:#3f6212;background-color:var(--bs-primary,#3f6212);color:#ffffff;color:var(--pg-on-primary,#ffffff)')), $extra),
    ), $mail_style('margin:24px 0'));
};
$mail_line = function ($label, $values) use ($el, $span, $mail_style, $attr) {
    return $el('p', 'pg-hide-if-empty mb-1', lang('Line'), array(
        $span($label . ': ', 'text-body-secondary', lang('Label'), array('_attrs' => array($attr('style', 'color:#6b6a5e')))),
        $el('span', 'pg-field-value fw-semibold', lang('Value'), $values),
    ), $mail_style('margin:0 0 4px'));
};
$mail_box = function ($children, $name) use ($el, $mail_style) {
    return $el('div', 'bg-body-tertiary rounded-3 p-3 my-3', $name, $children,
        $mail_style('background:#f6f2e9;border-radius:8px;padding:16px;margin:16px 0'));
};
$mail_greeting = function () use ($el, $span, $bind, $mail_style) {
    return $el('p', 'mb-3', lang('Greeting'), array(
        $span(lang('Hello') . ' ', '', lang('Text')),
        $span(lang('Jane'), '', lang('First Name'), $bind('first_name')),
    ), $mail_style('margin:0 0 16px'));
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
                    $span(lang('Jane Cooper'), 'fw-semibold', lang('Name'), array_merge($bind('__comment_name'), $mail_style('font-weight:600;color:#1f2a1c'))),
                    $span('·', '', lang('Separator'), array('_attrs' => array($attr('aria-hidden', 'true'), $attr('style', 'color:#6b6a5e;margin:0 6px')))),
                    $span(lang('Date'), 'text-body-secondary', lang('Date'), array_merge($bind('__comment_date'), $mail_style('color:#6b6a5e'))),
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
                    $mail_style('margin:0 0 12px;padding:0 0 0 12px;border-left:3px solid #e7e2d6;color:#6b6a5e'))),
                $el('div', '', lang('Message'), array(), array('text' => lang('Comment text'), '_bindings' => array('text' => '__comment_message_html'))),
                $el('p', 'small mt-2 mb-0', lang('Attachment'), array(
                    $link('file.pdf', '#', '', array($attr('style', 'color:#3f6212;color:var(--bs-link-color,#3f6212)')),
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
        $mail_heading(lang('Welcome to the bookshop letter')),
        $mail_para(lang('Thank you for subscribing. Once a month you hear about new books, the staff picks and the events before the seats are gone.')),
        $mail_para(lang('Changed your mind? Every e-mail we send has a link to unsubscribe.'), 'small text-body-secondary mb-3'),
        $mail_button(lang('See the staff picks'), '{{page:home}}'),
    )),
));
// The book club's welcome, sent to a new member.
$pages[] = array_merge($mail_settings, array(
    'key'   => 'email_club',
    'name'  => lang('email-book-club-welcome'),
    'title' => lang('Book Club Welcome E-mail'),
    'tree'  => $mail_page(array($widget('email_club'))),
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
// $flag shows the link only while that widget flag is on.
$account_link = function ($icon_name, $text, $href, $token = '', $flag = '') use ($el, $icon, $span) {
    $extra = array('href' => $href);
    if ($token !== '') $extra['_bindings'] = array('href' => $token);
    if ($flag !== '') $extra['_bindings']['eo_visible_if'] = $flag;
    return $el('a', 'list-group-item list-group-item-action d-flex align-items-center gap-2', lang('Menu Item'), array(
        $icon($icon_name, 'text-primary'),
        $span($text, '', lang('Link Text')),
    ), $extra);
};

$widgets = array(

    // The account bar's view of the session.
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
                $link(lang('Log In'), '#', 'btn btn-sm btn-link link-body-emphasis text-decoration-none text-nowrap', array(), array('_bindings' => array('href' => '__login_url'))),
                $link(lang('Sign Up'), '#', 'btn btn-sm btn-outline-primary text-nowrap', array(), array('_bindings' => array('href' => '__register_url'))),
            ), $show_when('is_signed_out')),
            $el('div', 'dropdown', lang('Signed In'), array(
                $el('button', 'btn btn-link d-flex align-items-center gap-2 p-0 border-0 link-body-emphasis text-decoration-none text-nowrap dropdown-toggle', lang('Account Button'), array(
                    $image('https://placehold.co/64x64/f1f5f9/334155?text=JC', lang('Jane Cooper'), 'rounded-circle object-fit-cover',
                        array('width' => '24', 'height' => '24', '_bindings' => array('src' => '__user_avatar_url', 'alt' => '__user_name'))),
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

    // The home page's three shelves, each in its own layout.
    'home_picks'       => $picks_listing(),
    'home_bestsellers' => $home_listing('books', $card_bestseller, 4),
    'home_new'         => $home_listing('notebooks', $card_new, 4),
    'home_stationery'  => $home_listing('pens', $card_compact, 6),

    // The shop: the bookshop's categories open in place; the filters
    // (price, in stock, the products' attributes) sit in the side panel.
    'shop_catalog' => array(
        'page'     => 'shop',
        'requires' => 'ecommerce',
        'slug'     => lang('catalog'),
        'config'   => array(
            'regionType'               => 'catalog_listing',
            'product_group_id'         => '{{product_group:bookshop}}',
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
            'cart_section_label'          => lang('Your basket'),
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
            $icon('bi-envelope-open', 'fs-1 text-primary d-block mb-2'),
            $heading('h2', lang('The bookshop letter'), 'h4 fw-bold mb-2'),
            $para(lang('Leave your e-mail address; we write once a month, when the new books are in.'), 'text-body-secondary mb-4'),
            $newsletter_line('bk-newsletter-email'),
            $consent('bk-newsletter-consent'),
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
                    $el('div', 'rounded-4 border border-2 p-4 p-lg-5', lang('Newsletter Band'), array(
                        $row(array(
                            $col(array(
                                $el('div', 'd-flex align-items-start gap-3', lang('Text'), array(
                                    $icon('bi-envelope-open', 'fs-1 lh-1 text-primary'),
                                    $el('div', '', lang('Words'), array(
                                        $heading('h2', lang('The bookshop letter'), 'h4 fw-bold mb-1'),
                                        $para(lang('New books, events and staff picks, once a month. Unsubscribe whenever you like.'), 'text-body-secondary mb-0'),
                                    )),
                                )),
                            ), '', '5'),
                            $col(array(
                                $newsletter_line('bk-band-email'),
                                $consent('bk-band-consent'),
                                $captcha(),
                            ), '', '7'),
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
                $col(array($field('bk-contact-first-name', lang('First Name'), $input('bk-contact-first-name', 'text', 'first_name', 'given-name', true, array('contact_field' => 'first_name')))), '6'),
                $col(array($field('bk-contact-last-name', lang('Last Name'), $input('bk-contact-last-name', 'text', 'last_name', 'family-name', false, array('contact_field' => 'last_name')))), '6'),
                $col(array($field('bk-contact-email', lang('Email'), $input('bk-contact-email', 'email', 'email', 'email', true, array('contact_field' => 'email_address')))), '6'),
                $col(array($field('bk-contact-phone', lang('Phone'), $input('bk-contact-phone', 'tel', 'phone', 'tel', false))), '6'),
            ), '3'),
            $field('bk-contact-topic', lang('What is it about?'), $select('bk-contact-topic', 'topic', lang('Choose a topic…'), array(
                lang('A question about an order'),
                lang('Reserving a seat at an event'),
                lang('Ordering a book you do not have'),
                lang('Something else'),
            ), true, array('url_param' => 'topic'))),
            $field('bk-contact-message', lang('Your Message'), $textarea('bk-contact-message', 'message', 6, true, array('url_param' => 'event'))),
            $captcha(),
            $submit(lang('Send Message')),
            $loop(array()),
        )),
    ),

    // The book club: the fields are the page's form.
    'club_form' => array(
        'page'   => 'book_club',
        'slug'   => 'form',
        'config' => array('regionType' => 'custom_form', 'form_source' => 'page'),
        'tree'   => $widget_root(array(
            $row(array(
                $col(array($field('bk-club-first-name', lang('First Name'), $input('bk-club-first-name', 'text', 'first_name', 'given-name', true, array('contact_field' => 'first_name')))), '6'),
                $col(array($field('bk-club-last-name', lang('Last Name'), $input('bk-club-last-name', 'text', 'last_name', 'family-name', false, array('contact_field' => 'last_name')))), '6'),
                $col(array($field('bk-club-email', lang('Email'), $input('bk-club-email', 'email', 'email', 'email', true, array('contact_field' => 'email_address')))), '6'),
                $col(array($field('bk-club-group', lang('Group'), $select('bk-club-group', 'club_group', lang('Choose a group…'), array(
                    lang('Thursday evenings, in the shop'),
                    lang('Saturday mornings, in the shop'),
                    lang('Online, on a video call'),
                )))), '6'),
            ), '3'),
            $field('bk-club-reading', lang('What have you enjoyed reading lately?'), $textarea('bk-club-reading', 'favourite_books', 3, false)),
            $captcha(),
            $submit(lang('Join the club')),
            $loop(array()),
        )),
    ),

    // The bookshop's rating and newest reviews on Google, a section of the
    // home page after the events. The widget draws nothing until a Places
    // key and the bookshop's Place ID are saved, and this layout shows only
    // while Google returns reviews. Google asks for each review's author and
    // its link, and for "Google Maps" beside what is shown without a map.
    'google_reviews' => array(
        'page'   => 'home',
        'slug'   => lang('google-reviews'),
        'config' => array('regionType' => 'google_reviews'),
        'tree'   => $widget_root(array(
            $el('section', 'py-5 border-bottom', lang('Google Reviews'), array(
                $container(array(
                    $el('div', 'd-flex flex-wrap align-items-end justify-content-between gap-2 pb-3 mb-4 border-bottom', lang('Section Header'), array(
                        $el('div', '', lang('Section Title'), array(
                            $para(lang('What readers say'), 'small text-uppercase fw-semibold text-primary mb-1'),
                            $heading('h2', lang('Reviews on Google'), 'h3 fw-bold mb-0'),
                        )),
                        $el('p', 'd-flex align-items-center gap-2 mb-0', lang('Rating'), array(
                            $icon('bi-star-fill', 'text-primary'),
                            $span('4.9', 'fs-5 fw-bold', lang('Average Rating'), $bind('__place_rating')),
                            $el('span', 'small text-body-secondary', lang('Number of ratings'), array(
                                $span('120', '', lang('Number'), $bind('__place_review_count')),
                                $span(' ' . lang('ratings'), '', lang('Label')),
                            )),
                        )),
                    )),
                    $row(array($loop(array($col(array(
                        $el('article', 'card h-100 border-0 shadow-sm', lang('Review'), array(
                            $el('div', 'card-body d-flex flex-column', lang('Card Body'), array(
                                $el('p', 'small mb-2', lang('Review rating'), array(
                                    $icon('bi-star-fill', 'text-primary'),
                                    $span('5', 'ms-1 fw-semibold', lang('Rating'), $bind('__review_rating')),
                                    $span('/5', 'text-body-secondary', lang('Out of')),
                                )),
                                $el('p', 'fst-italic mb-4', lang('Review text'), array(), array('text' => lang('Review text'),
                                    '_bindings' => array('text' => '__review_text', 'eo_visible_if' => 'review_has_text'))),
                                $el('div', 'd-flex align-items-center gap-2 mt-auto', lang('Author'), array(
                                    $image('', '', 'rounded-circle flex-shrink-0 object-fit-cover', array('width' => '40', 'height' => '40',
                                        '_attrs' => array($attr('referrerpolicy', 'no-referrer')),
                                        '_bindings' => array('src' => '__review_author_photo', 'eo_visible_if' => 'review_has_photo'))),
                                    $el('div', 'small', lang('Name and time'), array(
                                        $link(lang('Author name'), '#', 'd-block fw-semibold link-body-emphasis text-decoration-none', array(),
                                            array('target' => '_blank', 'rel' => 'noopener', '_bindings' => array('href' => '__review_author_url', 'text' => '__review_author_name'))),
                                        $span(lang('2 weeks ago'), 'text-body-secondary', lang('When'), $bind('__review_relative_time')),
                                    )),
                                )),
                                $el('p', 'small mt-3 mb-0', lang('More Link'), array(
                                    $link(lang('Read on Google Maps'), '#', 'link-primary link-offset-2', array(),
                                        array('target' => '_blank', 'rel' => 'noopener', '_bindings' => array('href' => '__review_url'))),
                                )),
                            )),
                        )),
                    ), '6', '4')))), '4'),
                    $el('div', 'd-flex flex-wrap justify-content-between align-items-center gap-2 mt-4 small', lang('Attribution'), array(
                        $link(lang('See all reviews on Google Maps'), '#', 'fw-semibold link-primary text-decoration-none', array(),
                            array('target' => '_blank', 'rel' => 'noopener', '_bindings' => array('href' => '__place_maps_url'))),
                        $span('Google Maps', 'text-body-secondary notranslate', lang('Google attribution'),
                            array('_attrs' => array($attr('translate', 'no')), '_bindings' => array('text' => '__google_attribution'))),
                    )),
                )),
            ), $show_when('has_reviews')),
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

    // The home page's next three events.
    'home_events' => array(
        'page'   => 'home',
        'slug'   => lang('coming-events'),
        'config' => array(
            'regionType'          => 'form_list_view',
            'custom_form_page_id' => '{{tab:event_new}}',
            'items_per_page'      => 3,
            'max_results'         => 3,
            'order_by_field'      => 'event_date',
            'order_by_direction'  => 'ASC',
            'filters'             => array(
                array('field' => 'event_date', 'operator' => 'is greater than or equal to', 'value' => '', 'dynamic_value' => 'current date'),
            ),
            'empty_message'       => lang('No events planned right now. Subscribe to the bookshop letter to hear about the next ones.'),
        ),
        'tree'   => $widget_root(array(
            $row(array($loop(array($event_card()))), '4'),
        )),
    ),

    // The events page: every event from today on, the nearest first.
    'events_list' => array(
        'page'   => 'events',
        'slug'   => lang('form-list'),
        'config' => array(
            'regionType'          => 'form_list_view',
            'custom_form_page_id' => '{{tab:event_new}}',
            'items_per_page'      => 20,
            'order_by_field'      => 'event_date',
            'order_by_direction'  => 'ASC',
            'filters'             => array(
                array('field' => 'event_date', 'operator' => 'is greater than or equal to', 'value' => '', 'dynamic_value' => 'current date'),
            ),
            'empty_message'       => lang('No events planned right now. Subscribe to the bookshop letter to hear about the next ones.'),
        ),
        'tree'   => $widget_root(array(
            $el('div', 'list-group', lang('List'), array($loop(array($event_row())))),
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
                            $heading('h2', lang('Post not found'), 'h3 fw-bold mt-3'),
                            $para(lang('This post could not be found. It may have been removed.'), 'text-body-secondary mb-4', $bind('not_found')),
                            $link(lang('Back to the blog'), '{{page:blog}}', 'btn btn-primary px-4'),
                        ), $show_when('record_not_found')),
                        $el('article', '', lang('Post'), array(
                            $el('div', 'd-flex flex-wrap align-items-center justify-content-between gap-2 mb-3', lang('Toolbar'), array(
                                $el('a', 'd-inline-flex align-items-center gap-1 small fw-semibold link-primary text-decoration-none', lang('Link'), array(
                                    $icon('bi-arrow-left'),
                                    $span(lang('All posts'), '', lang('Link Text')),
                                ), array('href' => '{{page:blog}}')),
                                $edit_button(),
                            )),
                            $heading('h1', lang('Five books for a long weekend'), 'display-6 fw-bold mb-3', $bind('title')),
                            $el('p', 'd-flex flex-wrap align-items-center gap-2 small text-body-secondary pb-3 mb-4 border-bottom', lang('Post Details'), array(
                                $icon('bi-calendar3'),
                                $span(lang('Date'), '', lang('Date'), $bind('submitted_date_and_time')),
                                // The author line leaves when the record has no contact name.
                                $el('span', 'pg-hide-if-empty d-inline-flex align-items-center gap-2 ms-2', lang('Author'), array(
                                    $icon('bi-person'),
                                    $span(lang('Jane Cooper'), 'pg-field-value', lang('Value'), $bind('submitter_name')),
                                )),
                            )),
                            $ai_summary(),
                            $optional_image('cover_image', 'title', 'rounded-4 object-fit-cover', 'ratio ratio-16x9 mb-4',
                                'https://picsum.photos/seed/pinegrap-bookshop-post/1200/675', lang('Cover Image')),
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
            $field('bk-post-title', lang('Title'), pg_cf_with_role($input('bk-post-title', 'text', 'title', 'off'), 'title')),
            $field('bk-post-summary', lang('Summary'), pg_cf_with_role($textarea('bk-post-summary', 'summary', 3), 'description')),
            $field('bk-post-cover', lang('Cover Image'), pg_cf_with_role($file('bk-post-cover', 'cover_image', 'public'), 'media')),
            $field('bk-post-content', lang('Content'), $textarea('bk-post-content', 'content', 14, true, array('wysiwyg' => true))),
            $submit(lang('Publish')),
            $loop(array()),
        )),
    ),

    // The staff page's events form: one event. The time is free text, as the
    // events page prints it.
    'event_form' => array(
        'page'   => 'event_new',
        'slug'   => 'form',
        'config' => array('regionType' => 'custom_form', 'form_source' => 'page'),
        'tree'   => $widget_root(array(
            $field('bk-event-title', lang('Title'), pg_cf_with_role($input('bk-event-title', 'text', 'title', 'off'), 'title')),
            $row(array(
                $col(array($field('bk-event-date', lang('Date'), $input('bk-event-date', 'date', 'event_date', 'off'))), '6'),
                $col(array($field('bk-event-time', lang('Starts at'), $input('bk-event-time', 'text', 'event_time', 'off'))), '6'),
                $col(array($field('bk-event-kind', lang('Kind'), $select('bk-event-kind', 'kind', lang('Choose…'), $event_kinds))), '6'),
                $col(array($field('bk-event-place', lang('Place'), $input('bk-event-place', 'text', 'place', 'off'))), '6'),
            ), '3'),
            $field('bk-event-summary', lang('Summary'), pg_cf_with_role($textarea('bk-event-summary', 'summary', 3), 'description')),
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
                $col(array($field('bk-staff-name', lang('Full Name'), $input('bk-staff-name', 'text', 'full_name', 'off'))), '6'),
                $col(array($field('bk-staff-title', lang('Job Title'), $input('bk-staff-title', 'text', 'job_title', 'off'))), '6'),
                $col(array($field('bk-staff-department', lang('Department'), $input('bk-staff-department', 'text', 'department', 'off', false))), '6'),
                $col(array($field('bk-staff-photo', lang('Photo'), $file('bk-staff-photo', 'photo', 'public'))), '6'),
                $col(array($field('bk-staff-email', lang('Email'), $input('bk-staff-email', 'email', 'email', 'off', false))), '6'),
                $col(array($field('bk-staff-phone', lang('Phone'), $input('bk-staff-phone', 'tel', 'phone', 'off', false))), '6'),
            ), '3'),
            $field('bk-staff-bio', lang('A few words'), $textarea('bk-staff-bio', 'bio', 3, false)),
            $submit(lang('Add')),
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
                    $el('div', 'd-flex align-items-start gap-3 h-100 p-4 rounded-4 bg-body-tertiary', lang('Person Card'), array(
                        $optional_image('photo', 'full_name', 'rounded-circle object-fit-cover', 'flex-shrink-0',
                            'https://picsum.photos/seed/pinegrap-bookshop-person/128/128', lang('Photo'), array('width' => '64', 'height' => '64')),
                        $el('div', 'min-w-0', lang('Details'), array(
                            $heading('h2', lang('Jane Cooper'), 'h6 fw-bold mb-0', $bind('full_name')),
                            $para(lang('Customer Support'), 'small text-primary fw-semibold mb-2', $bind('job_title')),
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
                ), '6', '4'),
            ))), '4'),
        )),
    ),

    // The inbox: conversations the member started (a signed-in submission
    // of the contact form), or is watching; the staff see them all. The
    // contact form's subject is its topic.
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
            $el('div', 'list-group', lang('Conversation List'), array(
                $loop(array(
                    $el('a', 'list-group-item list-group-item-action py-3', lang('Conversation'), array(
                        $el('div', 'd-flex w-100 justify-content-between gap-3', lang('Top Line'), array(
                            $span(lang('Reserving a seat at an event'), 'fw-semibold text-truncate', lang('Subject'), $bind('topic')),
                            $span(lang('Date'), 'small text-body-secondary text-nowrap', lang('Date'), $bind('submitted_date_and_time')),
                        )),
                        $el('div', 'd-flex align-items-center gap-2 small text-body-secondary mt-1', lang('Replies'), array(
                            $icon('bi-chat-left-text'),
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
                            $heading('h2', lang('Conversation not found'), 'h3 fw-bold mt-3'),
                            $para(lang('This conversation could not be found, or it is not yours to read.'), 'text-body-secondary mb-4', $bind('not_found')),
                            $link(lang('Back to the inbox'), '{{page:inbox}}', 'btn btn-primary px-4'),
                        ), $show_when('record_not_found')),
                        $el('div', '', lang('Conversation'), array(
                            $el('div', 'alert alert-success d-flex gap-2', lang('Sent Notice'), array(
                                $icon('bi-check-circle', 'mt-1'),
                                $span(lang('Thank you, your message has reached us. Our answers appear on this page and in your inbox, and you can write back below.'), '', lang('Text')),
                            ), array_merge(array('_attrs' => array($attr('role', 'status'))), $show_when('submitted_this_session'))),
                            $el('div', 'alert alert-secondary', lang('New Account'), array(
                                $el('p', 'fw-semibold mb-2', lang('Title'), array(), array('text' => lang('We opened an account for you'))),
                                $el('p', 'mb-1', lang('Sign-in Email'), array(
                                    $span(lang('Email') . ': ', '', lang('Label')),
                                    $span('sample@example.com', 'fw-semibold', lang('Value'), $bind('__new_account_email')),
                                )),
                                // The single-use set password link, for the person who sent the form
                                // while it is live; the sentence below covers a used or expired link.
                                $link(lang('Set your password'), '#', 'btn btn-sm btn-primary', array(),
                                    array('_bindings' => array('href' => '__new_account_set_password_url', 'eo_visible_if' => 'has_set_password_link'))),
                                $para(lang('You can set a password with "Forgot password" on the sign-in page.'), 'small mt-2 mb-0'),
                            ), $show_when('has_new_account')),
                            $el('div', 'd-flex flex-wrap align-items-center justify-content-between gap-2 mb-3', lang('Toolbar'), array(
                                $el('a', 'd-inline-flex align-items-center gap-1 small fw-semibold link-primary text-decoration-none', lang('Link'), array(
                                    $icon('bi-arrow-left'),
                                    $span(lang('Inbox'), '', lang('Link Text')),
                                ), array('href' => '{{page:inbox}}')),
                                $edit_button(),
                            )),
                            $heading('h1', lang('Reserving a seat at an event'), 'h3 fw-bold mb-1', $bind('topic')),
                            $el('p', 'd-flex flex-wrap align-items-center gap-2 small text-body-secondary mb-4', lang('Conversation Details'), array(
                                $icon('bi-calendar3'),
                                $span(lang('Date'), '', lang('Date'), $bind('submitted_date_and_time')),
                                $icon('bi-hash', 'ms-2'),
                                $span('ABC123', '', lang('Reference Code'), $bind('reference_code')),
                            )),
                            $el('div', 'p-4 rounded-4 bg-body-tertiary', lang('First Message'), array(
                                $el('p', 'd-flex align-items-center gap-2 fw-semibold mb-2', lang('Sender'), array(
                                    $icon('bi-person-circle', 'fs-5 text-primary'),
                                    $span(lang('Jane'), '', lang('First Name'), $bind('first_name')),
                                    $span(lang('Cooper'), '', lang('Last Name'), $bind('last_name')),
                                )),
                                $el('div', 'small mb-3', lang('Contact Details'), array(
                                    $el('p', 'pg-hide-if-empty mb-1', lang('Email'), array($span(lang('Email') . ': ', 'text-body-secondary', lang('Label')), $span('jane.cooper@example.com', 'pg-field-value text-break', lang('Email'), $bind('email')))),
                                    $el('p', 'pg-hide-if-empty mb-1', lang('Phone'), array($span(lang('Phone') . ': ', 'text-body-secondary', lang('Label')), $span('+90 555 000 00 00', 'pg-field-value', lang('Phone'), $bind('phone')))),
                                )),
                                $el('div', 'lh-lg', lang('Message'), array(), array_merge(
                                    array('text' => lang('Hello, I would like two seats for the reading night on Thursday.')), $bind('message'))),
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

    // The member's account: who is signed in and the way to each account
    // page on the left, the orders on the right.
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
                $row(array(
                    $col(array(
                        $el('div', 'p-4 rounded-4 bg-body-tertiary mb-3', lang('Account Card'), array(
                            $para(lang('Welcome back'), 'small text-body-secondary mb-1'),
                            $heading('h1', lang('Jane Cooper'), 'h4 fw-bold mb-1', $bind('__display_name')),
                            $para(lang('jane.cooper@example.com'), 'small text-body-secondary mb-3', $bind('email_address')),
                            $link(lang('Log out'), '#', 'btn btn-sm btn-outline-secondary', array(), array('_bindings' => array('href' => '__logout_url'))),
                        )),
                        $el('nav', 'list-group', lang('Account Menu'), array(
                            $account_link('bi-inbox', lang('Inbox'), '{{page:inbox}}'),
                            $account_link('bi-person-vcard', lang('My Profile'), '#', '__profile_url'),
                            $account_link('bi-journal-bookmark', lang('Address Book'), '#', '__address_book_url'),
                            $account_link('bi-heart', lang('Favourites'), '#', '__my_account_wishlist_url'),
                            $account_link('bi-shield-lock', lang('Change Password'), '#', '__change_password_url'),
                            $account_link('bi-envelope-paper', lang('Email Preferences'), '#', '__email_preferences_url'),
                            $account_link('bi-people', lang('Book Club'), '{{page:book_club}}'),
                            $account_link('bi-person-lines-fill', lang('Staff Directory'), '{{page:staff_directory}}'),
                            $account_link('bi-basket', lang('Continue Shopping'), '{{page:shop}}'),
                            // Drawn only for the members the staff area's private folder lets in.
                            $account_link('bi-person-badge', lang('Staff Area'), '#', '__staff_url', 'is_staff'),
                        ), array('_attrs' => array($attr('aria-label', lang('My Account'))))),
                    ), '', '4'),
                    $col(array(
                        $heading('h2', lang('My Orders'), 'h5 fw-bold mb-3', $show_when('has_orders')),
                        $el('div', '', lang('Order History'), array(), array('_bindings' => array('section' => 'order_history'))),
                    ), '', '8'),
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
                $mail_para(lang('Opened in the browser where you signed up, the link confirms your address and nothing else changes.'), 'small text-body-secondary mb-3', 'font-size:13px;color:#6b6a5e;margin:0 0 16px'),
                $mail_para(lang('Opened anywhere else, it asks you for a new password, signs out every device and removes the passkeys, two-step sign-in and connected sign-in providers of the account.'), 'small text-body-secondary mb-3', 'font-size:13px;color:#6b6a5e;margin:0 0 16px'),
            ), $show_when('can_confirm_address')),
            $mail_para(lang('Happy reading!'), 'small text-body-secondary mb-0', 'font-size:13px;color:#6b6a5e;margin:0'),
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
            $mail_para(lang('The link works for 24 hours. If you did not ask for it, ignore this e-mail; your password stays the same.'), 'small text-body-secondary mb-0', 'font-size:13px;color:#6b6a5e;margin:0'),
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
    // The support center's search: the whole site for ?query=, ten results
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
            'product_group_id'       => '{{product_group:bookshop}}',
            'catalog_detail_page_id' => '{{tab:product}}',
        ),
        'tree'   => $widget_root(array(
            $el('form', 'mb-4', lang('Search Form'), array(
                $el('div', 'input-group input-group-lg', lang('Search Box'), array(
                    $el('input', 'form-control', '', array(), array(
                        '_attrs'    => array($attr('type', 'search'), $attr('placeholder', lang('Search the site…')), $attr('aria-label', lang('Search the site'))),
                        '_bindings' => array('value' => 'search_query'),
                    )),
                    $el('button', 'btn btn-primary px-4', lang('Search Button'), array($icon('bi-search')), array(
                        '_attrs'    => array($attr('type', 'submit'), $attr('aria-label', lang('Search'))),
                        '_bindings' => array('action' => 'submit_search'),
                    )),
                )),
            ), array('_bindings' => array('action' => 'search_form'))),
            $para(lang('Results heading'), 'fw-semibold pb-3 mb-0 border-bottom', $bind('__results_heading')),
            $el('div', '', lang('Results'), array(
                $loop(array(
                    $el('article', 'py-3 border-bottom position-relative', lang('Result Row'), array(
                        $span(lang('Page'), 'badge bg-secondary-subtle text-secondary-emphasis mb-2', lang('Result Type'), $bind('__result_type_label')),
                        $el('h2', 'h5 fw-bold mb-1 position-static', lang('Result Title'), array(
                            $link(lang('Title'), '#', 'stretched-link link-body-emphasis text-decoration-none', array(),
                                array('_bindings' => array('href' => '__result_url', 'text' => '__result_title'))),
                        )),
                        $para(lang('Shipping and returns'), 'small fw-semibold text-primary mb-1', array_merge(array('customName' => lang('Result Section')), $bind('__result_section'))),
                        $para(lang('Excerpt'), 'small text-body-secondary mb-1', $bind('__result_excerpt')),
                        $para(lang('Price'), 'fw-semibold mb-0', $bind('__result_price')),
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
                    $span(' ', '', lang('Text')),
                    $span(lang('Cooper'), '', lang('Last Name'), $bind('last_name')),
                )),
                $mail_line(lang('Email'), array($span('jane.cooper@example.com', '', lang('Email'), $bind('email')))),
                $mail_line(lang('Phone'), array($span('+90 555 000 00 00', '', lang('Phone'), $bind('phone')))),
                $mail_line(lang('Subject'), array($span(lang('Reserving a seat at an event'), '', lang('Subject'), $bind('topic')))),
            ), lang('Sender')),
            $el('div', 'lh-lg', lang('Message'), array(), array_merge(
                array('text' => lang('Hello, I would like two seats for the reading night on Thursday.')), $bind('message'))),
            $mail_button(lang('Open the conversation'), '{{page:conversation}}?r=^^reference_code^^'),
            $el('p', 'small text-body-secondary mt-4 mb-0', lang('Reference'), array(
                $span(lang('Reference Code') . ': ', '', lang('Label')),
                $span('ABC123', '', lang('Reference Code'), $bind('reference_code')),
            ), $mail_style('font-size:13px;color:#6b6a5e;margin:24px 0 0')),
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
            $mail_greeting(),
            $mail_para(lang('Thank you for writing to us. Our answer will be on the conversation page and in your inbox, and we will let you know by e-mail when it is there.')),
            $mail_box(array(
                $el('p', 'fw-semibold mb-2', lang('Subject'), array(), array_merge(
                    array('text' => lang('Reserving a seat at an event'), '_attrs' => array($attr('style', 'font-weight:600;margin:0 0 8px'))), $bind('topic'))),
                $el('div', 'lh-lg', lang('Message'), array(), array_merge(
                    array('text' => lang('Hello, I would like two seats for the reading night on Thursday.')), $bind('message'))),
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
            ), array_merge($mail_style('border-top:1px solid #e7e2d6;padding-top:16px'), $show_when('has_new_account'))),
        )),
    ),
    'email_club' => array(
        'page'   => 'email_club',
        'slug'   => lang('form-detail'),
        'config' => array(
            'regionType'          => 'form_item_view',
            'custom_form_page_id' => '{{tab:book_club}}',
            'access_control'      => 'public',
            'not_found_message'   => lang('The sign-up could not be found.'),
        ),
        'tree'   => $widget_root(array(
            $mail_heading(lang('Welcome to the book club')),
            $mail_greeting(),
            $mail_para(lang('Thank you for joining. Your place is saved; here is what happens next.')),
            $mail_box(array(
                $mail_line(lang('Your group'), array($span(lang('Thursday evenings, in the shop'), '', lang('Group'), $bind('club_group')))),
                $mail_line(lang('This month\'s pick'), array($span(lang('The Lighthouse Year by Jane Cooper'), '', lang('Text')))),
                $mail_line(lang('Meetings'), array($span(lang('Thursday evenings at 19:00; the next date is on our events page'), '', lang('Date')))),
            ), lang('Details')),
            $mail_para(lang('Pick up the book at the counter, with 10% off as a member, and come along on the evening. We send a reminder a week before.')),
            $mail_button(lang('See this month\'s pick'), '{{page:book_club}}'),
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
                $span(lang('Order Number') . ': ', 'text-body-secondary', lang('Label')),
                $span('PG-12345', 'fw-semibold', lang('Order Number'), $bind('__order_no')),
                $span(' · ', 'text-body-secondary', lang('Text')),
                $span('27.09.2026', '', lang('Date'), $bind('__order_date')),
            ), $mail_style('margin:0 0 16px')),
            $el('table', 'table align-middle mb-3', lang('Order Items'), array(
                $el('tbody', '', lang('Rows'), array(
                    $loop(array(
                        $el('tr', '', lang('Row'), array(
                            $el('td', 'ps-0', lang('Product'), array(
                                $span(lang('Hardback Novel'), 'fw-semibold', lang('Product Name'), $bind('__item_short_description')),
                                $span(' × ', 'text-body-secondary', lang('Text')),
                                $span('1', '', lang('Quantity'), $bind('__item_qty')),
                                pg_sw_order_event_lines(true),
                            ), $mail_style('padding:8px 0;border-bottom:1px solid #e7e2d6')),
                            $el('td', 'pe-0 text-end', lang('Total'), array(
                                $span(lang('$24.00'), '', lang('Amount'), $bind('__item_total')),
                            ), $mail_style('padding:8px 0;border-bottom:1px solid #e7e2d6;text-align:right')),
                        )),
                    )),
                )),
            ), $mail_style('width:100%;border-collapse:collapse;margin:0 0 16px')),
            $el('table', 'table table-sm mb-4', lang('Totals'), array(
                $el('tbody', '', lang('Rows'), array(
                    $el('tr', '', lang('Subtotal'), array(
                        $el('td', 'ps-0 text-body-secondary', lang('Label'), array($span(lang('Subtotal'), '', lang('Text')))),
                        $el('td', 'pe-0 text-end', lang('Value'), array($span(lang('$24.00'), '', lang('Amount'), $bind('__order_subtotal'))), $mail_style('text-align:right')),
                    )),
                    $el('tr', '', lang('Discount'), array(
                        $el('td', 'ps-0 text-body-secondary', lang('Label'), array($span(lang('Discount'), '', lang('Text')))),
                        $el('td', 'pe-0 text-end', lang('Value'), array($span(lang('$24.00'), '', lang('Amount'), $bind('__order_discount'))), $mail_style('text-align:right')),
                    ), $show_when('has_discount')),
                    $el('tr', '', lang('Shipping'), array(
                        $el('td', 'ps-0 text-body-secondary', lang('Label'), array($span(lang('Shipping'), '', lang('Text')))),
                        $el('td', 'pe-0 text-end', lang('Value'), array($span(lang('$24.00'), '', lang('Amount'), $bind('__order_shipping'))), $mail_style('text-align:right')),
                    ), $show_when('has_shipping_cost')),
                    $el('tr', '', lang('Tax'), array(
                        $el('td', 'ps-0 text-body-secondary', lang('Label'), array($span(lang('VAT'), '', lang('Text')))),
                        $el('td', 'pe-0 text-end', lang('Value'), array($span(lang('$24.00'), '', lang('Amount'), $bind('__order_tax'))), $mail_style('text-align:right')),
                    ), $show_when('has_tax')),
                    $el('tr', 'fw-bold', lang('Total'), array(
                        $el('td', 'ps-0', lang('Label'), array($span(lang('Total'), '', lang('Text')))),
                        $el('td', 'pe-0 text-end', lang('Value'), array($span(lang('$24.00'), '', lang('Amount'), $bind('__order_total'))), $mail_style('text-align:right;font-weight:700')),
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
// are in includes/design_templates/pinegrap-bookshop/.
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
    'subject' => sprintf(lang('Your %s gift card for the bookshop'), pg_money_placed('^^amount^^', $card_symbol)),
    'body'    => implode("\n\n", array(
        sprintf(lang('Someone thought of you: a %s gift card for the bookshop.'), pg_money_placed('^^amount^^', $card_symbol)),
        lang('From') . ': ^^from_name^^' . "\n" . lang('Message') . ': ^^message^^',
        lang('Your code') . ': ^^code^^',
        lang('Enter the code at the checkout of our online shop, or show it at the counter.'),
    )),
);
$gift_cards = array(
    $product('PGK-5001', 'bk-cards-gift.jpg', lang('Bookshop Gift Card'), lang('A gift card for anything in the shop, sent by e-mail with its code on the day you choose.'), 25, 900,
        array('gift_card' => $card_email, 'new' => true, 'keywords' => lang('gift card, gift, voucher, present, books'))),
    $product('PGK-5002', 'bk-cards-gift.jpg', lang('Book Lover\'s Gift Card'), lang('A larger gift card for a reader\'s birthday, sent by e-mail with its code on the day you choose.'), 50, 1800,
        array('gift_card' => $card_email, 'featured' => true, 'keywords' => lang('gift card, gift, voucher, present, birthday, reader'))),
);
// The three picks of the home page, each on its shelf and in the picks' group.
$pick_journal = $product('PGK-2001', 'bk-notebooks-journal.jpg', lang('Dotted Journal A5'), lang('160 numbered pages of dotted paper that takes ink without bleeding through.'), 18, 649, array('new' => true, 'featured' => true));
$pick_pens = $product('PGK-3004', 'bk-pens-brush.jpg', lang('Brush Pen Set'), lang('Six brush pens with flexible tips, for lettering and loose sketches.'), 19, 699);
$pick_cards = $product('PGK-4002', 'bk-cards-envelope-paper.jpg', lang('Letterpress Card Set'), lang('Five hand-pressed cards on cotton paper, with envelopes.'), 14, 499, array('featured' => true));
$catalog = array(
    'folder'  => 'pinegrap_bookshop_catalog',
    // The Details tab of every product page.
    'details' => array(
        lang('Ready to collect at the counter on the day you order.'),
        lang('Sent within one working day; delivered in 1–3 working days.'),
    ),
    'groups' => array(
        'bookshop' => array(
            'parent'      => 'root',
            'title'       => lang('Bookshop'),
            'description' => lang('Every book, notebook, pen and card in the shop, by category.'),
        ),
        'books' => array(
            'parent' => 'bookshop', 'sort_order' => 1,
            'title' => $categories['books']['title'], 'description' => $categories['books']['text'],
            'image' => 'bk-category-books.jpg',
            'products' => array(
                $product('PGK-1001', 'bk-books-book.jpg', lang('Hardback Novel'), lang('This season\'s most talked-about novel, in a cloth-bound hardback with a ribbon marker.'), 24, 899, array('featured' => true)),
                $product('PGK-1002', 'bk-books-book-half.jpg', lang('Paperback Classic'), lang('A well-loved classic in a light paperback that fits a coat pocket.'), 12, 449),
                $product('PGK-1003', 'bk-books-journal-bookmark.jpg', lang('Poetry Collection'), lang('Short poems for long evenings, from a voice the whole shop has fallen for.'), 16, 599, array('new' => true)),
                $product('PGK-1004', 'bk-books-headphones.jpg', lang('Audiobook Download'), lang('A download code for the unabridged audiobook, read by the author.'), 19, 699, array('new' => true)),
                $product('PGK-1005', 'bk-books-bookmark.jpg', lang('Leather Bookmark'), lang('A bookmark cut from vegetable-tanned leather that softens with every book.'), 8, 299),
            ),
        ),
        'notebooks' => array(
            'parent' => 'bookshop', 'sort_order' => 2,
            'title' => $categories['notebooks']['title'], 'description' => $categories['notebooks']['text'],
            'image' => 'bk-category-notebooks.jpg',
            'products' => array(
                $pick_journal,
                $product('PGK-2002', 'bk-notebooks-journal-text.jpg', lang('Lined Notebook'), lang('A slim lined notebook with a kraft cover, for lists, lectures and letters.'), 9, 329, array('new' => true)),
                $product('PGK-2003', 'bk-notebooks-sticky.jpg', lang('Sticky Notes Pack'), lang('Six pads of sticky notes in soft paper colours.'), 5, 179),
                $product('PGK-2004', 'bk-notebooks-calendar3.jpg', lang('Weekly Planner'), lang('A week on two pages, with room for notes and a ribbon for today.'), 22, 799, array('new' => true)),
                $product('PGK-2005', 'bk-notebooks-journal-richtext.jpg', lang('Reading Journal'), lang('Pages to record every book you read: the date, the quote, what you thought.'), 16, 579),
            ),
        ),
        'pens' => array(
            'parent' => 'bookshop', 'sort_order' => 3,
            'title' => $categories['pens']['title'], 'description' => $categories['pens']['text'],
            'image' => 'bk-category-pens.jpg',
            'products' => array(
                $product('PGK-3001', 'bk-pens-pen.jpg', lang('Fountain Pen'), lang('A steel-nib fountain pen that writes smoothly from the first line, with a converter.'), 45, 1699, array('featured' => true)),
                $product('PGK-3002', 'bk-pens-pencil.jpg', lang('Graphite Pencil Set'), lang('Twelve pencils from 4H to 8B, for writing, sketching and shading.'), 11, 399),
                $product('PGK-3003', 'bk-pens-vector-pen.jpg', lang('Calligraphy Nib Set'), lang('A holder and six nibs for pointed-pen and broad-edge lettering.'), 15, 549, array('new' => true)),
                $pick_pens,
                $product('PGK-3005', 'bk-pens-palette.jpg', lang('Watercolour Pan Set'), lang('Twelve artist-grade half pans in a tin that doubles as a palette.'), 29, 1099, array('new' => true)),
                $product('PGK-3006', 'bk-pens-highlighter.jpg', lang('Pastel Highlighters'), lang('Six soft highlighters that mark the page without hiding the words.'), 7, 249),
            ),
        ),
        'cards' => array(
            'parent' => 'bookshop', 'sort_order' => 4,
            'title' => $categories['cards']['title'], 'description' => $categories['cards']['text'],
            'image' => 'bk-category-cards.jpg',
            'products' => array(
                $product('PGK-4001', 'bk-cards-postcard.jpg', lang('Illustrated Postcards'), lang('A set of ten postcards drawn by local illustrators.'), 6, 219),
                $pick_cards,
                $product('PGK-4004', 'bk-cards-scissors.jpg', lang('Gift Wrap Kit'), lang('Kraft paper, cotton ribbon, tags and a small pair of scissors.'), 12, 429),
                $product('PGK-4005', 'bk-cards-paperclip.jpg', lang('Brass Paper Clips'), lang('A tin of brass paper clips, for letters, receipts and pages to come back to.'), 6, 199),
            ),
        ),
        // Not one of the menu's categories: the gift card band and the
        // footer's shop links show it.
        'gift_cards' => array(
            'parent' => 'bookshop', 'sort_order' => 5,
            'title' => lang('Gift Cards'), 'description' => lang('Gift cards for the bookshop, sent by e-mail with their code.'),
            'image' => 'bk-cards-gift.jpg',
            'products' => $gift_cards,
        ),
        // The picks beside the book of the week on the home page.
        'staff_picks' => array(
            'parent' => 'bookshop', 'sort_order' => 6,
            'title' => lang('Staff picks of the week'), 'description' => lang('What our booksellers are recommending this week.'),
            'image' => 'bk-notebooks-journal.jpg',
            'products' => array($pick_journal, $pick_pens, $pick_cards),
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
    'events' => array(
        lang('Info') => array('reserve-a-seat', lang('reservation, book a seat, tickets, how to reserve')),
    ),
    'book_club' => array(
        lang('How It Works') => array('how-it-works', lang('book club, join, groups, meetings, discount')),
    ),
    'about' => array(
        lang('Our Story') => array('our-story', lang('about us, our story, history, booksellers')),
        lang('Features')  => array('what-we-offer', lang('book recommendations, special orders, workshops')),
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

// ── The template's own rules ────────────────────────────────────────────
// In User Styles, so they hold under any look and palette.
$bookshop_css = implode("\n", array(
    // The header's menu wraps where the visitor's text is large.
    pg_design_template_large_text_nav_css('lg'),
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
    // A pick's description box: the description's last paragraph ends the box.
    '.pbs-words>:last-child{margin-bottom:0}',
));

return array(
    'name'        => lang('Bookshop'),
    'version'     => '1.7.10',
    'framework'   => 'bootstrap5',
    'order'       => 40,
    'icon'        => 'bi-book-half',
    // The picture on the template's card and beside the designs made from
    // it: a bookshop front (pg_design_thumb_svg()).
    'thumb'       => 'bookshop',
    'requires'    => 'ecommerce',
    // Turned on by Publish when they are off (pg_design_template_features()).
    'features'    => array('forms', 'commerce'),
    'description' => lang('A bookshop and stationery store: staff picks, bestsellers, events, Google reviews, gift cards, a blog, the shop with filters, product, cart, checkout and account pages with an inbox, a staff area and a support center that searches the whole site.'),

    // The theme the template is made for; the operator can pick another
    // before opening it, and change it later in the editor.
    'look'        => 'corporate',
    'palette'     => 'forest',
    'palettes'    => array('pine', 'ink-sand', 'forest'),
    'looks'       => array('corporate', 'paper'),

    // What the installer lists on the template's card, after the points
    // every template shares.
    'highlights'  => array(
        lang('A catalog to start from: books, notebooks, pens and cards, with pictures.'),
        lang('An events page and a book club whose sign-up form welcomes each new member by e-mail.'),
        lang('Gift cards on sale, sent by e-mail with their code, and the bookshop\'s Google reviews on the home page once Google Reviews is set up.'),
        lang('A blog with sample posts, an inbox for the conversations with customers and a staff area come ready.'),
        lang('A newsletter form on the pages: every address joins one contact group, ready for e-mail campaigns.'),
    ),

    // Made (or found again) when the template is opened; see _pg_tpl_folders().
    'folders'     => array(
        'root'         => array('name' => 'pinegrap_bookshop', 'access' => 'public'),
        'public'       => array('name' => 'public', 'parent' => 'root', 'access' => 'public'),
        'registration' => array('name' => 'registration', 'parent' => 'root', 'access' => 'registration'),
        'private'      => array('name' => 'private', 'parent' => 'root', 'access' => 'private'),
    ),

    'catalog'        => $catalog,

    'contact_groups' => array(
        'newsletter' => array(
            'name'         => lang('Bookshop Newsletter'),
            'description'  => lang('Our news by e-mail. You can leave this list at any time.'),
            'subscription' => true,
        ),
    ),

    'pages'       => $pages,

    // The sector's own pages, compared beside home by the likeness test
    // (pg_design_template_likeness_pages()).
    'signature_pages' => array('events', 'book_club'),

    'widgets'     => $widgets,

    'shared'      => array(
        'account_bar'  => array('name' => lang('Bookshop Account Bar'), 'tree' => $account_bar_tree()),
        'notice'       => array('name' => lang('Bookshop Notice'), 'tree' => $notice()),
        'header'       => array('name' => lang('Bookshop Header'), 'tree' => $header()),
        'footer'       => array('name' => lang('Bookshop Footer'), 'tree' => $footer()),
        'staff_bar'    => array('name' => lang('Bookshop Staff Bar'), 'tree' => $staff_bar()),
        'gift_band'    => array('name' => lang('Bookshop Gift Card Band'), 'tree' => $gift_band()),
        'email_header' => array('name' => lang('Bookshop E-mail Header'), 'tree' =>
            $el('div', 'px-4 py-3 border-bottom', lang('E-mail Header'), array(
                $link('{{site_name}}', '{{page:home}}', 'fs-5 fw-bold text-decoration-none link-body-emphasis',
                    array($attr('style', 'font-size:18px;font-weight:700;color:#3f6212;text-decoration:none'))),
            ), $mail_style('padding:16px 24px;border-bottom:1px solid #e7e2d6'))),
        'email_footer' => array('name' => lang('Bookshop E-mail Footer'), 'tree' =>
            $el('div', 'px-4 py-3 border-top small text-body-secondary', lang('E-mail Footer'), array(
                $para('© {{year}} {{site_name}}', 'mb-1', array('_attrs' => array($attr('style', 'margin:0 0 4px')))),
                $link(lang('Visit the shop'), '{{page:home}}', 'link-secondary',
                    array($attr('style', 'color:#6b6a5e'))),
            ), $mail_style('padding:16px 24px;border-top:1px solid #e7e2d6;font-size:13px;color:#6b6a5e'))),
    ),

    // The template's own rules in one User Styles entry.
    'assets'      => array(
        'css' => pg_design_template_user_styles(array('bookshop-picks', 'bookshop-excerpt', 'bookshop-readalong'), $bookshop_css),
    ),
);
