<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Design template "Restaurant": one chef-led restaurant. A home page with
 * the featured dishes, the tasting menus, the coming events and what
 * guests say; the menu in one tab per course, one page per dish; the
 * tasting menus, the wine list, the about page with the team, the
 * questions and getting here; a table reservation request the guest
 * follows from their account, with the status and the restaurant's
 * answers; the chef's table booked at a free time; the events (wine
 * dinners, cooking classes) with a page each; private dining with the
 * rooms and an enquiry followed from the account; gift vouchers in the
 * shop when the shop is on; a contact page whose messages become
 * conversations, the Kitchen Journal (the blog) with its post page, a
 * newsletter, the sign-in and account pages, a staff area (the new dish
 * and event forms, the reservation requests, the enquiries, the blog and
 * staff directory forms), a guest help that searches the whole site and
 * the e-mails. Built on Bootstrap 5. Read by pg_design_templates()
 * (includes/fn/designer.php).
 *
 * The pages are built in includes/design_templates/pinegrap-restaurant/
 * (not read as templates of their own): parts.php holds the node builders,
 * the restaurant's data and the parts every page repeats; mail.php the
 * e-mail builders; pages_public.php, menu.php, reservations.php,
 * private.php, shop.php, standard.php and account.php the pages and
 * widgets. Each is included here in this one scope, in that order, and
 * uses the variables the files before it set. parts.php keeps its sample
 * data in $dishes, $tastings, $rooms, $events and $vouchers, so no part's
 * return is kept under those names.
 *
 * Opening the template gives the site the newsletter's contact group
 * ('contact_groups'), made once and found again by its name the next time
 * (_pg_tpl_contact_groups()); the restaurant sends the newsletter to it by
 * hand. With the shop on it also gets the Gift Vouchers group and its
 * products ('catalog', _pg_tpl_catalog()): two gift cards whose code the
 * recipient gets by e-mail, the tasting menu and the cooking class. Only
 * the shop pages need the shop; the footer links the vouchers page while
 * the shop is on. A voucher's page carries its reviews with stars, written
 * by the guests who bought it.
 *
 * The getting-here page shows the restaurant's places (the Restaurant
 * Places collection) as cards with a search box, on a map once the Maps
 * feature is on. Publish switches on what the template needs ('features'):
 * the forms, the shop, the map and the calendars. The events calendar shows
 * the site's Calendars by the month; Publish puts the sample events there
 * while the site has none to come ('events').
 *
 * A dish and an event are records of the Menu and Events forms,
 * collections: the staff add one on the new dish or new event page and
 * the lists show it at once. A reservation request and a private dining
 * enquiry are records of their own forms, requests and never confirmed
 * tables: a guest without an account gets one (auto-registration), so the
 * request's page and the account's list show it at once. A request's
 * Status is an office-use-only field the staff change in the control
 * panel; the messages under it are the page's comments, mailed to the
 * guest and to the restaurant. Only the chef's table uses the booking
 * widget (one table, one sitting an evening). The template keeps no table
 * stock and takes no deposit.
 *
 * Placeholders, filled when the template is opened (pg_design_template_prepare()):
 *   {{page:<key>}}                  address of the template page with that key
 *   {{tab:<key>}}                   that page in a widget setting; its id once published
 *   {{folder:<key>}}                id of that template folder
 *   {{contact_group:<key>}}         id of a contact group below
 *   {{site_name}}, {{site_email}}, {{year}}
 * See includes/design_templates/hello-pinegrap.php for widgets, shared
 * components, 'catalog' and 'requires'.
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

// The parts set variables of their own in this scope, so what each returns
// is kept under a _part name ($dishes, $tastings, $rooms, $events and
// $vouchers are parts.php's sample data).
$restaurant_dir = PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-restaurant';
include $restaurant_dir . '/parts.php';
include $restaurant_dir . '/mail.php';
$public_part      = include $restaurant_dir . '/pages_public.php';
$menu_part        = include $restaurant_dir . '/menu.php';
$reservation_part = include $restaurant_dir . '/reservations.php';
$private_part     = include $restaurant_dir . '/private.php';
$shop_part        = include $restaurant_dir . '/shop.php';
$standard_part    = include $restaurant_dir . '/standard.php';
$account_part     = include $restaurant_dir . '/account.php';

// The pages in the order the editor lists them: the visitor's pages, the
// menu and the events, the reservations, private dining, the shop, the
// standard pages, the account and staff pages, the e-mails last of each
// part.
$pages = array_merge($public_part['pages'], $menu_part['pages'], $reservation_part['pages'], $private_part['pages'],
    $shop_part['pages'], $standard_part['pages'], $account_part['pages']);
$widgets = array_merge($public_part['widgets'], $menu_part['widgets'], $reservation_part['widgets'], $private_part['widgets'],
    $shop_part['widgets'], $standard_part['widgets'], $account_part['widgets']);

// ── Search sections ─────────────────────────────────────────────────────
// The parts of the pages the site search points a result at (Search and
// SERP in the editor's options): a result that matches one links to it,
// the words are marked when the visitor arrives, and the page's structured
// data names it. A part is found by its id ('#…') or by the name it has in
// the layer tree, once per page; it keeps an id it already has. The topics
// are words a visitor may search for that the part does not say itself.
// The menu, the tasting menus, the wine list, the about page, private
// dining, getting here, the questions and the privacy notice are marked
// where they are built.
$search_sections = array(
    'contact' => array(
        lang('Contact Details') => array('contact-details', lang('address, phone, e-mail, reservations, allergies, opening hours')),
        lang('Inbox Note')      => array('inbox-note', lang('answer, reply, conversation, inbox')),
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

// ── The template's own look ─────────────────────────────────────────────
// Two fonts: a refined serif for the headings, the prices and the guests'
// words, a clean geometric sans for the rest.
$restaurant_fonts = array(
    array('family' => 'Cormorant Garamond', 'weights' => array('500', '600', '700'), 'enabled' => true),
    array('family' => 'Jost', 'weights' => array('400', '500', '600'), 'enabled' => true),
);

// The template's own CSS in User Styles. Every class is named prt- (the
// field ids are rt-); no block rule's class is named here. Selectors use
// descendants and pseudo-classes only, so they hold on the editor's canvas
// too. Colours are tokens only, so they follow any palette in both themes.
$restaurant_css = implode("\n", array(
    '[data-pg-look="elegant"],[data-pg-look="elegant"] [data-bs-theme],[data-pg-look=""],[data-pg-look=""] [data-bs-theme]{--pg-font-heading:"Cormorant Garamond",Garamond,Georgia,"Times New Roman",serif;'
        . '--pg-font-body:"Jost",system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;'
        . '--pg-heading-weight:600;--pg-display-weight:500;--pg-heading-tracking:0;--pg-heading-line-height:1.15}',
    'h1,h2,h3,h4,h5,h6,.h1,.h2,.h3,.h4,.h5,.h6,.display-1,.display-2,.display-3,.display-4,.display-5,.display-6{font-family:var(--pg-font-heading)}',
    'body{font-family:var(--pg-font-body)}',
    // Titles and dish names: the serif, a little lighter.
    '.prt-display{font-family:var(--pg-font-heading);font-weight:var(--pg-heading-weight);letter-spacing:var(--pg-heading-tracking)}',
    // Their own weight and spacing go with the template's own face; another
    // look's face keeps that look's.
    ':is([data-pg-look="elegant"],[data-pg-look=""]) .prt-display{font-weight:500}',
    // The small line over a title: spaced capitals.
    '.prt-eyebrow{letter-spacing:.18em;font-size:.75rem}',
    // The restaurant's name in the header and the footer, in the serif.
    '.prt-brand{font-family:var(--pg-font-heading);font-weight:700;letter-spacing:.02em}',
    // A price on the menu or the wine list: figures of one width, so the
    // prices of a column line up.
    '.prt-price{font-variant-numeric:tabular-nums;white-space:nowrap}',
    // The wine list's price columns: the same width in every colour's table,
    // so the glasses and the bottles line up down the page.
    '@media (min-width:576px){.prt-wines :is(th,td):not(:first-child){width:9rem}}',
    // What a guest says: the serif in italics.
    '.prt-quote{font-family:var(--pg-font-heading);font-style:italic;font-size:1.25rem;line-height:1.55}',
    // Dish, tasting menu, room and voucher cards rise a little under the
    // pointer.
    '.prt-lift{transition:transform .2s ease,box-shadow .2s ease}',
    '.prt-lift:hover,.prt-lift:focus-visible,.prt-lift:focus-within{transform:translateY(-3px);box-shadow:var(--bs-box-shadow)}',
    '@media (prefers-reduced-motion:reduce){.prt-lift{transition:none}.prt-lift:hover,.prt-lift:focus-visible,.prt-lift:focus-within{transform:none}}',
    // From 1200 to 1400 px the header's links and buttons share one row with
    // the name: the links are set a size smaller and closer together.
    '@media (min-width:1200px) and (max-width:1399.98px){.prt-nav{--bs-nav-link-font-size:.875rem;--bs-navbar-nav-link-padding-x:.375rem}}',
    // Dark theme, grey sections (the account bar, page headers, grey bands):
    // the palette's primary and second colours are made readable on the
    // page background and fall to about 4:1 on this lighter grey. Links,
    // eyebrows and outline buttons there take the primary's emphasis tint,
    // lightened a fifth towards the text colour where the browser mixes
    // colours (some palettes' tint is as dark as the primary itself), and
    // the second colour gives way to the body's second text colour.
    '[data-bs-theme=dark] .bg-body-tertiary :is(.text-primary,.link-primary){color:var(--bs-primary-text-emphasis)!important}',
    '[data-bs-theme=dark] .bg-body-tertiary .btn-outline-primary{--bs-btn-color:var(--bs-primary-text-emphasis)}',
    '@supports (color:color-mix(in srgb,red 50%,blue)){'
        . '[data-bs-theme=dark] .bg-body-tertiary :is(.text-primary,.link-primary){color:color-mix(in srgb,var(--bs-primary-text-emphasis) 80%,var(--bs-emphasis-color))!important}'
        . '[data-bs-theme=dark] .bg-body-tertiary .btn-outline-primary{--bs-btn-color:color-mix(in srgb,var(--bs-primary-text-emphasis) 80%,var(--bs-emphasis-color))}}',
    '[data-bs-theme=dark] .bg-body-tertiary .link-secondary{color:var(--bs-secondary-color)!important}',
    '[data-bs-theme=dark] .bg-body-tertiary .btn-outline-secondary{--bs-btn-color:var(--bs-secondary-color)}',
    // Pills, tabs and underlined links there (filters, the staff bar) read
    // the link colour: they take the same tint.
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
    // A solid button on a dark ground: several palettes' colours are as dark
    // as the ground itself, so the button keeps an edge mixed from its own
    // text colour.
    '[data-bs-theme=dark] :is(.btn-primary,.btn-secondary){--bs-btn-border-color:color-mix(in srgb,var(--bs-btn-color) 35%,var(--bs-btn-bg))}',
    // Cards, lists and accordions have the page's own colour, and some looks
    // give them a shadow for an edge, which a dark page swallows: there a
    // hairline follows their corners, over whatever border the look draws.
    '[data-bs-theme=dark] :is(.card:not(.border-0),.list-group:not(.list-group-flush),.accordion:not(.accordion-flush)):not(:focus-visible){outline:1px solid var(--bs-border-color-translucent);outline-offset:-1px}',
    // A list's lines lie over an outline drawn inside it: there it is outside.
    '[data-bs-theme=dark] .list-group:not(.list-group-flush):not(:focus-visible){outline-offset:0}',
    '.accordion{border-radius:var(--bs-accordion-border-radius)}',
));

return array(
    'name'        => lang('Restaurant'),
    'version'     => '2.1.6',
    // Switched on at the first Publish where they are off: the forms the
    // reservation, private dining and contact pages are, the shop the gift
    // cards are sold in, the map of the getting-here page and the calendars
    // the events calendar shows.
    'features'    => array('forms', 'commerce', 'maps', 'calendars'),
    // Sample events Publish makes while the site has no calendar event to
    // come (includes/fn/design_template_events.php): the events page's own,
    // on the same days.
    'events'      => array(
        'calendar' => lang('Restaurant Events'),
        'items'    => $calendar_events,
    ),
    // Sample bookings Publish makes while Settings › Bookings has no
    // service (includes/fn/design_template_booking.php): prices in
    // minor units, the weekly hours of the staff member.
    'booking'     => array(
        'services' => array(
            array('name' => lang('Table for two'), 'minutes' => 90, 'price' => 0),
            array('name' => lang('Table for four'), 'minutes' => 120, 'price' => 0),
        ),
        'staff'    => array('hours' => array(
            2 => array(array('12:00', '15:00'), array('18:00', '22:00')),
            3 => array(array('12:00', '15:00'), array('18:00', '22:00')),
            4 => array(array('12:00', '15:00'), array('18:00', '22:00')),
            5 => array(array('12:00', '15:00'), array('18:00', '22:00')),
            6 => array(array('12:00', '15:00'), array('18:00', '22:00')),
            7 => array(array('12:00', '15:00'), array('18:00', '22:00')),
        )),
    ),
    'framework'   => 'bootstrap5',
    'order'       => 109,
    'icon'        => 'bi-egg-fried',
    'description' => lang('A chef-led restaurant: the menu by course with a page per dish, tasting menus and the wine list, table reservation requests the guest follows from their account, the chef\'s table, events, private dining enquiries, gift cards and vouchers with their reviews when the shop is on, the restaurant on a map, the Kitchen Journal, a newsletter, an inbox, a staff area and a guest help that searches the whole site.'),

    // The theme the template is made for; the operator can pick another
    // before opening it, and change it later in the editor. The e-mails'
    // inline accent is this palette's burgundy. The template's own look
    // travels in its User Styles ('assets'), so it holds under any look
    // and palette.
    'look'        => 'elegant',
    'palette'     => 'burgundy',
    'palettes'    => array('terracotta', 'olive', 'burgundy'),
    'looks'       => array('elegant', 'paper'),

    // What the installer lists on the template's card, after the points
    // every template shares.
    'highlights'  => array(
        lang('The menu by course with a page per dish, diet tags, and sample dishes the staff replace from a form.'),
        lang('Table reservation requests with their own page, status and the restaurant\'s answers, and the chef\'s table booked at a free time.'),
        lang('Tasting menus, the wine list, events, and private dining enquiries followed from the account.'),
        lang('Gift vouchers with the shop on, the Kitchen Journal, a newsletter, an inbox, a staff area and a guest help.'),
        lang('Gift cards sent by e-mail with their code, guest reviews with stars on each voucher, and the restaurant on a map on the getting-here page.'),
        lang('A calendar of the month with a page per event, opened with sample events.'),
    ),

    // Made (or found again) when the template is opened; see _pg_tpl_folders().
    'folders'     => array(
        'root'         => array('name' => 'pinegrap_restaurant', 'access' => 'public'),
        'public'       => array('name' => 'public', 'parent' => 'root', 'access' => 'public'),
        'registration' => array('name' => 'registration', 'parent' => 'root', 'access' => 'registration'),
        'private'      => array('name' => 'private', 'parent' => 'root', 'access' => 'private'),
    ),

    'catalog'        => $shop_part['catalog'],

    'contact_groups' => array(
        'newsletter' => array(
            'name'         => lang('Restaurant Newsletter'),
            'description'  => lang('The addresses left on the newsletter form of the restaurant.'),
            'subscription' => true,
        ),
    ),

    'pages'       => $pages,

    // The sector's own pages, compared beside home by the likeness test
    // (pg_design_template_likeness_pages()).
    'signature_pages' => array('menu', 'tasting', 'wine', 'private_dining'),

    'widgets'     => $widgets,

    'shared'      => array(
        'account_bar'  => array('name' => lang('Restaurant Account Bar'), 'tree' => $account_bar_tree()),
        'notice'       => array('name' => lang('Restaurant Notice'), 'tree' => $notice()),
        'header'       => array('name' => lang('Restaurant Header'), 'tree' => $header()),
        'footer'       => array('name' => lang('Restaurant Footer'), 'tree' => $footer()),
        'staff_bar'    => array('name' => lang('Restaurant Staff Bar'), 'tree' => $staff_bar()),
        'reserve_band' => array('name' => lang('Restaurant Reserve Band'), 'tree' => $reserve_band()),
        'email_header' => array('name' => lang('Restaurant E-mail Header'), 'tree' => $email_header_tree()),
        'email_footer' => array('name' => lang('Restaurant E-mail Footer'), 'tree' => $email_footer_tree()),
    ),

    // The template's own look: the rules of the Restaurant blocks its home,
    // tasting, reservation and chef's table pages place (the evening hero,
    // the tasting menu card, the chef's counter) and of the Map of places
    // block (the cards' grid, the picture), each from its block family,
    // then its prt- rules in the same User Styles entry, and its two fonts.
    'assets'      => array(
        'css'   => pg_design_template_user_styles(array('restaurant-hero', 'restaurant-tasting', 'restaurant-counter', 'locations-map'), $restaurant_css),
        'fonts' => json_encode($restaurant_fonts),
    ),
);
