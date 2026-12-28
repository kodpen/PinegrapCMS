<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Design template "Art Gallery", its public pages: home, about, visit, art
 * advisory and the questions. Included after parts.php and cards.php in the
 * same scope (their builders, cards and the gallery's data); returns
 * array('pages' => ..., 'widgets' => ...).
 *
 * Every figure comes from parts.php ($gallery, $opening_hours, $artists,
 * $exhibitions, $works, $advisory, $buying_steps, $figures,
 * $testimonials), so a change made there reaches every page here. No page
 * here links a shop page: the template stands on a site without the shop.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

$public_pages = array();

// A picture in a thin frame of the given ratio, loaded lazily unless it is
// the first thing a page shows.
$framed = function ($src, $alt, $ratio = '4x3', $lazy = true) use ($el, $image, $attr) {
    $extra = $lazy ? array('_attrs' => array($attr('loading', 'lazy'))) : array();
    return $el('div', 'ratio ratio-' . $ratio . ' overflow-hidden bg-body-tertiary pgl-frame', lang('Picture Frame'), array(
        $image($src, $alt, 'object-fit-cover', $extra),
    ));
};

// A band of text beside a picture; $flip puts the picture first from lg up.
// The band is a search section under its anchor $id, with the topics a
// visitor may search for that it does not say itself.
$story_band = function ($id, $eyebrow, $title, $texts, $picture, $alt, $flip = false, $more = array(), $topics = '', $class = 'py-5')
    use ($el, $heading, $para, $container, $row, $col, $framed, $searchable) {
    $words = array(
        $para($eyebrow, 'pgl-eyebrow text-uppercase fw-semibold text-body-secondary mb-2'),
        $heading('h2', $title, 'pgl-display h2 mb-3'),
    );
    $last = count($texts) - 1;
    foreach (array_values($texts) as $n => $t) {
        $words[] = $para($t, 'text-body-secondary ' . ($n === $last && empty($more) ? 'mb-0' : 'mb-3'));
    }
    return $el('section', $class, $title, array(
        $container(array(
            $row(array(
                $col(array_merge($words, $more), '', '5', '', '12', $flip ? 'order-lg-last' : ''),
                $col(array($framed($picture, $alt)), '', '7'),
            ), '4', '', 'g-lg-5 align-items-center'),
        )),
    ), $searchable($id, $topics));
};

// A tile with an icon, a title and a line: the gallery's values and the
// ways to reach it.
$feature_tile = function ($icon_name, $title, $text, $lg = '4') use ($el, $heading, $para, $col, $icon_tile) {
    return $col(array(
        $el('div', 'h-100 p-4 rounded border', $title, array(
            $icon_tile($icon_name, 'mb-3'),
            $heading('h3', $title, 'pgl-display h5 mb-2'),
            $para($text, 'small text-body-secondary mb-0'),
        )),
    ), '6', $lg);
};

// The gallery in four figures, in one row.
$figure_row = function () use ($el, $para, $row, $col, $figures) {
    $cols = array();
    foreach ($figures as $f) {
        $cols[] = $col(array(
            $el('div', 'text-center', $f['label'], array(
                $para($f['value'], 'pgl-display display-5 mb-1'),
                $para($f['label'], 'small text-uppercase fw-semibold text-body-secondary mb-0'),
            )),
        ), '3', '', '', '6');
    }
    return $row($cols, '4');
};

// The opening hours as a short list, for the visit page.
$hours_list = function ($class = 'list-unstyled mb-0') use ($el, $span, $opening_hours) {
    $items = array();
    foreach ($opening_hours as $h) {
        $items[] = $el('li', 'd-flex justify-content-between gap-3 py-2 border-bottom', $h['days'], array(
            $span($h['days'], '', lang('Days')),
            $span($h['hours'], 'pgl-price fw-semibold text-end', lang('Hours')),
        ));
    }
    return $el('ul', $class, lang('Opening Hours'), $items);
};

// Buying a work in four numbered steps.
$buying_step_list = function () use ($el, $step, $buying_steps) {
    $items = array();
    foreach ($buying_steps as $n => $s) $items[] = $step($n + 1, $s['title'], $s['text']);
    return $el('ol', 'list-unstyled mb-0', lang('Steps'), $items);
};

// The cards of the shared data, in their order.
$advisory_cols = array();
foreach (array_keys($advisory) as $key) $advisory_cols[] = $advisory_card($key);
$testimonial_cols = array();
foreach (array_keys($testimonials) as $n) $testimonial_cols[] = $testimonial_card($n);

// The mediums as links that open the artists of each.
$medium_links = array();
foreach ($mediums as $title) {
    $medium_links[] = $link($title, '{{page:artists}}?' . $query(array('medium' => $title)), 'btn btn-outline-secondary');
}

// ── Home ────────────────────────────────────────────────────────────────

$public_pages[] = array(
    'key'              => 'home',
    'name'             => lang('home'),
    'folder'           => 'public',
    'title'            => lang('Home Page'),
    'meta_description' => lang('Contemporary art by the artists we represent: exhibitions now on and coming soon, works to see and buy, private viewings and art advisory.'),
    'tree'             => $page(array(
        // The way in: the exhibition now on, in a large picture with its
        // title, and the two things most visitors come for.
        $el('section', 'pgl-hero py-5', lang('Hero'), array(
            $container(array(
                $row(array(
                    $col(array($fx($el('div', '', lang('Text'), array(
                        $para(lang('Now On'), 'pgl-eyebrow text-uppercase fw-semibold text-body-secondary mb-3'),
                        $heading('h1', $exhibitions['after_hours']['title'], 'pgl-display display-3 mb-2'),
                        $para($artists['lena']['name'], 'h5 fw-normal mb-3'),
                        $para($exhibitions['after_hours']['summary'], 'lead text-body-secondary mb-4'),
                        $el('div', 'd-flex flex-wrap gap-2', lang('Buttons'), array(
                            $link(lang('See the Exhibitions'), '{{page:exhibitions}}', 'btn btn-primary btn-lg px-4'),
                            $link(lang('Plan Your Visit'), '{{page:visit}}', 'btn btn-outline-primary btn-lg px-4'),
                        )),
                    )), array('effect' => 'slide-up', 'trigger' => 'load', 'duration' => 800))), '', '5'),
                    $col(array(
                        $fx($framed($photo('hero', 1400, 1050), lang('A large painting of an empty room at dusk hanging on a white gallery wall'), '4x3', false),
                            array('effect' => 'fade', 'trigger' => 'load', 'duration' => 1000, 'delay' => 200)),
                    ), '', '7'),
                ), '4', '', 'g-lg-5 align-items-center'),
            )),
        )),

        // The exhibitions now on and coming, read from the Exhibitions
        // collection.
        $el('section', 'py-5 border-top', lang('Exhibitions'), array(
            $container(array(
                $section_header(lang('On the walls'), lang('Exhibitions now on and coming soon'), lang('All exhibitions'), '{{page:exhibitions}}'),
                $widget('home_exhibitions'),
            )),
        )),

        // The next opening night as a printed invitation (the Art Gallery:
        // Private View Invitation block).
        $private_view('gl-home-opening', 'night_lines', lang('Thursday, 6 to 9 pm'),
            lang('opening night, private view, invitation, preview, launch')),

        // The artists the gallery represents, read from the Artists
        // collection, with the mediums they work in.
        $el('section', 'py-5', lang('Artists'), array(
            $container(array(
                $section_header(lang('The artists'), lang('The artists we represent'), lang('All artists'), '{{page:artists}}'),
                $widget('home_artists'),
                $el('div', 'd-flex flex-wrap gap-2 mt-4', lang('Mediums'), $medium_links),
            )),
        )),

        // The works on the walls, hung side by side with their wall labels
        // and whether each is still available (the Art Gallery: Hang
        // block).
        $hang('gl-home-hang', lang('In the rooms'), lang('On the walls now'),
            lang('Every work with its wall label, and whether it is still available.'),
            array(
                'last_table'  => array('large', 1200, 960, lang('A large painting of a café table after closing time')),
                'window_seat' => array('', 800, 1000, lang('A painting of an empty chair turned to a window')),
                'small_gate'  => array('small', 600, 800, lang('A small forged steel sculpture shaped like a gate')),
                'ash_vessel'  => array('', 900, 900, lang('A wood-fired stoneware vessel with an ash glaze')),
                'river_map'   => array('', 1000, 800, lang('An ink drawing of a river layered with cut paper')),
            ),
            lang('Browse the Works'), '{{page:works}}', lang('buy, price, collect, reserve, first work, available, sold')),

        $el('section', 'py-5 bg-body-tertiary', lang('Art Advisory'), array(
            $container(array(
                $section_header(lang('Beyond the exhibitions'), lang('Art advisory'), lang('How we can help'), '{{page:advisory}}'),
                $row(array_slice($advisory_cols, 0, 3), '4'),
            )),
        )),

        // What collectors say: sample words for the gallery to replace, and
        // after them the gallery's own Google reviews, which show once
        // Google Reviews is set up.
        $el('section', 'py-5', lang('Collector Stories'), array(
            $container(array(
                $section_header(lang('Collectors'), lang('What collectors say')),
                $row($testimonial_cols, '4'),
                $widget('google_reviews'),
            )),
        )),

        $el('section', 'py-5 bg-body-tertiary', lang('From the Journal'), array(
            $container(array(
                $section_header(lang('Journal'), lang('Studio visits and conversations'), lang('All articles'), '{{page:blog}}'),
                $widget('home_posts'),
            )),
        )),
    )),
);

// ── About ───────────────────────────────────────────────────────────────

$about_values = array(
    array('icon' => 'bi-people', 'title' => lang('Artists first'), 'text' => lang('We show only the artists we represent and follow each of them for years, not for one season.')),
    array('icon' => 'bi-door-open', 'title' => lang('Open to everyone'), 'text' => lang('Entry is always free, every opening night is open to all, and no question about a work is a silly one.')),
    array('icon' => 'bi-eye', 'title' => lang('Prices in the open'), 'text' => lang('Every work has its price on the list in the room; ask and we tell you, whoever you are.')),
);
$about_value_tiles = array();
foreach ($about_values as $v) $about_value_tiles[] = $feature_tile($v['icon'], $v['title'], $v['text']);

$public_pages[] = array(
    'key'              => 'about',
    'name'             => lang('about'),
    'folder'           => 'public',
    'title'            => lang('About Us'),
    'meta_description' => lang('A contemporary art gallery in a former print workshop: our story, the artists we represent and how we work with collectors.'),
    'tree'             => $page(array(
        $page_header(lang('About Us'), $gallery['tagline'] . '.'),
        $story_band('gl-our-story', lang('Our story'), lang('From a print workshop to a gallery'),
            array($gallery['story']),
            $photo('about', 1200, 900), lang('The long white front room of the gallery with paintings on both walls'), false, array(),
            lang('history, who we are, founded, building')),
        $el('section', 'py-4 border-top border-bottom', lang('Figures'), array(
            $container(array($figure_row())),
        )),
        $el('section', 'py-5', lang('Our Values'), array(
            $container(array(
                $section_header(lang('How we work'), lang('What we believe in')),
                $row($about_value_tiles, '4'),
            )),
        ), $searchable('gl-values', lang('values, approach, prices, free entry'))),
        $el('section', 'py-5 bg-body-tertiary', lang('Artists'), array(
            $container(array(
                $el('div', 'd-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3', lang('Text'), array(
                    $el('div', '', lang('Text'), array(
                        $heading('h2', lang('Meet the artists'), 'pgl-display h4 mb-1'),
                        $para(lang('Painters, sculptors, a photographer, a draughtswoman and a potter, each with a studio of their own.'), 'text-body-secondary mb-0'),
                    )),
                    $link(lang('Artists'), '{{page:artists}}', 'btn btn-primary px-4 text-nowrap'),
                )),
            )),
        )),
    )),
);

// ── Visit ───────────────────────────────────────────────────────────────

$ways_here = array(
    array('icon' => 'bi-train-front', 'title' => lang('By tram'), 'text' => lang('The Old Harbour stop is a two-minute walk; follow the harbour wall to the foundry chimney.')),
    array('icon' => 'bi-bicycle', 'title' => lang('By bicycle'), 'text' => lang('Racks stand in the courtyard beside the sculptures, inside the gate.')),
    array('icon' => 'bi-universal-access', 'title' => lang('Access'), 'text' => $gallery['access'] . '.'),
);
$way_tiles = array();
foreach ($ways_here as $w) $way_tiles[] = $feature_tile($w['icon'], $w['title'], $w['text']);

// The map of the gallery's places: the "Map of places" block of the palette
// (Locations: Map of Places) drawn with its own structure, classes and data
// attributes. assets/js/pg_map.js fills it on the site from the page's form
// list (the Gallery Places collection, the gallery_places widget): a card per
// place with its address, hours, phone and directions, and a map once Site
// Settings › Features › Maps is on; until then the still picture leaves and
// the cards take the row. The sample card is the canvas's only; the page
// drops it.
$map_picture = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 260" fill="none" aria-hidden="true">'
    . '<rect width="400" height="260" rx="16" fill="currentColor" fill-opacity=".05"/>'
    . '<path d="M0 190C80 170 120 215 200 200S330 150 400 170V260H0Z" fill="currentColor" fill-opacity=".1"/>'
    . '<rect x="250" y="30" width="90" height="60" rx="10" fill="currentColor" fill-opacity=".08"/>'
    . '<path d="M0 70H400M0 140H400M90 0V260M210 0V260M320 0V260M30 0L180 260" stroke="currentColor" stroke-opacity=".18" stroke-width="6"/>'
    . '<g fill="currentColor"><path d="M210 112c-11 0-20 9-20 20 0 15 20 36 20 36s20-21 20-36c0-11-9-20-20-20Z"/></g>'
    . '<g fill="var(--bs-body-bg, #fff)"><circle cx="210" cy="132" r="7"/></g></svg>';
$map_block = function () use ($el, $heading, $para, $link, $span, $row, $col, $attr, $map_picture, $places) {
    $p = $places[0];
    $sample = $el('li', 'pg-map-card', lang('Place'), array(
        $heading('h3', $p['name'], 'h6 mb-1'),
        $para($p['address'], 'mb-1'),
        $para($p['hours'], 'mb-1 text-body-secondary small'),
        $link($p['phone'], '#', 'd-inline-block mb-2', array(), array('_label' => lang('Phone'))),
        $el('div', 'd-flex flex-wrap gap-2', lang('Links'), array(
            $link(lang('Directions'), '#', 'btn btn-sm btn-outline-primary', array(), array('_label' => lang('Directions'))),
        )),
    ), array('_attrs' => array($attr('data-pg-map-sample', ''))));
    return $el('div', '', lang('Map of Places'), array(
        $el('div', 'mb-4', lang('Search'), array(
            $el('label', 'form-label', lang('Search Label'), array($span(lang('Search by town, postcode or name'), '', lang('Text'))),
                array('_attrs' => array($attr('for', 'gl-map-q')))),
            $el('input', 'form-control', lang('Search Box'), array(), array('id' => 'gl-map-q', '_attrs' => array(
                $attr('type', 'search'), $attr('data-pg-map-search', ''), $attr('autocomplete', 'off'),
            ))),
        )),
        $row(array(
            $col(array(
                $el('div', 'pg-map-picture text-primary', lang('Map Picture'), array(
                    array('type' => 'content', 'props' => array('contentType' => 'svg', 'html' => $map_picture, 'cssClass' => ''), 'children' => array()),
                ), array('_attrs' => array($attr('data-pg-map-picture', '')))),
            ), '', '7'),
            $col(array(
                $el('p', 'small text-body-secondary mb-2', lang('Status'), array(), array('_attrs' => array(
                    $attr('data-pg-map-status', ''), $attr('role', 'status'), $attr('aria-live', 'polite'),
                ))),
                $el('ul', 'pg-map-list', lang('Places'), array($sample), array('_attrs' => array($attr('data-pg-map-list', '')))),
            ), '', '5'),
        ), '4'),
    ), array('_attrs' => array($attr('data-pg-map', '')), '_fx' => array('effect' => 'fade', 'trigger' => 'view')));
};

$public_pages[] = array(
    'key'              => 'visit',
    'name'             => lang('visit'),
    'folder'           => 'public',
    'title'            => lang('Visit'),
    'meta_description' => lang('Where the gallery is, its opening hours and free entry, how to get here and how to book a private viewing outside the opening hours.'),
    'tree'             => $page(array(
        $page_header(lang('Visit'), lang('Entry is free. Walk in during opening hours, or book a private viewing for a quiet look at any time.')),
        $el('section', 'py-5', lang('Address'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $para(lang('Find us'), 'pgl-eyebrow text-uppercase fw-semibold text-body-secondary mb-2'),
                        $heading('h2', $gallery['address'], 'pgl-display h3 mb-3'),
                        $el('ul', 'list-unstyled mb-4', lang('Contact Details'), array(
                            $el('li', 'd-flex gap-2 mb-2', lang('Phone'), array(
                                $icon('bi-telephone'),
                                $link($gallery['phone'], $tel($gallery['phone']), 'link-body-emphasis text-decoration-none'),
                            )),
                            $el('li', 'd-flex gap-2 mb-0', lang('Email'), array(
                                $icon('bi-envelope'),
                                $link($gallery['email'], 'mailto:' . $gallery['email'], 'link-body-emphasis text-decoration-none text-break'),
                            )),
                        )),
                        $heading('h3', lang('Opening hours'), 'h6 mb-2'),
                        $hours_list('list-unstyled mb-4'),
                        $el('div', 'd-flex flex-wrap gap-2', lang('Buttons'), array(
                            $link(lang('Book a Private Viewing'), '{{page:viewing}}', 'btn btn-primary px-4'),
                            $link(lang('Open in maps'), 'https://www.openstreetmap.org/search?query=' . rawurlencode($gallery['address']), 'btn btn-outline-primary px-4', array($attr('rel', 'noopener')), array('target' => '_blank')),
                        )),
                    ), '', '5'),
                    $col(array($framed($photo('visit', 1400, 1050), lang('The gallery\'s brick front with its tall windows and the foundry chimney behind'))), '', '7'),
                ), '4', '', 'g-lg-5 align-items-center'),
            )),
        ), $searchable('gl-address', lang('address, map, directions, opening hours, free entry, where'))),
        $el('section', 'pb-5', lang('Map of Places'), array(
            $container(array(
                $section_header(lang('On the map'), lang('The gallery and around it')),
                $map_block(),
                $widget('gallery_places'),
            )),
        ), $searchable('gl-places-map', lang('map, directions, address, tram stop, courtyard, entrance'))),
        $el('section', 'py-5 bg-body-tertiary', lang('How to Get Here'), array(
            $container(array(
                $section_header(lang('On the way'), lang('How to get here')),
                $row($way_tiles, '4'),
            )),
        ), $searchable('gl-travel', lang('tram, bicycle, parking, wheelchair, lift, access'))),
        $story_band('gl-openings', lang('Opening nights'), lang('Every exhibition opens with a night for everyone'),
            array(lang('The artist is there, the doors are open to anyone and there is no list to be on. Opening nights are announced on each exhibition\'s page and in the newsletter.')),
            $photo('opening', 1200, 900), lang('Visitors talking in front of large photographs on an opening night'), true,
            array($link(lang('Subscribe to the Newsletter'), '{{page:newsletter}}', 'btn btn-outline-primary px-4')),
            lang('opening, private view, vernissage, event, invitation')),
    )),
);

// ── Art advisory ────────────────────────────────────────────────────────

$public_pages[] = array(
    'key'              => 'advisory',
    'name'             => lang('art-advisory'),
    'folder'           => 'public',
    'title'            => lang('Art Advisory'),
    'meta_description' => lang('Help with a first work, a growing collection, art for a workplace, a commission or framing: what the gallery does beyond its exhibitions.'),
    'tree'             => $page(array(
        $page_header(lang('Art Advisory'), lang('Whether it is your first work or your fiftieth, we help you find, buy, frame and hang it.')),
        $el('section', 'py-5', (lang(array('string' => 'Services (booked)', 'if_known' => true)) ?? lang('Services')), array(
            $container(array(
                $row($advisory_cols, '4'),
            )),
        ), $searchable('gl-advisory', lang('advice, consultant, corporate, office, commission, framing, installation'))),
        $el('section', 'py-5 bg-body-tertiary', lang('Buying a Work'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $para(lang('Collecting'), 'pgl-eyebrow text-uppercase fw-semibold text-body-secondary mb-2'),
                        $heading('h2', lang('How buying a work goes'), 'pgl-display h2 mb-3'),
                        $para(lang('No pressure and no hidden costs: a work is yours only when you are sure, and it arrives framed, insured and with its certificate.'), 'text-body-secondary mb-4'),
                        $link(lang('Ask About a Work'), '{{page:enquire}}', 'btn btn-primary px-4'),
                    ), '', '5'),
                    $col(array($buying_step_list()), '', '7'),
                ), '4', '', 'g-lg-5'),
            )),
        ), $searchable('gl-buying', lang('buy, reserve, payment, delivery, certificate, insurance'))),
    )),
);

// ── Questions ───────────────────────────────────────────────────────────
// Three accordions: visiting, buying and the artists. Each question is a
// search section of its own ($faq).
$faq_group = function ($id, $title, $items) use ($el, $heading, $faq) {
    $children = array();
    foreach ($items as $n => $q) $children[] = $faq($n + 1, $q[0], $q[1], $q[2], $id);
    return $el('div', 'mb-5', $title, array(
        $heading('h2', $title, 'pgl-display h4 mb-3'),
        $el('div', 'accordion accordion-flush', lang('Questions'), $children, array('id' => $id)),
    ));
};

$public_pages[] = array(
    'key'              => 'faq',
    'name'             => lang('faq'),
    'folder'           => 'public',
    'title'            => lang('Frequently Asked Questions'),
    'meta_description' => lang('Answers about visiting the gallery, opening nights, buying and reserving a work, prices, delivery and commissions.'),
    'tree'             => $page(array(
        $page_header(lang('Frequently Asked Questions'), lang('Visiting, buying and the artists. Not answered here? Ask us about any work.')),
        $el('section', 'py-5', lang('Questions'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $faq_group('gl-faq-visit', lang('Visiting'), array(
                            array(lang('Is there an entry fee?'), lang('No. Entry to every exhibition is free, and so is every opening night.'), lang('ticket, price, free, admission')),
                            array(lang('Can I see the works outside opening hours?'), lang('Yes: book a private viewing for a morning, an afternoon or an evening, alone or with a few people.'), lang('appointment, private view, Sunday, Monday')),
                        )),
                        $faq_group('gl-faq-buying', lang('Buying a work'), array(
                            array(lang('How do I know the price of a work?'), lang('Most prices are on the work\'s page and on the list in the room. For a work marked "price on request", send an enquiry and we answer the same day.'), lang('price, cost, how much, price list')),
                            array(lang('Can I reserve a work?'), lang('Yes, for a few days while you decide. Ask from the work\'s page; nothing is paid before you are sure.'), lang('hold, reserve, deposit')),
                            array(lang('Do you deliver and hang works?'), lang('We frame, pack, insure and deliver every work, and our technician hangs or sets it if you wish.'), lang('delivery, shipping, framing, installation, abroad')),
                        )),
                        $faq_group('gl-faq-artists', lang('The artists'), array(
                            array(lang('Can I commission a work?'), lang('Yes. Tell us the place, the size and the occasion; we agree the brief and the price with the artist before they begin.'), lang('commission, custom, bespoke')),
                            array(lang('Can I meet the artists?'), lang('At every opening night, and on a studio visit we arrange for collectors.'), lang('studio visit, meet, talk')),
                        )),
                    ), '', '8'),
                ), '4', 'center'),
            )),
        )),
    )),
);

// The home page's lists: its exhibitions (home_exhibitions) come with the
// exhibitions, its artists (home_artists) with the artists and its
// articles (home_posts) with the standard pages. This part places only the
// gallery's Google reviews.
$public_widgets = array(

    // The places under the map, with the way to each: the form list the map
    // block reads its places from (places.php takes the page's first form
    // list), public, every place on one page.
    'gallery_places' => array(
        'page'   => 'visit',
        'slug'   => lang('form-list'),
        'config' => array(
            'regionType'          => 'form_list_view',
            'custom_form_page_id' => '{{tab:place_entry}}',
            'items_per_page'      => 50,
            'order_by_field'      => 'name',
            'order_by_direction'  => 'ASC',
            'empty_message'       => lang('No places on the map yet.'),
        ),
        'tree'   => $widget_root(array(
            $row(array($loop(array(
                $col(array(
                    $el('div', 'd-flex align-items-start gap-3 h-100 p-4 rounded bg-body-tertiary', lang('Place Card'), array(
                        $icon('bi-signpost-split', 'fs-4 text-primary'),
                        $el('div', 'min-w-0', lang('Details'), array(
                            $heading('h3', $places[0]['name'], 'h6 mb-1', $bind('name')),
                            $el('p', 'pg-hide-if-empty small text-body-secondary mb-0', lang('Getting Here'), array(
                                $span($places[0]['getting_here'], 'pg-field-value', lang('Value'), $bind('getting_here')),
                            )),
                        )),
                    )),
                ), '6'),
            ))), '4', '', 'mt-4'),
        )),
    ),

    // The gallery's Google rating and its newest reviews, under the
    // collectors' words on the home page. The widget draws nothing until a
    // Places key and the gallery's Place ID are saved, and this layout shows
    // only while Google returns reviews. Google asks for each review's
    // author and its link, and for "Google Maps" beside what is shown
    // without a map.
    'google_reviews' => array(
        'page'   => 'home',
        'slug'   => lang('google-reviews'),
        'config' => array('regionType' => 'google_reviews'),
        'tree'   => $widget_root(array(
            $el('div', 'mt-5 pt-5 border-top', lang('Google Reviews'), array(
                $el('div', 'd-flex flex-wrap align-items-end justify-content-between gap-3 mb-4', lang('Section Header'), array(
                    $el('div', '', lang('Title'), array(
                        $para(lang('Visitors on Google'), 'pgl-eyebrow text-uppercase fw-semibold text-body-secondary mb-2'),
                        $heading('h2', lang('Reviews on Google'), 'pgl-display h3 mb-0'),
                    )),
                    $el('p', 'd-flex flex-wrap align-items-center gap-2 mb-0', lang('Rating'), array(
                        $icon('bi-star-fill', 'text-warning'),
                        $span('4.8', 'fs-5 fw-bold pgl-price', lang('Average Rating'), $bind('__place_rating')),
                        $el('span', 'small text-body-secondary', lang('Number of ratings'), array(
                            $span('120', '', lang('Number'), $bind('__place_review_count')),
                            $span(' ' . lang('ratings'), '', lang('Label')),
                        )),
                    )),
                )),
                $row(array($loop(array($col(array(
                    $el('article', 'h-100 p-4 rounded border bg-body d-flex flex-column', lang('Review'), array(
                        $el('div', 'd-flex align-items-center gap-3 mb-3', lang('Author'), array(
                            $image('', '', 'rounded-circle flex-shrink-0 object-fit-cover', array('width' => '44', 'height' => '44',
                                '_attrs' => array($attr('referrerpolicy', 'no-referrer'), $attr('loading', 'lazy')),
                                '_bindings' => array('src' => '__review_author_photo', 'eo_visible_if' => 'review_has_photo'))),
                            $el('div', '', lang('Name and time'), array(
                                $link(lang('Author name'), '#', 'd-block fw-semibold link-body-emphasis text-decoration-none', array(),
                                    array('target' => '_blank', 'rel' => 'noopener', '_bindings' => array('href' => '__review_author_url', 'text' => '__review_author_name'))),
                                $span(lang('2 weeks ago'), 'small text-body-secondary', lang('When'), $bind('__review_relative_time')),
                            )),
                        )),
                        $el('p', 'small mb-2', lang('Review rating'), array(
                            $icon('bi-star-fill', 'text-warning'),
                            $span('5', 'ms-1 fw-semibold', lang('Rating'), $bind('__review_rating')),
                            $span('/5', 'text-body-secondary', lang('Out of')),
                        )),
                        $el('p', 'pgl-quote fs-6 mb-4 flex-grow-1', lang('Review text'), array(), array('text' => lang('Review text'),
                            '_bindings' => array('text' => '__review_text', 'eo_visible_if' => 'review_has_text'))),
                        $link(lang('Read on Google Maps'), '#', 'small link-body-emphasis', array(),
                            array('target' => '_blank', 'rel' => 'noopener', '_bindings' => array('href' => '__review_url'))),
                    ), array('_fx' => array('effect' => 'fade', 'trigger' => 'view'))),
                ), '6', '4')))), '4'),
                $el('div', 'd-flex flex-wrap justify-content-between align-items-center gap-2 mt-4 small', lang('Attribution'), array(
                    $link(lang('See all reviews on Google Maps'), '#', 'link-body-emphasis', array(),
                        array('target' => '_blank', 'rel' => 'noopener', '_bindings' => array('href' => '__place_maps_url'))),
                    $span('Google Maps', 'text-body-secondary notranslate', lang('Google attribution'),
                        array('_attrs' => array($attr('translate', 'no')), '_bindings' => array('text' => '__google_attribution'))),
                )),
            ), $show_when('has_reviews')),
        )),
    ),
);

return array('pages' => $public_pages, 'widgets' => $public_widgets);
