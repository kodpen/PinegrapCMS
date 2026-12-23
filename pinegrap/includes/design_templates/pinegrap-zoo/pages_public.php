<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Design template "Zoo", its public pages: home, today's feeding times and
 * keeper talks, the park map, tickets, memberships, adoptions, about and
 * the questions. Included after parts.php and cards.php in the same scope
 * (their builders, cards and the zoo's data); returns
 * array('pages' => ..., 'widgets' => ...).
 *
 * The pages are built on the Zoo palette blocks
 * (assets/js/style_designer_blocks_zoo.js): today's schedule, the animal
 * spotlight, the park map and the conservation projects are drawn here
 * with the blocks' structure and classes, so the operator edits them as
 * the palette's own; their rules come with the template's styles. The way
 * to the zoo is a "Map of places" block on the map page, over the places the
 * staff add. Every figure comes from parts.php; the tickets and memberships
 * pages place the shop's listings of the two groups (shop.php), so a price
 * is the product's own. No page here links a shop page: without the shop the
 * two listings are left out and the pages keep their words.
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

// ── The palette blocks, with the zoo's data ─────────────────────────────

// A kind of the schedule as the block says it: an icon and a word, never
// the colour alone.
$kind_pill = function ($kind) use ($el, $icon, $span, $schedule_kinds) {
    $look = array('feed' => 'bg-primary-subtle text-primary-emphasis', 'talk' => 'bg-secondary-subtle text-secondary-emphasis');
    return $el('span', 'badge text-wrap ' . $look[$kind], lang('Status Badge'), array(
        $icon($schedule_kinds[$kind]['icon'], 'me-1'),
        $span($schedule_kinds[$kind]['title'], '', lang('Text')),
    ));
};

// Today's schedule (zoo-today): the opening line, the kinds, a slot per
// feeding or talk with its time, place and kind, the next one marked; and
// a card of good-to-know tips with its way on. The staff edit the slots in
// the designer: the day is the same every day of a season.
$today_block = function ($id, $title, $lead, $more_text, $more_href)
    use ($el, $heading, $para, $span, $icon, $link, $container, $row, $col, $attr, $searchable, $schedule, $animal_place, $kind_pill, $rise) {
    $slots = array();
    foreach ($schedule as $n => $s) {
        $next = $n === 1;
        $head = array(
            $heading('h3', $s['title'], 'pzo-display h5 fw-bold mb-0'),
            $kind_pill($s['kind']),
        );
        if ($next) $head[] = $span(lang('Next up'), 'badge text-bg-primary', lang('Badge'));
        $slots[] = $el('li', 'd-flex gap-3 p-3 rounded-3 tpl-large-fit tpl-large-wrap' . ($next ? ' bg-body shadow-sm' : ''), sprintf(lang('Slot %s'), $n + 1), array(
            $el('time', 'pg-zoo-time h4 fw-bold mb-0 text-primary', lang('Slot Time'), array(), array('text' => $s['time'], '_attrs' => array($attr('datetime', $s['time'])))),
            $el('div', 'flex-grow-1 border-start border-2 ps-3 tpl-large-fit', lang('Slot Details'), array(
                $el('div', 'd-flex flex-wrap align-items-center gap-2 mb-1', lang('Slot Head'), $head),
                $para($animal_place($s['animal']), 'small text-body-secondary mb-0'),
            )),
        ), $next ? array('_attrs' => array($attr('aria-current', 'time'))) : array());
    }
    $tips = array(
        array('bi-clock', lang('A talk lasts about fifteen minutes; come five minutes early for a front spot.')),
        array('bi-heart', lang('The animals set the pace: a feeding can move a little.')),
        array('bi-universal-access', lang('Every habitat has a step-free viewing spot.')),
    );
    $tip_items = array();
    foreach ($tips as $t) {
        $tip_items[] = $el('li', 'd-flex gap-2', lang('Tip'), array($icon($t[0], 'text-primary flex-shrink-0'), $span($t[1], '', lang('Text'))));
    }
    return $el('section', 'py-5 bg-body-tertiary', lang('Today\'s Schedule'), array(
        $container(array(
            $el('div', 'd-flex flex-wrap align-items-end justify-content-between gap-3 mb-4', lang('Section Header'), array(
                $el('div', '', lang('Section Title'), array(
                    $heading('h2', $title, 'pzo-display display-6 fw-bold mb-1'),
                    $para($lead, 'text-body-secondary mb-0'),
                )),
                $el('div', 'd-flex flex-wrap gap-2', lang('Kind Legend'), array($kind_pill('feed'), $kind_pill('talk'))),
            )),
            $row(array(
                $col(array(
                    $rise($el('ol', 'list-unstyled d-grid gap-2 mb-0', lang('Schedule'), $slots)),
                ), '', '8'),
                $col(array(
                    $el('div', 'card shadow-sm rounded-4', lang('Tips Card'), array(
                        $el('div', 'card-body p-4', lang('Card Body'), array(
                            $heading('h3', lang('Good to know'), 'pzo-display h5 fw-bold mb-3'),
                            $el('ul', 'list-unstyled d-grid gap-3 mb-4', lang('Tips'), $tip_items),
                            $link($more_text, $more_href, 'btn btn-outline-primary'),
                        )),
                    )),
                ), '', '4'),
            ), '4', '', 'g-lg-5'),
        )),
    ), $searchable($id, lang('feeding times, keeper talk, schedule, today, what\'s on')));
};

// A conservation level as the blocks say it: an icon and the code with
// its words ("EN · Endangered").
$level_pill = function ($status) use ($el, $icon, $span, $conservation) {
    return $el('span', 'badge text-wrap bg-danger-subtle text-danger-emphasis', lang('Status Badge'), array(
        $icon('bi-exclamation-diamond-fill', 'me-1'),
        $span(sprintf(lang('%1$s · %2$s'), $conservation[$status]['code'], $conservation[$status]['title']), '', lang('Text')),
    ));
};

// The animal spotlight (zoo-animal): the photo scaling in, the name, the
// common and Latin name, the story, four facts, the red list's seven
// levels with the animal's own marked and said in words, and the ways to
// adopt it and find it on the map.
$spotlight = function ($id, $key) use ($el, $heading, $para, $span, $image, $link, $container, $row, $col, $attr, $searchable, $photo,
    $animals, $conservation, $animal_habitat, $animal_class) {
    $a = $animals[$key];
    $levels = array();
    foreach ($conservation as $code => $c) {
        $current = $code === $a['status'];
        $levels[] = $el('li', '', lang('Level'), array(
            $span($c['code'], 'badge ' . ($current ? 'text-bg-primary fs-6' : 'bg-secondary-subtle text-secondary-emphasis'), lang('Code')),
            $span($c['title'], 'visually-hidden', lang('Text')),
        ), $current ? array('_attrs' => array($attr('aria-current', 'true'))) : array());
    }
    $fact = function ($label, $value) use ($el) {
        return $el('div', 'col', $label, array(
            $el('dt', 'small fw-normal text-body-secondary', lang('Label'), array(), array('text' => $label)),
            $el('dd', 'fw-semibold mb-0', lang('Value'), array(), array('text' => $value)),
        ));
    };
    $picture = $image($photo('spotlight-' . $key, 900, 1100), $a['title'], 'img-fluid w-100 rounded-4 shadow', array('_attrs' => array($attr('loading', 'lazy'))));
    $picture['props']['_fx'] = array('effect' => 'scale', 'trigger' => 'view', 'duration' => 800);
    return $el('section', 'py-5', lang('Animal Spotlight'), array(
        $container(array(
            $row(array(
                $col(array(
                    $el('figure', 'mb-0', lang('Animal Photo'), array(
                        $picture,
                        $el('figcaption', 'small text-body-secondary mt-2', lang('Photo Caption'), array(), array('text' => sprintf(lang('Habitat %1$s · %2$s'), $a['number'], $animal_habitat($key)))),
                    )),
                ), '', '5', '', '12', 'mb-4 mb-lg-0'),
                $col(array(
                    $heading('h2', $a['title'], 'pzo-display display-5 fw-bold mb-1'),
                    $el('div', 'mb-3', lang('Species'), array(
                        $span($a['species'], 'fst-italic', lang('Species'), array('_attrs' => array($attr('lang', 'la')))),
                    )),
                    $para($a['summary'], 'lead mb-4'),
                    $el('dl', 'row row-cols-2 row-cols-sm-4 g-3 mb-4', lang('Fact Sheet'), array(
                        $fact(lang('Habitat'), $animal_habitat($key)),
                        $fact(lang('Animal class'), $animal_class($key)),
                        $fact(lang('Diet'), $a['diet']),
                        $fact(lang('Lifespan'), $a['lifespan']),
                    )),
                    $heading('h3', lang('Conservation status'), 'h6 fw-bold mb-2'),
                    $el('ol', 'list-unstyled d-flex flex-wrap align-items-center gap-1 mb-2', lang('Status Scale'), $levels),
                    $para(sprintf(lang('%s on the red list of threatened species.'), $conservation[$a['status']]['title']), 'small text-body-secondary mb-4'),
                    $el('div', 'd-flex flex-wrap gap-2', lang('Actions'), array(
                        $link(lang('Adopt an Animal'), '{{page:adopt}}#zoo-adopt-animals', 'btn btn-primary px-4'),
                        $link(lang('Find it on the map'), '{{page:map}}#zoo-map', 'btn btn-outline-secondary px-4'),
                    )),
                ), '', '7'),
            ), '4', '', 'g-lg-5 align-items-center'),
        )),
    ), $searchable($id, lang('animal of the month, giraffe, endangered, red list, spotlight')));
};

// The park map (zoo-map): the map picture, then the zones with their
// numbered habitats (a pin in the zone's colour, the animal named in
// words). The full map adds the amenities along the way; the home's
// teaser ends on the way to the map page instead.
$amenities = array(
    array('bi-cup-hot', lang('Café')),
    array('bi-badge-wc', lang('Toilets')),
    array('bi-bandaid', lang('First aid')),
    array('bi-basket', lang('Picnic area')),
    array('bi-universal-access', lang('Step-free route')),
);
$map_block = function ($id, $title, $lead, $full) use ($el, $heading, $para, $span, $icon, $image, $link, $container, $row, $col, $attr, $searchable,
    $photo, $habitats, $animals, $pin, $amenities, $section_header, $rise) {
    $zones = array();
    foreach ($habitats as $hkey => $h) {
        $here = array();
        foreach ($animals as $a) if ($a['habitat'] === $hkey) $here[(int)$a['number']] = $a;
        ksort($here);
        $items = array();
        foreach ($here as $a) {
            $items[] = $el('li', 'd-flex align-items-center gap-2 tpl-large-fit', lang('Habitat'), array(
                $pin($a['number'], $hkey),
                $span($a['title'], 'tpl-large-fit', lang('Text')),
            ));
        }
        $zones[] = $el('div', 'col', lang('Zone'), array(
            $heading('h3', $h['title'], 'h6 fw-bold mb-2'),
            $el('ul', 'list-unstyled d-grid gap-2 mb-0', lang('Habitats'), $items),
        ));
    }
    $legend = array($rise($el('div', 'row row-cols-1 row-cols-sm-2 g-4 mb-4', lang('Zones'), $zones)));
    if ($full) {
        $items = array();
        foreach ($amenities as $a) $items[] = $el('li', 'd-flex align-items-center gap-2', lang('Amenity'), array($icon($a[0], 'text-primary'), $span($a[1], '', lang('Text'))));
        $legend[] = $heading('h3', lang('Along the way'), 'h6 fw-bold mb-2');
        $legend[] = $el('ul', 'list-unstyled d-flex flex-wrap gap-3 small mb-4', lang('Amenities'), $items);
        $legend[] = $link(lang('Today\'s feeding times'), '{{page:today}}', 'btn btn-primary px-4');
    } else {
        $legend[] = $link(lang('Open the park map'), '{{page:map}}', 'btn btn-primary px-4');
    }
    return $el('section', 'py-5', lang('Park Map'), array(
        $container(array(
            $section_header($title, $lead),
            $row(array(
                $col(array(
                    $el('figure', 'mb-0', lang('Park Map'), array(
                        $image($photo('park-map', 1200, 900), lang('Park Map'), 'img-fluid w-100 rounded-4 border', array('_attrs' => array($attr('loading', 'lazy')))),
                    )),
                ), '', '7'),
                $col($legend, '', '5'),
            ), '4', '', 'g-lg-5'),
        )),
    ), $searchable($id, lang('map, habitat number, zone, where, route, toilets, café')));
};

// The conservation projects (zoo-conservation): three field projects on
// the soft green ground, each with its level, place and partner, what is
// done and one figure of what it achieved; then the ways to help.
$projects = array(
    array('animal' => 'orangutan', 'where' => lang('Sumatra · with a forest ranger team'),
        'text' => lang('Rangers walk the forest edge with local farmers so that orangutans and crops can live side by side.'),
        'figure' => '42', 'unit' => lang('rangers on patrol')),
    array('animal' => 'penguin', 'where' => lang('Pacific coast · with a seabird centre'),
        'text' => lang('Nesting beaches are kept free of rubbish and dogs, and the colonies are counted every spring.'),
        'figure' => '120', 'unit' => lang('chicks fledged this season')),
    array('animal' => 'turtle', 'where' => lang('Mediterranean coast · with a marine lab'),
        'text' => lang('Volunteers guard the nests at night and help the hatchlings reach the sea.'),
        'figure' => '900', 'unit' => lang('hatchlings reached the sea')),
);
$conservation_block = function ($id) use ($el, $heading, $para, $span, $link, $container, $row, $col, $searchable, $projects, $animals, $level_pill, $rise) {
    $cols = array();
    foreach ($projects as $p) {
        $a = $animals[$p['animal']];
        $cols[] = $col(array(
            $el('article', 'card h-100 shadow-sm rounded-4', lang('Project Card'), array(
                $el('div', 'card-body d-flex flex-column p-4', lang('Card Body'), array(
                    $el('div', 'mb-3', lang('Status'), array($level_pill($a['status']))),
                    $heading('h3', $a['title'], 'pzo-display h5 fw-bold mb-1'),
                    $para($p['where'], 'small text-body-secondary mb-3'),
                    $para($p['text'], 'mb-4'),
                    $el('div', 'd-flex align-items-baseline gap-2 mt-auto pt-3 border-top', lang('Impact'), array(
                        $span($p['figure'], 'pg-zoo-time display-6 fw-bold text-primary-emphasis lh-1', lang('Value')),
                        $span($p['unit'], 'small', lang('Label')),
                    )),
                )),
            )),
        ), '6', '4');
    }
    return $el('section', 'py-5 bg-primary-subtle', lang('Conservation Projects'), array(
        $container(array(
            $el('div', 'col-lg-8 mb-5', lang('Section Header'), array(
                $heading('h2', lang('Conservation in the wild'), 'pzo-display display-6 fw-bold mb-2'),
                $para(lang('A share of every ticket, membership and adoption goes to the field teams we work with.'), 'lead mb-0'),
            )),
            $rise($row($cols, '4', '', 'mb-5')),
            $el('div', 'd-flex flex-wrap gap-2', lang('Actions'), array(
                $link(lang('Adopt an Animal'), '{{page:adopt}}', 'btn btn-primary px-4'),
                $link(lang('Conservation News'), '{{page:blog}}', 'btn btn-outline-primary px-4'),
            )),
        )),
    ), $searchable($id, lang('conservation, wild, field project, endangered species, protect')));
};

// The map of the way to the zoo: the "Map of places" block of the palette
// (Locations: Map of Places) drawn with its own structure, classes and data
// attributes. assets/js/pg_map.js fills it on the site from the page's form
// list (the Zoo Places collection, zoo_places below): a card per place with
// its address, hours, phone and directions, and a map once Site Settings ›
// Features › Maps is on and the visitor allows it; until then the still
// picture stands in. The sample card is the canvas's only; the page drops it.
$places_picture = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 260" fill="none" aria-hidden="true">'
    . '<rect width="400" height="260" rx="16" fill="currentColor" fill-opacity=".05"/>'
    . '<path d="M0 190C80 170 120 215 200 200S330 150 400 170V260H0Z" fill="currentColor" fill-opacity=".1"/>'
    . '<rect x="250" y="30" width="90" height="60" rx="10" fill="currentColor" fill-opacity=".08"/>'
    . '<path d="M0 70H400M0 140H400M90 0V260M210 0V260M320 0V260M30 0L180 260" stroke="currentColor" stroke-opacity=".18" stroke-width="6"/>'
    . '<g fill="currentColor"><path d="M210 112c-11 0-20 9-20 20 0 15 20 36 20 36s20-21 20-36c0-11-9-20-20-20Z"/></g>'
    . '<g fill="var(--bs-body-bg, #fff)"><circle cx="210" cy="132" r="7"/></g></svg>';
$places_block = function () use ($el, $heading, $para, $link, $span, $row, $col, $attr, $zoo_places, $places_picture) {
    $gate = $zoo_places[0];
    $sample = $el('li', 'pg-map-card', lang('Place'), array(
        $heading('h3', $gate['name'], 'h6 mb-1'),
        $para($gate['address'], 'mb-1'),
        $para($gate['hours'], 'mb-1 text-body-secondary small'),
        $link($gate['phone'], 'tel:' . str_replace(' ', '', $gate['phone']), 'd-inline-block mb-2', array(), array('_label' => lang('Phone'))),
        $el('div', 'd-flex flex-wrap gap-2', lang('Links'), array(
            $link(lang('Directions'), 'https://www.openstreetmap.org/directions?to=' . rawurlencode($gate['latitude'] . ',' . $gate['longitude']),
                'btn btn-sm btn-outline-primary', array(), array('_label' => lang('Directions'))),
        )),
    ), array('_attrs' => array($attr('data-pg-map-sample', ''))));
    return $el('div', '', lang('Map of Places'), array(
        $el('div', 'mb-4', lang('Search'), array(
            $el('label', 'form-label', lang('Search Label'), array($span(lang('Search by town, postcode or name'), '', lang('Text'))),
                array('_attrs' => array($attr('for', 'zoo-places-q')))),
            $el('input', 'form-control mb-2', lang('Search Box'), array(), array('id' => 'zoo-places-q', '_attrs' => array(
                $attr('type', 'search'), $attr('data-pg-map-search', ''), $attr('autocomplete', 'off'),
            ))),
        )),
        $row(array(
            $col(array(
                $el('div', 'pg-map-picture text-primary', lang('Map Picture'), array(
                    array('type' => 'content', 'props' => array('contentType' => 'svg', 'html' => $places_picture, 'cssClass' => ''), 'children' => array()),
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

// ── Home ────────────────────────────────────────────────────────────────
// The day first: a short hero, today's schedule straight under it, then
// the animal spotlight, the habitats, the map teaser and the conservation
// band; no figures row, quotes or questions.

$public_pages[] = array(
    'key'              => 'home',
    'name'             => lang('home'),
    'folder'           => 'public',
    'title'            => lang('Homepage'),
    'meta_description' => lang('Feeding times and keeper talks today, animals from six habitats, the park map, tickets, adoptions and our conservation work.'),
    'tree'             => $page(array(
        $el('section', 'pzo-hero py-5 bg-primary-subtle', lang('Hero'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $heading('h1', lang('A day among the animals'), 'pzo-display display-4 fw-bold mb-3'),
                        $para($zoo['tagline'] . '.', 'lead mb-4'),
                        $el('div', 'd-flex flex-wrap gap-2', lang('Buttons'), array(
                            $link(lang('Today at the Zoo'), '{{page:today}}', 'btn btn-primary btn-lg px-4'),
                            $link(lang('Tickets'), '{{page:tickets}}', 'btn btn-outline-primary btn-lg px-4'),
                        )),
                    ), '', '6'),
                    $col(array(
                        $image($photo('hero', 1400, 900), lang('Giraffes reaching for leaves above the savanna path'), 'img-fluid w-100 rounded-4 shadow'),
                    ), '', '6'),
                ), '4', '', 'g-lg-5 align-items-center'),
            )),
        )),
        $today_block('zoo-home-today', lang('Today at the zoo'), $zoo['hours'] . '.', lang('The whole day'), '{{page:today}}'),
        $spotlight('zoo-home-spotlight', 'giraffe'),
        $el('section', 'py-5 bg-body-tertiary', lang('Habitats'), array(
            $container(array(
                $section_header(lang('Six habitats, one loop'), $zoo['size'] . '.', lang('All Animals'), '{{page:animals}}'),
                $rise($row(array_map($habitat_card, array_keys($habitats)), '4', '', 'mb-5')),
                $widget('home_animals'),
            )),
        ), $searchable('zoo-home-habitats', lang('animals, habitat, savanna, rainforest, aquarium, farm'))),
        $map_block('zoo-home-map', lang('Find your way'), lang('Every habitat has a number; look for it on the sign by the path.'), false),
        $conservation_block('zoo-home-conservation'),
        $el('section', 'py-5', lang('Events'), array(
            $container(array(
                $section_header(lang('Coming up'), lang('Night tours, family days and talks'), lang('All Events'), '{{page:events}}'),
                $widget('home_events'),
            )),
        )),
        $widget('google_reviews'),
        $el('section', 'py-5 bg-body-tertiary', lang('News'), array(
            $container(array(
                $section_header(lang('Conservation News'), lang('From the keepers and the field teams'), lang('All News'), '{{page:blog}}'),
                $widget('home_posts'),
            )),
        )),
    )),
);

// ── Today ───────────────────────────────────────────────────────────────

$public_pages[] = array(
    'key'              => 'today',
    'name'             => lang('today-at-the-zoo'),
    'folder'           => 'public',
    'title'            => lang('Today at the Zoo'),
    'meta_description' => lang('The feeding times and keeper talks of the day, where to find them in the park and the opening hours of every part of the zoo.'),
    'tree'             => $page(array(
        $page_header(lang('Today at the Zoo'), lang('Feeding times and keeper talks, the same every day of the season.')),
        $today_block('zoo-today', lang('Feeding times and keeper talks'), $zoo['hours'] . '. ' . $zoo['season'] . '.', lang('Park Map'), '{{page:map}}'),
        $el('section', 'py-5', lang('Opening Hours'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $heading('h2', lang('Opening hours'), 'pzo-display h3 mb-3'),
                        $hours_list(),
                    ), '', '6'),
                    $col(array(
                        $heading('h2', lang('Make the most of the day'), 'pzo-display h3 mb-3'),
                        $el('ol', 'list-unstyled mb-0', lang('Steps'), array(
                            $step(1, lang('Start with the penguins'), lang('The first feeding is on the Polar Coast; the aquarium is quietest before noon.')),
                            $step(2, lang('Picnic by the savanna'), lang('The picnic area looks over the giraffes and has shade all afternoon.')),
                            $step(3, lang('End at the farm'), lang('Brushing time with the goats is the gentlest end of the day for small children.')),
                        )),
                    ), '', '6'),
                ), '4', '', 'g-lg-5'),
            )),
        ), $searchable('zoo-hours', lang('opening hours, closing time, winter, aquarium hours'))),
    )),
);

// ── Park map ────────────────────────────────────────────────────────────

$public_pages[] = array(
    'key'              => 'map',
    'name'             => lang('map'),
    'folder'           => 'public',
    'title'            => lang('Park Map'),
    'meta_description' => lang('The zoo\'s numbered habitats by zone, the step-free loop, the café, toilets and first aid, and how to reach the park gate.'),
    'tree'             => $page(array(
        $page_header(lang('Park Map'), $zoo['size'] . '.'),
        $map_block('zoo-map', lang('Habitats by zone'), lang('Every habitat has a number; look for it on the sign by the path.'), true),
        $el('section', 'py-5 bg-body-tertiary', lang('Habitats'), array(
            $container(array(
                $section_header(lang('The habitats'), lang('Choose a habitat to see who lives there.'), lang('All Animals'), '{{page:animals}}'),
                $rise($row(array_map($habitat_card, array_keys($habitats)), '4')),
            )),
        ), $searchable('zoo-habitats', lang('habitat, zone, animals by habitat'))),
        $el('section', 'py-5', lang('Getting Here'), array(
            $container(array(
                $section_header(lang('Getting here'), $zoo['address'] . '.'),
                $rise($row(array(
                    $col(array($el('div', 'd-flex gap-3', lang('Way'), array(
                        $icon_tile('bi-bus-front', 'align-self-start'),
                        $el('div', '', lang('Text'), array(
                            $heading('h3', lang('By bus'), 'pzo-display h5 mb-1'),
                            $para(lang('The river line stops at the park gate every fifteen minutes.'), 'small text-body-secondary mb-0'),
                        )),
                    ))), '', '4'),
                    $col(array($el('div', 'd-flex gap-3', lang('Way'), array(
                        $icon_tile('bi-car-front', 'align-self-start'),
                        $el('div', '', lang('Text'), array(
                            $heading('h3', lang('By car'), 'pzo-display h5 mb-1'),
                            $para(lang('The car park by the gate has spaces for coaches and charging points.'), 'small text-body-secondary mb-0'),
                        )),
                    ))), '', '4'),
                    $col(array($el('div', 'd-flex gap-3', lang('Way'), array(
                        $icon_tile('bi-bicycle', 'align-self-start'),
                        $el('div', '', lang('Text'), array(
                            $heading('h3', lang('By bike or on foot'), 'pzo-display h5 mb-1'),
                            $para(lang('The riverside path leads to the gate; bike racks are inside the car park.'), 'small text-body-secondary mb-0'),
                        )),
                    ))), '', '4'),
                ), '4')),
            )),
        ), $searchable('zoo-getting-here', lang('directions, bus, parking, car park, bike, address'))),
        $el('section', 'pb-5', lang('Map of Places'), array(
            $container(array(
                $section_header(lang('Find the zoo on the map'), lang('The gate, the bus stop and the car park, with directions to each.')),
                $places_block(),
                $widget('zoo_places'),
            )),
        ), $searchable('zoo-places', lang('street map, directions, address, gate, bus stop, car park, coach'))),
    )),
);

// ── Tickets ─────────────────────────────────────────────────────────────
// Who a ticket is for in words, then the tickets on sale (day_tickets, with
// the shop), each with its price and Add to cart.

$public_pages[] = array(
    'key'              => 'tickets',
    'name'             => lang('tickets'),
    'folder'           => 'public',
    'title'            => lang('Tickets'),
    'meta_description' => lang('Day tickets for adults, children, seniors and families, the opening hours and the ways to save with a membership or a group visit.'),
    'tree'             => $page(array(
        $page_header(lang('Tickets'), lang('One ticket opens the whole park and the aquarium for the day. Children under three come in free.')),
        $el('section', 'py-5', lang('Ticket Prices'), array(
            $container(array(
                $section_header(lang('Day tickets'), lang('Shown at the gate on the day of your visit.')),
                $para(lang('For adults, children aged 3 to 15, seniors of 65 and over, and families of two adults and up to three children.'), 'mb-4'),
                $widget('day_tickets'),
            )),
        ), $searchable('zoo-tickets', lang('price, ticket, entry, adult, child, senior, family'))),
        $el('section', 'py-5 bg-body-tertiary', lang('Save on Your Visit'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $heading('h2', lang('Opening hours'), 'pzo-display h3 mb-3'),
                        $hours_list(),
                    ), '', '5'),
                    $col(array(
                        $heading('h2', lang('Ways to save'), 'pzo-display h3 mb-3'),
                        $el('ol', 'list-unstyled mb-4', lang('Steps'), array(
                            $step(1, lang('Come back all year'), lang('A membership pays for itself in about three visits.')),
                            $step(2, lang('Come as a group'), lang('Groups of ten or more ask for a guided tour with a group price.')),
                            $step(3, lang('Come with your class'), lang('School trips include a workshop with an education keeper.')),
                        )),
                        $el('div', 'd-flex flex-wrap gap-2', lang('Actions'), array(
                            $link(lang('Memberships'), '{{page:memberships}}', 'btn btn-primary px-4'),
                            $link(lang('Ask for a group tour'), '{{page:visit_request}}?' . $query(array('visit' => $visits['tour']['title'])), 'btn btn-outline-primary px-4'),
                            $link(lang('Plan a school trip'), '{{page:visit_request}}?' . $query(array('visit' => $visits['school']['title'])), 'btn btn-outline-primary px-4'),
                        )),
                    ), '', '7'),
                ), '4', '', 'g-lg-5'),
            )),
        ), $searchable('zoo-save', lang('discount, membership, group price, school trip'))),
    )),
);

// ── Memberships ─────────────────────────────────────────────────────────
// Whom a membership is for in words, then the memberships on sale
// (year_memberships, with the shop) and how to join.

$public_pages[] = array(
    'key'              => 'memberships',
    'name'             => lang('memberships'),
    'folder'           => 'public',
    'title'            => lang('Memberships'),
    'meta_description' => lang('A year of free entry for one, two or the whole family, with early entry, shop discounts and a members\' night tour.'),
    'tree'             => $page(array(
        $page_header(lang('Memberships'), lang('A year of visits, as often as you like, and a share for the animals in the wild.')),
        $el('section', 'py-5', lang('Membership Prices'), array(
            $container(array(
                $para(lang('For one adult, for two adults at the same address, or for two adults and their children under 16. Each lasts a year.'), 'lead mb-4'),
                $widget('year_memberships'),
            )),
        ), $searchable('zoo-memberships', lang('membership, annual pass, season ticket, member benefits'))),
        $el('section', 'py-5 bg-body-tertiary', lang('How to Join'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $heading('h2', lang('How to join'), 'pzo-display h3 mb-4'),
                        $el('ol', 'list-unstyled mb-0', lang('Steps'), array(
                            $step(1, lang('Choose your membership'), lang('Single, couple or family: every one gives free entry every day for a year.')),
                            $step(2, lang('Collect your card at the gate'), lang('The membership desk by the gate takes your photo and prints your card.')),
                            $step(3, lang('Come back whenever you like'), lang('Show your card at the members\' lane; no ticket needed.')),
                        )),
                    ), '', '7'),
                    $col(array(
                        $el('div', 'p-4 rounded-4 bg-body shadow-sm', lang('Questions'), array(
                            $heading('h2', lang('Questions about membership?'), 'pzo-display h5 mb-2'),
                            $para(lang('Our membership team answers within a working day.'), 'small text-body-secondary mb-3'),
                            $link(lang('Contact Us'), '{{page:contact}}', 'btn btn-outline-primary'),
                        )),
                    ), '', '5'),
                ), '4', '', 'g-lg-5'),
            )),
        ), $searchable('zoo-join', lang('join, membership card, renew'))),
    )),
);

// ── Adopt ───────────────────────────────────────────────────────────────
// The levels once, the animals that can be adopted beside them, then the
// projects an adoption pays for.

$adoptable = function ($key) use ($el, $heading, $para, $image, $col, $attr, $photo, $animals, $pin, $animal_habitat, $level_pill) {
    $a = $animals[$key];
    return $col(array(
        $el('article', 'card h-100 shadow-sm rounded-4 overflow-hidden', lang('Animal Card'), array(
            $el('div', 'ratio ratio-4x3 bg-body-tertiary', lang('Picture Frame'), array(
                $image($photo('animal-' . $key, 800, 600), $a['title'], 'w-100 h-100 object-fit-cover', array('_attrs' => array($attr('loading', 'lazy')))),
            )),
            $el('div', 'card-body p-4', lang('Card Body'), array(
                $el('div', 'd-flex align-items-center gap-2 small fw-semibold mb-2', lang('Habitat Tag'), array(
                    $pin($a['number'], $a['habitat']),
                    $el('span', '', lang('Habitat'), array(), array('text' => $animal_habitat($key))),
                )),
                $heading('h3', $a['title'], 'pzo-display h5 mb-2'),
                $el('div', 'mb-2', lang('Status'), array($level_pill($a['status']))),
                $para($a['summary'], 'small text-body-secondary mb-0'),
            )),
        )),
    ), '6', '4');
};
$adopt_keys = array();
foreach ($animals as $key => $a) if ($a['adopt']) $adopt_keys[] = $key;

$public_pages[] = array(
    'key'              => 'adopt',
    'name'             => lang('adopt'),
    'folder'           => 'public',
    'title'            => lang('Adopt an Animal'),
    'meta_description' => lang('Adopt a giraffe, an orangutan, a penguin or a sea turtle for a year: three levels, a certificate by e-mail and news from the keepers.'),
    'tree'             => $page(array(
        $page_header(lang('Adopt an Animal'), lang('An adoption feeds an animal here for a year and helps its cousins in the wild.')),
        $el('section', 'py-5', lang('Adoption Levels'), array(
            $container(array(
                $section_header(lang('Three levels'), lang('The same for every animal; choose how close you want to be.')),
                $rise($row(array_map($adoption_card, array_keys($adoption_levels)), '4')),
            )),
        ), $searchable('zoo-adopt-levels', lang('adoption price, adoption pack, certificate, gift'))),
        $el('section', 'py-5 bg-body-tertiary', lang('Animals to Adopt'), array(
            $container(array(
                $section_header(lang('Who can be adopted'), lang('Ask at the gate desk or write to us to adopt one of them.'), lang('Contact Us'), '{{page:contact}}'),
                $rise($row(array_map($adoptable, $adopt_keys), '4')),
            )),
        ), $searchable('zoo-adopt-animals', lang('adopt a giraffe, adopt a penguin, adopt an orangutan, gift'))),
        $conservation_block('zoo-adopt-conservation'),
    )),
);

// ── About ───────────────────────────────────────────────────────────────

$public_pages[] = array(
    'key'              => 'about',
    'name'             => lang('about'),
    'folder'           => 'public',
    'title'            => lang('About the Zoo'),
    'meta_description' => lang('How a garden of rescued animals became a conservation zoo, the zoo in figures and the keepers who care for the animals.'),
    'tree'             => $page(array(
        $page_header(lang('About the Zoo'), $zoo['tagline'] . '.'),
        $el('section', 'py-5', lang('Our Story'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $heading('h2', lang('From a rescue garden to a conservation zoo'), 'pzo-display h2 mb-3'),
                        $para($zoo['story'], 'lead mb-3'),
                        $para($zoo['licence'] . '.', 'text-body-secondary mb-0'),
                    ), '', '6'),
                    $col(array(
                        $image($photo('keepers', 1200, 900), lang('Keepers preparing fruit for the orangutans'), 'img-fluid w-100 rounded-4', array('_attrs' => array($attr('loading', 'lazy')))),
                    ), '', '6'),
                ), '4', '', 'g-lg-5 align-items-center'),
                $figure_row('mt-5'),
            )),
        ), $searchable('zoo-story', lang('history, story, rescue, conservation zoo'))),
        $conservation_block('zoo-about-conservation'),
        $el('section', 'py-5', lang('Our Team'), array(
            $container(array(
                $section_header(lang('The keepers'), lang('The people who care for the animals every day')),
                $row(array_map($person_card, array_keys($people)), '4'),
            )),
        ), $searchable('zoo-people', lang('team, director, keeper, curator, education'))),
    )),
);

// ── Questions ───────────────────────────────────────────────────────────
// Three accordions: the visit, the animals, and helping. Each question is
// a search section of its own ($faq).
$faq_group = function ($id, $title, $items) use ($el, $heading, $faq) {
    $children = array();
    foreach ($items as $n => $q) $children[] = $faq($n + 1, $q[0], $q[1], $q[2], $id);
    return $el('div', 'mb-5', $title, array(
        $heading('h2', $title, 'pzo-display h4 mb-3'),
        $el('div', 'accordion accordion-flush', lang('Questions'), $children, array('id' => $id)),
    ));
};

$public_pages[] = array(
    'key'              => 'faq',
    'name'             => lang('faq'),
    'folder'           => 'public',
    'title'            => lang('Frequently Asked Questions'),
    'meta_description' => lang('Answers about tickets and opening hours, prams and dogs, feeding times, school visits, memberships and adopting an animal.'),
    'tree'             => $page(array(
        $page_header(lang('Frequently Asked Questions'), lang('Your visit, the animals and how to help. Not answered here? Write to us.')),
        $el('section', 'py-5', lang('Questions'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $faq_group('zoo-faq-visit', lang('Your visit'), array(
                            array(lang('How long does a visit take?'), lang('Most families stay four to five hours; the whole loop with the aquarium takes about three.'), lang('time, how long, duration')),
                            array(lang('Can I bring a pram or a wheelchair?'), lang('Yes: the main loop is step-free, and wheelchairs can be borrowed at the gate free of charge.'), lang('pram, buggy, wheelchair, accessible')),
                            array(lang('Can I bring my dog?'), lang('Only assistance dogs: other dogs upset the animals. There are shaded kennels by the car park.'), lang('dog, pets, assistance dog')),
                        )),
                        $faq_group('zoo-faq-animals', lang('The animals'), array(
                            array(lang('When are the feeding times?'), lang('The same every day of the season; the Today page lists them with the keeper talks.'), lang('feeding, keeper talk, schedule')),
                            array(lang('Can we feed the animals ourselves?'), lang('Not the zoo\'s animals: their keepers plan every meal. At the farm you can brush the goats at brushing time.'), lang('feed animals, petting, farm')),
                        )),
                        $faq_group('zoo-faq-help', lang('Helping the zoo'), array(
                            array(lang('Where does the money of an adoption go?'), lang('It feeds and cares for the animal for a year, and a share goes to the field projects we support.'), lang('adoption, donation, where the money goes')),
                            array(lang('Can a school class visit?'), lang('Yes: send a visit request with the date and the age of the class, and the education team writes back.'), lang('school trip, class, workshop')),
                            array(lang('Can I give a membership as a gift?'), lang('Yes: the membership desk at the gate makes a gift card that the new member activates on the first visit.'), lang('gift, present, membership')),
                        )),
                    ), '', '8'),
                ), '4', 'center'),
            )),
        )),
    )),
);

// The home's lists: its animals (home_animals) come with the animals, its
// events (home_events) with the events and its articles (home_posts) with
// the standard pages; the tickets and memberships listings come with the
// shop. This part places the map page's places and the zoo's own Google
// reviews.
$public_widgets = array(

    // The places under the map, with the way to each: the form list the map
    // block reads its places from (places.php takes the page's first form
    // list), public, every place on one page.
    'zoo_places' => array(
        'page'   => 'map',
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
                    $el('div', 'd-flex align-items-start gap-3 h-100 p-4 rounded-4 bg-body-tertiary', lang('Place Card'), array(
                        $icon('bi-signpost-split', 'fs-4 text-primary'),
                        $el('div', 'min-w-0', lang('Details'), array(
                            $heading('h3', $zoo_places[0]['name'], 'pzo-display h6 mb-1', $bind('name')),
                            $el('p', 'pg-hide-if-empty small text-body-secondary mb-0', lang('Getting Here'), array(
                                $span($zoo_places[0]['getting_here'], 'pg-field-value', lang('Value'), $bind('getting_here')),
                            )),
                        )),
                    )),
                ), '6', '4'),
            ))), '4', '', 'mt-4'),
        )),
    ),

    // The zoo's Google rating and its newest reviews, between the events
    // and the News of the home page. The widget draws nothing until a
    // Places key and the zoo's Place ID are saved, and its section shows
    // only while Google returns reviews. Google asks for each review's
    // author and its link, and for "Google Maps" beside what is shown
    // without a map. Each card fades in as it comes into view.
    'google_reviews' => array(
        'page'   => 'home',
        'slug'   => lang('google-reviews'),
        'config' => array('regionType' => 'google_reviews'),
        'tree'   => $widget_root(array(
            $el('section', 'py-5 border-top border-primary-subtle', lang('Google Reviews'), array(
                $container(array(
                    $el('div', 'd-flex flex-wrap align-items-end justify-content-between gap-3 mb-4', lang('Section Header'), array(
                        $el('div', '', lang('Title'), array(
                            $heading('h2', lang('What visitors say'), 'pzo-display h3 fw-bold mb-1'),
                            $para(lang('Reviews of the zoo on Google'), 'text-body-secondary mb-0'),
                        )),
                        $el('p', 'd-flex flex-wrap align-items-center gap-2 mb-0', lang('Rating'), array(
                            $icon('bi-star-fill', 'text-warning'),
                            $span('4.8', 'pzo-stat fs-5 fw-bold', lang('Average Rating'), $bind('__place_rating')),
                            $el('span', 'small text-body-secondary', lang('Number of ratings'), array(
                                $span('120', 'pzo-stat', lang('Number'), $bind('__place_review_count')),
                                $span(' ' . lang('ratings'), '', lang('Label')),
                            )),
                        )),
                    )),
                    $row(array($loop(array($col(array(
                        $el('article', 'card h-100 rounded-4 border-2 border-primary-subtle', lang('Review'), array(
                            $el('div', 'card-body d-flex flex-column p-4', lang('Card Body'), array(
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
                                $el('p', 'mb-4 flex-grow-1', lang('Review text'), array(), array('text' => lang('Review text'),
                                    '_bindings' => array('text' => '__review_text', 'eo_visible_if' => 'review_has_text'))),
                                $link(lang('Read on Google Maps'), '#', 'small link-primary', array(),
                                    array('target' => '_blank', 'rel' => 'noopener', '_bindings' => array('href' => '__review_url'))),
                            )),
                        ), array('_fx' => array('effect' => 'fade', 'trigger' => 'view'))),
                    ), '6', '4')))), '4'),
                    $el('div', 'd-flex flex-wrap justify-content-between align-items-center gap-2 mt-4 small', lang('Attribution'), array(
                        $link(lang('See all reviews on Google Maps'), '#', 'link-primary', array(),
                            array('target' => '_blank', 'rel' => 'noopener', '_bindings' => array('href' => '__place_maps_url'))),
                        $span('Google Maps', 'text-body-secondary notranslate', lang('Google attribution'),
                            array('_attrs' => array($attr('translate', 'no')), '_bindings' => array('text' => '__google_attribution'))),
                    )),
                )),
            ), $show_when('has_reviews')),
        )),
    ),
);

return array('pages' => $public_pages, 'widgets' => $public_widgets);
