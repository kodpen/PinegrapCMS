<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Design template "Coworking": a coworking space with hot desks, fixed
 * desks, private offices and meeting rooms. A home page with the kinds of
 * space, the plans, the amenities, the coming community events and what
 * members say; the spaces by kind with a page each, meeting rooms booked
 * by the hour at a free time, the membership plans and the day pass, the
 * amenities, the about page, the questions and getting here with its map; a tour
 * request and a private office enquiry the visitor follows from their
 * account, with the status and the front desk's answers; community events
 * from today on with a sign-up request, and the event calendar with a page
 * per date and guest tickets sold as e-tickets; memberships and day passes sold in the shop when the shop is
 * on, one membership renewed every month as a subscription, which open a
 * members' area with the house guide and the perks; a contact page whose messages become
 * conversations, the blog with its post page, a newsletter, the sign-in
 * and account pages, a staff area (the new space and new event forms, the
 * three request lists, the blog, staff directory and map place forms), a help center
 * that searches the whole site and the e-mails. Built on Bootstrap 5.
 * Read by pg_design_templates() (includes/fn/designer.php).
 *
 * The pages are built in includes/design_templates/pinegrap-coworking/
 * (not read as templates of their own): parts.php holds the node
 * builders, the space's data and the parts every page repeats; mail.php
 * the e-mail builders; pages_public.php, spaces.php, requests.php,
 * events.php, members.php, standard.php and account.php the pages and
 * widgets. Each is included here in this one scope, in that order, and
 * uses the variables the files before it set (events.php reuses the
 * request pieces of requests.php). parts.php keeps the space's data in
 * $spaces, $plans and $events, so no part's return is kept under those
 * names.
 *
 * Opening the template gives the site the newsletter's contact group
 * ('contact_groups'), made once and found again by its name the next time
 * (_pg_tpl_contact_groups()). With the shop on it also gets the
 * Memberships, Day Passes and Event Tickets groups with their products
 * ('catalog', _pg_tpl_catalog()); a product renews the buyer's membership, which opens
 * the members folder. Publish switches on what the template needs
 * ('features'): the calendars, the shop, the designed forms, the map and
 * the tickets, and gives a site with no event to come the sample calendar
 * ('events'). Only the shop pages and the listings need the shop, and the
 * shared parts never link them.
 *
 * A space and an event are records of collection forms: the staff add one
 * on the new space or new event page and the lists show it at once, the
 * spaces filtered by the address (?kind=), the events from today on. A
 * tour request, an office enquiry and an event sign-up are records of
 * their own forms, requests and never reservations: a visitor without an
 * account gets one (auto-registration), so the request's page and the
 * account's list show it at once. A request's Status is an
 * office-use-only field the staff change in the control panel; the
 * messages under it are the page's comments, mailed to the visitor and to
 * the space. A meeting room is a booking service of capacity 1; the
 * template keeps no live desk availability.
 *
 * Placeholders, filled when the template is opened (pg_design_template_prepare()):
 *   {{page:<key>}}                  address of the template page with that key
 *   {{tab:<key>}}                   that page in a widget setting; its id once published
 *   {{folder:<key>}}                id of that template folder
 *   {{contact_group:<key>}}         id of a contact group below
 *   {{product_group:<key>}}         id of a group of the catalog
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
// is kept under a _part name ($spaces, $plans and $events are parts.php's
// data).
$coworking_dir = PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-coworking';
include $coworking_dir . '/parts.php';
include $coworking_dir . '/mail.php';
$public_part   = include $coworking_dir . '/pages_public.php';
$space_part    = include $coworking_dir . '/spaces.php';
$request_part  = include $coworking_dir . '/requests.php';
$event_part    = include $coworking_dir . '/events.php';
$member_part   = include $coworking_dir . '/members.php';
$standard_part = include $coworking_dir . '/standard.php';
$account_part  = include $coworking_dir . '/account.php';

// The pages in the order the editor lists them: the visitor's pages, the
// spaces, the requests, the events, the shop and the members' area, the
// standard pages, the account and staff pages, the e-mails last of each
// part.
$pages = array_merge($public_part['pages'], $space_part['pages'], $request_part['pages'], $event_part['pages'],
    $member_part['pages'], $standard_part['pages'], $account_part['pages']);
$widgets = array_merge($public_part['widgets'], $space_part['widgets'], $request_part['widgets'], $event_part['widgets'],
    $member_part['widgets'], $standard_part['widgets'], $account_part['widgets']);

// ── Search sections ─────────────────────────────────────────────────────
// The parts of the pages the site search points a result at (Search and
// SERP in the editor's options): a result that matches one links to it,
// the words are marked when the visitor arrives, and the page's structured
// data names it. A part is found by its id ('#…') or by the name it has in
// the layer tree, once per page; it keeps an id it already has. The topics
// are words a visitor may search for that the part does not say itself.
// The kinds of space, the plans, the offices, the meeting room prices,
// the amenities, the events and the shop's groups are marked where they
// are built.
$search_sections = array(
    'contact' => array(
        lang('Contact Details') => array('contact-details', lang('address, phone, e-mail, front desk, opening hours, staffed hours')),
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
// Two fonts: a geometric sans with character for the headings and the
// figures, a plain sans for the rest.
$coworking_fonts = array(
    array('family' => 'Space Grotesk', 'weights' => array('500', '600', '700'), 'enabled' => true),
    array('family' => 'Inter', 'weights' => array('400', '500', '600'), 'enabled' => true),
);

// The template's own CSS in User Styles. Every class is named pcw- (the
// field ids are cw-); no block rule's class is named here. Selectors use
// descendants and pseudo-classes only, so they hold on the editor's canvas
// too. Colours are tokens only, so they follow any palette in both themes.
$coworking_css = implode("\n", array(
    '[data-pg-look="modern-sharp"],[data-pg-look="modern-sharp"] [data-bs-theme],[data-pg-look=""],[data-pg-look=""] [data-bs-theme]{--pg-font-heading:"Space Grotesk",system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;'
        . '--pg-font-body:"Inter",system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;'
        . '--pg-heading-weight:600;--pg-display-weight:700;--pg-heading-tracking:-.01em;--pg-heading-line-height:1.15}',
    'h1,h2,h3,h4,h5,h6,.h1,.h2,.h3,.h4,.h5,.h6,.display-1,.display-2,.display-3,.display-4,.display-5,.display-6{font-family:var(--pg-font-heading)}',
    'body{font-family:var(--pg-font-body)}',
    // Titles: the geometric sans, bold and drawn a little tighter.
    '.pcw-display{font-family:var(--pg-font-heading);font-weight:700;letter-spacing:-.02em}',
    // The small line over a title: spaced capitals.
    '.pcw-eyebrow{letter-spacing:.12em;font-size:.75rem}',
    // The space's name in the header and the footer.
    '.pcw-brand{font-family:var(--pg-font-heading);font-weight:700;letter-spacing:-.01em}',
    // A price, a seat count or an hour: figures of one width.
    '.pcw-price{font-variant-numeric:tabular-nums}',
    // The home page's first section: a soft wash of the primary colour from
    // the lower left corner, where the browser mixes colours.
    '@supports (background-color:color-mix(in srgb,red 8%,blue)){.pcw-hero{background-image:radial-gradient(ellipse 70% 80% at 0% 100%,color-mix(in srgb,var(--bs-primary) 14%,transparent) 0%,transparent 70%)}}',
    // Space, kind, plan, event and staff cards rise a little under the pointer.
    '.pcw-lift{transition:transform .2s ease,box-shadow .2s ease}',
    '.pcw-lift:hover,.pcw-lift:focus-visible,.pcw-lift:focus-within{transform:translateY(-3px);box-shadow:var(--bs-box-shadow)}',
    '@media (prefers-reduced-motion:reduce){.pcw-lift{transition:none}.pcw-lift:hover,.pcw-lift:focus-visible,.pcw-lift:focus-within{transform:none}}',
    // A long site name ends with an ellipsis on a phone, where it leaves room
    // for the menu button on the same line, instead of widening the page.
    '.navbar-brand{min-width:0;max-width:calc(100% - 5rem)}',
    // From 1200 px the name, the links and the button share one row: below
    // 1400 px the links are smaller and closer, so the Turkish menu fits
    // beside the name. A longer name moves the links under it.
    '@media (min-width:1200px) and (max-width:1399.98px){.pcw-nav{--bs-nav-link-font-size:.875rem;--bs-navbar-nav-link-padding-x:.375rem}}',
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

// The price of a service booked online, in minor units of the site's base
// currency; the dollar's figure for a currency without its own.
$booking_price = function (array $prices) use ($base_currency) {
    return 100 * (isset($prices[$base_currency]) ? $prices[$base_currency] : $prices['USD']);
};

// The staffed hours: a room or a desk is booked inside them.
$booking_hours = array_fill_keys(array(1, 2, 3, 4, 5), array(array('08:00', '18:00')));

return array(
    'name'        => lang('Coworking'),
    'version'     => '2.2.14',
    // Sample bookings Publish makes while Settings › Bookings has no
    // service (includes/fn/design_template_booking.php): prices in
    // minor units. No staff member takes a booking: a room is free or it is
    // not, and a desk for the day is any of the open floor's.
    'booking'     => array(
        'resources' => array(
            'boardroom' => array('name' => $spaces['boardroom']['name']),
            'huddle'    => array('name' => $spaces['huddle']['name']),
            'desk'      => array('name' => lang('Desk'), 'count' => $spaces['floor']['seats']),
        ),
        'services' => array(
            array('name' => $spaces['boardroom']['name'], 'minutes' => 60, 'price' => $booking_price($spaces['boardroom']['price']), 'needs' => array('boardroom'), 'hours' => $booking_hours),
            array('name' => $spaces['huddle']['name'], 'minutes' => 60, 'price' => $booking_price($spaces['huddle']['price']), 'needs' => array('huddle'), 'hours' => $booking_hours),
            array('name' => lang('Day desk'), 'minutes' => 480, 'price' => $booking_price($spaces['floor']['price']), 'needs' => array('desk'), 'hours' => $booking_hours),
        ),
    ),
    // Sample events Publish makes while the site has no calendar event to
    // come (includes/fn/design_template_events.php): days after the day of
    // publishing, local start times. An event of the Events page keeps the
    // day it has there ($event_in_days, events.php); by date.
    'events'      => array(
        'calendar' => lang('Community Calendar'),
        'items'    => array(
            array('name' => $events['breakfast']['title'], 'day' => $event_in_days($events['breakfast']), 'start' => '08:30', 'minutes' => 60, 'description' => $events['breakfast']['summary']),
            array('name' => $events['office']['title'], 'day' => $event_in_days($events['office']), 'start' => '16:00', 'minutes' => 90, 'description' => $events['office']['summary']),
            array('name' => $events['talk']['title'], 'day' => $event_in_days($events['talk']), 'start' => '12:30', 'minutes' => 60, 'description' => $events['talk']['summary']),
            array('name' => lang('Workshop: A Proposal That Wins'), 'day' => $event_in_days(array('in_days' => 14)), 'start' => '14:00', 'minutes' => 180,
                'description' => lang('Bring a real proposal and rewrite it with a member who reads fifty a month. Guests come in with a ticket.')),
        ),
    ),
    'framework'   => 'bootstrap5',
    'order'       => 119,
    'icon'        => 'bi-laptop',
    'description' => lang('A coworking space: hot desks, fixed desks, private offices and meeting rooms with a page each, meeting rooms booked by the hour, membership plans and day passes, tour requests and office enquiries the visitor follows from their account, community events with sign-ups, guest tickets and an event calendar, a map of the ways here, memberships sold in the shop with a monthly renewing plan and a members\' area, a blog, a newsletter, an inbox, a staff area and a help center that searches the whole site.'),

    // The theme the template is made for; the operator can pick another
    // before opening it, and change it later in the editor. The e-mails'
    // inline accent follows the palette's primary colour where the mail
    // client reads it. The template's own classes travel in its User Styles
    // ('assets'); its fonts show under this look and with none, any other
    // look gives its own.
    'look'        => 'modern-sharp',
    'palette'     => 'coral',
    'palettes'    => array('warm-mono', 'clay-sky', 'coral'),
    'looks'       => array('modern-sharp', 'layered'),

    // What Publish switches on when it is off: the calendars (the event
    // calendar), the shop (the memberships and the monthly subscription),
    // the designed forms (the spaces, the events and the requests), the
    // Getting Here page's map (its keyless layer) and the guest tickets.
    'features'    => array('calendars', 'commerce', 'forms', 'maps', 'tickets'),

    // What the installer lists on the template's card, after the points
    // every template shares.
    'highlights'  => array(
        lang('Hot desks, fixed desks, private offices and meeting rooms with a page each, and sample spaces the staff replace from a form.'),
        lang('Tour requests and private office enquiries with their own page, status and the front desk\'s answers, and meeting rooms booked at a free time.'),
        lang('Membership plans and day passes; with the shop on, memberships that open a members\' area with the house guide and the perks, and one renewed every month that the member pauses or cancels from their account.'),
        lang('Community events with sign-ups, guest tickets and an event calendar with a page per date, a map of the ways here, a blog, a newsletter, an inbox, a staff area and a help center.'),
    ),

    // Made (or found again) when the template is opened; see _pg_tpl_folders().
    // The members folder's access is a membership: a plan's product opens it.
    'folders'     => array(
        'root'         => array('name' => 'pinegrap_coworking', 'access' => 'public'),
        'public'       => array('name' => 'public', 'parent' => 'root', 'access' => 'public'),
        'registration' => array('name' => 'registration', 'parent' => 'root', 'access' => 'registration'),
        'private'      => array('name' => 'private', 'parent' => 'root', 'access' => 'private'),
        'members'      => array('name' => 'members', 'parent' => 'root', 'access' => 'membership'),
    ),

    'catalog'        => $member_part['catalog'],

    'contact_groups' => array(
        'newsletter' => array(
            'name'         => lang('Coworking Newsletter'),
            'description'  => lang('The addresses left on the newsletter form of the coworking space.'),
            'subscription' => true,
        ),
    ),

    'pages'       => $pages,

    // The sector's own pages, compared beside home by the likeness test
    // (pg_design_template_likeness_pages()).
    'signature_pages' => array('plans', 'amenities', 'spaces', 'house_guide'),

    'widgets'     => $widgets,

    'shared'      => array(
        'account_bar'  => array('name' => lang('Coworking Account Bar'), 'tree' => $account_bar_tree()),
        'notice'       => array('name' => lang('Coworking Notice'), 'tree' => $notice()),
        'header'       => array('name' => lang('Coworking Header'), 'tree' => $header()),
        'footer'       => array('name' => lang('Coworking Footer'), 'tree' => $footer()),
        'staff_bar'    => array('name' => lang('Coworking Staff Bar'), 'tree' => $staff_bar()),
        'tour_band'    => array('name' => lang('Coworking Tour Band'), 'tree' => $tour_band()),
        'email_header' => array('name' => lang('Coworking E-mail Header'), 'tree' => $email_header_tree()),
        'email_footer' => array('name' => lang('Coworking E-mail Footer'), 'tree' => $email_footer_tree()),
    ),

    // The template's own look: the rules of the palette blocks its home,
    // plans and amenities pages place, and its pcw- rules, in one User
    // Styles entry; and its two fonts.
    'assets'      => array(
        'css'   => pg_design_template_user_styles(array('coworking-hero', 'locations-spaces', 'locations-floors', 'locations-map'), $coworking_css),
        'fonts' => json_encode($coworking_fonts),
    ),
);
