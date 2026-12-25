<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Design template "Gym", its public pages: home, the group classes, the
 * week's timetable, the membership plans, the gym floor, about, the
 * questions and getting here. Included after parts.php in the same scope
 * (its builders and the gym's data); returns array('pages' => ...,
 * 'widgets' => ...).
 *
 * Every figure comes from parts.php ($gym, $days, $opening_hours,
 * $focuses, $classes, $trainers, $timetable, $plans, $facilities,
 * $figures, $testimonials), so a change made there reaches every page
 * here. No page here links a shop page: the template stands on a site
 * without the shop, and a plan is joined through the join request.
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
    return $el('div', 'ratio ratio-' . $ratio . ' rounded-3 overflow-hidden bg-body-tertiary shadow-sm', lang('Picture Frame'), array(
        $image($src, $alt, 'object-fit-cover', $extra),
    ));
};

// A band of text beside a picture; $flip puts the picture first from lg up.
// The band is a search section under its anchor $id, with the topics a
// visitor may search for that it does not say itself.
$story_band = function ($id, $eyebrow, $title, $texts, $picture, $alt, $flip = false, $more = array(), $topics = '', $class = 'py-5')
    use ($el, $heading, $para, $container, $row, $col, $framed, $searchable) {
    $words = array(
        $para($eyebrow, 'pgy-eyebrow text-uppercase fw-semibold text-primary mb-2'),
        $heading('h2', $title, 'pgy-display h2 mb-3'),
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

// A tile with an icon, a title and a line: the facilities, the values and
// the ways to the gym.
$feature_tile = function ($icon_name, $title, $text, $lg = '4', $more = array()) use ($el, $heading, $para, $col, $icon_tile) {
    return $col(array(
        $el('div', 'h-100 p-4 rounded-3 bg-body border shadow-sm', $title, array_merge(array(
            $icon_tile($icon_name, 'mb-3'),
            $heading('h3', $title, 'pgy-display h5 mb-2'),
            $para($text, 'small text-body-secondary mb-0'),
        ), $more)),
    ), '6', $lg);
};

// The gym in four figures, in one row.
$figure_row = function () use ($el, $para, $row, $col, $figures) {
    $cols = array();
    foreach ($figures as $f) {
        $cols[] = $col(array(
            $el('div', 'text-center', $f['label'], array(
                $para($f['value'], 'pgy-display display-5 text-primary mb-1'),
                $para($f['label'], 'small text-uppercase fw-semibold text-body-secondary mb-0'),
            )),
        ), '3', '', '', '6');
    }
    return $row($cols, '4');
};

// The opening hours as a short list, for the location page and the
// timetable.
$hours_list = function ($class = 'list-unstyled mb-0') use ($el, $span, $opening_hours) {
    $items = array();
    foreach ($opening_hours as $h) {
        $items[] = $el('li', 'd-flex justify-content-between gap-3 py-2 border-bottom', $h['days'], array(
            $span($h['days'], '', lang('Days')),
            $span($h['hours'], 'pgy-price fw-semibold', lang('Hours')),
        ));
    }
    return $el('ul', $class, lang('Opening Hours'), $items);
};

// The cards of the shared data, in their order.
$facility_tiles = array();
foreach ($facilities as $f) $facility_tiles[] = $feature_tile($f['icon'], $f['title'], $f['text']);
// One tile per focus, linking the trainers who coach it.
$focus_tiles = array();
foreach ($focuses as $f) {
    $focus_tiles[] = $feature_tile($f['icon'], $f['title'], $f['text'], '4', array(
        $link(lang('Meet the coaches'), '{{page:trainers}}?' . $query(array('focus' => $f['title'])), 'd-inline-block small fw-semibold link-primary mt-3'),
    ));
}

// The home, the group classes and the timetable place the palette's blocks
// with the gym's own data: Gym: Free Pass Hero and Gym: Class Finder
// (assets/js/style_designer_blocks_gym.js), Booking: Weekly Timetable
// (style_designer_blocks_booking.js) and Hero: Image Background
// (style_designer.js). Their rules ship in User Styles from the block source
// (pinegrap-gym.php); every motion is a node interaction ($fx).

// A section's heading coming into view.
$fade_in = array('effect' => 'fade', 'trigger' => 'view', 'duration' => 800);
// The links of the three focuses, as pills; $href gives each one's address.
$focus_pills = function ($href, $class = '', $more = array()) use ($el, $link, $focuses) {
    $items = array();
    foreach ($focuses as $fkey => $f) {
        $items[] = $el('li', 'nav-item', $f['title'], array($link($f['title'], $href($fkey), 'nav-link border text-nowrap')));
    }
    foreach ($more as $m) $items[] = $el('li', 'nav-item', lang('Nav Item'), array($m));
    return $el('ul', trim('nav nav-pills gap-2 ' . $class), lang('Focus'), $items);
};
$trial_href = '{{page:join}}?' . $query(array('plan' => lang('Free trial pass')));

// ── Home ────────────────────────────────────────────────────────────────

// Gym: Free Pass Hero on a dark stage: a weekday's hours, the title, the two
// ways on, and a picture with the free trial pass over its corner. The words
// rise in on load, the picture fades in and the pass follows it.
$weekday = $days['mon'];
$home_hero = $el('section', 'pgy-hero py-5 overflow-hidden bg-body text-body', lang('Hero'), array(
    $container(array(
        $row(array(
            $fx($col(array(
                $el('div', 'badge bg-primary-subtle text-primary-emphasis d-inline-flex align-items-center gap-1 mb-3', lang('Opening Hours'), array(
                    $icon('bi-clock'),
                    $span($opening_hours[0]['days'], '', lang('Days')),
                    $el('time', '', lang('Opening Time'), array(), array('text' => $weekday['open'], '_attrs' => array($attr('datetime', $weekday['open'])))),
                    $span('–', '', lang('Text')),
                    $el('time', '', lang('Closing Time'), array(), array('text' => $weekday['close'], '_attrs' => array($attr('datetime', $weekday['close'])))),
                )),
                $heading('h1', lang('Stronger every week'), 'pgy-display display-3 mb-3'),
                $para($gym['tagline'] . '.', 'lead text-body-secondary mb-4'),
                $el('div', 'd-flex flex-wrap gap-2', lang('Buttons'), array(
                    $link(lang('Get a Free Pass'), $trial_href, 'btn btn-primary btn-lg px-4'),
                    $link(lang('See the timetable'), '{{page:timetable}}', 'btn btn-outline-secondary btn-lg px-4'),
                )),
            ), '', '6'), array('effect' => 'slide-up', 'trigger' => 'load', 'duration' => 700)),
            $col(array(
                $el('div', 'pg-gym-photo ms-md-4', lang('Picture Frame'), array(
                    $fx($el('div', 'ratio rounded-4 overflow-hidden bg-body-tertiary shadow', lang('Picture'), array(
                        $image($photo('hero-pass', 960, 1200), lang('A member lifts a barbell on the weights floor while a coach watches'), 'object-fit-cover'),
                    )), array('effect' => 'fade', 'trigger' => 'load', 'duration' => 1000, 'delay' => 200)),
                    $fx($el('div', 'pg-gym-pass mt-3 mt-md-0', lang('Trial Pass'), array(
                        $para(lang('Free trial pass'), 'pgy-eyebrow text-uppercase fw-semibold text-primary mb-1'),
                        $para(lang('One class and a day on the floor'), 'fw-bold mb-3'),
                        $check_list(array(lang('Any class on the timetable'), lang('The weights floor and the studios that day'), lang('Meet the coaches')), 'list-unstyled small mb-3'),
                        $para(lang('Nothing to pay and nothing to sign.'), 'small text-body-secondary mb-0'),
                    )), array('effect' => 'slide-up', 'trigger' => 'load', 'delay' => 500)),
                )),
            ), '', '6'),
        ), '4', '', 'g-lg-5 align-items-center'),
    ), 'py-lg-4'),
), array('_attrs' => array($attr('data-bs-theme', 'dark'))));

// Gym: Class Finder: a class of each focus with its intensity, the pills to
// the focuses on the class page and the way to every class.
$home_classes = $el('section', 'py-5', lang('Group Classes'), array(
    $container(array(
        $fx($row(array(
            $col(array(
                $para(lang('Train together'), 'pgy-eyebrow text-uppercase fw-semibold text-primary mb-2'),
                $heading('h2', lang('Find your class'), 'pgy-display h2 mb-3'),
                $para(lang('Every class shows how long it lasts, who it suits and how hard it is, so you know what to expect before you come.'), 'text-body-secondary mb-0'),
            ), '', '7'),
            $col(array($focus_pills(function ($fkey) { return '{{page:classes}}#gy-classes-' . $fkey; }, 'justify-content-lg-end pgy-focus')), '', '5'),
        ), '4', '', 'align-items-end mb-4'), $fade_in),
        $class_list(array('barbell', 'hiit', 'yoga')),
        $el('div', 'text-center mt-4', lang('Buttons'), array(
            $link(lang('All classes'), '{{page:classes}}', 'btn btn-outline-primary px-4'),
        )),
    )),
), $searchable('gy-home-classes', lang('class, workout, session, group training')));

// Hero: Image Background for personal training. The picture is a layer of
// its own, taller than the band, that moves slower than the page; the words
// sit on the shared scrim.
$home_pt = $el('section', 'd-flex position-relative overflow-hidden pg-hero-tall', lang('Personal Training'), array(
    $fx($el('div', 'pgy-depth', lang('Picture'), array(), array('_attrs' => array(
        $attr('style', 'background-image: url(' . $photo('home-pt', 1600, 1200) . ');'),
        $attr('role', 'img'),
        $attr('aria-label', lang('A coach spotting a member on the bench press')),
    ))), array('effect' => 'parallax', 'speed' => 12)),
    $el('div', 'd-flex flex-column justify-content-end w-100 py-5 text-body pg-shade-bottom position-relative', lang('Overlay'), array(
        $container(array(
            $fx($el('div', 'col-lg-7', lang('Hero Body'), array(
                $para(lang('Personal Training'), 'pgy-eyebrow text-uppercase fw-semibold mb-2'),
                $heading('h2', lang('One coach, one plan, your goal'), 'pgy-display display-4 mb-3'),
                $para(lang('An hour with a coach who watches every rep and writes the next step for you. Pick a free time online and come as you are.'), 'lead mb-4'),
                $el('div', 'd-flex flex-wrap gap-2', lang('Buttons'), array(
                    $link(lang('Book a session'), '{{page:book_online}}', 'btn btn-primary btn-lg px-4'),
                    $link(lang('Meet the coaches'), '{{page:trainers}}', 'btn btn-secondary btn-lg px-4'),
                )),
            )), array('effect' => 'slide-up', 'trigger' => 'view', 'duration' => 800)),
        ), 'py-lg-5'),
    ), array('_attrs' => array($attr('data-bs-theme', 'dark')))),
), $searchable('gy-home-pt'));

// The floor: the words and the figures stay in place from lg up while the
// facilities pass beside them.
$floor_figures = array();
foreach ($figures as $f) {
    $floor_figures[] = $col(array(
        $para($f['value'], 'pgy-display display-5 text-primary mb-0'),
        $para($f['label'], 'small text-body-secondary mb-0'),
    ), '', '', '', '6');
}
$floor_tiles = array();
foreach ($facilities as $f) $floor_tiles[] = $feature_tile($f['icon'], $f['title'], $f['text'], '6');
$home_floor = $el('section', 'py-5 border-top', lang('The Gym Floor'), array(
    $container(array(
        $row(array(
            $col(array(
                $fx($el('div', 'pb-4', lang('Section Title'), array(
                    $para(lang('Inside'), 'pgy-eyebrow text-uppercase fw-semibold text-primary mb-2'),
                    $heading('h2', lang('Room to train your way'), 'pgy-display display-6 mb-3'),
                    $para($gym['region'] . '.', 'text-body-secondary mb-4'),
                    $row($floor_figures, '4', '', 'mb-4'),
                    $link(lang('See the gym'), '{{page:facilities}}', 'btn btn-outline-primary px-4'),
                )), array('effect' => 'sticky', 'offset' => 48)),
            ), '', '5'),
            $col(array(
                $fx($row($floor_tiles, '4'), array('effect' => 'slide-up', 'trigger' => 'view', 'stagger' => 100)),
            ), '', '7'),
        ), '4', '', 'g-lg-5'),
    )),
), $searchable('gy-home-facilities', lang('weights, studios, sauna, showers, lockers, equipment')));

// What members say: one quote large, two beside it, and the gym's own Google
// reviews under them once Google Reviews is set up under Site Settings.
$home_words = $el('section', 'py-5 border-top overflow-hidden', lang('Member Stories'), array(
    $container(array(
        $fx($section_header(lang('Our members'), lang('What members say')), $fade_in),
        $row(array(
            $col(array(
                $fx($el('figure', 'mb-0', lang('Member Quote'), array(
                    $icon('bi-quote', 'd-block display-3 text-primary lh-1'),
                    $el('blockquote', 'mb-4', lang('Quote'), array($para($testimonials[0]['quote'], 'h3 fw-normal lh-base mb-0'))),
                    $quote_author(0, 56),
                )), array('effect' => 'slide-right', 'trigger' => 'view', 'duration' => 800)),
            ), '', '7'),
            $col(array(
                $fx($el('div', 'd-flex flex-column gap-4', lang('Member Quotes'), array($testimonial_card(1), $testimonial_card(2))),
                    array('effect' => 'slide-left', 'trigger' => 'view', 'stagger' => 150)),
            ), '', '5'),
        ), '4', '', 'g-lg-5 align-items-center mb-5'),
        $widget('google_reviews'),
    )),
));

$public_pages[] = array(
    'key'              => 'home',
    'name'             => lang('home'),
    'folder'           => 'public',
    'title'            => lang('Home Page'),
    'meta_description' => lang('A neighbourhood gym with a weights floor, three studios, group classes every day, personal training and a free trial pass.'),
    'tree'             => $page(array(
        $home_hero,
        $home_classes,

        // The trainers, read from the Trainers collection.
        $el('section', 'py-5 border-top', lang('Our Trainers'), array(
            $container(array(
                $fx($section_header(lang('The team'), lang('Coaches who know your name'), lang('All trainers'), '{{page:trainers}}'), $fade_in),
                $widget('home_trainers'),
            )),
        )),

        $home_pt,
        $home_floor,

        $el('section', 'py-5 border-top', lang('Membership Plans'), array(
            $container(array(
                $fx($section_header(lang('Membership'), lang('A plan for how you train'), lang('Compare the plans'), '{{page:plans}}'), $fade_in),
                $widget('home_plans'),
                $fx($el('div', 'd-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 p-4 mt-4 rounded-3 bg-body-tertiary', lang('Free Pass'), array(
                    $para(lang('Not sure yet? Train for a day on us, meet a coach and choose a plan afterwards.'), 'mb-0'),
                    $link(lang('Get a Free Pass'), '{{page:join}}?' . $query(array('plan' => lang('Free trial pass'))), 'btn btn-primary px-4 text-nowrap flex-shrink-0'),
                )), array('effect' => 'fade', 'trigger' => 'view')),
            )),
        )),

        $home_words,

        $el('section', 'py-5 border-top', lang('From Training Notes'), array(
            $container(array(
                $fx($section_header(lang('Training Notes'), lang('Tips from the coaches'), lang('All notes'), '{{page:blog}}'), $fade_in),
                $widget('home_posts'),
            )),
        )),
    )),
);

// ── Group classes ───────────────────────────────────────────────────────
// The focuses as pills that stay at the top while the page scrolls, a
// section per focus with its classes, then how a class works.
$focus_sections = array();
$n = 0;
foreach ($focuses as $fkey => $f) {
    $keys = array();
    foreach ($classes as $ckey => $c) {
        if ($c['focus'] === $fkey) $keys[] = $ckey;
    }
    $focus_sections[] = $el('section', 'py-5 pgy-anchor' . ($n ? ' border-top' : ''), $f['title'], array(
        $container(array(
            $fx($section_header(lang('Focus'), $f['title'], lang('Meet the coaches'), '{{page:trainers}}?' . $query(array('focus' => $f['title']))), $fade_in),
            $para($f['text'], 'text-body-secondary mb-4'),
            $class_list($keys),
        )),
    ), $searchable('gy-classes-' . $fkey, lang('class, workout, session, group training')));
    $n++;
}

$public_pages[] = array(
    'key'              => 'classes',
    'name'             => lang('group-classes'),
    'folder'           => 'public',
    'title'            => lang('Group Classes'),
    'meta_description' => lang('HIIT, cycling, boxing, barbell and kettlebell strength, yoga and Pilates: group classes for every level, every day of the week.'),
    'tree'             => $page(array_merge(
        array(
            $page_header(lang('Group Classes'), lang('Strength, cardio and calmer classes for every level. Book your place, come ten minutes early and bring water.')),
            $fx($el('nav', 'bg-body border-bottom py-2 z-3', lang('Focus Links'), array(
                $container(array(
                    $focus_pills(function ($fkey) { return '#gy-classes-' . $fkey; }, 'flex-nowrap overflow-x-auto py-1', array(
                        $link(lang('See the timetable'), '{{page:timetable}}', 'nav-link text-nowrap'),
                    )),
                )),
            ), array('_attrs' => array($attr('aria-label', lang('Class focus'))))), array('effect' => 'sticky', 'offset' => 0)),
        ),
        $focus_sections,
        array($el('section', 'py-5 border-top', lang('How It Works'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $heading('h2', lang('How a class works'), 'pgy-display h3 mb-4'),
                        $fx($el('ol', 'list-unstyled mb-0', lang('Steps'), array(
                            $step(1, lang('Pick a class and a time'), lang('From the timetable or a class above; the request opens with your choice made.')),
                            $step(2, lang('We confirm your place'), lang('The front desk answers the same day; you read the answer under My Class Bookings.')),
                            $step(3, lang('Come ten minutes early'), lang('Bring water and a towel; the coach sets up the room and shows each move.')),
                        )), array('effect' => 'slide-up', 'trigger' => 'view', 'stagger' => 150)),
                    ), '', '6'),
                    $col(array(
                        $fx($el('div', 'p-4 p-lg-5 rounded-3 bg-primary-subtle', lang('Text'), array(
                            $heading('h2', lang('Never been to a class?'), 'pgy-display h4 mb-2'),
                            $para(lang('Your first class is on us. Ask for a free trial pass and tell us which class you would like to try.'), 'mb-3'),
                            $link(lang('Get a Free Pass'), $trial_href, 'btn btn-primary px-4'),
                        )), array('effect' => 'scale', 'trigger' => 'view')),
                    ), '', '6'),
                ), '4', '', 'g-lg-5 align-items-center'),
            )),
        ), $searchable('gy-how-classes', lang('booking, first class, beginner, what to bring'))))
    )),
);

// ── Timetable ───────────────────────────────────────────────────────────
// Booking: Weekly Timetable: the week in seven columns from md up (the
// region scrolls sideways where they do not fit), one under the other on a
// phone; the days rise in one after another. Each class opens the booking
// request with the class, the day and the time chosen.
$week_days = array();
foreach (array_keys($days) as $day) $week_days[] = $timetable_day($day);

$public_pages[] = array(
    'key'              => 'timetable',
    'name'             => lang('class-timetable'),
    'folder'           => 'public',
    'title'            => lang('Class Timetable'),
    'meta_description' => lang('The week of group classes at the gym, day by day, with the coach, the studio and the length of every class.'),
    'tree'             => $page(array(
        $page_header(lang('Class Timetable'), lang('Every class of the week with its coach and studio. Choose Book to ask for your place.')),
        $el('section', 'py-5', lang('The Week'), array(
            $container(array(
                $el('div', 'pg-week', lang('Week'), array(
                    $fx($el('ol', '', lang('Days'), $week_days), array('effect' => 'slide-up', 'trigger' => 'view', 'stagger' => 80)),
                ), array('_attrs' => array($attr('role', 'region'), $attr('aria-label', lang('Class Timetable')), $attr('tabindex', '0')))),
            )),
        ), $searchable('gy-timetable', lang('schedule, times, week, calendar, when'))),
        $el('section', 'py-5 bg-body-tertiary', lang('Good to Know'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $heading('h2', lang('Opening hours'), 'pgy-display h3 mb-3'),
                        $hours_list(),
                    ), '', '5'),
                    $col(array(
                        $heading('h2', lang('Before you book'), 'pgy-display h3 mb-3'),
                        $check_list(array(
                            lang('Members book their place; a free trial pass books one class'),
                            lang('Cancel up to two hours before the class so someone else can come'),
                            lang('Classes change on public holidays; we say so in the notice bar'),
                            lang('Every class is open to every level; the coach shows an easier and a harder way'),
                        )),
                    ), '', '7'),
                ), '4', '', 'g-lg-5'),
            )),
        ), $searchable('gy-timetable-rules', lang('opening hours, cancel, holidays, rules'))),
    )),
);

// ── Membership plans ────────────────────────────────────────────────────
// The plans on sale, from the shop's Memberships group (left out without
// the shop); then the way through the front desk, the join request, where
// the plan is chosen; what every plan includes and how joining works.
$public_pages[] = array(
    'key'              => 'plans',
    'name'             => lang('membership'),
    'folder'           => 'public',
    'title'            => lang('Membership Plans'),
    'meta_description' => lang('Off-peak, unlimited or unlimited with personal training: monthly plans with no joining fee and a free trial pass first.'),
    'tree'             => $page(array(
        $page_header(lang('Membership Plans'), lang('Monthly plans with no joining fee. Try a class for free first, then choose the plan that fits your week.')),
        $el('section', 'py-5', lang('Plans'), array(
            $container(array(
                $widget('plan_catalog'),
                $el('div', 'mt-5', lang('Front Desk'), array(
                    $heading('h2', lang('Rather start at the front desk?'), 'pgy-display h3 mb-2'),
                    $para(lang('Send us a request instead; we book your welcome session and set up the plan when you come.'), 'text-body-secondary mb-3'),
                    $link(lang('Join the Gym'), '{{page:join}}', 'btn btn-outline-primary'),
                )),
            )),
        ), $searchable('gy-plans', lang('price, prices, cost, monthly, membership fee'))),
        $el('section', 'py-5 bg-body-tertiary', lang('Good to Know'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $heading('h2', lang('Every plan includes'), 'pgy-display h3 mb-3'),
                        $check_list(array(
                            lang('No joining fee and no contract longer than a month'),
                            lang('A welcome session with a coach in your first week'),
                            lang('Showers, lockers and the sauna'),
                            lang('Cancel before the next month starts, at the front desk or by e-mail'),
                        )),
                    ), '', '6'),
                    $col(array(
                        $heading('h2', lang('How joining works'), 'pgy-display h3 mb-4'),
                        $el('ol', 'list-unstyled mb-0', lang('Steps'), array(
                            $step(1, lang('Choose a plan or a trial pass'), lang('Choose it in the join request.')),
                            $step(2, lang('We call or write back'), lang('The front desk answers within a day and books your welcome session.')),
                            $step(3, lang('Start training'), lang('Come to your first visit; we set up your membership at the desk.')),
                        )),
                    ), '', '6'),
                ), '4', '', 'g-lg-5'),
            )),
        ), $searchable('gy-plan-terms', lang('contract, cancel, joining fee, terms, freeze'))),
    )),
);

// ── The gym floor ───────────────────────────────────────────────────────

$public_pages[] = array(
    'key'              => 'facilities',
    'name'             => lang('the-gym'),
    'folder'           => 'public',
    'title'            => lang('The Gym Floor'),
    'meta_description' => lang('A weights floor with ten platforms, three studios, a cardio zone, a sauna, changing rooms and a juice bar.'),
    'tree'             => $page(array(
        $page_header(lang('The Gym Floor'), lang('Everything you need to train, and room to do it without queuing for a rack.')),
        $el('section', 'py-5', lang('Facilities'), array(
            $container(array(
                $row($facility_tiles, '4'),
            )),
        ), $searchable('gy-facilities', lang('equipment, weights, machines, sauna, showers, lockers, parking'))),
        $story_band('gy-floor', lang('Weights Floor'), lang('Lift with room to spare'),
            array($facilities['floor']['text'], lang('A coach is on the floor at the busy hours to check a lift or show a new move.')),
            $photo('floor', 1200, 900), lang('Lifting platforms and racks on the weights floor'), false, array(),
            lang('barbell, dumbbells, racks, platform, free weights'), 'py-5 bg-body-tertiary'),
        $story_band('gy-studios', lang('Three Studios'), lang('A room for every class'),
            array($facilities['studios']['text']),
            $photo('studios', 1200, 900), lang('The dark cycle studio with rows of bikes'), true,
            array($link(lang('See the timetable'), '{{page:timetable}}', 'btn btn-outline-primary px-4'))),
    )),
);

// ── About ───────────────────────────────────────────────────────────────

$about_values = array(
    array('icon' => 'bi-people', 'title' => lang('A team, not a crowd'), 'text' => lang('Classes stay small enough for the coach to know every name and every old injury.')),
    array('icon' => 'bi-shield-check', 'title' => lang('Safe before heavy'), 'text' => lang('Good form first: we add the weight when the move is right, never the other way round.')),
    array('icon' => 'bi-emoji-smile', 'title' => lang('Every body welcome'), 'text' => lang('First visit or tenth year, any age and any shape: the welcome is the same.')),
);
$about_value_tiles = array();
foreach ($about_values as $v) $about_value_tiles[] = $feature_tile($v['icon'], $v['title'], $v['text']);

$public_pages[] = array(
    'key'              => 'about',
    'name'             => lang('about'),
    'folder'           => 'public',
    'title'            => lang('About Us'),
    'meta_description' => lang('Two coaches, an old print works and a timetable of classes from early morning to late evening: the story of the gym.'),
    'tree'             => $page(array(
        $page_header(lang('About Us'), $gym['tagline'] . '.'),
        $story_band('gy-our-story', lang('Our story'), lang('From a print works to a training floor'),
            array($gym['story']),
            $photo('about', 1200, 900), lang('The brick hall of the gym with its high windows'), false, array(),
            lang('history, founders, owners, who we are')),
        $el('section', 'py-4 border-top border-bottom bg-body-tertiary', lang('Figures'), array(
            $container(array($figure_row())),
        )),
        $el('section', 'py-5', lang('Our Values'), array(
            $container(array(
                $section_header(lang('What we care about'), lang('How we coach')),
                $row($about_value_tiles, '4'),
            )),
        ), $searchable('gy-values', lang('values, coaching, community, beginners'))),
        $el('section', 'py-5 bg-body-tertiary', lang('Training Focus'), array(
            $container(array(
                $section_header(lang('What we train'), lang('Three ways to get fitter'), lang('Our Trainers'), '{{page:trainers}}'),
                $row($focus_tiles, '4'),
            )),
        )),
        $el('section', 'py-5', lang('Write to Us'), array(
            $container(array(
                $el('div', 'd-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3', lang('Text'), array(
                    $el('div', '', lang('Text'), array(
                        $heading('h2', lang('A question before your first visit?'), 'pgy-display h4 mb-1'),
                        $para(lang('Write to us and a coach answers, usually the same day.'), 'text-body-secondary mb-0'),
                    )),
                    $link(lang('Contact Us'), '{{page:contact}}', 'btn btn-primary px-4 text-nowrap'),
                )),
            )),
        )),
    )),
);

// ── Questions ───────────────────────────────────────────────────────────
// Three accordions: joining, classes, the gym. Each question is a search
// section of its own ($faq).
$faq_group = function ($id, $title, $items) use ($el, $heading, $faq) {
    $children = array();
    foreach ($items as $n => $q) $children[] = $faq($n + 1, $q[0], $q[1], $q[2], $id);
    return $el('div', 'mb-5', $title, array(
        $heading('h2', $title, 'pgy-display h4 mb-3'),
        $el('div', 'accordion', lang('Questions'), $children, array('id' => $id)),
    ));
};

$public_pages[] = array(
    'key'              => 'faq',
    'name'             => lang('faq'),
    'folder'           => 'public',
    'title'            => lang('Frequently Asked Questions'),
    'meta_description' => lang('Answers about the free trial pass, joining and cancelling, booking a class, what to bring, personal training and the changing rooms.'),
    'tree'             => $page(array(
        $page_header(lang('Frequently Asked Questions'), lang('Joining, classes and the gym. Not answered here? Write to us.')),
        $el('section', 'py-5', lang('Questions'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $faq_group('gy-faq-joining', lang('Joining'), array(
                            array(lang('Can I try the gym before I join?'), lang('Yes: ask for a free trial pass, come to any class and use the floor that day. There is nothing to pay and nothing to sign.'), lang('trial, free, try, visit')),
                            array(lang('Is there a contract?'), lang('No. Plans run a month at a time with no joining fee; stop before the next month starts.'), lang('contract, cancel, joining fee, notice')),
                            array(lang('How do I follow my request?'), lang('Sending a form opens an account for you. Under My Account you see the state of each request and can write to the front desk there.'), lang('my account, status, track')),
                        )),
                        $faq_group('gy-faq-classes', lang('Classes and booking'), array(
                            array(lang('Do I need to book a class?'), lang('Yes, so the coach can plan the room. Ask for a place from the timetable; the front desk confirms it the same day.'), lang('book, booking, reserve, place')),
                            array(lang('I am a beginner. Which class should I take?'), lang('Any class marked Every level or Good for beginners. Tell the coach it is your first time and they show you an easier way of each move.'), lang('beginner, first time, level, easy')),
                            array(lang('What should I bring?'), lang('Comfortable clothes, trainers with clean soles, a water bottle and a towel. Mats, weights and gloves are ours.'), lang('bring, clothes, shoes, towel, gloves')),
                            array(lang('Can I cancel my place?'), lang('Yes, up to two hours before the class: write on your booking and the place goes to someone else.'), lang('cancel, change, late')),
                        )),
                        $faq_group('gy-faq-gym', lang('At the gym'), array(
                            array(lang('Is personal training extra?'), lang('Unlimited Plus includes two sessions a month; on any other plan you can book a session at a free time online.'), lang('personal trainer, PT, coach, one to one')),
                            array(lang('Are there showers and lockers?'), lang('Yes: hot showers at every hour, lockers with your own code, hair dryers and towels for hire.'), lang('showers, lockers, changing rooms, towel')),
                            array(lang('How old do I need to be?'), lang('Members are 16 or older; from 14 with a parent\'s signature and a welcome session.'), lang('age, teenager, children, minimum age')),
                        )),
                    ), '', '8'),
                ), '4', 'center'),
            )),
        )),
    )),
);

// ── Getting here ────────────────────────────────────────────────────────

$ways_here = array(
    array('icon' => 'bi-train-front', 'title' => lang('By train'), 'text' => lang('Get off at the river station and walk five minutes along the river to Foundry Street.')),
    array('icon' => 'bi-bicycle', 'title' => lang('By bike'), 'text' => lang('Bike racks at the door, and a locker for your helmet while you train.')),
    array('icon' => 'bi-car-front', 'title' => lang('By car'), 'text' => lang('Members park free for two hours in the yard behind the gym; enter from the side street.')),
);
$way_tiles = array();
foreach ($ways_here as $w) $way_tiles[] = $feature_tile($w['icon'], $w['title'], $w['text']);


// The map of the gym's places: the "Map of places" block of the palette
// (Locations: Map of Places) with its own structure, classes and data
// attributes. assets/js/pg_map.js fills it on the site from the page's form
// list (the Gym Places collection, the gym_places widget): a card per place
// with its address, hours, phone and directions, and a map once Site
// Settings › Features › Maps is on; until then the still picture leaves and
// the cards take the row. The sample card is the canvas's only; the page
// drops it.
$map_picture = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 260" fill="none" aria-hidden="true">'
    . '<rect width="400" height="260" rx="16" fill="currentColor" fill-opacity=".05"/>'
    . '<path d="M0 205C90 185 140 225 220 210S340 170 400 185V260H0Z" fill="currentColor" fill-opacity=".1"/>'
    . '<rect x="40" y="34" width="110" height="64" rx="10" fill="currentColor" fill-opacity=".08"/>'
    . '<path d="M0 120H400M170 0V205M290 0V190M60 120L20 205" stroke="currentColor" stroke-opacity=".18" stroke-width="6"/>'
    . '<g fill="currentColor"><path d="M170 84c-11 0-20 9-20 20 0 15 20 36 20 36s20-21 20-36c0-11-9-20-20-20Z"/></g>'
    . '<g fill="var(--bs-body-bg, #fff)"><circle cx="170" cy="104" r="7"/></g></svg>';
$map_block = function () use ($el, $heading, $para, $link, $span, $row, $col, $attr, $map_picture, $places) {
    $sample = $el('li', 'pg-map-card', lang('Place'), array(
        $heading('h3', $places[0]['name'], 'h6 mb-1'),
        $para($places[0]['address'], 'mb-1'),
        $para($places[0]['hours'], 'mb-1 text-body-secondary small'),
        $link($places[0]['phone'], '#', 'd-inline-block mb-2', array(), array('_label' => lang('Phone'))),
        $el('div', 'd-flex flex-wrap gap-2', lang('Links'), array(
            $link(lang('Directions'), '#', 'btn btn-sm btn-outline-primary', array(), array('_label' => lang('Directions'))),
        )),
    ), array('_attrs' => array($attr('data-pg-map-sample', ''))));
    return $el('div', '', lang('Map of Places'), array(
        $el('div', 'mb-4', lang('Search'), array(
            $el('label', 'form-label', lang('Search Label'), array($span(lang('Search by name or address'), '', lang('Text'))),
                array('_attrs' => array($attr('for', 'gy-map-q')))),
            $el('input', 'form-control mb-2', lang('Search Box'), array(), array('id' => 'gy-map-q', '_attrs' => array(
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
    'meta_description' => lang('Where the gym is, its opening hours and how to reach it by train, bike or car.'),
    'tree'             => $page(array(
        $page_header(lang('Getting Here'), $gym['region'] . '.'),
        $el('section', 'py-5', lang('Address'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $para(lang('Find us'), 'pgy-eyebrow text-uppercase fw-semibold text-primary mb-2'),
                        $heading('h2', $gym['address'], 'pgy-display h3 mb-3'),
                        $el('ul', 'list-unstyled mb-4', lang('Contact Details'), array(
                            $el('li', 'd-flex gap-2 mb-2', lang('Phone'), array(
                                $icon('bi-telephone', 'text-primary'),
                                $link($gym['phone'], 'tel:' . preg_replace('/[^0-9+]/', '', $gym['phone']), 'link-body-emphasis text-decoration-none'),
                            )),
                            $el('li', 'd-flex gap-2 mb-0', lang('Email'), array(
                                $icon('bi-envelope', 'text-primary'),
                                $link($gym['email'], 'mailto:' . $gym['email'], 'link-body-emphasis text-decoration-none text-break'),
                            )),
                        )),
                        $heading('h3', lang('Opening hours'), 'h6 fw-bold mb-2'),
                        $hours_list('list-unstyled mb-4'),
                        $link(lang('Open in maps'), 'https://www.openstreetmap.org/search?query=' . rawurlencode($gym['address']), 'btn btn-outline-primary px-4', array($attr('rel', 'noopener')), array('target' => '_blank')),
                    ), '', '5'),
                    $col(array($framed($photo('location', 1400, 1050), lang('The gym\'s brick front on Foundry Street'))), '', '7'),
                ), '4', '', 'g-lg-5 align-items-center'),
            )),
        ), $searchable('gy-address', lang('address, map, directions, opening hours, where'))),
        $el('section', 'pb-5', lang('Gym Map'), array(
            $container(array(
                $section_header(lang('On the map'), lang('The gym and around it')),
                $map_block(),
                $widget('gym_places'),
            )),
        ), $searchable('gy-map', lang('map, bike racks, car park, parking, entrance'))),
        $el('section', 'py-5 bg-body-tertiary', lang('How to Get Here'), array(
            $container(array(
                $section_header(lang('On the way'), lang('How to get here')),
                $row($way_tiles, '4'),
            )),
        ), $searchable('gy-travel', lang('train, parking, bike, car, transport'))),
    )),
);

// The home page's lists: its trainers (home_trainers) come with the
// trainers, its notes (home_posts) and the Google reviews (google_reviews)
// with the standard pages, its plans (home_plans) and the plans page's
// (plan_catalog) with the shop. This part's own is the list under the map.
$public_widgets = array(
    // The places under the map, with the way to each: the form list the map
    // block reads its places from (places.php takes the page's first form
    // list), public, every place on one page.
    'gym_places' => array(
        'page'   => 'location',
        'slug'   => lang('form-list'),
        'config' => array(
            'regionType'          => 'form_list_view',
            'custom_form_page_id' => '{{tab:place_entry}}',
            'items_per_page'      => 50,
            'order_by_field'      => 'name',
            'order_by_direction'  => 'ASC',
            'empty_message'       => lang('No places yet.'),
        ),
        'tree'   => $widget_root(array(
            $row(array($loop(array(
                $col(array(
                    $el('div', 'd-flex align-items-start gap-3 h-100 p-4 rounded-3 bg-body-tertiary', lang('Place Card'), array(
                        $icon('bi-signpost-split', 'fs-4 text-primary'),
                        $el('div', '', lang('Details'), array(
                            $heading('h3', $places[0]['name'], 'h6 fw-bold mb-1', $bind('name')),
                            $el('p', 'pg-hide-if-empty small text-body-secondary mb-0', lang('Getting There'), array(
                                $span($places[0]['getting_here'], 'pg-field-value', lang('Value'), $bind('getting_here')),
                            )),
                        )),
                    )),
                ), '6', '4'),
            ))), '4', '', 'mt-4'),
        )),
    ),
);

return array('pages' => $public_pages, 'widgets' => $public_widgets);
