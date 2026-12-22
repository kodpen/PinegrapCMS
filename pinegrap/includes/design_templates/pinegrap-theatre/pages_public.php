<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Design template "Theatre", its public pages: home, your visit (box
 * office hours, ticket bands, access performances, getting there,
 * facilities), support (friends and other ways to help), about and the
 * questions page. Included after parts.php in the same scope (its builders
 * and the theatre's data); returns array('pages' => ..., 'widgets' => ...).
 *
 * Every figure comes from parts.php ($theatre, $box_office_hours, $tickets,
 * $tiers, $genres, $access_types, $facilities, $getting_there, $people,
 * $figures, $testimonials). No price is written here: the seat plan, the
 * concessions and the friends tiers place listings of shop.php, which read
 * it from the product. No page here links a shop page and each stands on a
 * site without the shop, where the bands and tiers are named with no price.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}


// A picture in a framed ratio, loaded lazily unless it is the first thing
// a page shows.
$framed = function ($src, $alt, $ratio = '4x3', $lazy = true) use ($el, $image, $attr) {
    $extra = $lazy ? array('_attrs' => array($attr('loading', 'lazy'))) : array();
    return $el('div', 'ratio ratio-' . $ratio . ' overflow-hidden rounded-4 bg-body-tertiary', lang('Picture Frame'), array(
        $image($src, $alt, 'object-fit-cover', $extra),
    ));
};

// A band of text beside a picture; $flip puts the picture first from lg up.
// The band is a search section under its anchor $id, with the topics a
// visitor may search for that it does not say itself.
$story_band = function ($id, $eyebrow, $title, $texts, $picture, $alt, $flip = false, $more = array(), $topics = '', $class = 'py-5')
    use ($el, $heading, $para, $container, $row, $col, $framed, $searchable) {
    $words = array(
        $para($eyebrow, 'pth-eyebrow text-uppercase fw-semibold text-primary mb-2'),
        $heading('h2', $title, 'pth-display h2 mb-3'),
    );
    $last = count($texts) - 1;
    foreach (array_values($texts) as $n => $t) {
        $words[] = $para($t, 'text-body-secondary ' . ($n === $last && empty($more) ? 'mb-0' : 'mb-3'));
    }
    return $el('section', $class, $title, array(
        $container(array(
            $row(array(
                $col(array_merge($words, $more), '', '6', '', '12', $flip ? 'order-lg-last' : ''),
                $col(array($framed($picture, $alt)), '', '6'),
            ), '4', '', 'g-lg-5 align-items-center'),
        )),
    ), $searchable($id, $topics));
};

// A tile with an icon, a title and a line: facilities, the way there and
// the ways to help.
$feature_tile = function ($icon_name, $title, $text, $lg = '4', $more = array()) use ($el, $heading, $para, $col, $icon_tile) {
    return $col(array(
        $el('div', 'h-100 p-4 bg-body border rounded-3', $title, array_merge(array(
            $icon_tile($icon_name, 'mb-3'),
            $heading('h3', $title, 'pth-display h5 mb-2'),
            $para($text, 'small text-body-secondary mb-0'),
        ), $more)),
    ), '6', $lg);
};

// A band that sends a question to the contact page.
$ask_band = function ($title, $text) use ($el, $heading, $para, $link, $container) {
    return $el('section', 'py-5', lang('Write to Us'), array(
        $container(array(
            $el('div', 'd-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3', lang('Text'), array(
                $el('div', '', lang('Text'), array(
                    $heading('h2', $title, 'pth-display h4 mb-1'),
                    $para($text, 'text-body-secondary mb-0'),
                )),
                $link(lang('Contact Us'), '{{page:contact}}', 'btn btn-primary px-4 text-nowrap'),
            )),
        )),
    ));
};

// The band of figures under a page's opening.
$figures_band = function () use ($el, $container, $figure_row) {
    return $el('section', 'py-4 border-top border-bottom bg-body-tertiary', lang('Figures'), array(
        $container(array($figure_row())),
    ));
};

// The cards and tiles of the shared data, in their order.
$genre_cols = array();
foreach (array_keys($genres) as $key) $genre_cols[] = $genre_card($key);
$access_cols = array();
foreach (array_keys($access_types) as $key) $access_cols[] = $access_card($key);
// The bands the seat plan does not draw, for who you are, not where you
// sit; these and the tiers' cards stand in for the shop's listings on a
// site without it.
$concession_cols = array();
foreach (array('concession', 'young') as $key) $concession_cols[] = $ticket_card($key);
$tier_cols = array();
foreach (array_keys($tiers) as $key) $tier_cols[] = $tier_card($key);
$facility_tiles = array();
foreach ($facilities as $f) $facility_tiles[] = $feature_tile($f['icon'], $f['title'], $f['text']);
$way_tiles = array();
foreach ($getting_there as $g) $way_tiles[] = $feature_tile($g['icon'], $g['title'], $g['text'], '3');
$person_cols = array();
foreach (array_keys($people) as $n) $person_cols[] = $person_card($n);
$testimonial_cols = array();
foreach (array_keys($testimonials) as $n) $testimonial_cols[] = $testimonial_card($n);
$stage_lines = array();
foreach ($stages as $s) $stage_lines[] = $s['title'] . ': ' . $s['seats'];

// The other ways to help (the support page): each opens the contact page,
// where the theatre's team answers.
$help_ways = array(
    array('icon' => 'bi-heart', 'title' => lang('Make a gift'),
        'text' => lang('Every gift helps us make new work and keep a part of every house at a price anyone can pay.')),
    array('icon' => 'bi-star', 'title' => lang('Name a seat'),
        'text' => lang('Put your name, or the name of someone you love, on a seat in the Main House.')),
    array('icon' => 'bi-briefcase', 'title' => lang('Partner with us'),
        'text' => lang('Companies sponsor a production or the youth theatre, and entertain their guests at our shows.')),
    array('icon' => 'bi-people', 'title' => lang('Volunteer'),
        'text' => lang('Welcome audiences as an usher, help backstage or at the youth theatre: training is given.')),
);
$help_tiles = array();
foreach ($help_ways as $h) {
    $help_tiles[] = $feature_tile($h['icon'], $h['title'], $h['text'], '3', array(
        $link(lang('Talk to us'), '{{page:contact}}', 'd-inline-block small fw-semibold link-primary mt-3'),
    ));
}

// ── Home ────────────────────────────────────────────────────────────────

// A half of the home page's Off the Stage section: its picture, then the
// words and the ways on. A search section
// under its anchor $id.
$offstage = function ($id, $eyebrow, $title, $text, $picture, $alt, $buttons, $topics) use ($el, $heading, $para, $image, $attr, $th_eyebrow) {
    return $el('article', 'h-100', $title, array(
        $el('div', 'ratio ratio-16x9 overflow-hidden rounded-4 bg-body-tertiary mb-4', lang('Picture Frame'), array(
            $image($picture, $alt, 'object-fit-cover', array('_attrs' => array($attr('loading', 'lazy')))),
        )),
        $th_eyebrow($eyebrow),
        $heading('h2', $title, 'pth-display h3 mb-3'),
        $para($text, 'text-body-secondary mb-4'),
        $el('div', 'd-flex flex-wrap gap-2', lang('Buttons'), $buttons),
    ), array('id' => $id, 'searchSection' => true, 'searchKeywords' => $topics));
};

$public_pages[] = array(
    'key'              => 'home',
    'name'             => lang('home'),
    'folder'           => 'public',
    'title'            => lang('Home Page'),
    'meta_description' => lang('New plays, musicals, dance, opera and family shows on two stages, with a youth theatre and spaces to hire.'),
    'tree'             => $page(array(
        // The way in: the production on stage now, its stage and an
        // evening's running order.
        $th_curtain(),

        // Theatre (Season Playbill): the productions playing now, read
        // from the Productions collection.
        $el('section', 'py-5 bg-body-tertiary', lang('Theatre (Season Playbill)'), array(
            $container(array(
                $fx($el('div', 'd-flex flex-column flex-md-row align-items-md-end justify-content-between gap-3 mb-4', lang('Section Header'), array(
                    $el('div', '', lang('Text'), array(
                        $th_eyebrow(lang('The Season')),
                        $heading('h2', lang('On our stages this season'), 'display-5 mb-2'),
                        $para($theatre['tagline'], 'lead text-body-secondary mb-0'),
                    )),
                    $th_second(lang('See the whole season'), '{{page:season}}'),
                )), $fade_in),
                $widget('home_productions'),
            )),
        ), $searchable('th-home-season', lang('plays, musicals, comedy, dance, ballet, opera, children, family, what\'s on'))),

        // The next performances, read from the Performances collection.
        $el('section', 'py-5', lang('Coming Up'), array(
            $container(array(
                $fx($section_header(lang('What\'s On'), lang('The next performances'), lang('All Performances'), '{{page:whats_on}}'), $fade_in),
                $widget('home_performances'),
            )),
        )),

        $th_cast(),

        $th_seats('home_seats', 'th-home-seats', lang('tickets, prices, seats, stalls, circle, balcony, access'), 'py-5 bg-body-tertiary'),

        // Off the stage: the youth theatre and schools, and the spaces to
        // hire, side by side, coming in one after the other.
        $el('section', 'py-5', lang('Off the Stage'), array(
            $container(array(
                $rise($row(array(
                    $col(array($offstage('th-home-learning', lang('Learning'), lang('A stage for young people'),
                        lang('Hundreds of young people act, write and make theatre with us every week, and schools come for backstage tours and a play made in a single day.'),
                        $photo('home-learning', 1200, 675), lang('Young actors rehearsing on a bare stage'),
                        array(
                            $link(lang('Learning'), '{{page:learning}}', 'btn btn-primary px-4'),
                            $th_second(lang('Book a School Workshop'), '{{page:school_group}}'),
                        ), lang('youth theatre, drama classes, schools, education, workshops, children'))), '', '6'),
                    $col(array($offstage('th-home-hire', lang('Hire a Space'), lang('Your event on our stage'),
                        lang('Two stages, a rehearsal room and a foyer bar for conferences, launches, parties and filming, with our technical team on hand.'),
                        $photo('home-hire', 1200, 675), lang('An empty auditorium with a lectern on stage'),
                        array(
                            $link(lang('Hire a Space'), '{{page:hire}}', 'btn btn-primary px-4'),
                        ), lang('venue hire, conference, meeting room, private event, filming'))), '', '6'),
                ), '4', '', 'g-lg-5'), 150),
            )),
        )),

        // What audiences say: sample words for the theatre to replace, and
        // beside them its own Google reviews, which show once Google Reviews
        // is set up under Site Settings.
        $el('section', 'py-5 bg-body-tertiary', lang('Testimonials'), array(
            $container(array(
                $fx($section_header(lang('Our audiences'), lang('What audiences say')), $fade_in),
                $rise($row($testimonial_cols, '4')),
                $widget('google_reviews'),
            )),
        )),

        $el('section', 'py-5', lang('Latest News'), array(
            $container(array(
                $fx($section_header(lang('News'), lang('News from the theatre'), lang('All News'), '{{page:blog}}'), $fade_in),
                $widget('home_posts'),
            )),
        )),
    )),
);

// ── Your visit ──────────────────────────────────────────────────────────

// The map: the palette's "Map of places" block (Locations: Map of Places)
// with its own structure, classes and data attributes. assets/js/pg_map.js
// fills it on the site from the page's form list (theatre_places): a card
// per place with its address, hours, phone and directions, and a map once
// Site Settings › Features › Maps is on; until then the still picture
// leaves and the cards take the row. The sample card is the canvas's only;
// the page drops it.
$map_picture = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 260" fill="none" aria-hidden="true">'
    . '<rect width="400" height="260" rx="16" fill="currentColor" fill-opacity=".05"/>'
    . '<path d="M0 190C80 170 120 215 200 200S330 150 400 170V260H0Z" fill="currentColor" fill-opacity=".1"/>'
    . '<rect x="250" y="30" width="90" height="60" rx="10" fill="currentColor" fill-opacity=".08"/>'
    . '<path d="M0 70H400M0 140H400M90 0V260M210 0V260M320 0V260M30 0L180 260" stroke="currentColor" stroke-opacity=".18" stroke-width="6"/>'
    . '<g fill="currentColor"><path d="M210 112c-11 0-20 9-20 20 0 15 20 36 20 36s20-21 20-36c0-11-9-20-20-20Z"/></g>'
    . '<g fill="var(--bs-body-bg, #fff)"><circle cx="210" cy="132" r="7"/></g></svg>';
$map_block = function () use ($el, $heading, $para, $link, $span, $row, $col, $attr, $map_picture, $map_places) {
    $first = $map_places[0];
    $sample = $el('li', 'pg-map-card', lang('Place'), array(
        $heading('h3', $first['name'], 'h6 mb-1'),
        $para($first['address'], 'mb-1'),
        $para($first['hours'], 'mb-1 text-body-secondary small'),
        $link($first['phone'], '#', 'd-inline-block mb-2', array(), array('_label' => lang('Phone'))),
        $el('div', 'd-flex flex-wrap gap-2', lang('Links'), array(
            $link(lang('Directions'), '#', 'btn btn-sm btn-outline-primary', array(), array('_label' => lang('Directions'))),
        )),
    ), array('_attrs' => array($attr('data-pg-map-sample', ''))));
    return $el('div', '', lang('Map of Places'), array(
        $el('div', 'mb-4', lang('Search'), array(
            $el('label', 'form-label', lang('Search Label'), array($span(lang('Search by town, postcode or name'), '', lang('Text'))),
                array('_attrs' => array($attr('for', 'th-map-q')))),
            $el('input', 'form-control', lang('Search Box'), array(), array('id' => 'th-map-q', '_attrs' => array(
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
    'title'            => lang('Plan Your Visit'),
    'meta_description' => lang('Box office hours, ticket prices, access performances, how to get here and what you will find in the building.'),
    'tree'             => $page(array(
        $page_header(lang('Plan Your Visit'), $theatre['hours'] . '.'),
        $el('section', 'py-5', lang('Box Office'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $heading('h2', lang('Box office'), 'pth-display h3 mb-3'),
                        $hours_list(),
                    ), '', '5'),
                    $col(array(
                        $heading('h2', lang('Find us'), 'pth-display h3 mb-3'),
                        $para($theatre['address'], 'lead mb-2'),
                        $para($theatre['phone'] . ' · ' . $theatre['email'], 'text-body-secondary mb-4'),
                        $framed($photo('visit-front', 1200, 675), lang('The theatre\'s lit front at night, seen across the square'), '16x9'),
                    ), '', '7'),
                ), '4', '', 'g-lg-5'),
            )),
        ), $searchable('th-box-office', lang('box office, opening times, phone, address, location, map, doors'))),

        // Theatre (Seat Plan): the three levels, then the concessions as
        // cards, their prices from the shop.
        $th_seats('visit_seats', 'th-tickets', lang('tickets, prices, seats, stalls, circle, balcony, seat plan'), 'py-5 bg-body-tertiary'),
        $el('section', 'pb-5 bg-body-tertiary', lang('Concessions'), array(
            $container(array_merge(array($widget('visit_concessions')), $shop_on ? array() : array($rise($row($concession_cols, '4'))), array(
                $para(implode('. ', $stage_lines) . '.', 'small text-body-secondary mt-4 mb-2'),
                $para($shop_on
                    ? lang('Prices are for most performances; first nights and some visiting companies may differ. Book at the box office, on the phone or ask for a performance\'s date below.')
                    : lang('Ask for the prices and book at the box office or on the phone.'), 'mb-0'),
            ))),
        ), $searchable('th-concessions', lang('discount, concession, students, under 26, over 65, job seekers'))),

        $el('section', 'py-5', lang('Access Performances'), array(
            $container(array(
                $section_header(lang('Access'), lang('Access performances')),
                $para(lang('Each production has relaxed, captioned, audio-described and sign language interpreted performances. Choose one to see its dates.'), 'lead text-body-secondary mb-4'),
                $row($access_cols, '4'),
            )),
        ), $searchable('th-access', lang('accessibility, relaxed, captions, subtitles, audio description, sign language, deaf, blind, autism'))),

        $el('section', 'py-5 bg-body-tertiary', lang('Getting Here'), array(
            $container(array(
                $section_header(lang('Getting here'), lang('How to reach us')),
                $row($way_tiles, '4', '', 'mb-5'),
                $map_block(),
                $widget('theatre_places'),
            )),
        ), $searchable('th-getting-here', lang('directions, transport, parking, metro, bus, bike, map'))),

        $el('section', 'py-5', lang('Facilities'), array(
            $container(array(
                $section_header(lang('In the building'), lang('Facilities')),
                $row($facility_tiles, '4'),
            )),
        ), $searchable('th-facilities', lang('bar, cafe, food, cloakroom, wheelchair, toilets, hearing, families'))),

        $ask_band(lang('Coming with a group or with access needs?'), lang('Write to us before your visit and we will find the right seats for you.')),
    )),
);

// ── Support ─────────────────────────────────────────────────────────────

$public_pages[] = array(
    'key'              => 'support',
    'name'             => lang('support-us'),
    'folder'           => 'public',
    'title'            => lang('Support Us'),
    'meta_description' => lang('Become a friend, make a gift, name a seat or volunteer: the ways you can help the theatre make new work for everyone.'),
    'tree'             => $page(array(
        $page_header(lang('Support Us'), lang('The theatre is a charity: friends, donors and volunteers keep its doors open to everyone.')),
        $el('section', 'py-5', lang('Friends'), array(
            $container(array_merge(array(
                $section_header(lang('Friends of the theatre'), lang('Become a friend')),
                $para(lang('Book before tickets go on sale, pay no booking fees and get closer to the work, while your fee helps the theatre.'), 'lead text-body-secondary mb-4'),
                $widget('support_friends'),
            ), $shop_on ? array() : array($row($tier_cols, '4')), array(
                $para(lang('Join at the box office on your next visit, or write to us and we will send you the form.'), 'mt-4 mb-0'),
            ))),
        ), $searchable('th-friends', lang('friends, membership, member, patron, priority booking, annual'))),

        $el('section', 'py-5 bg-body-tertiary', lang('Other Ways to Help'), array(
            $container(array(
                $section_header(lang('Get involved'), lang('Other ways to help')),
                $row($help_tiles, '4'),
            )),
        ), $searchable('th-help', lang('donate, donation, volunteer, usher, sponsor, corporate, seat naming'))),

        $el('section', 'py-5', lang('Testimonials'), array(
            $container(array(
                $section_header(lang('Our audiences'), lang('Why people support us')),
                $row($testimonial_cols, '4'),
            )),
        )),

        $ask_band(lang('A question about giving?'), lang('Our team will gladly talk it through with you.')),
    )),
);

// ── About ───────────────────────────────────────────────────────────────

$public_pages[] = array(
    'key'              => 'about',
    'name'             => lang('about'),
    'folder'           => 'public',
    'title'            => lang('About Us'),
    'meta_description' => lang('A producing theatre that began in an old corn exchange: its story, its two stages and the people who make the shows.'),
    'tree'             => $page(array(
        $page_header(lang('About Us'), $theatre['tagline'] . '.'),
        $story_band('th-our-story', lang('Our story'), lang('It began with a company of actors'),
            array($theatre['story'], $theatre['licence'] . '.'),
            $photo('about-hall', 1200, 900), lang('The old corn exchange hall, now the theatre\'s Main House'), false, array(),
            lang('history, founders, charity, company, who we are')),
        $figures_band(),
        $el('section', 'py-5', lang('Our Team'), array(
            $container(array(
                $section_header(lang('Our people'), lang('Who makes the shows')),
                $row($person_cols, '4'),
            )),
        ), $searchable('th-team', lang('artistic director, staff, directors, crew, box office'))),
        $el('section', 'py-5 bg-body-tertiary', lang('Genres'), array(
            $container(array(
                $section_header(lang('On our stages'), lang('What we put on'), lang('The Whole Season'), '{{page:season}}'),
                $row($genre_cols, '4'),
            )),
        )),
        $ask_band(lang('A writer, a company or a performer?'), lang('Write to us about your work: we read every script and proposal sent.')),
    )),
);

// ── Questions ───────────────────────────────────────────────────────────
// Two accordions: your visit, and friends, groups and hire. Each question
// is a search section of its own ($faq).
$faq_group = function ($id, $title, $items) use ($el, $heading, $faq) {
    $children = array();
    foreach ($items as $n => $q) $children[] = $faq($n + 1, $q[0], $q[1], $q[2], $id);
    return $el('div', 'mb-5', $title, array(
        $heading('h2', $title, 'pth-display h4 mb-3'),
        $el('div', 'accordion', lang('Questions'), $children, array('id' => $id)),
    ));
};

$public_pages[] = array(
    'key'              => 'faq',
    'name'             => lang('faq'),
    'folder'           => 'public',
    'title'            => lang('Frequently Asked Questions'),
    'meta_description' => lang('Answers about tickets, latecomers, children, access performances, friends, school groups and hiring a space.'),
    'tree'             => $page(array(
        $page_header(lang('Frequently Asked Questions'), lang('Your visit, friends, groups and hire. Not answered here? Write to us.')),
        $el('section', 'py-5', lang('Questions'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $faq_group('th-faq-visit', lang('Your Visit'), array(
                            array(lang('How do I book tickets?'), lang('At the box office, on the phone or, where the theatre sells online, from the performance\'s page. Friends book before tickets go on sale.'), lang('booking, buy tickets, box office, reservation')),
                            array(lang('What if I arrive late?'), lang('Latecomers are seated at a suitable break, which may be the interval. Please arrive in good time.'), lang('late, latecomers, start time, curtain')),
                            array(lang('Can I bring children?'), lang('Each production gives an age guidance on its page. Every child needs a ticket, and family shows have relaxed performances.'), lang('kids, children, age, baby, family')),
                            array(lang('Can I exchange my ticket?'), lang('Yes, for another performance of the same production up to two days before, if seats are left.'), lang('exchange, refund, change date, cancel')),
                            array(lang('Is the theatre accessible?'), lang('Every level is step-free, with wheelchair spaces, headsets for every performance and access performances for each production. A companion of a disabled visitor comes free.'), lang('wheelchair, disabled, access, hearing, carer')),
                        )),
                        $faq_group('th-faq-groups', lang('Friends, groups and hire'), array(
                            array(lang('What does a friend get?'), lang('Priority booking before tickets go on sale, no booking fees, a little off in the bar and invitations to open rehearsals.'), lang('friends, membership, benefits, priority')),
                            array(lang('How do I book a school workshop?'), lang('Send the school group form with the workshop you would like and a few possible days; it opens an account where you follow the request.'), lang('school, class, pupils, education, teacher')),
                            array(lang('How does my child join the youth theatre?'), lang('Choose a group by age on the learning page and ask for a place; we write when one is free.'), lang('youth theatre, drama classes, kids, join')),
                            array(lang('Can I hire the theatre for an event?'), lang('Yes, both stages, the rehearsal room and the foyer bar can be hired. Send the hire form with your date and the number of guests.'), lang('venue hire, private event, conference, corporate')),
                        )),
                    ), '', '8'),
                ), '4', 'center'),
            )),
        )),
    )),
);

// The home page's lists: its productions (home_productions) come with the
// productions, its performances (home_performances) with the performances,
// its news (home_posts) and the Google reviews (google_reviews) with the
// standard pages. This part's one widget is the visit page's list of places.
$public_widgets = array(

    // The places under the map, with the way to each: the form list the map
    // block reads (places.php takes the page's first form list), public,
    // every place on one page, in the order they were added.
    'theatre_places' => array(
        'page'   => 'visit',
        'slug'   => lang('form-list'),
        'config' => array(
            'regionType'          => 'form_list_view',
            'custom_form_page_id' => '{{tab:place_entry}}',
            'items_per_page'      => 50,
            'order_by_field'      => 'submitted_form_id',
            'order_by_direction'  => 'ASC',
            'empty_message'       => lang('No places yet.'),
        ),
        'tree'   => $widget_root(array(
            $row(array($loop(array(
                $col(array(
                    $el('div', 'card h-100', lang('Place Card'), array(
                        $el('div', 'card-body d-flex align-items-start gap-3 p-4', lang('Card Body'), array(
                            $icon('bi-signpost-split', 'fs-4 text-primary'),
                            $el('div', 'min-w-0', lang('Details'), array(
                                $heading('h3', $map_places[0]['name'], 'pth-display h5 mb-1', $bind('name')),
                                $el('p', 'pg-hide-if-empty text-body-secondary mb-0', lang('Getting Here'), array(
                                    $span($map_places[0]['getting_here'], 'pg-field-value', lang('Value'), $bind('getting_here')),
                                )),
                            )),
                        )),
                    )),
                ), '6'),
            ))), '4', '', 'mt-4'),
        )),
    ),
);

return array('pages' => $public_pages, 'widgets' => $public_widgets);
