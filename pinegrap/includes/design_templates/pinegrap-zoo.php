<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Design template "Zoo and Aquarium": a zoo with an aquarium. A home page
 * that opens on the day (today's feeding times and keeper talks, the
 * animal spotlight, the habitat zones, the park map and the conservation
 * projects); today's schedule, the numbered park map with a street map of
 * the way here, the day tickets and memberships on sale, adoptions, about
 * and the questions; the
 * animals by habitat and class with a page each; school and group visit
 * requests the sender follows from their account, with the status and the
 * zoo's answers; events by date from today on; the zoo's calendar by the
 * month with an event page to book a place; the zoo's Google reviews on
 * the home page; tickets, memberships that renew the buyer's membership,
 * adoptions and gifts to conservation sold when the shop is on, with
 * reviews and stars on each product's page; a contact page whose messages become
 * conversations, the conservation News with its post page, a newsletter,
 * the sign-in and account pages, a staff area (the new animal, event, News
 * and staff directory forms and the visit requests), a help page that
 * searches the whole site and the e-mails. Built on Bootstrap 5. Read by
 * pg_design_templates() (includes/fn/designer.php).
 *
 * The pages are built in includes/design_templates/pinegrap-zoo/ (not read
 * as templates of their own): parts.php holds the node builders, the zoo's
 * data and the small helpers; cards.php the parts every page repeats;
 * mail.php the e-mail builders; pages_public.php, animals.php, visits.php,
 * events.php, shop.php, standard.php and account.php the pages and
 * widgets. Each is included here in this one scope, in that order, and
 * uses the variables the files before it set. parts.php keeps the zoo's
 * data in $animals, $visits, $events, $tickets and $memberships, shop.php
 * the catalog in $catalog, so no part's return is kept under those names.
 *
 * Opening the template gives the site the newsletter's contact group
 * ('contact_groups'), made once and found again by its name the next time
 * (_pg_tpl_contact_groups()). With the shop on it also gets the Tickets,
 * Memberships, Adoptions and Conservation Gifts groups ('catalog',
 * _pg_tpl_catalog()). Only the shop pages need the shop; the shared parts
 * link only the gift page, and only while the shop is on when the template
 * opens; the tickets and memberships pages list their groups and keep their
 * words without the shop.
 * Publish switches on what the template needs ('features'): the forms, the
 * shop, Calendars, Tickets and Maps. It also makes a few sample events for
 * the zoo's calendar ('events') while the site has none to come.
 *
 * An animal and an event are records of collection forms: the staff add
 * one on the new animal or new event page and the lists show it at once.
 * An event's date is counted from the day the template opens, so the
 * sample never shows a past date. A visit request is a record of its own
 * form: a visitor without an account gets one (auto-registration), so the
 * record's page and the account's list show it at once. Its Status is an
 * office-use-only field the staff change in the control panel; the
 * messages under it are the page's comments, mailed to the sender and to
 * the zoo.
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
// is kept under a _part name ($animals, $visits, $events and the shop's
// $catalog are the parts' data).
$zoo_dir = PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-zoo';
include $zoo_dir . '/parts.php';
include $zoo_dir . '/cards.php';
include $zoo_dir . '/mail.php';
$public_part   = include $zoo_dir . '/pages_public.php';
$animal_part   = include $zoo_dir . '/animals.php';
$visit_part    = include $zoo_dir . '/visits.php';
$event_part    = include $zoo_dir . '/events.php';
$shop_part     = include $zoo_dir . '/shop.php';
$standard_part = include $zoo_dir . '/standard.php';
$account_part  = include $zoo_dir . '/account.php';

// The pages in the order the editor lists them: the visitor's pages, the
// animals, the visit requests, the events, the shop, the standard pages,
// the account and staff pages, the e-mails last of each part.
$zoo_parts = array($public_part, $animal_part, $visit_part, $event_part, $shop_part, $standard_part, $account_part);
$pages   = array();
$widgets = array();
foreach ($zoo_parts as $part) {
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
// Today's schedule, the map, the animals, tickets, memberships, adoptions,
// events and the questions are marked where they are built.
$search_sections = array(
    'contact' => array(
        lang('Contact Details') => array('contact-details', lang('address, phone, e-mail, gate, lost property, school trips, press')),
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
// Two fonts, worn under its own look and with no look; any other look gives
// its own type: a lively grotesque with wide, friendly shapes for the
// headings, the zoo's name and the prices, a rounded sans for the rest.
$zoo_fonts = array(
    array('family' => 'Bricolage Grotesque', 'weights' => array('500', '600', '700', '800'), 'enabled' => true),
    array('family' => 'Rubik', 'weights' => array('400', '500', '700'), 'enabled' => true),
);

// The template's own CSS in User Styles, after the rules of the zoo-
// blocks and the map of places its pages use (pg-zoo-time, pg-zoo-pin,
// pg-map-…). Every own class is named
// pzo- (the field and section ids are zoo-); no block rule's class is
// named here. Selectors use descendants and pseudo-classes only, so they
// hold on the editor's canvas too. Colours are tokens only, so they follow
// any palette in both themes.
$zoo_css = implode("\n", array(
    '[data-pg-look="organic"],[data-pg-look="organic"] [data-bs-theme],[data-pg-look=""],[data-pg-look=""] [data-bs-theme]{--pg-font-heading:"Bricolage Grotesque",system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;'
        . '--pg-font-body:"Rubik",system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;'
        . '--pg-heading-weight:700;--pg-display-weight:800;--pg-heading-tracking:-.02em;--pg-heading-line-height:1.1}',
    'h1,h2,h3,h4,h5,h6,.h1,.h2,.h3,.h4,.h5,.h6,.display-1,.display-2,.display-3,.display-4,.display-5,.display-6{font-family:var(--pg-font-heading)}',
    'body{font-family:var(--pg-font-body)}',
    // Titles: the grotesque at its heaviest, a little tighter.
    '.pzo-display{font-family:var(--pg-font-heading);font-weight:800;letter-spacing:-.025em}',
    // The zoo's name in the header and the footer.
    '.pzo-brand{font-family:var(--pg-font-heading);font-weight:800;letter-spacing:-.015em}',
    // A price: figures of one width in the heading face.
    '.pzo-price{font-family:var(--pg-font-heading);font-variant-numeric:tabular-nums lining-nums}',
    // A figure, an opening time, a date's day: figures of one width, so
    // the columns line up.
    '.pzo-stat{font-variant-numeric:tabular-nums lining-nums}',
    // The leaf beside a section title leans a little, like a leaf.
    '.pzo-mark{display:inline-block;transform:rotate(-12deg)}',
    // A page's first section: a soft wash of the primary colour from the
    // lower left corner, like light through leaves, where the browser
    // mixes colours.
    '@supports (background-color:color-mix(in srgb,red 8%,blue)){.pzo-hero{background-image:radial-gradient(ellipse 60% 90% at 0% 100%,color-mix(in srgb,var(--bs-primary) 26%,transparent) 0%,transparent 70%)}}',
    // A habitat zone's card rises a little under the pointer.
    '.pzo-zone{transition:transform .2s ease,box-shadow .2s ease}',
    '.pzo-zone:hover,.pzo-zone:focus-within{transform:translateY(-3px);box-shadow:var(--bs-box-shadow)}',
    '@media (prefers-reduced-motion:reduce){.pzo-zone{transition:none}.pzo-zone:hover,.pzo-zone:focus-within{transform:none}}',
    // From 1200 to 1400 px the header's links and buttons share one row with
    // the name: the links are set a size smaller and closer together.
    '@media (min-width:1200px) and (max-width:1399.98px){.pzo-nav{--bs-nav-link-font-size:.875rem;--bs-navbar-nav-link-padding-x:.375rem}}',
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
    // Dark theme: a palette's soft tints are close to black and left the
    // hero, the green bands and the pills as holes in the page. They are mixed
    // from the colour and the page's own ground instead.
    '@supports (color:color-mix(in srgb,red 50%,blue)){'
        . '[data-bs-theme=dark] .bg-primary-subtle{background-color:color-mix(in srgb,var(--bs-primary) 32%,var(--bs-body-bg))!important}'
        . '[data-bs-theme=dark] .bg-secondary-subtle{background-color:color-mix(in srgb,var(--bs-secondary) 40%,var(--bs-body-bg))!important}'
        . '[data-bs-theme=dark] .bg-primary-subtle :is(.text-primary,.link-primary),[data-bs-theme=dark] .text-primary-emphasis{color:color-mix(in srgb,var(--bs-primary-text-emphasis) 60%,var(--bs-emphasis-color))!important}'
        . '[data-bs-theme=dark] .bg-primary-subtle .btn-outline-primary{--bs-btn-color:color-mix(in srgb,var(--bs-primary-text-emphasis) 60%,var(--bs-emphasis-color));--bs-btn-border-color:var(--bs-primary-text-emphasis)}'
        . '[data-bs-theme=dark] .bg-primary-subtle .link-secondary,[data-bs-theme=dark] .text-secondary-emphasis{color:color-mix(in srgb,var(--bs-secondary-text-emphasis) 50%,var(--bs-emphasis-color))!important}'
        . '[data-bs-theme=dark] .alert-primary{--bs-alert-bg:color-mix(in srgb,var(--bs-primary) 32%,var(--bs-body-bg));--bs-alert-color:var(--bs-emphasis-color);--bs-alert-link-color:var(--bs-emphasis-color)}'
        . '[data-bs-theme=dark] .alert-secondary{--bs-alert-bg:color-mix(in srgb,var(--bs-secondary) 40%,var(--bs-body-bg));--bs-alert-color:var(--bs-emphasis-color);--bs-alert-link-color:var(--bs-emphasis-color)}}',
    // A habitat's tag on a photo or beside a title: the look's badge corner.
    '.pzo-chip{border-radius:var(--pg-radius-badge,50rem)}',
    // The habitat zones: one wears the palette's primary (text-bg-primary),
    // the others its second colour, its accent and mixes of the two. Each is a
    // ground with its own text colour, the same in both themes.
    '.pzo-tone-sun{background-color:var(--pg-accent,#e9b44c);color:var(--pg-on-accent,#1c1d22)}',
    '.pzo-tone-farm{background-color:var(--bs-secondary);color:var(--pg-on-secondary,white)}',
    '.pzo-tone-ice,.pzo-tone-reef{background-color:var(--bs-primary-bg-subtle);color:var(--bs-primary-text-emphasis)}',
    '.pzo-tone-bush{background-color:var(--bs-secondary-bg-subtle);color:var(--bs-secondary-text-emphasis)}',
    '@supports (color:color-mix(in srgb,red 50%,blue)){'
        . '.pzo-tone-ice{background-color:color-mix(in srgb,var(--bs-primary) 25%,white);color:color-mix(in srgb,var(--bs-primary) 30%,black)}'
        . '.pzo-tone-reef{background-color:color-mix(in srgb,var(--bs-primary) 55%,white);color:color-mix(in srgb,var(--bs-primary) 15%,black)}'
        . '.pzo-tone-bush{background-color:color-mix(in srgb,var(--bs-secondary) 45%,white);color:color-mix(in srgb,var(--bs-secondary) 15%,black)}}',
    // The second colour can be as dark as the dark theme's cards: its band
    // takes the lighter tint there and its pin keeps an edge.
    '[data-bs-theme=dark] .pzo-zone>.pzo-tone-farm{background-color:var(--bs-secondary-text-emphasis)}',
    '[data-bs-theme=dark] .pzo-tone-farm{box-shadow:inset 0 0 0 1px var(--bs-secondary-text-emphasis)}',
    // A solid button on a dark ground: several palettes' colours are as dark
    // as the ground itself, so the button keeps an edge mixed from its own
    // text colour.
    '[data-bs-theme=dark] :is(.btn-primary,.btn-secondary){--bs-btn-border-color:color-mix(in srgb,var(--bs-btn-color) 35%,var(--bs-btn-bg))}',
));

return array(
    'name'        => lang('Zoo and Aquarium'),
    'version'     => '1.2.14',
    'framework'   => 'bootstrap5',
    'order'       => 143,
    'icon'        => 'bi-tree',
    // Turned on by Publish when they are off (pg_design_template_features()).
    'features'    => array('forms', 'commerce', 'calendars', 'tickets', 'maps'),
    // Sample events Publish makes while the site has no calendar event to
    // come (includes/fn/design_template_events.php), dated from that day.
    'events'      => array(
        'calendar' => lang('Zoo Calendar'),
        'items'    => array(
            array('name' => lang('Breakfast with the Giraffes'), 'day' => 5, 'start' => '08:30', 'minutes' => 90,
                'description' => lang('Fill the high feeders with their keeper before the gates open, then have breakfast on the platform.')),
            array('name' => lang('Behind the Scenes at the Aquarium'), 'day' => 10, 'start' => '14:00', 'minutes' => 60,
                'description' => lang('See the coral nursery, the filters and the kitchen where the fish are fed, with a marine biologist.')),
            array('name' => lang('Junior Keeper Morning'), 'day' => 17, 'start' => '10:00', 'minutes' => 120,
                'description' => lang('Children from eight to twelve prepare food, clean a stable and brush the goats at the farm.')),
            array('name' => lang('Sunset Walk for Members'), 'day' => 24, 'start' => '18:30', 'minutes' => 90,
                'description' => lang('A quiet loop with a keeper after closing time, when the savanna cools down.')),
        ),
    ),
    'description' => lang('A zoo with an aquarium: a home page that opens on today\'s feeding times and keeper talks, the animal spotlight, a numbered park map, the animals by habitat with a page each, tickets, memberships, adoptions and gifts to conservation sold when the shop is on with product reviews, school and group visit requests the sender follows from their account, events by date, a calendar with a page for each event, the zoo\'s Google reviews, conservation News, a newsletter, an inbox, a staff area and a help page that searches the whole site.'),

    // The theme the template is made for; the operator can pick another
    // before opening it, and change it later in the editor. The template's
    // own look travels in its User Styles ('assets'), so it holds under any
    // look and palette.
    'look'        => 'organic',
    'palette'     => 'forest',
    'palettes'    => array('olive', 'pine', 'forest'),
    'looks'       => array('organic', 'pill'),

    // What the installer lists on the template's card, after the points
    // every template shares.
    'highlights'  => array(
        lang('Today\'s feeding times and keeper talks with the next one marked, the animal spotlight with its red-list status, and a numbered park map by zone.'),
        lang('The animals by habitat and class with a page each, and events by date from today on; the staff add both from a form.'),
        lang('School and group visit requests with their own page, status and the zoo\'s answers; with the shop on, tickets, memberships and adoptions are sold.'),
        lang('A street map of the gate, the bus stop and the car park, conservation News, a newsletter, an inbox, a staff area and a help page that searches the whole site.'),
        lang('A calendar of keeper experiences and tours whose places come as tickets with a code, memberships that renew the buyer\'s membership, gifts to conservation of any amount, product reviews with stars and the zoo\'s Google reviews.'),
    ),

    // Made (or found again) when the template is opened; see _pg_tpl_folders().
    // The animals', events' and News photos go to the public folder, the
    // private folder keeps what only the staff and the sender see.
    'folders'     => array(
        'root'         => array('name' => 'pinegrap_zoo', 'access' => 'public'),
        'public'       => array('name' => 'public', 'parent' => 'root', 'access' => 'public'),
        'registration' => array('name' => 'registration', 'parent' => 'root', 'access' => 'registration'),
        'private'      => array('name' => 'private', 'parent' => 'root', 'access' => 'private'),
    ),

    'catalog'        => $shop_part['catalog'],

    'contact_groups' => array(
        'newsletter' => array(
            'name'         => lang('Zoo Newsletter'),
            'description'  => lang('Our news by e-mail. You can leave this list at any time.'),
            'subscription' => true,
        ),
    ),

    'pages'       => $pages,

    // The sector's own pages, compared beside home by the likeness test
    // (pg_design_template_likeness_pages()).
    'signature_pages' => array('today', 'map', 'animals', 'animal', 'adopt'),

    'widgets'     => $widgets,

    'shared'      => array(
        'account_bar'  => array('name' => lang('Zoo Account Bar'), 'tree' => $account_bar_tree()),
        'notice'       => array('name' => lang('Zoo Notice'), 'tree' => $notice()),
        'header'       => array('name' => lang('Zoo Header'), 'tree' => $header()),
        'footer'       => array('name' => lang('Zoo Footer'), 'tree' => $footer()),
        'staff_bar'    => array('name' => lang('Zoo Staff Bar'), 'tree' => $staff_bar()),
        'visit_band'   => array('name' => lang('Zoo Visit Band'), 'tree' => $visit_band()),
        'email_header' => array('name' => lang('Zoo E-mail Header'), 'tree' => $email_header_tree()),
        'email_footer' => array('name' => lang('Zoo E-mail Footer'), 'tree' => $email_footer_tree()),
    ),

    // The template's own look: the rules of the zoo- blocks its pages
    // build (the slot times, the habitat pins) and of the map of places, and its pzo- rules in one
    // User Styles entry, and its two fonts.
    'assets'      => array(
        'css'   => pg_design_template_user_styles(array('zoo-today', 'zoo-map', 'zoo-conservation', 'locations-map'), $zoo_css),
        'fonts' => json_encode($zoo_fonts),
    ),
);
