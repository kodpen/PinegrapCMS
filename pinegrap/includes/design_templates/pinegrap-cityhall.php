<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Design template "City Hall": a municipality's website. A home page with
 * the service areas, the latest notices and events, the figures and the
 * News; the services directory with a page per service area and its
 * services as cards, each with a link to a request on its topic; the mayor,
 * the council and its committees, the departments with their heads, hours
 * and phones, the city, the service points with their hours, the useful
 * numbers and the questions; the Notices collection (public notices,
 * tenders, council decisions, vacancies, zoning notices) filtered by type
 * with a page per notice, and the Events collection filtered by category
 * with a page per event; citizen requests and complaints and meeting
 * requests with the mayor's office the citizen follows from their account,
 * with the status and the city hall's answers; a contact page whose
 * messages become conversations, the News (the blog) with its post page, a
 * newsletter, the sign-in and account pages, a staff area (the new notice
 * and event forms, the requests, the meeting requests, the blog and staff
 * directory forms), a help that searches the whole site and the e-mails.
 * Built on Bootstrap 5. Read by pg_design_templates() (includes/fn/designer.php).
 *
 * The pages are built in includes/design_templates/pinegrap-cityhall/ (not
 * read as templates of their own): parts.php holds the node builders, the
 * city's data and the parts every page repeats; mail.php the e-mail
 * builders; pages_public.php, notices.php, requests.php, standard.php and
 * account.php the pages and widgets. Each is included here in this one
 * scope, in that order, and uses the variables the files before it set.
 * parts.php keeps the sample data in $notices, $events, $departments and
 * the like, and its page shell in $page, so no part's return is kept under
 * those names.
 *
 * Opening the template gives the site the newsletter's contact group
 * ('contact_groups'), made once and found again by its name the next time
 * (_pg_tpl_contact_groups()); the city hall sends the newsletter to it by
 * hand. There is no catalog: the city hall takes no payment online, and
 * only the address book needs the shop.
 *
 * A notice and an event are records of the Notices and Events forms,
 * collections: the staff add one on the new notice or new event page and
 * the lists show it at once, filtered by the address (?type=, ?category=).
 * A citizen request and a meeting request are records of their own forms,
 * never a case system: a citizen without an account gets one
 * (auto-registration), so the request's page and the account's list show
 * it at once. A request's Status and department are office-use-only fields
 * the staff change in the control panel; the messages under it are the
 * page's comments, mailed to the citizen and to the city hall.
 *
 * A visit to a desk can also be taken at a free time on the booking page
 * (the booking widget), beside the citizen request and the meeting
 * request. The city calendar shows the site's calendars month by month;
 * the accessibility statement says what the site and the buildings offer
 * and how to report a barrier. The contact page shows the service points
 * (the Service Points collection) as cards with a search box, on a map once
 * the Maps feature is on. Publish switches on what the template needs
 * ('features') and makes the booking page's sample desks and hours
 * ('booking') and the sample events of an empty calendar ('events').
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
// is kept under a _part name ($notices, $events and $departments are
// parts.php's sample data, $page its page shell).
$cityhall_dir = PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-cityhall';
include $cityhall_dir . '/parts.php';
include $cityhall_dir . '/mail.php';
$public_part   = include $cityhall_dir . '/pages_public.php';
$notice_part   = include $cityhall_dir . '/notices.php';
$request_part  = include $cityhall_dir . '/requests.php';
$standard_part = include $cityhall_dir . '/standard.php';
$account_part  = include $cityhall_dir . '/account.php';

// The pages in the order the editor lists them: the visitor's pages, the
// notices and events, the citizen and meeting requests, the standard
// pages, the account and staff pages, the e-mails last of each part.
$cityhall_parts = array($public_part, $notice_part, $request_part, $standard_part, $account_part);
$pages   = array();
$widgets = array();
foreach ($cityhall_parts as $part) {
    $pages   = array_merge($pages, $part['pages']);
    $widgets = array_merge($widgets, $part['widgets']);
}

// ── Search sections ─────────────────────────────────────────────────────
// The parts of the pages the site search points a result at (Search and
// SERP in the editor's options): a result that matches one links to it,
// the words are marked when the visitor arrives, and the page's structured
// data names it. A part is found by its id ('#…') or by the name it has in
// the layer tree, once per page; it keeps an id it already has. The topics
// are words a visitor may search for that the part does not say itself.
// The service areas, the departments, the service points, the numbers, the
// questions and the privacy notice are marked where they are built (cy- ids).
$search_sections = array(
    'contact' => array(
        lang('Contact Details') => array('contact-details', lang('address, phone, e-mail, city hall, office hours, town hall')),
        lang('Inbox Note')      => array('inbox-note', lang('answer, reply, conversation, inbox')),
        lang('Getting Here')    => array('getting-here', lang('map, directions, how to get here, tram, parking, service point')),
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
// Two fonts: a clear civic sans for the headings, the city's name and the
// figures, a readable sans for the rest.
$cityhall_fonts = array(
    array('family' => 'Public Sans', 'weights' => array('500', '600', '700'), 'enabled' => true),
    array('family' => 'Source Sans 3', 'weights' => array('400', '600', '700'), 'enabled' => true),
);

// The template's own CSS in User Styles. Every class is named pcy- (the
// field ids are cy-); no block rule's class is named here. Selectors use
// descendants and pseudo-classes only, so they hold on the editor's canvas
// too. Colours are tokens only, so they follow any palette in both themes.
// The fonts are declared only under the Minimal look and with no look, so
// any other look gives its own type.
$cityhall_css = implode("\n", array(
    '[data-pg-look="minimal"],[data-pg-look="minimal"] [data-bs-theme],[data-pg-look=""],[data-pg-look=""] [data-bs-theme]{--pg-font-heading:"Public Sans",system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;'
        . '--pg-font-body:"Source Sans 3",system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;'
        . '--pg-heading-weight:700;--pg-display-weight:700;--pg-heading-tracking:-.005em;--pg-heading-line-height:1.2}',
    'h1,h2,h3,h4,h5,h6,.h1,.h2,.h3,.h4,.h5,.h6,.display-1,.display-2,.display-3,.display-4,.display-5,.display-6{font-family:var(--pg-font-heading)}',
    'body{font-family:var(--pg-font-body)}',
    // Titles: the civic sans, firm.
    '.pcy-display{font-family:var(--pg-font-heading);font-weight:700;letter-spacing:-.005em}',
    // The small line over a title: spaced capitals.
    '.pcy-eyebrow{letter-spacing:.12em;font-size:.75rem}',
    // The city's name in the header and the footer.
    '.pcy-brand{font-family:var(--pg-font-heading);font-weight:700;letter-spacing:.01em}',
    // A key figure or a phone number: figures of one width.
    '.pcy-stat{font-family:var(--pg-font-heading);font-variant-numeric:tabular-nums}',
    // A notice's reference number: figures of one width, a little spaced.
    '.pcy-ref{font-variant-numeric:tabular-nums;letter-spacing:.04em}',
    // The home page's way in: a soft wash of the palette's own colour.
    '.pcy-hero{background:linear-gradient(180deg,var(--bs-primary-bg-subtle),var(--bs-body-bg))}',
    // Service-area and service cards rise a little under the pointer.
    '.pcy-lift{transition:transform .2s ease,box-shadow .2s ease}',
    '.pcy-lift:hover,.pcy-lift:focus-visible,.pcy-lift:focus-within{transform:translateY(-3px);box-shadow:var(--bs-box-shadow)}',
    '@media (prefers-reduced-motion:reduce){.pcy-lift{transition:none}.pcy-lift:hover,.pcy-lift:focus-visible,.pcy-lift:focus-within{transform:none}}',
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
    'name'        => lang('City Hall'),
    'version'     => '2.2.10',
    // Switched on at the first Publish where they are off: the forms the
    // requests, the notices, the events and the contact page are, the city
    // calendar and the contact page's map.
    'features'    => array('forms', 'calendars', 'maps'),
    // Sample desks Publish makes while Settings › Bookings has no service
    // (includes/fn/design_template_booking.php): free, the weekly hours of
    // the clerk within the city hall's opening hours.
    'booking'     => array(
        'services' => array(
            array('name' => lang('Citizen desk'), 'minutes' => 15, 'price' => 0),
            array('name' => lang('Civil registry desk'), 'minutes' => 20, 'price' => 0),
            array('name' => lang('Building permits desk'), 'minutes' => 30, 'price' => 0),
        ),
        'staff'    => array('hours' => array(
            1 => array(array('08:30', '17:30')),
            2 => array(array('08:30', '17:30')),
            3 => array(array('08:30', '17:30')),
            4 => array(array('08:30', '17:30')),
            5 => array(array('08:30', '17:30')),
        )),
    ),
    // Sample events Publish makes while the site has no calendar event to
    // come (includes/fn/design_template_events.php): days after the day of
    // publishing, local start times.
    'events'      => array(
        'calendar' => lang('City Calendar'),
        'items'    => array(
            array('name' => lang('Council session'), 'day' => 6, 'start' => '14:00', 'minutes' => 150,
                'description' => lang('Open to the public in the council chamber. The agenda is published as a notice a week before.')),
            array('name' => lang('Concert in the City Hall foyer'), 'day' => 10, 'start' => '19:30', 'minutes' => 90,
                'description' => lang('An hour of chamber music by the students of the city conservatory, free of charge.')),
            array('name' => lang('Residents\' meeting'), 'day' => 15, 'start' => '19:00', 'minutes' => 90,
                'description' => lang('Hear what is planned for your streets and parks, and ask the departments your questions.')),
            array('name' => lang('Bulky waste collection day'), 'day' => 20, 'start' => '08:00', 'minutes' => 480,
                'description' => lang('Put furniture and large appliances on the pavement by eight in the morning; no request needed.')),
        ),
    ),
    'framework'   => 'bootstrap5',
    'order'       => 101,
    'icon'        => 'bi-building',
    'description' => lang('A municipality or city hall: a services directory with a page per service area, the mayor, the council and its committees, the departments, service points and useful numbers, public notices, tenders and council decisions, city events, citizen requests and complaints and meeting requests the citizen follows from their account with the city hall\'s answers, desk appointments booked online, a city calendar, the service points on a map, an accessibility statement, News, a newsletter, an inbox, a staff area and a help that searches the whole site.'),

    // The theme the template is made for; the operator can pick another
    // before opening it, and change it later in the editor. The e-mails'
    // inline colours are a civic blue close to this palette's, readable as
    // white button text. The template's own look travels in its User
    // Styles ('assets'), so it holds under any look and palette.
    'look'        => 'minimal',
    'palette'     => 'classic',
    'palettes'    => array('royal', 'nordic', 'classic'),
    'looks'       => array('minimal', 'paper'),

    // What the installer lists on the template's card, after the points
    // every template shares.
    'highlights'  => array(
        lang('A services directory: service areas with a page each, their services as cards, and a request on the right topic from every service.'),
        lang('Public notices, tenders, council decisions and vacancies as a collection with a filter by type and a page per notice; city events the same way.'),
        lang('Citizen requests and complaints and meeting requests with the mayor\'s office, each with its own page, status and answers, followed from the citizen\'s account.'),
        lang('Desk appointments booked online at a free time, a city calendar month by month, the service points on a map and an accessibility statement.'),
        lang('The mayor, the council, the departments, service points with their hours, useful numbers, News, a newsletter, an inbox, a staff area and a help.'),
    ),

    // Made (or found again) when the template is opened; see _pg_tpl_folders().
    'folders'     => array(
        'root'         => array('name' => 'pinegrap_cityhall', 'access' => 'public'),
        'public'       => array('name' => 'public', 'parent' => 'root', 'access' => 'public'),
        'registration' => array('name' => 'registration', 'parent' => 'root', 'access' => 'registration'),
        'private'      => array('name' => 'private', 'parent' => 'root', 'access' => 'private'),
    ),

    'contact_groups' => array(
        'newsletter' => array(
            'name'         => lang('City Hall Newsletter'),
            'description'  => lang('The addresses left on the newsletter form of the city hall.'),
            'subscription' => true,
        ),
    ),

    'pages'       => $pages,

    // The sector's own pages, compared beside home by the likeness test
    // (pg_design_template_likeness_pages()).
    'signature_pages' => array('services', 'service_building', 'service_roads', 'service_waste',
        'service_social', 'service_culture', 'service_parks', 'service_civil', 'council', 'mayor',
        'departments'),

    'widgets'     => $widgets,

    'shared'      => array(
        'account_bar'   => array('name' => lang('City Hall Account Bar'), 'tree' => $account_bar_tree()),
        'notice'        => array('name' => lang('City Hall Notice'), 'tree' => $notice()),
        'header'        => array('name' => lang('City Hall Header'), 'tree' => $header()),
        'footer'        => array('name' => lang('City Hall Footer'), 'tree' => $footer()),
        'staff_bar'     => array('name' => lang('City Hall Staff Bar'), 'tree' => $staff_bar()),
        'request_band'  => array('name' => lang('City Hall Request Band'), 'tree' => $request_band()),
        'email_header'  => array('name' => lang('City Hall E-mail Header'), 'tree' => $email_header_tree()),
        'email_footer'  => array('name' => lang('City Hall E-mail Footer'), 'tree' => $email_footer_tree()),
    ),

    // The template's own look: the City Hall blocks' pg-cityhall- rules, the
    // Map of places block's rules (the cards' grid, the picture) and its
    // pcy- rules in one User Styles entry, and its two fonts.
    'assets'      => array(
        'css'   => pg_design_template_user_styles(array('cityhall-hero', 'cityhall-service', 'cityhall-council', 'locations-map'), $cityhall_css),
        'fonts' => json_encode($cityhall_fonts),
    ),
);
