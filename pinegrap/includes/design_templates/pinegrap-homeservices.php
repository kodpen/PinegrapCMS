<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Design template "Home Services": one company that cleans, repairs and
 * looks after homes (cleaning, plumbing, electrical work, handyman jobs).
 * A home page with the service categories, how a job goes, why customers
 * choose the company and what they say; the services by category with a
 * page per service and its customer reviews; the price guide, the service
 * areas with their visit days, the team, the questions and the reviews;
 * a visit booking with a day and a time window, and a free estimate
 * request with photos, each followed from the account with its status and
 * the company's answers, and a visit taken online at a free time beside
 * the booking; care plans, bought for a year or renewed each year,
 * and gift cards in the shop when the shop is on; a contact page whose messages become conversations, the
 * Tips blog with its post page, a newsletter, the sign-in and account
 * pages, a staff area (the new service and team member forms, the visit
 * bookings, the estimate requests, the blog and staff directory forms), a
 * customer help that searches the whole site and the e-mails. Built on
 * Bootstrap 5. Read by pg_design_templates() (includes/fn/designer.php).
 *
 * The pages are built in includes/design_templates/pinegrap-homeservices/
 * (not read as templates of their own): parts.php holds the node builders,
 * the company's data and the parts every page repeats; mail.php the
 * e-mail builders; pages_public.php, services.php, visits.php,
 * estimates.php, shop.php, standard.php and account.php the pages and
 * widgets. Each is included here in this one scope, in that order, and
 * uses the variables the files before it set. parts.php keeps its sample
 * data in $services, $areas, $team, $care_plans and $testimonials, so no
 * part's return is kept under those names.
 *
 * Opening the template gives the site the newsletter's contact group
 * ('contact_groups'), made once and found again by its name the next time
 * (_pg_tpl_contact_groups()); the company sends the newsletter to it by
 * hand. With the shop on it also gets the Care Plans group and its
 * products ('catalog', _pg_tpl_catalog()); only the shop pages need the
 * shop, and the shared parts never link them. Publish switches on what
 * the template needs ('features') and makes the online visit page's
 * sample visits and hours ('booking').
 *
 * A service and a team member are records of the Services and Team forms,
 * collections: the staff add one on the new service or new team member
 * page and the lists show it at once. A visit booking and an estimate
 * request are records of their own forms, requests and never confirmed
 * slots: a customer without an account gets one (auto-registration), so
 * the request's page and the account's list show it at once. A request's
 * Status is an office-use-only field the staff change in the control
 * panel; the messages under it are the page's comments, mailed to the
 * customer and to the company, the estimate itself among them. The
 * template takes no payment for a visit; the booking widget's free times
 * are the only calendar.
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
 * pages change, so a design records which edition it started from. 2.0.0
 * draws the home on the Home Services blocks (the Hero with Job Sheet and
 * the Emergency Line) and the Arrival Windows, and the service areas on
 * the Zones.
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
// is kept under a _part name ($services, $areas, $team, $care_plans and
// $testimonials are parts.php's sample data).
$homeservices_dir = PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-homeservices';
include $homeservices_dir . '/parts.php';
include $homeservices_dir . '/mail.php';
$public_part   = include $homeservices_dir . '/pages_public.php';
$service_part  = include $homeservices_dir . '/services.php';
$visit_part    = include $homeservices_dir . '/visits.php';
$estimate_part = include $homeservices_dir . '/estimates.php';
$shop_part     = include $homeservices_dir . '/shop.php';
$standard_part = include $homeservices_dir . '/standard.php';
$account_part  = include $homeservices_dir . '/account.php';

// The pages in the order the editor lists them: the visitor's pages, the
// services and the team, the visit bookings, the estimates, the shop, the
// standard pages, the account and staff pages, the e-mails last of each
// part.
$pages = array_merge($public_part['pages'], $service_part['pages'], $visit_part['pages'], $estimate_part['pages'],
    $shop_part['pages'], $standard_part['pages'], $account_part['pages']);
$widgets = array_merge($public_part['widgets'], $service_part['widgets'], $visit_part['widgets'], $estimate_part['widgets'],
    $shop_part['widgets'], $standard_part['widgets'], $account_part['widgets']);

// ── Search sections ─────────────────────────────────────────────────────
// The parts of the pages the site search points a result at (Search and
// SERP in the editor's options): a result that matches one links to it,
// the words are marked when the visitor arrives, and the page's structured
// data names it. A part is found by its id ('#…') or by the name it has in
// the layer tree, once per page; it keeps an id it already has. The topics
// are words a visitor may search for that the part does not say itself.
// The service areas, the price guide, the questions, the about page and
// the privacy notice are marked where they are built.
$search_sections = array(
    'book_online' => array(
        '#hs-book-online' => array('hs-book-online', lang('free time, visit today, technician, plumber, electrician, book now')),
    ),
    'contact' => array(
        lang('Contact Details') => array('contact-details', lang('address, phone, emergency line, e-mail, opening hours, visits, estimates')),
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
// Two fonts: a firm geometric sans for the headings, the prices and the
// company's name, an easy-reading sans for the rest.
$homeservices_fonts = array(
    array('family' => 'Manrope', 'weights' => array('600', '700', '800'), 'enabled' => true),
    array('family' => 'Source Sans 3', 'weights' => array('400', '600', '700'), 'enabled' => true),
);

// The template's own CSS in User Styles. Every class is named phs- (the
// field ids are hs-); no block rule's class is named here. Selectors use
// descendants and pseudo-classes only, so they hold on the editor's canvas
// too. Colours are tokens only, so they follow any palette in both themes.
$homeservices_css = implode("\n", array(
    '[data-pg-look="modern-sharp"],[data-pg-look="modern-sharp"] [data-bs-theme],[data-pg-look=""],[data-pg-look=""] [data-bs-theme]{--pg-font-heading:"Manrope",system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;'
        . '--pg-font-body:"Source Sans 3",system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;'
        . '--pg-heading-weight:700;--pg-display-weight:800;--pg-heading-tracking:-.01em;--pg-heading-line-height:1.2}',
    'h1,h2,h3,h4,h5,h6,.h1,.h2,.h3,.h4,.h5,.h6,.display-1,.display-2,.display-3,.display-4,.display-5,.display-6{font-family:var(--pg-font-heading)}',
    'body{font-family:var(--pg-font-body)}',
    // Titles and service names: the heading sans, a little tighter.
    '.phs-display{font-family:var(--pg-font-heading);font-weight:700;letter-spacing:-.01em}',
    // The small line over a title: spaced capitals.
    '.phs-eyebrow{letter-spacing:.12em;font-size:.75rem}',
    // The company's name in the header and the footer.
    '.phs-brand{font-family:var(--pg-font-heading);font-weight:800;letter-spacing:-.02em}',
    // A price in the guide, on a card or in the shop: figures of one
    // width, so the prices of a column line up.
    '.phs-price{font-family:var(--pg-font-heading);font-variant-numeric:tabular-nums;white-space:nowrap}',
    // What a customer says: a little larger, with room between the lines.
    '.phs-quote{font-size:1.125rem;line-height:1.6}',
    // Service, category, team, product and staff cards rise a little under
    // the pointer.
    '.phs-lift{transition:transform .2s ease,box-shadow .2s ease}',
    '.phs-lift:hover,.phs-lift:focus-visible,.phs-lift:focus-within{transform:translateY(-3px);box-shadow:var(--bs-box-shadow)}',
    '@media (prefers-reduced-motion:reduce){.phs-lift{transition:none}.phs-lift:hover,.phs-lift:focus-visible,.phs-lift:focus-within{transform:none}}',
    // A palette's text colour is made readable on the page background only:
    // on the tertiary bands (the account bar, the page headers, the grey
    // sections) Coral, Amber and Electric fall just under 4.5:1 in the light
    // theme, Midnight and Burgundy to 3.9:1 in the dark one. Small coloured
    // text, links, section menus and outline buttons there are mixed 10%
    // darker in the light theme and 15% lighter in the dark one, 4.8:1 or
    // more with every palette; a hovered or focused link keeps its own
    // shade.
    '@supports (color:color-mix(in srgb,red 50%,blue)){.bg-body-tertiary{--phs-band-primary:color-mix(in srgb,var(--pg-primary-fg,var(--bs-primary)) 90%,black);--phs-band-secondary:color-mix(in srgb,var(--pg-secondary-fg,var(--bs-secondary)) 90%,black)}}',
    '@supports (color:color-mix(in srgb,red 50%,blue)){[data-bs-theme=dark] .bg-body-tertiary{--phs-band-primary:color-mix(in srgb,var(--pg-primary-fg,var(--bs-primary)) 85%,white);--phs-band-secondary:color-mix(in srgb,var(--pg-secondary-fg,var(--bs-secondary)) 85%,white)}}',
    '.bg-body-tertiary :is(.text-primary,.link-primary:not(:hover,:focus)){color:var(--phs-band-primary,var(--pg-primary-fg,var(--bs-primary)))!important}',
    '.bg-body-tertiary :is(.text-secondary,.link-secondary:not(:hover,:focus)){color:var(--phs-band-secondary,var(--pg-secondary-fg,var(--bs-secondary)))!important}',
    '.bg-body-tertiary .btn-outline-primary{--bs-btn-color:var(--phs-band-primary,var(--pg-primary-fg,var(--bs-primary)))}',
    '.bg-body-tertiary .btn-outline-secondary{--bs-btn-color:var(--phs-band-secondary,var(--pg-secondary-fg,var(--bs-secondary)))}',
    '.bg-body-tertiary .nav{--bs-nav-link-color:var(--phs-band-primary,var(--bs-link-color))}',
    // On the palette's soft surface (bg-primary-subtle: the call to action
    // bands, the account card) the colour as text falls to 3.2:1 in the
    // light theme (Graphite's secondary); there it takes the emphasis tint
    // the surface is made for, 4.5:1 or more with every palette in both
    // themes.
    '.bg-primary-subtle :is(.text-primary,.link-primary:not(:hover,:focus)){color:var(--bs-primary-text-emphasis)!important}',
    '.bg-primary-subtle :is(.text-secondary,.link-secondary:not(:hover,:focus)){color:var(--bs-secondary-text-emphasis)!important}',
    '.bg-primary-subtle .btn-outline-primary{--bs-btn-color:var(--bs-primary-text-emphasis)}',
    '.bg-primary-subtle .btn-outline-secondary{--bs-btn-color:var(--bs-secondary-text-emphasis)}',
    // A long site name ends with an ellipsis instead of widening the page:
    // the brand may shrink in the open bar, and on a phone it leaves room
    // for the menu button on the same line.
    '.navbar-brand{min-width:0;max-width:calc(100% - 5rem)}',
));

return array(
    'name'        => lang('Home Services'),
    'version'     => '2.2.10',
    'framework'   => 'bootstrap5',
    'order'       => 123,
    'icon'        => 'bi-tools',
    // Switched on at the first Publish where they are off: the visit
    // booking, the estimate request and the contact page are forms, and the
    // care plans and the gift card are sold in the shop.
    'features'    => array('forms', 'commerce'),
    // Sample visits Publish makes while Settings › Bookings has no service
    // (includes/fn/design_template_booking.php): nothing is paid when a
    // visit is booked, so each is free here and the price is agreed on
    // the day; the staff member's weekly hours are the company's.
    'booking'     => array(
        'services' => array(
            array('name' => lang('Plumbing visit'), 'minutes' => 90, 'price' => 0),
            array('name' => lang('Electrical visit'), 'minutes' => 90, 'price' => 0),
            array('name' => lang('Handyman visit'), 'minutes' => 60, 'price' => 0),
            array('name' => lang('Home cleaning visit'), 'minutes' => 240, 'price' => 0),
        ),
        'staff'    => array('hours' => array(
            1 => array(array('08:00', '19:00')),
            2 => array(array('08:00', '19:00')),
            3 => array(array('08:00', '19:00')),
            4 => array(array('08:00', '19:00')),
            5 => array(array('08:00', '19:00')),
            6 => array(array('08:00', '19:00')),
        )),
    ),
    'description' => lang('A home services company: the services by category with a page per service and customer reviews, a price guide, the service areas, the team, visit bookings and free estimate requests with photos the customer follows from their account, a visit taken online at a free time, care plans and gift cards with the shop on, home care tips, a newsletter, an inbox, a staff area and a customer help that searches the whole site.'),

    // The theme the template is made for; the operator can pick another
    // before opening it, and change it later in the editor. The template's
    // own look travels in its User Styles ('assets'), so it holds under any
    // look and palette.
    'look'        => 'modern-sharp',
    'palette'     => 'steel',
    'palettes'    => array('deep-teal', 'clay-sky', 'steel'),
    'looks'       => array('modern-sharp', 'pill'),

    // What the installer lists on the template's card, after the points
    // every template shares.
    'highlights'  => array(
        lang('The services by category with a page per service, its price and customer reviews, and sample services the staff replace from a form.'),
        lang('Visit bookings with a day and a time window, and free estimate requests with photos, each with its own page, status and the company\'s answers.'),
        lang('A price guide, the service areas with their visit days, the team and the customers\' words.'),
        lang('Care plans bought for a year or renewed each year, and gift cards, with home care tips, a newsletter, an inbox, a staff area and a customer help.'),
    ),

    // Made (or found again) when the template is opened; see _pg_tpl_folders().
    'folders'     => array(
        'root'         => array('name' => 'pinegrap_homeservices', 'access' => 'public'),
        'public'       => array('name' => 'public', 'parent' => 'root', 'access' => 'public'),
        'registration' => array('name' => 'registration', 'parent' => 'root', 'access' => 'registration'),
        'private'      => array('name' => 'private', 'parent' => 'root', 'access' => 'private'),
    ),

    'catalog'        => $shop_part['catalog'],

    'contact_groups' => array(
        'newsletter' => array(
            'name'         => lang('Home Services Newsletter'),
            'description'  => lang('The addresses left on the newsletter form of the home services company.'),
            'subscription' => true,
        ),
    ),

    'pages'       => $pages,

    // The sector's own pages, compared beside home by the likeness test
    // (pg_design_template_likeness_pages()).
    'signature_pages' => array('services', 'service', 'areas', 'prices'),

    'widgets'     => $widgets,

    'shared'      => array(
        'account_bar'  => array('name' => lang('Home Services Account Bar'), 'tree' => $account_bar_tree()),
        'notice'       => array('name' => lang('Home Services Notice'), 'tree' => $notice()),
        'header'       => array('name' => lang('Home Services Header'), 'tree' => $header()),
        'footer'       => array('name' => lang('Home Services Footer'), 'tree' => $footer()),
        'staff_bar'    => array('name' => lang('Home Services Staff Bar'), 'tree' => $staff_bar()),
        'visit_band'   => array('name' => lang('Home Services Visit Band'), 'tree' => $visit_band()),
        'email_header' => array('name' => lang('Home Services E-mail Header'), 'tree' => $email_header_tree()),
        'email_footer' => array('name' => lang('Home Services E-mail Footer'), 'tree' => $email_footer_tree()),
    ),

    // The template's own look: the rules of the blocks its home and service
    // areas are drawn on (the Hero with Job Sheet, the Emergency Line, the
    // Arrival Windows and the Zones) and its phs- rules in one User Styles
    // entry, and its two fonts.
    'assets'      => array(
        'css'   => pg_design_template_user_styles(array('homeservices-jobsheet', 'homeservices-emergency', 'booking-windows', 'locations-zones'), $homeservices_css),
        'fonts' => json_encode($homeservices_fonts),
    ),
);
