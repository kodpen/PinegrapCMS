<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Design template "Veterinary", its public pages: home, the services and
 * one page per service, the pets the practice treats, emergencies, the new
 * clients' first visit, the pet health plans, about, the questions and
 * getting here with its map of places. Included after parts.php in the same scope (its builders
 * and the practice's data); returns array('pages' => ..., 'widgets' => ...).
 *
 * Every figure comes from parts.php ($practice, $opening_hours, $species,
 * $services, $vets, $plans, $emergency_signs, $first_visit, $figures,
 * $testimonials), so a change made there reaches every page here. The
 * home and the health plans page place the monthly plans on sale (shop.php);
 * their sections stand without them on a site without the shop, where a
 * health plan is joined through the sign-up request.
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

// A picture in a frame of the given ratio, loaded lazily unless it is the
// first thing a page shows.
$framed = function ($src, $alt, $ratio = '4x3', $lazy = true) use ($el, $image, $attr) {
    $extra = $lazy ? array('_attrs' => array($attr('loading', 'lazy'))) : array();
    return $el('div', 'ratio ratio-' . $ratio . ' rounded-4 overflow-hidden bg-body-tertiary shadow-sm', lang('Picture Frame'), array(
        $image($src, $alt, 'object-fit-cover', $extra),
    ));
};

// A band of text beside a picture; $flip puts the picture first from lg up.
// The band is a search section under its anchor $id, with the topics a
// visitor may search for that it does not say itself.
$story_band = function ($id, $eyebrow, $title, $texts, $picture, $alt, $flip = false, $more = array(), $topics = '', $class = 'py-5')
    use ($el, $heading, $para, $container, $row, $col, $framed, $searchable) {
    $words = array(
        $para($eyebrow, 'pvt-eyebrow text-uppercase fw-semibold text-primary mb-2'),
        $heading('h2', $title, 'pvt-display h2 mb-3'),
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

// A tile with an icon, a title and a line: the values, the ways to the
// practice and what a first visit holds.
$feature_tile = function ($icon_name, $title, $text, $lg = '4', $more = array()) use ($el, $heading, $para, $col, $icon_tile) {
    return $col(array(
        $el('div', 'h-100 p-4 rounded-4 bg-body border shadow-sm', $title, array_merge(array(
            $icon_tile($icon_name, 'mb-3'),
            $heading('h3', $title, 'pvt-display h5 mb-2'),
            $para($text, 'small text-body-secondary mb-0'),
        ), $more)),
    ), '6', $lg);
};

// The practice in four figures, in one row.
$figure_row = function () use ($el, $para, $row, $col, $figures) {
    $cols = array();
    foreach ($figures as $f) {
        $cols[] = $col(array(
            $el('div', 'text-center', $f['label'], array(
                $para($f['value'], 'pvt-display display-5 text-primary mb-1'),
                $para($f['label'], 'small text-uppercase fw-semibold text-body-secondary mb-0'),
            )),
        ), '3', '', '', '6');
    }
    return $row($cols, '4');
};

// The opening hours as a short list, for the location and emergency pages.
$hours_list = function ($class = 'list-unstyled mb-0') use ($el, $span, $opening_hours) {
    $items = array();
    foreach ($opening_hours as $h) {
        $items[] = $el('li', 'd-flex justify-content-between gap-3 py-2 border-bottom', $h['days'], array(
            $span($h['days'], '', lang('Days')),
            $span($h['hours'], 'pvt-price text-nowrap fw-semibold', lang('Hours')),
        ));
    }
    return $el('ul', $class, lang('Opening Hours'), $items);
};

// The emergency line as a large button that calls it.
$tel = function ($number) {
    return 'tel:' . preg_replace('/[^0-9+]/', '', $number);
};
$emergency_button = function ($class = 'btn btn-danger btn-lg px-4') use ($el, $icon, $span, $practice, $tel) {
    return $el('a', $class . ' d-inline-flex align-items-center gap-2', lang('Emergency Line'), array(
        $icon('bi-telephone-plus'),
        $span($practice['emergency'], 'text-nowrap', lang('Link Text')),
    ), array('href' => $tel($practice['emergency'])));
};

// The first visit's steps as the Steps: Numbered block's cards: the
// number and the icon, the title and the words.
$first_visit_cards = array();
foreach ($first_visit as $n => $s) {
    $first_visit_cards[] = $col(array(
        $el('div', 'h-100 p-4 rounded-4 border bg-body', lang('Step Card'), array(
            $el('div', 'd-flex align-items-center gap-3 mb-3', lang('Step Head'), array(
                $span((string)($n + 1), 'badge text-bg-primary fs-6 px-3 py-2', lang('Step Number')),
                $icon($s['icon'], 'fs-4 text-primary'),
            )),
            $heading('h3', $s['title'], 'h6 fw-bold mb-2'),
            $para($s['text'], 'small text-body-secondary mb-0'),
        )),
    ), '6', '3');
}

// The cards of the shared data, in their order.
$service_cols = array();
foreach (array_keys($services) as $key) $service_cols[] = $service_card($key);
$species_cols = array();
foreach (array_keys($species) as $key) $species_cols[] = $species_card($key);
$testimonial_cols = array();
foreach (array_keys($testimonials) as $n) $testimonial_cols[] = $testimonial_card($n);

// ── Home ────────────────────────────────────────────────────────────────

$public_pages[] = array(
    'key'              => 'home',
    'name'             => lang('home'),
    'folder'           => 'public',
    'title'            => lang('Home Page'),
    'meta_description' => lang('A friendly veterinary practice for dogs, cats, rabbits and birds: check-ups, vaccinations, dentistry, surgery, health plans and a 24-hour emergency line.'),
    'tree'             => $page(array(
        // The way in: a tile per kind of pet, each opening the appointment
        // request with its pet chosen, and the emergency line.
        $vt_hero(),

        $el('section', 'py-5 bg-body-tertiary', lang('Services (Icon Cards)'), array(
            $container(array(
                $fx($section_header(lang('What we do'), lang('Care for every stage of life'), lang('All services'), '{{page:services}}'), $fade_in),
                $rise($row($service_cols, '4')),
            )),
        )),

        // The vets, read from the Vets collection.
        $el('section', 'py-5', lang('Our Vets'), array(
            $container(array(
                $fx($section_header(lang('The team'), lang('Vets who know your pet by name'), lang('All vets'), '{{page:vets}}'), $fade_in),
                $widget('home_vets'),
            )),
        )),

        $el('section', 'py-5 bg-body-tertiary', lang('Health Plans'), array(
            $container(array(
                $fx($section_header(lang('Health plans'), lang('Preventive care, spread over the year'), lang('Compare the plans'), '{{page:health_plans}}'), $fade_in),
                $para(lang('For puppies and kittens, grown pets, older pets, and rabbits and small pets: checks, vaccinations and parasite treatment for one price a month.'), 'lead text-body-secondary mb-4'),
                $widget('home_plans'),
            )),
        )),

        // The emergency line in a band of its own.
        $el('section', 'py-5', lang('Emergencies'), array(
            $container(array(
                $fx($el('div', 'p-4 p-lg-5 rounded-4 bg-primary-subtle text-primary-emphasis d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3', lang('Emergency Box'), array(
                    $el('div', '', lang('Text'), array(
                        $heading('h2', lang('An emergency, day or night?'), 'pvt-display h3 mb-1'),
                        $para(lang('Call before you set off, so the vet on duty is ready when you arrive.'), 'mb-0'),
                    )),
                    $el('div', 'd-flex flex-wrap gap-2', lang('Buttons'), array(
                        $emergency_button(),
                        $link(lang('What to do'), '{{page:emergency}}', 'btn btn-outline-primary btn-lg px-4'),
                    )),
                )), array('effect' => 'scale', 'trigger' => 'view', 'duration' => 600)),
            )),
        ), $searchable('vt-home-emergency', lang('emergency, urgent, night, weekend, out of hours'))),

        // What owners say: sample words for the practice to replace, and
        // beside them its own Google reviews, which show once Google Reviews
        // is set up under Site Settings.
        $el('section', 'py-5 bg-body-tertiary', lang('Owner Stories'), array(
            $container(array(
                $fx($section_header(lang('Our clients'), lang('What pet owners say')), $fade_in),
                $rise($row($testimonial_cols, '4'), 120),
                $widget('google_reviews'),
            )),
        )),

        $el('section', 'py-5', lang('From Pet Care Articles'), array(
            $container(array(
                $fx($section_header(lang('Pet Care Articles'), lang('Advice from our vets'), lang('All articles'), '{{page:blog}}'), $fade_in),
                $widget('home_posts'),
            )),
        )),
    )),
);

// ── Services ────────────────────────────────────────────────────────────

$public_pages[] = array(
    'key'              => 'services',
    'name'             => lang('services'),
    'folder'           => 'public',
    'title'            => lang('Our Services'),
    'meta_description' => lang('Wellness exams, vaccinations, dental care, surgery, diagnostics and nutrition for dogs, cats, rabbits and birds, with prices.'),
    'tree'             => $page(array(
        $page_header(lang('Our Services'), lang('Everything a pet needs, from the first vaccination to surgery, in one practice with its own theatre and laboratory.')),
        $el('section', 'py-5', lang('Services (Icon Cards)'), array(
            $container(array(
                $rise($row($service_cols, '4')),
            )),
        ), $searchable('vt-services', lang('treatment, price, cost, check-up, vaccine, operation, dentist'))),
        $el('section', 'py-5 bg-body-tertiary', lang('Good to Know'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $heading('h2', lang('About our prices'), 'pvt-display h3 mb-3'),
                        $check_list(array(
                            lang('Every price includes the examination that comes with it'),
                            lang('Before a treatment we give you a written estimate'),
                            lang('Health plan members pay ten per cent less on other treatments'),
                            lang('We take cards, cash and bank transfer'),
                        )),
                    ), '', '6'),
                    $col(array(
                        $fx($el('div', 'p-4 p-lg-5 rounded-4 bg-primary-subtle', lang('Text'), array(
                            $heading('h2', lang('Not sure what your pet needs?'), 'pvt-display h4 mb-2'),
                            $para(lang('Ask for an appointment and tell us what you have noticed; the vet decides what the visit needs.'), 'mb-3'),
                            $link(lang('Book an Appointment'), '{{page:appointment}}?' . $query(array('service' => lang('My pet is unwell'))), 'btn btn-primary px-4'),
                        )), $fade_in),
                    ), '', '6'),
                ), '4', '', 'g-lg-5 align-items-center'),
            )),
        ), $searchable('vt-service-prices', lang('estimate, payment, cards, cost'))),
    )),
);

// One page per service: what it is, what it covers, the pets it is for,
// the vets who do it and the appointment request with the service chosen.
// Its address is a translated slug, so a Turkish site reads Turkish
// addresses.
$service_slugs = array(
    'wellness'    => lang('wellness-exams'),
    'vaccination' => lang('vaccinations'),
    'dental'      => lang('pet-dental-care'),
    'surgery'     => lang('pet-surgery'),
    'diagnostics' => lang('diagnostics-and-imaging'),
    'nutrition'   => lang('nutrition-and-weight'),
);
foreach ($services as $key => $s) {
    $vet_lines = array();
    foreach ($vets as $v) {
        if (in_array($key, $v['services'], true)) {
            $vet_lines[] = $v['name'] . ' · ' . $v['role'];
        }
    }
    $public_pages[] = array(
        'key'              => 'service_' . $key,
        'name'             => $service_slugs[$key],
        'folder'           => 'public',
        'title'            => $s['title'],
        'meta_description' => $s['summary'],
        'tree'             => $page(array(
            $page_header($s['title'], $s['summary']),
            $el('section', 'py-5', $s['title'], array(
                $container(array(
                    $row(array(
                        $col(array(
                            $icon_tile($s['icon'], 'mb-3'),
                            $para($s['text'], 'lead mb-4'),
                            $species_badges($s['species']),
                            $heading('h2', lang('What it covers'), 'pvt-display h4 mb-3'),
                            $check_list($s['points'], 'list-unstyled mb-4'),
                            $para($service_price($key), 'pvt-price text-nowrap h5 fw-bold mb-4'),
                            $el('div', 'd-flex flex-wrap gap-2', lang('Buttons'), array(
                                $link(lang('Book an Appointment'), '{{page:appointment}}?' . $query(array('service' => $s['title'])), 'btn btn-primary px-4'),
                                $link(lang('Pick a Free Time'), '{{page:book_online}}', 'btn btn-outline-primary px-4'),
                            )),
                        ), '', '6'),
                        $col(array($framed($photo('service-' . $key, 1200, 900), $s['title'])), '', '6'),
                    ), '4', '', 'g-lg-5 align-items-center'),
                )),
            ), $searchable('vt-service-' . $key)),
            $el('section', 'py-5 bg-body-tertiary', lang('Our Vets'), array(
                $container(array(
                    $section_header(lang('Who does it'), lang('The vets for this service'), lang('All vets'), '{{page:vets}}'),
                    $check_list($vet_lines),
                )),
            )),
        )),
    );
}

// ── Pets we treat ───────────────────────────────────────────────────────

$public_pages[] = array(
    'key'              => 'pets',
    'name'             => lang('pets-we-treat'),
    'folder'           => 'public',
    'title'            => lang('Pets We Treat'),
    'meta_description' => lang('Dogs, cats, rabbits, guinea pigs, hamsters, ferrets and birds: what we do for each and the vets who see them most.'),
    'tree'             => $page(array(
        $page_header(lang('Pets We Treat'), lang('Each kind of pet has its own needs. Find the vets who see yours most and the articles written for it.')),
        $el('section', 'py-5', lang('Pets'), array(
            $container(array(
                $rise($row($species_cols, '4')),
            )),
        ), $searchable('vt-pets', lang('dog, cat, rabbit, guinea pig, hamster, ferret, bird, parrot, exotic'))),
        $vt_ages('vt-pet-ages', lang('age, human years, puppy, kitten, senior, old dog, life stage'), 'py-5 bg-body-tertiary'),
        $story_band('vt-cat-friendly', lang('Cats'), lang('A practice that cats do not mind'),
            array(lang('Cats wait in their own quiet room, away from barking. We handle them gently, use towels and calming scents and give them time to come out of the carrier on their own.')),
            $photo('cat-room', 1200, 900), lang('A cat resting in a soft bed in the quiet waiting room'), false, array(),
            lang('cat friendly, stress, nervous cat, carrier')),
        $story_band('vt-small-pets', lang('Rabbits and Small Pets'), lang('Small patients, specialist care'),
            array(lang('Rabbits and small pets hide pain well, and their teeth and diet need a vet who knows them. Bring them in a carrier with some of their own hay or bedding.')),
            $photo('rabbit', 1200, 900), lang('A vet checking the teeth of a calm rabbit'), true,
            array($link(lang('Find a vet'), '{{page:vets}}?' . $query(array('species' => $species['small']['title'])), 'btn btn-outline-primary px-4')),
            lang('rabbit teeth, guinea pig, hay, small animal'), 'py-5 bg-body-tertiary'),
    )),
);

// ── Emergencies ─────────────────────────────────────────────────────────

$sign_items = array();
foreach ($emergency_signs as $s) $sign_items[] = $s;

// A level of the care guide (the Clinic: Care Guide block's structure and
// pg-clinic-care rules): its tone, icon, name, when it applies, its
// examples and the one thing to do. Only the emergency level carries a
// tone, Bootstrap's red as the urgent cue beside the words; the others
// keep the palette's primary edge.
$care_level = function ($tone, $icon_name, $title, $lead, $examples, $action) use ($el, $heading, $para, $span, $col, $icon) {
    $items = array();
    foreach ($examples as $t) {
        $items[] = $el('li', 'd-flex gap-2 mb-2', $t, array(
            $icon('bi-dot', 'flex-shrink-0'),
            $span($t, '', lang('Text')),
        ));
    }
    return $col(array(
        $el('div', trim('pg-clinic-care ' . $tone) . ' d-flex flex-column p-4', $title, array(
            $el('span', 'pg-clinic-level mb-3', lang('Icon'), array($icon($icon_name))),
            $heading('h3', $title, 'pvt-display h5 mb-2'),
            $para($lead, 'text-body-secondary mb-3'),
            $el('ul', 'list-unstyled small mb-4', lang('Examples'), $items),
            $el('div', 'mt-auto', lang('Action'), array($action)),
        )),
    ), '', '4');
};

$public_pages[] = array(
    'key'              => 'emergency',
    'name'             => lang('emergencies'),
    'folder'           => 'public',
    'title'            => lang('Emergencies'),
    'meta_description' => lang('What to do in a pet emergency, the signs that cannot wait and our emergency line, which answers day and night.'),
    'tree'             => $page(array(
        $page_header(lang('Emergencies'), lang('If your pet is in danger, call us at once, day or night, before you set off.'), array(
            $el('div', 'mt-3', lang('Buttons'), array($emergency_button())),
        )),
        // Clinic: Care Guide — where to turn: the emergency line at once,
        // the practice the same day, or an appointment that can wait.
        $el('section', 'py-5', lang('Clinic (Care Guide)'), array(
            $container(array(
                $fx($section_header(lang('When to call'), lang('Not sure whether it can wait?')), $fade_in),
                $rise($row(array(
                    $care_level('pg-clinic-now', 'bi-exclamation-octagon', lang('Call the emergency line now'),
                        lang('When your pet\'s life may be at risk, day or night.'), $sign_items,
                        $emergency_button('btn btn-danger w-100 justify-content-center')),
                    $care_level('', 'bi-telephone', lang('See a vet today'),
                        lang('Call the practice in the morning; we keep same-day times for these.'), array(
                            lang('Limping or a sore paw'),
                            lang('Not eating for a day'),
                            lang('Diarrhoea without blood'),
                            lang('A red or half-closed eye'),
                        ), $link(lang('Call the Practice'), $tel($practice['phone']), 'btn btn-outline-primary w-100')),
                    $care_level('', 'bi-calendar2-check', lang('Book a visit'),
                        lang('For what can wait a few days, ask for an appointment.'), array(
                            lang('A yearly check-up or booster'),
                            lang('Itching or a dull coat'),
                            lang('Questions about weight or food'),
                            lang('A lump that has not changed'),
                        ), $link(lang('Book an Appointment'), '{{page:appointment}}?' . $query(array('service' => lang('My pet is unwell'))), 'btn btn-primary w-100')),
                ), '4'), 120),
            )),
        ), $searchable('vt-emergency-signs', lang('poison, bleeding, breathing, collapse, vomiting, urgent'))),
        $el('section', 'py-5 bg-body-tertiary', lang('Out of Hours'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $heading('h2', lang('On the way to us'), 'pvt-display h3 mb-4'),
                        $el('ol', 'list-unstyled mb-0', lang('Steps'), array(
                            $step(1, lang('Call first'), lang('The vet on duty tells you what to do now and gets ready for your arrival.')),
                            $step(2, lang('Keep your pet warm and still'), lang('Wrap it in a towel or blanket; carry a small pet in its carrier.')),
                            $step(3, lang('Bring what it swallowed'), lang('The packet, the plant or a photo of it helps the vet choose the treatment.')),
                        )),
                    ), '', '6'),
                    $col(array(
                        $heading('h2', lang('Out of hours'), 'pvt-display h3 mb-3'),
                        $para(lang('Outside the opening hours one of our vets answers the emergency line and meets you at the practice. An out-of-hours visit costs more than a daytime one; the vet tells you the fee on the phone.'), 'text-body-secondary mb-4'),
                        $heading('h3', lang('Opening hours'), 'h6 fw-bold mb-2'),
                        $hours_list(),
                    ), '', '6'),
                ), '4', '', 'g-lg-5'),
            )),
        ), $searchable('vt-out-of-hours', lang('night, weekend, Sunday, holiday, fee, on the way, transport'))),
    ), false),
);

// ── New clients ─────────────────────────────────────────────────────────

$first_visit_tiles = array(
    $feature_tile('bi-clock', lang('Thirty minutes'), lang('A first visit takes half an hour, so there is time for the examination and your questions.')),
    $feature_tile('bi-cash-coin', $service_price('wellness'), lang('A first visit costs the same as a wellness exam; vaccinations are added if your pet needs them.')),
    $feature_tile('bi-heart', lang('No rush'), lang('Nervous pets get time to settle; we can also start with a short, friendly visit and no treatment at all.')),
);

$public_pages[] = array(
    'key'              => 'new_clients',
    'name'             => lang('new-clients'),
    'folder'           => 'public',
    'title'            => lang('New Clients'),
    'meta_description' => lang('Registering with the practice: how a first visit works, what to bring, what it costs and how health plans spread the cost of care.'),
    'tree'             => $page(array(
        $page_header(lang('New Clients'), lang('Welcome! Registering costs nothing: your pet is registered at its first visit.')),
        // Steps: Numbered — the first visit in four cards.
        $el('section', 'py-5', lang('Steps (Numbered)'), array(
            $container(array(
                $fx($section_header(lang('First visit'), lang('Your first visit, step by step')), $fade_in),
                $rise($row($first_visit_cards, '4')),
            )),
        ), $searchable('vt-first-visit', lang('register, registration, first appointment, new patient, what to bring'))),
        $vt_passport('vt-passport', lang('passport, vaccination card, microchip, weight, record'), 'py-5 bg-body-tertiary'),
        $el('section', 'py-5', lang('Good to Know'), array(
            $container(array(
                $rise($row($first_visit_tiles, '4')),
            )),
        ), $searchable('vt-first-visit-cost', lang('cost, price, length, nervous pet'))),
        $el('section', 'py-5 border-top', lang('Ready'), array(
            $container(array(
                $el('div', 'd-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3', lang('Text'), array(
                    $el('div', '', lang('Text'), array(
                        $heading('h2', lang('Ready to register?'), 'pvt-display h4 mb-1'),
                        $para(lang('Ask for a first appointment, or pick a free time with a vet now.'), 'text-body-secondary mb-0'),
                    )),
                    $el('div', 'd-flex flex-wrap gap-2', lang('Buttons'), array(
                        $link(lang('Book an Appointment'), '{{page:appointment}}?' . $query(array('service' => $services['wellness']['title'])), 'btn btn-primary px-4 text-nowrap'),
                        $link(lang('Health Plans'), '{{page:health_plans}}', 'btn btn-outline-primary px-4 text-nowrap'),
                    )),
                )),
            )),
        )),
    )),
);

// ── Health plans ────────────────────────────────────────────────────────
// The monthly plans on sale (with the shop), what every plan includes and
// how joining works, with the way to the sign-up request.
$public_pages[] = array(
    'key'              => 'health_plans',
    'name'             => lang('pet-health-plans'),
    'folder'           => 'public',
    'title'            => lang('Health Plans'),
    'meta_description' => lang('Pet health plans for puppies and kittens, adult and senior pets, rabbits and small pets: preventive care paid monthly.'),
    'tree'             => $page(array(
        $page_header(lang('Health Plans'), lang('The preventive care your pet needs each year, for a small monthly payment and with ten per cent off other treatments.')),
        $el('section', 'py-5', lang('Plans'), array(
            $container(array(
                $para(lang('One plan for each pet: for puppies and kittens, grown pets, older pets, and rabbits and small pets.'), 'lead text-body-secondary mb-4'),
                $widget('health_plan_list'),
            )),
        ), $searchable('vt-plans', lang('price, monthly, insurance, preventive care, flea, worm, vaccination'))),
        $el('section', 'py-5 bg-body-tertiary', lang('Good to Know'), array(
            $container(array(
                $rise($row(array(
                    $col(array(
                        $heading('h2', lang('Every plan includes'), 'pvt-display h3 mb-3'),
                        $check_list(array(
                            lang('A plan paid by the month renews until you cancel it; a year paid at once does not renew'),
                            lang('Reminders when a check or a vaccination is due'),
                            lang('Ten per cent off treatments the plan does not cover'),
                            lang('A health plan is not insurance: it covers planned care, not accidents'),
                        )),
                    ), '', '6'),
                    $col(array(
                        $heading('h2', lang('How a plan starts'), 'pvt-display h3 mb-4'),
                        $el('ol', 'list-unstyled mb-0', lang('Steps'), array(
                            $step(1, lang('Choose a plan'), lang('Send the sign-up request with your pet\'s name and age, or put a plan in the cart where it is on sale online.')),
                            $step(2, lang('We check the plan fits'), lang('The reception answers within a working day and books the first check.')),
                            $step(3, lang('Care starts'), lang('The plan starts at the first check; you pay each month or the whole year at once.')),
                        )),
                        $link(lang('Join a Health Plan'), '{{page:plan_join}}', 'btn btn-primary px-4 mt-4'),
                    ), '', '6'),
                ), '4', '', 'g-lg-5')),
            )),
        ), $searchable('vt-plan-terms', lang('terms, cancel, insurance, payment, renew'))),
    )),
);

// ── About ───────────────────────────────────────────────────────────────

$about_values = array(
    array('icon' => 'bi-hand-thumbs-up', 'title' => lang('Calm and gentle'), 'text' => lang('A pet that is not afraid heals better, so we take our time and handle every patient gently.')),
    array('icon' => 'bi-chat-heart', 'title' => lang('Clear about costs'), 'text' => lang('You get a written estimate before any treatment, and we call you before we do anything more.')),
    array('icon' => 'bi-mortarboard', 'title' => lang('Always learning'), 'text' => lang('Our vets and nurses train every year, and we share what we learn in our Pet Care Articles.')),
);
$about_value_tiles = array();
foreach ($about_values as $v) $about_value_tiles[] = $feature_tile($v['icon'], $v['title'], $v['text']);

$public_pages[] = array(
    'key'              => 'about',
    'name'             => lang('about'),
    'folder'           => 'public',
    'title'            => lang('About Us'),
    'meta_description' => lang('Two vets, a corner shop and a lot of patience: the story of the practice, its team and how we care for pets.'),
    'tree'             => $page(array(
        $page_header(lang('About Us'), $practice['tagline'] . '.'),
        $story_band('vt-our-story', lang('Our story'), lang('From one consulting room to a full practice'),
            array($practice['story']),
            $photo('about', 1200, 900), lang('The bright reception of the practice with a dog waiting'), false, array(),
            lang('history, founders, owners, who we are')),
        $el('section', 'py-4 border-top border-bottom bg-body-tertiary', lang('Figures'), array(
            $container(array($figure_row())),
        )),
        $el('section', 'py-5', lang('Our Values'), array(
            $container(array(
                $section_header(lang('What we care about'), lang('How we look after pets')),
                $row($about_value_tiles, '4'),
            )),
        ), $searchable('vt-values', lang('values, approach, fear free, estimate'))),
        $el('section', 'py-5 bg-body-tertiary', lang('Our Vets'), array(
            $container(array(
                $el('div', 'd-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3', lang('Text'), array(
                    $el('div', '', lang('Text'), array(
                        $heading('h2', lang('Meet the team'), 'pvt-display h4 mb-1'),
                        $para(lang('Four vets, five nurses and a reception team who love animals as much as you do.'), 'text-body-secondary mb-0'),
                    )),
                    $link(lang('Our Vets'), '{{page:vets}}', 'btn btn-primary px-4 text-nowrap'),
                )),
            )),
        )),
    )),
);

// ── Questions ───────────────────────────────────────────────────────────
// Three accordions: appointments, care and costs, emergencies. Each
// question is a search section of its own ($faq).
$faq_group = function ($id, $title, $items) use ($el, $heading, $faq) {
    $children = array();
    foreach ($items as $n => $q) $children[] = $faq($n + 1, $q[0], $q[1], $q[2], $id);
    return $el('div', 'mb-5', $title, array(
        $heading('h2', $title, 'pvt-display h4 mb-3'),
        $el('div', 'accordion', lang('Questions'), $children, array('id' => $id)),
    ));
};

$public_pages[] = array(
    'key'              => 'faq',
    'name'             => lang('faq'),
    'folder'           => 'public',
    'title'            => lang('Frequently Asked Questions'),
    'meta_description' => lang('Answers about appointments, registering a new pet, prices, health plans, vaccinations and what to do in an emergency.'),
    'tree'             => $page(array(
        $page_header(lang('Frequently Asked Questions'), lang('Appointments, care and emergencies. Not answered here? Write to us.')),
        $el('section', 'py-5', lang('Questions'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $faq_group('vt-faq-appointments', lang('Appointments'), array(
                            array(lang('How do I book an appointment?'), lang('Send an appointment request and the reception confirms a time, or pick a free time with a vet online and it is booked at once.'), lang('book, booking, appointment, online')),
                            array(lang('How do I follow my request?'), lang('Sending a form opens an account for you. Under My Account you see the state of each request and can write to the reception there.'), lang('my account, status, track')),
                            array(lang('Can I choose my vet?'), lang('Yes: choose the vet in the request or open it from the vet\'s own page. Choose Any vet for the first free time.'), lang('vet, doctor, choose, same vet')),
                        )),
                        $faq_group('vt-faq-care', lang('Care and costs'), array(
                            array(lang('How often does my pet need a check-up?'), lang('Once a year for most adult pets, twice a year for pets over seven and for rabbits.'), lang('check-up, yearly, senior, how often')),
                            array(lang('Is a health plan the same as insurance?'), lang('No. A plan spreads the cost of planned care such as checks and vaccinations; insurance pays for accidents and illness. Many owners have both.'), lang('insurance, plan, cover, accident')),
                            array(lang('Do you treat rabbits and birds?'), lang('Yes, every week. Dr. Collins sees most of our rabbits, small pets and birds.'), lang('rabbit, bird, exotic, guinea pig')),
                        )),
                        $faq_group('vt-faq-emergency', lang('Emergencies'), array(
                            array(lang('What if my pet is ill at night?'), lang('Call the emergency line: a vet answers day and night and meets you at the practice.'), lang('night, weekend, out of hours, urgent')),
                            array(lang('My dog ate chocolate. What do I do?'), lang('Call us at once and tell us what it ate, how much and when. Do not make your dog sick unless the vet tells you to.'), lang('chocolate, poison, toxic, ate')),
                        )),
                    ), '', '8'),
                ), '4', 'center'),
            )),
        )),
    )),
);

// ── Getting here ────────────────────────────────────────────────────────

$ways_here = array(
    array('icon' => 'bi-car-front', 'title' => lang('By car'), 'text' => lang('Park in front of the door; a sick or heavy pet can be carried straight in.')),
    array('icon' => 'bi-bus-front', 'title' => lang('By bus'), 'text' => lang('The Old Town stop is two minutes away; pets travel free in a carrier.')),
    array('icon' => 'bi-person-walking', 'title' => lang('On foot'), 'text' => lang('Chestnut Lane runs off the market square; dogs can wait at the water bowl by the door.')),
);
$way_tiles = array();
foreach ($ways_here as $w) $way_tiles[] = $feature_tile($w['icon'], $w['title'], $w['text']);

// The map of the practice's places: the "Map of places" block of the palette
// (Locations: Map of Places) drawn with its own structure, classes and data
// attributes. assets/js/pg_map.js fills it on the site from the page's form
// list (the Practice Places collection, the practice_places widget): a card per place with
// its address, hours, phone and directions, and a map once Site Settings ›
// Features › Maps is on; until then the still picture leaves and the cards
// take the row. The sample card is the canvas's only; the page drops it.
$map_picture = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 260" fill="none" aria-hidden="true">'
    . '<rect width="400" height="260" rx="16" fill="currentColor" fill-opacity=".05"/>'
    . '<path d="M0 190C80 170 120 215 200 200S330 150 400 170V260H0Z" fill="currentColor" fill-opacity=".1"/>'
    . '<rect x="250" y="30" width="90" height="60" rx="10" fill="currentColor" fill-opacity=".08"/>'
    . '<path d="M0 70H400M0 140H400M90 0V260M210 0V260M320 0V260M30 0L180 260" stroke="currentColor" stroke-opacity=".18" stroke-width="6"/>'
    . '<g fill="currentColor"><path d="M210 112c-11 0-20 9-20 20 0 15 20 36 20 36s20-21 20-36c0-11-9-20-20-20Z"/></g>'
    . '<g fill="var(--bs-body-bg, #fff)"><circle cx="210" cy="132" r="7"/></g></svg>';
$map_block = function () use ($el, $heading, $para, $link, $span, $row, $col, $attr, $map_picture, $practice) {
    $p = $practice['places'][0];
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
                array('_attrs' => array($attr('for', 'vt-map-q')))),
            $el('input', 'form-control', lang('Search Box'), array(), array('id' => 'vt-map-q', '_attrs' => array(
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
    'key'              => 'location',
    'name'             => lang('getting-here'),
    'folder'           => 'public',
    'title'            => lang('Getting Here'),
    'meta_description' => lang('Where the practice is, its opening hours and emergency line, and how to reach it by car, bus or on foot.'),
    'tree'             => $page(array(
        $page_header(lang('Getting Here'), $practice['region'] . '.'),
        $el('section', 'py-5', lang('Address'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $para(lang('Find us'), 'pvt-eyebrow text-uppercase fw-semibold text-primary mb-2'),
                        $heading('h2', $practice['address'], 'pvt-display h3 mb-3'),
                        $el('ul', 'list-unstyled mb-4', lang('Contact Details'), array(
                            $el('li', 'd-flex gap-2 mb-2', lang('Phone'), array(
                                $icon('bi-telephone', 'text-primary'),
                                $link($practice['phone'], $tel($practice['phone']), 'link-body-emphasis text-decoration-none'),
                            )),
                            $el('li', 'd-flex gap-2 mb-2', lang('Emergency Line'), array(
                                $icon('bi-telephone-plus', 'text-danger'),
                                $link($practice['emergency'], $tel($practice['emergency']), 'link-body-emphasis fw-semibold text-decoration-none'),
                            )),
                            $el('li', 'd-flex gap-2 mb-0', lang('Email'), array(
                                $icon('bi-envelope', 'text-primary'),
                                $link($practice['email'], 'mailto:' . $practice['email'], 'link-body-emphasis text-decoration-none text-break'),
                            )),
                        )),
                        $heading('h3', lang('Opening hours'), 'h6 fw-bold mb-2'),
                        $hours_list('list-unstyled mb-4'),
                        $link(lang('Open in maps'), 'https://www.openstreetmap.org/search?query=' . rawurlencode($practice['address']), 'btn btn-outline-primary px-4', array($attr('rel', 'noopener')), array('target' => '_blank')),
                    ), '', '5'),
                    $col(array($framed($photo('location', 1400, 1050), lang('The practice\'s green front door on Chestnut Lane'))), '', '7'),
                ), '4', '', 'g-lg-5 align-items-center'),
            )),
        ), $searchable('vt-address', lang('address, map, directions, opening hours, where'))),
        $el('section', 'pb-5', lang('Map of Places'), array(
            $container(array(
                $section_header(lang('On the map'), lang('The practice and around it')),
                $map_block(),
                $widget('practice_places'),
            )),
        ), $searchable('vt-places-map', lang('map, directions, address, car park, bus stop'))),
        $el('section', 'py-5 bg-body-tertiary', lang('How to Get Here'), array(
            $container(array(
                $section_header(lang('On the way'), lang('How to get here')),
                $row($way_tiles, '4'),
            )),
        ), $searchable('vt-travel', lang('parking, bus, car, transport'))),
    )),
);

// The home page's lists: its vets (home_vets) come with the vets, its
// articles (home_posts) and the Google reviews (google_reviews) with the
// standard pages, its health plans (home_plans) and the plans of the health
// plans page (health_plan_list) with the shop. This part places the Getting
// Here page's places.
$public_widgets = array(

    // The places under the map, with the way to each: the form list the map
    // block reads its places from (places.php takes the page's first form
    // list), public, every place on one page.
    'practice_places' => array(
        'page'   => 'location',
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
                            $heading('h3', $practice['places'][0]['name'], 'h6 fw-bold mb-1', $bind('name')),
                            $el('p', 'pg-hide-if-empty small text-body-secondary mb-0', lang('Getting Here'), array(
                                $span($practice['places'][0]['getting_here'], 'pg-field-value', lang('Value'), $bind('getting_here')),
                            )),
                        )),
                    )),
                ), '6'),
            ))), '4', '', 'mt-4'),
        )),
    ),
);

return array('pages' => $public_pages, 'widgets' => $public_widgets);
