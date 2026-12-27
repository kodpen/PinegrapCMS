<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Design template "Beauty Salon", its public pages: home, services and
 * prices, the team, the lookbook and the about page. Included after
 * parts.php in the same scope (its builders and the salon's data); returns
 * the list of pages.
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

// ── Motion ──────────────────────────────────────────────────────────────
// An interaction on a node (props._fx), played by the platform script,
// which keeps the node still under reduced motion; the operator changes or
// removes it in the Interactions section. $rise brings a row's children in
// one after another as the page scrolls; $fade_in is the way a section's
// heading comes in.
$fx = function ($node, $effect) {
    $node['props']['_fx'] = $effect;
    return $node;
};
$rise = function ($node, $stagger = 120) use ($fx) {
    return $fx($node, array('effect' => 'slide-up', 'trigger' => 'view', 'stagger' => $stagger));
};
$fade_in = array('effect' => 'fade', 'trigger' => 'view', 'duration' => 700);

// ── The Salon blocks ────────────────────────────────────────────────────
// The palette's Salon family (assets/js/style_designer_blocks_salon.js)
// drawn with its own structure and classes, filled with the salon's data;
// the block rules ship in the template's User Styles
// (pg_design_template_user_styles() in pinegrap-salon.php). Each section
// carries the block's label, so the operator finds it as the palette
// names it.

// Salon: In Today Hero — the home's way in. The words rise on load; beside
// them a tall picture of the studio, and over its corner three of the team
// with the next free time each, linked to the free times of Book Online.
$salon_hero = function () use ($el, $heading, $para, $link, $span, $image, $icon, $container, $row, $col, $fx, $photo, $portrait, $team) {
    $stylist = function ($t, $time) use ($el, $heading, $para, $link, $image, $portrait) {
        return $el('li', 'd-flex align-items-center gap-3', $t['name'], array(
            $image($portrait($t['name'], 120), $t['name'], 'pg-salon-avatar rounded-circle', array('width' => '48', 'height' => '48')),
            $el('div', 'flex-grow-1', lang('Text'), array(
                $heading('h3', $t['name'], 'h6 fw-bold mb-0'),
                $para($t['role'], 'small text-body-secondary mb-0'),
            )),
            $link($time, '{{page:book_online}}', 'pg-salon-figure small link-primary fw-semibold'),
        ));
    };
    $words = $fx($el('div', '', lang('Body'), array(
        $para(lang('Hair · Nails · Skin · Make-up'), 'psl-eyebrow d-block mb-3 small fw-semibold text-uppercase text-primary'),
        $heading('h1', lang('Feel like yourself, only more so'), 'display-4 fw-bold mb-4'),
        $para(lang('A calm studio and a small team who listen first. Choose your service and stylist online; we confirm your time by e-mail.'), 'lead text-body-secondary mb-4'),
        $el('div', 'd-flex flex-wrap gap-2 mb-4', lang('Buttons'), array(
            $link(lang('Book a Chair'), '{{page:appointment}}', 'btn btn-primary btn-lg px-4'),
            $link(lang('See the Treatments'), '{{page:services}}', 'btn btn-outline-secondary btn-lg px-4'),
        )),
        $el('div', 'd-flex align-items-center gap-2 small', lang('Rating'), array(
            $icon('bi-star-fill', 'text-primary'),
            $span(lang('4.9 from 320 client reviews'), 'text-body-secondary', lang('Text')),
        )),
    )), array('effect' => 'slide-up', 'trigger' => 'load', 'duration' => 800));
    $today = $el('div', 'pg-salon-float p-3 rounded-4 bg-body shadow', lang('In Today'), array(
        $el('div', 'd-flex align-items-center gap-2 mb-3', lang('Title'), array(
            $icon('bi-scissors', 'text-primary'),
            $heading('h2', lang('In the studio today'), 'h6 fw-bold mb-0'),
        )),
        $fx($el('ul', 'list-unstyled d-grid gap-3 mb-0', lang('Stylists'), array(
            $stylist($team['selin'], lang('Free at 14:30')),
            $stylist($team['deniz'], lang('Free at 16:00')),
            $stylist($team['mira'], lang('Free at 17:15')),
        )), array('effect' => 'fade', 'trigger' => 'load', 'duration' => 600, 'delay' => 500, 'stagger' => 120)),
    ));
    return $el('section', 'py-5 overflow-hidden', lang('Salon Hero'), array(
        $container(array(
            $row(array(
                $col(array($words), '', '6'),
                $col(array(
                    $el('div', 'position-relative ms-lg-5', lang('Picture Stack'), array(
                        $el('div', 'ratio pg-salon-tall rounded-4 overflow-hidden bg-body-tertiary shadow-sm', lang('Picture Frame'), array(
                            $image($photo('hero', 800, 1000), lang('A stylist finishing a client\'s blow-dry by the window'), 'object-fit-cover', array('width' => '800', 'height' => '1000')),
                        )),
                        $today,
                    )),
                ), '', '6'),
            ), '4', '', 'g-lg-5 align-items-center'),
        ), 'py-lg-4'),
    ));
};

// Salon: Treatment Timeline — the salon's signature treatment, balayage,
// stage by stage. Each stage's column is as wide as its share of the three
// hours from 992 px up (one column of twelve is fifteen minutes), two to a
// row on a tablet, stacked on a phone; the longest stage's bar wears the
// palette's primary. The words fade in, the stages rise one after another.
$salon_ritual = function () use ($el, $heading, $para, $link, $span, $icon, $container, $row, $col, $fx, $fade_in, $services, $appointment_query) {
    $s = $services['balayage'];
    $stage = function ($cols, $minutes, $name, $text, $main = false) use ($el, $heading, $para, $col) {
        return $col(array(
            $el('div', 'h-100', lang('Stage'), array(
                $el('div', 'pg-salon-seg rounded-pill mb-3 ' . ($main ? 'text-bg-primary' : 'bg-primary-subtle'), lang('Time Bar')),
                $para($minutes, 'pg-salon-figure small fw-semibold text-body-secondary mb-1'),
                $heading('h3', $name, 'h6 fw-bold mb-1'),
                $para($text, 'small text-body-secondary mb-0'),
            )),
        ), '6', (string)$cols);
    };
    $fact = function ($icon_name, $text) use ($el, $icon, $span) {
        return $el('li', 'd-flex align-items-start gap-2', lang('List Item'), array($icon($icon_name, 'text-primary'), $span($text, '', lang('Text'))));
    };
    return $el('section', 'py-5 border-top', lang('Salon Treatment Timeline'), array(
        $container(array(
            $fx($el('div', 'mb-5', lang('Section Header'), array(
                $row(array(
                    $col(array(
                        $para(lang('Signature treatment'), 'psl-eyebrow d-block mb-3 small fw-semibold text-uppercase text-primary'),
                        $heading('h2', lang('Three hours in the chair, stage by stage'), 'display-6 fw-bold mb-3'),
                        $para(lang('Balayage with a gloss and a finish, as it happens on the day. Nothing is rushed, and you see the colour before it goes on.'), 'lead text-body-secondary mb-0'),
                    ), '', '7'),
                    $col(array(
                        $el('div', 'd-flex flex-wrap gap-3 small', lang('Facts'), array(
                            $el('div', 'd-flex align-items-center gap-1', lang('Duration'), array($icon('bi-clock', 'text-primary'), $span($s['duration'], 'pg-salon-figure', lang('Text')))),
                            $el('div', 'd-flex align-items-center gap-1', lang('Price'), array($icon('bi-tag', 'text-primary'), $span($s['price'], 'pg-salon-figure fw-semibold', lang('Text')))),
                        )),
                        $link(lang('Book this treatment'), '{{page:appointment}}?' . $appointment_query(array('service' => $s['title'])), 'btn btn-primary px-4'),
                    ), '', '5', '', '12', 'd-flex flex-column align-items-lg-end gap-2'),
                ), '4', '', 'align-items-end'),
            )), $fade_in),
            $fx($row(array(
                $stage(2, lang('30 min'), lang('Consultation'), lang('Your hair, your photos and the shade, chosen together.')),
                $stage(2, lang('30 min'), lang('Sectioning'), lang('Fine sections, painted where the sun would lighten them.')),
                $stage(4, lang('60 min'), lang('Colour'), lang('The lightener develops while you rest, with tea and a magazine.'), true),
                $stage(2, lang('30 min'), lang('Wash & gloss'), lang('A gloss evens the tone, then a head massage at the basin.')),
                $stage(2, lang('30 min'), lang('Cut & finish'), lang('A tidy of the ends and a blow-dry to take home.')),
            ), '4', '', 'g-lg-3'), array('effect' => 'slide-up', 'trigger' => 'view', 'duration' => 600, 'delay' => 200, 'stagger' => 120, 'distance' => 20)),
            $el('ul', 'list-unstyled d-flex flex-wrap gap-3 gap-lg-4 small mt-5 mb-0 pt-4 border-top', lang('Good to Know'), array(
                $fact('bi-droplet-half', lang('A patch test at least 48 hours before a first colour')),
                $fact('bi-camera', lang('Bring photos of looks you like')),
                $fact('bi-cup-hot', lang('Tea, coffee and fresh juice while you wait')),
            )),
        )),
    ));
};

// Salon: Aftercare & Rebooking — how long five of the salon's services
// last, when to come back and the one thing to do at home, beside the way
// to book the next visit. The words fade in, the rows one after another.
$salon_aftercare = function () use ($el, $heading, $para, $link, $span, $icon, $attr, $container, $row, $col, $fx, $fade_in, $services) {
    $cell = function ($tag, $text, $class, $scope = '') use ($el, $span, $attr) {
        $extra = $scope !== '' ? array('_attrs' => array($attr('scope', $scope))) : array();
        return $el($tag, $class, $tag === 'th' ? lang('Header Cell') : lang('Cell'), array($span($text, '', lang('Text'))), $extra);
    };
    $care = function ($key, $lasts, $back, $home) use ($el, $cell, $services) {
        $name = $services[$key]['title'];
        return $el('tr', '', $name, array(
            $cell('th', $name, 'fw-semibold text-nowrap', 'row'),
            $cell('td', $lasts, 'pg-salon-figure'),
            $cell('td', $back, 'pg-salon-figure fw-semibold text-body-emphasis'),
            $cell('td', $home, 'small text-body-secondary'),
        ));
    };
    $tick = function ($text) use ($el, $icon, $span) {
        return $el('li', 'd-flex align-items-start gap-2', lang('List Item'), array($icon('bi-check2'), $span($text, '', lang('Text'))));
    };
    $table = $el('table', 'table align-middle mb-0', lang('Aftercare Table'), array(
        $el('caption', 'visually-hidden', lang('Table Caption'), array($span(lang('How long each treatment lasts and when to come back'), '', lang('Text')))),
        $el('thead', '', lang('Table Head'), array(
            $el('tr', '', lang('Head Row'), array(
                $cell('th', lang('Treatment'), '', 'col'),
                $cell('th', lang('Lasts'), 'text-nowrap', 'col'),
                $cell('th', lang('Come back'), 'text-nowrap', 'col'),
                $cell('th', lang('At home'), 'text-nowrap', 'col'),
            )),
        )),
        $fx($el('tbody', '', lang('Table Body'), array(
            $care('cut', lang('6–8 weeks'), lang('Every 6 weeks'), lang('A heat spray before every blow-dry.')),
            $care('colour', lang('6–8 weeks'), lang('Every 6–8 weeks'), lang('Colour-safe shampoo and cool water.')),
            $care('balayage', lang('3–4 months'), lang('A gloss every 8 weeks'), lang('A purple shampoo once a week.')),
            $care('mani', lang('2–3 weeks'), lang('Every 3 weeks'), lang('Cuticle oil every evening.')),
            $care('brows', lang('6–8 weeks'), lang('Every 8 weeks'), lang('No water or steam for the first day.')),
        )), array('effect' => 'fade', 'trigger' => 'view', 'duration' => 500, 'stagger' => 90)),
    ));
    return $el('section', 'py-5 border-top', lang('Salon Aftercare'), array(
        $container(array(
            $fx($el('div', 'mb-4', lang('Section Header'), array(
                $para(lang('Aftercare'), 'psl-eyebrow d-block mb-3 small fw-semibold text-uppercase text-primary'),
                $heading('h2', lang('Keep the look for longer'), 'display-6 fw-bold mb-2'),
                $para(lang('How long each treatment lasts, when it is time to come back, and the one thing to do at home.'), 'lead text-body-secondary mb-0'),
            )), $fade_in),
            $row(array(
                $col(array(
                    $el('div', 'table-responsive position-relative rounded-4 border bg-body p-2 p-md-3', lang('Table Wrap'), array($table), array('_attrs' => array(
                        $attr('role', 'region'),
                        $attr('aria-label', lang('How long each treatment lasts')),
                        $attr('tabindex', '0'),
                    ))),
                ), '', '8'),
                $col(array(
                    $el('div', 'card h-100 border-0 rounded-4 bg-primary-subtle text-primary-emphasis', lang('Rebooking Card'), array(
                        $el('div', 'card-body d-flex flex-column p-4', lang('Card Body'), array(
                            $icon('bi-calendar2-heart', 'fs-2 mb-3'),
                            $heading('h3', lang('Book your next visit before you leave'), 'h5 fw-bold mb-3'),
                            $el('ul', 'list-unstyled d-grid gap-2 small mb-4', lang('Reasons'), array(
                                $tick(lang('The same stylist and your favourite time')),
                                $tick(lang('A reminder by e-mail a week before')),
                                $tick(lang('Change it any time under your booking')),
                            )),
                            $el('div', 'mt-auto', lang('Button Wrap'), array(
                                $link(lang('Book Your Next Visit'), '{{page:appointment}}', 'btn btn-primary px-4'),
                            )),
                        )),
                    )),
                ), '', '4'),
            ), '4'),
        )),
    ));
};

// ── Home ────────────────────────────────────────────────────────────────
// Who is in today and the way to book, the categories, the signature
// treatment stage by stage, the team, a strip of the lookbook, what
// clients say and the newest posts. Headings fade in, card rows rise.

// A category card of the home page, linked to its section of the services
// page.
$category_cards = array();
foreach ($categories as $key => $c) {
    $category_cards[] = $col(array(
        $el('a', 'psl-lift card h-100 border-0 bg-body-tertiary rounded-4 text-decoration-none link-body-emphasis', $c['title'], array(
            $el('div', 'card-body p-4', lang('Card Body'), array(
                $icon_tile($c['icon'], 'mb-3'),
                $heading('h3', $c['title'], 'h5 fw-semibold mb-2'),
                $para($c['text'], 'small text-body-secondary mb-3'),
                $el('span', 'd-inline-flex align-items-center gap-1 fw-semibold small text-primary', lang('Link Text'), array(
                    $span(lang('See prices'), '', lang('Text')),
                    $icon('bi-arrow-right'),
                )),
            )),
        ), array('href' => '{{page:services}}#category-' . $key)),
    ), '6', '3');
}

// A team member as a small card: the portrait, the name and the role. The
// portrait shrinks with its column on a 320 px phone (two to a row).
$member_cards = array();
foreach ($team as $key => $t) {
    $member_cards[] = $col(array(
        $el('a', 'psl-lift card h-100 border-0 text-center bg-transparent text-decoration-none link-body-emphasis rounded-4', $t['name'], array(
            $el('div', 'card-body p-3', lang('Card Body'), array(
                $image($portrait($t['name'], 320), $t['name'], 'img-fluid rounded-circle object-fit-cover mb-3', array('width' => '144', 'height' => '144', '_attrs' => array($attr('loading', 'lazy')))),
                $heading('h3', $t['name'], 'h6 fw-semibold mb-1'),
                $para($t['role'], 'small text-body-secondary mb-0'),
            )),
        ), array('href' => '{{page:team}}#member-' . $key)),
    ), '', '3', '', '6');
}

// A picture of the lookbook, with what was done under it.
$look = function ($seed, $caption, $class = '') use ($el, $image, $para, $photo, $attr) {
    return $el('figure', trim('mb-0 ' . $class), lang('Picture'), array(
        $el('div', 'ratio ratio-1x1 rounded-4 overflow-hidden bg-body-tertiary', lang('Picture Frame'), array(
            $image($photo($seed, 800, 800), $caption, 'object-fit-cover', array('_attrs' => array($attr('loading', 'lazy')))),
        )),
        $el('figcaption', 'small text-body-secondary mt-2', lang('Caption'), array(), array('text' => $caption)),
    ));
};

// What clients say.
$testimonial = function ($quote, $who, $what) use ($el, $para, $stars, $col) {
    return $col(array(
        $el('figure', 'h-100 p-4 rounded-4 bg-body mb-0', lang('Testimonial'), array(
            $stars(),
            $el('blockquote', 'mb-3', lang('Quote'), array($para($quote, 'mb-0'))),
            $el('figcaption', 'small', lang('Author'), array(
                $para($who, 'fw-semibold mb-0'),
                $para($what, 'text-body-secondary mb-0'),
            )),
        )),
    ), '', '4');
};

$public_pages[] = array(
    'key'              => 'home',
    'name'             => lang('home'),
    'folder'           => 'public',
    'title'            => lang('Home Page'),
    'meta_description' => lang('Hair, nails, skin and make-up by a small team. See the prices, choose your stylist and book online.'),
    'tree'             => $page(array(
        $salon_hero(),

        // The categories.
        $el('section', 'py-5 border-top', (lang(array('string' => 'Services (booked)', 'if_known' => true)) ?? lang('Services')), array(
            $container(array(
                $fx($section_header(lang('What we do'), lang('Our services'), lang('All services and prices'), '{{page:services}}'), $fade_in),
                $rise($row($category_cards, '4')),
            )),
        )),

        $salon_ritual(),

        // The team.
        $el('section', 'py-5 bg-body-tertiary', lang('Our Team'), array(
            $container(array(
                $fx($section_header(lang('The team'), lang('Meet your stylists'), lang('The whole team'), '{{page:team}}'), $fade_in),
                $rise($row($member_cards, '4')),
            )),
        )),

        // A strip of the lookbook.
        $el('section', 'py-5', lang('Lookbook'), array(
            $container(array(
                $fx($section_header(lang('Recent work'), lang('From the lookbook'), lang('See the lookbook'), '{{page:lookbook}}'), $fade_in),
                $rise($row(array(
                    $col(array($look('look-1', lang('Soft caramel balayage'))), '', '3', '', '6'),
                    $col(array($look('look-2', lang('Textured bob'))), '', '3', '', '6'),
                    $col(array($look('look-3', lang('Milky nude gel nails'))), '', '3', '', '6'),
                    $col(array($look('look-4', lang('Glowing bridal make-up'))), '', '3', '', '6'),
                ), '4'), 90),
            )),
        )),

        // What clients say: sample words for the salon to replace, and beside
        // them the salon's own Google reviews, which show once Google Reviews
        // is set up under Site Settings.
        $el('section', 'py-5 bg-body-tertiary', lang('Testimonials'), array(
            $container(array(
                $fx($section_header(lang('Our clients'), lang('What clients say')), $fade_in),
                $rise($row(array(
                    $testimonial(lang('“Selin finally gave me the blonde I had been describing for years, and it grows out beautifully.”'), lang('Ece T.'), lang('Balayage & Highlights')),
                    $testimonial(lang('“My gel manicure lasted three full weeks. The studio is so calm I nearly fell asleep.”'), lang('Zeynep A.'), lang('Gel Manicure')),
                    $testimonial(lang('“Leyla did my wedding make-up. It looked perfect in every photo and lasted until the last dance.”'), lang('Burcu and Can Y.'), lang('Bridal Make-up')),
                ), '4')),
                $widget('google_reviews'),
            )),
        )),

        // The blog's three newest posts.
        $el('section', 'py-5', lang('From the Blog'), array(
            $container(array(
                $fx($section_header(lang('Beauty notes'), lang('From our blog'), lang('All posts'), '{{page:blog}}'), $fade_in),
                $widget('home_posts'),
            )),
        )),

        $shared('booking_band'),
    )),
);

// ── Services & Prices ───────────────────────────────────────────────────
// One section for each category, its services as a price list; the
// packages and the common questions under them.
$category_sections = array();
$n = 0;
foreach ($categories as $key => $c) {
    $rows = array();
    foreach ($services as $skey => $s) {
        if ($s['category'] !== $key) continue;
        $rows[] = $el('li', 'list-group-item d-flex flex-wrap justify-content-between align-items-start gap-2 px-0 py-3 bg-transparent', $s['title'], array(
            $el('div', 'me-auto', lang('Text'), array(
                $heading('h3', $s['title'], 'h6 fw-semibold mb-1'),
                $para($s['text'], 'small text-body-secondary mb-1'),
                $el('span', 'd-inline-flex align-items-center gap-1 small text-body-secondary', lang('Duration'), array($icon('bi-clock'), $span($s['duration'], '', lang('Text')))),
            )),
            $span($s['price'], 'fw-semibold text-nowrap', lang('Price')),
        ));
    }
    $category_sections[] = $el('section', 'py-5' . ($n % 2 ? ' bg-body-tertiary' : ''), $c['title'], array(
        $container(array(
            $row(array(
                $col(array(
                    $fx($el('div', '', lang('Category'), array(
                        $icon_tile($c['icon'], 'mb-3'),
                        $heading('h2', $c['title'], 'h3 fw-semibold mb-2'),
                        $para($c['text'], 'text-body-secondary mb-4'),
                        $link(lang('Book this treatment'), '{{page:appointment}}', 'btn btn-outline-primary px-4'),
                    )), $fade_in),
                ), '', '4'),
                $col(array(
                    $rise($el('ul', 'list-group list-group-flush', lang('Price List'), $rows), 80),
                ), '', '8'),
            ), '4', '', 'g-lg-5'),
        )),
    ), $searchable('category-' . $key, $c['topics']));
    $n++;
}

$package_cards = array();
foreach ($packages as $p) {
    $is_featured = !empty($p['featured']);
    $package_cards[] = $col(array(
        $el('div', 'card h-100 rounded-4 ' . ($is_featured ? 'border-primary border-2 shadow' : 'border-0 shadow-sm'), $p['title'], array_merge(
            $is_featured ? array($el('div', 'card-header bg-primary-subtle text-primary-emphasis text-center small fw-semibold border-0', lang('Badge'), array(), array('text' => lang('Most chosen')))) : array(),
            array($el('div', 'card-body d-flex flex-column p-4', lang('Card Body'), array(
                $heading('h3', $p['title'], 'h5 fw-semibold mb-2'),
                $para($p['text'], 'small text-body-secondary mb-3'),
                $para($p['price'], 'display-6 fw-semibold mb-3'),
                $check_list($p['items'], 'list-unstyled small mb-4'),
                // The package goes into the form's notes: the form has no
                // package field, and its services are single treatments.
                $link(lang('Book this package'), '{{page:appointment}}?' . $appointment_query(array('notes' => $p['title'])), 'btn ' . ($is_featured ? 'btn-primary' : 'btn-outline-primary') . ' mt-auto'),
            )))
        )),
    ), '', '4');
}

$public_pages[] = array(
    'key'              => 'services',
    'name'             => lang('services'),
    'folder'           => 'public',
    'title'            => lang('Services & Prices'),
    'meta_description' => lang('Cuts, colour, nails, facials, brows and make-up: what each service includes, how long it takes and what it costs.'),
    'tree'             => $page(array_merge(
        array($page_header(lang('Services & Prices'), lang('What each service includes, how long it takes and what it costs. Your stylist confirms the price before starting.'))),
        $category_sections,
        array(
            // How long each lasts and when to come back, after the prices.
            $salon_aftercare(),
            $el('section', 'py-5 bg-body-tertiary', lang('Packages'), array(
                $container(array(
                    $fx($section_header(lang('Treat yourself'), lang('Packages')), $fade_in),
                    $rise($row($package_cards, '4', '', 'align-items-stretch')),
                )),
            ), $searchable('packages', lang('package, pamper day, bridal package, gift'))),
            // The gift cards on sale, with the shop (shop.php); without it
            // nothing stands here.
            $widget('gift_cards'),
            $el('section', 'py-5 border-top', lang('FAQ'), array(
                $container(array(
                    $row(array(
                        $col(array(
                            $para(lang('Good to know'), 'small text-uppercase fw-semibold text-primary mb-1'),
                            $heading('h2', lang('Before your visit'), 'h3 fw-semibold mb-3'),
                            $para(lang('Anything else? Write to us and the answer comes to your inbox.'), 'text-body-secondary mb-3'),
                            $link(lang('Contact us'), '{{page:contact}}', 'btn btn-outline-primary px-4'),
                        ), '', '4'),
                        $col(array(
                            $el('div', 'accordion', lang('Questions'), array(
                                $faq(1, lang('Do I need a patch test before colour?'), lang('Yes, for a first colour or lash tint we do a small patch test at least 48 hours before; it takes five minutes.'), lang('patch test, allergy, colour, tint')),
                                $faq(2, lang('Can I change or cancel my booking?'), lang('Of course. Write under your booking or call us at least 24 hours before, and we find you another time.') . ' ' . lang('A time you booked online is under My Account; change or cancel it there.'), lang('cancel, change, reschedule, booking')),
                                $faq(3, lang('Why is the price shown as "From"?'), lang('Longer or thicker hair needs more time and product. Your stylist tells you the exact price before starting.'), lang('price, cost, from, long hair')),
                                $faq(4, lang('Do you offer gift vouchers?'), lang('Yes, for any amount or service. Ask us by message and we prepare one for you.'), lang('gift, voucher, present')),
                            ), array('id' => 'sl-faq')),
                        ), '', '8'),
                    ), '4', '', 'g-lg-5'),
                )),
            )),
            $shared('booking_band'),
        )
    )),
);

// ── Team ────────────────────────────────────────────────────────────────
// A profile for each, with what they do, the days they are in and the way
// to book with them.
$member_profiles = array();
foreach ($team as $key => $t) {
    $tags = array();
    foreach ($t['categories'] as $c) $tags[] = $span($categories[$c]['title'], 'badge bg-primary-subtle text-primary-emphasis', lang('Badge'));
    $member_profiles[] = $col(array(
        $el('article', 'card h-100 border-0 shadow-sm rounded-4 overflow-hidden', $t['name'], array(
            $el('div', 'row g-0 h-100', lang('Card Row'), array(
                $el('div', 'col-sm-5', lang('Portrait'), array(
                    $el('div', 'ratio ratio-1x1 h-100 bg-primary-subtle', lang('Picture Frame'), array(
                        $image($portrait($t['name']), $t['name'], 'object-fit-cover', array('_attrs' => array($attr('loading', 'lazy')))),
                    )),
                )),
                $el('div', 'col-sm-7', lang('Details'), array(
                    $el('div', 'card-body d-flex flex-column h-100 p-4', lang('Card Body'), array(
                        $el('div', 'd-flex flex-wrap gap-1 mb-2', lang('Badges'), $tags),
                        $heading('h2', $t['name'], 'h5 fw-semibold mb-1'),
                        $para($t['role'], 'small text-primary mb-2'),
                        $para($t['bio'], 'small text-body-secondary mb-3'),
                        $el('p', 'd-flex align-items-start gap-2 small mb-3', lang('Days'), array($icon('bi-calendar-week', 'text-primary'), $span($t['days'], '', lang('Text')))),
                        $el('a', 'btn btn-sm btn-outline-primary align-self-start mt-auto', lang('Link'), array(
                            $span(lang('Book with me'), '', lang('Link Text')),
                            $span($t['name'], 'visually-hidden', lang('Name')),
                        ), array('href' => '{{page:appointment}}?' . $appointment_query(array('stylist' => $t['name'] . ' · ' . $t['role'])))),
                    )),
                )),
            )),
        ), $searchable('member-' . $key, $t['role'])),
    ), '', '6');
}

$public_pages[] = array(
    'key'              => 'team',
    'name'             => lang('team'),
    'folder'           => 'public',
    'title'            => lang('Our Team'),
    'meta_description' => lang('The stylists, nail artist and skin therapist of the salon, what each does best and the days they are in.'),
    'tree'             => $page(array(
        $page_header(lang('Our Team'), lang('A small team who remember how you like it. Choose one, or let us find the first free time.')),
        $el('section', 'py-5', lang('Team'), array(
            $container(array(
                $rise($row($member_profiles, '4')),
                $fx($el('div', 'alert alert-primary d-flex gap-2 mt-4 mb-0', lang('Note'), array(
                    $icon('bi-info-circle', 'mt-1'),
                    $span(lang('No preference? Choose "No preference" on the booking form and we book you with the first stylist free for the service.'), '', lang('Text')),
                )), $fade_in),
            )),
        )),
        $shared('booking_band'),
    )),
);

// ── Lookbook ────────────────────────────────────────────────────────────
// Recent work by category: each a search section, the pictures in a grid.
$looks = array(
    'hair'   => array(lang('Soft caramel balayage'), lang('Textured bob'), lang('Copper all-over colour'), lang('Curls cut dry')),
    'nails'  => array(lang('Milky nude gel nails'), lang('Fine-line nail art'), lang('Classic red pedicure'), lang('Chrome French tips')),
    'skin'   => array(lang('Laminated brows'), lang('Lash lift and tint'), lang('Glow facial, after')),
    'makeup' => array(lang('Glowing bridal make-up'), lang('Evening smoky eye'), lang('Soft editorial look')),
);
$look_sections = array();
foreach ($looks as $key => $captions) {
    $cols = array();
    foreach ($captions as $i => $caption) {
        $cols[] = $col(array($look($key . '-' . ($i + 1), $caption)), '4', '3', '', '6');
    }
    $look_sections[] = $el('section', 'py-4', $categories[$key]['title'], array(
        $fx($heading('h2', $categories[$key]['title'], 'h4 fw-semibold mb-3'), $fade_in),
        $rise($row($cols, '3'), 90),
    ), $searchable('looks-' . $key, $categories[$key]['topics']));
}

$public_pages[] = array(
    'key'              => 'lookbook',
    'name'             => lang('lookbook'),
    'folder'           => 'public',
    'title'            => lang('Lookbook'),
    'meta_description' => lang('Recent hair, nail, brow and make-up work from the salon, to bring along as an idea for your own visit.'),
    'tree'             => $page(array(
        $page_header(lang('Lookbook'), lang('Recent work from the studio. Seen something you like? Mention it on the booking form.')),
        $el('div', 'py-4', lang('Looks'), array(
            $container($look_sections),
        )),
        $shared('booking_band'),
    )),
);

// ── About ───────────────────────────────────────────────────────────────
$value = function ($icon_name, $title, $text) use ($el, $heading, $para, $icon_tile, $col) {
    return $col(array(
        $el('div', 'h-100', $title, array(
            $icon_tile($icon_name, 'mb-3'),
            $heading('h3', $title, 'h5 fw-semibold mb-2'),
            $para($text, 'text-body-secondary mb-0'),
        )),
    ), '6', '3');
};

$public_pages[] = array(
    'key'              => 'about',
    'name'             => lang('about'),
    'folder'           => 'public',
    'title'            => lang('About'),
    'meta_description' => lang('How the salon began, what we care about and the products we use.'),
    'tree'             => $page(array(
        $page_header(lang('About'), lang('A small studio that started with one chair and a simple idea: listen first.')),
        $el('section', 'py-5', lang('Our Story'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $fx($el('div', 'ratio ratio-4x3 rounded-4 overflow-hidden', lang('Picture Frame'), array(
                            $image($photo('about', 1200, 900), lang('The salon\'s founder at work by the window'), 'object-fit-cover', array('_attrs' => array($attr('loading', 'lazy')))),
                        )), $fade_in),
                    ), '', '6'),
                    $col(array(
                        $para(lang('Our story'), 'small text-uppercase fw-semibold text-primary mb-1'),
                        $heading('h2', lang('From one chair to a small studio'), 'h3 fw-semibold mb-3'),
                        $para(lang('Selin opened the salon in 2014 with one chair and a list of regulars. Today four of us share the studio, and many of those first clients still come every month.'), 'text-body-secondary'),
                        $para(lang('We keep the diary unhurried, so there is time for a proper consultation and a cup of tea, and we never book two clients into the same chair.'), 'text-body-secondary mb-0'),
                    ), '', '6'),
                ), '4', '', 'g-lg-5 align-items-center'),
            )),
        ), $searchable('our-story', lang('story, founder, history'))),
        $el('section', 'py-5 bg-body-tertiary', lang('Our Values'), array(
            $container(array(
                $fx($section_header(lang('What we care about'), lang('Our promise')), $fade_in),
                $rise($row(array(
                    $value('bi-ear', lang('We listen first'), lang('Every visit starts with a consultation, so you leave with the look you asked for.')),
                    $value('bi-flower1', lang('Kind products'), lang('Vegan, cruelty-free colour and care, without harsh smells.')),
                    $value('bi-shield-check', lang('Clean and safe'), lang('Tools sterilised after every client and single-use files for nails.')),
                    $value('bi-recycle', lang('Less waste'), lang('We recycle foils and colour tubes and refill our own bottles.')),
                ), '4')),
            )),
        ), $searchable('values', lang('vegan, cruelty-free, hygiene, sterilised, products'))),
        $shared('booking_band'),
    )),
);

return $public_pages;
