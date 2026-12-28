<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Design template "Web Designer Portfolio", its public pages: home, the
 * services with the packages, the way of working, about and the questions
 * clients ask. Included after parts.php in the same scope (its builders and
 * the designer's data); returns the list of pages.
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

// ── Pieces the pages share ──────────────────────────────────────────────

// A service card: what the designer does, what it holds and the link that
// opens the brief with its kind of project chosen (?type=).
$service_card = function ($key, $lg = '4', $points = true) use ($el, $heading, $para, $link, $icon_tile, $check_list, $col, $searchable, $services, $categories, $query) {
    $s = $services[$key];
    $children = array(
        $icon_tile($s['icon'], 'mb-3 align-self-start'),
        $heading('h3', $s['title'], 'h5 fw-bold mb-2'),
        $para($s['text'], 'text-body-secondary mb-3'),
    );
    if ($points) $children[] = $check_list($s['points'], 'list-unstyled small mb-4');
    $children[] = $link(lang('Start a brief'), '{{page:brief}}?' . $query(array('type' => $categories[$s['category']]['title'])),
        'btn btn-outline-primary align-self-start mt-auto');
    return $col(array(
        $el('article', 'card h-100 shadow-sm rounded-4', $s['title'], array(
            $el('div', 'card-body d-flex flex-column p-4', lang('Card Body'), $children),
        ), $searchable('service-' . $key)),
    ), '6', $lg);
};

// The designer's figures (the general Stats: Counter block): each number
// counts up once it is seen; the markup holds the real figure.
$figure_row = function () use ($el, $para, $heading, $row, $col, $fx, $count, $figures) {
    $cols = array();
    foreach (array_values($figures) as $n => $f) {
        $cols[] = $col(array(
            $fx($heading('div', $f['value'], 'pdp-display display-4 fw-bold text-primary mb-2'), $count),
            $para($f['label'], 'text-body-secondary fw-medium mb-0'),
        ), '3', '', '', '6');
    }
    return $row($cols, '4', '', 'text-center');
};

// The way of working as numbered cards: the icon, the week, the step and
// what happens in it.
$process_cards = function () use ($el, $heading, $para, $span, $icon_tile, $row, $col, $rise, $process) {
    $cols = array();
    foreach (array_values($process) as $n => $p) {
        $cols[] = $col(array(
            $el('article', 'h-100 p-4 rounded-4 bg-body border', $p['title'], array(
                $el('div', 'd-flex align-items-center justify-content-between mb-3', lang('Step Header'), array(
                    $icon_tile($p['icon']),
                    $span(sprintf('%02d', $n + 1), 'pdp-display fs-2 fw-bold text-body-tertiary', lang('Step Number')),
                )),
                $para($p['time'], 'small text-uppercase fw-semibold text-primary mb-1'),
                $heading('h3', $p['title'], 'h5 fw-bold mb-2'),
                $para($p['text'], 'small text-body-secondary mb-0'),
            )),
        ), '6', '3');
    }
    return $rise($row($cols, '4'));
};

// The packages side by side (the general Pricing: Tiers block), rising one
// after another.
$package_row = function () use ($row, $rise, $package_card, $packages) {
    $cards = array();
    foreach (array_keys($packages) as $key) $cards[] = $package_card($key);
    return $rise($row($cards, '4', '', 'align-items-stretch'));
};

// What clients say: the sample quotes, then the designer's own Google
// reviews, which show once Google Reviews is set up under Site Settings.
$quotes_section = function ($class) use ($el, $container, $row, $fx, $rise, $fade_in, $section_header, $testimonial_card, $testimonials, $widget) {
    $cards = array();
    foreach (array_keys($testimonials) as $n) $cards[] = $testimonial_card($n);
    return $el('section', $class, lang('Client Quotes'), array(
        $container(array(
            $fx($section_header(lang('Kind words'), lang('What clients say')), $fade_in),
            $rise($row($cards, '4')),
            $widget('google_reviews'),
        )),
    ));
};

// Badges in a row: the skills and the tools of the about page.
$badges = function ($items, $name, $class) use ($el, $span) {
    $children = array();
    foreach ($items as $text) $children[] = $span($text, 'badge fw-normal fs-6 px-3 py-2 ' . $class, lang('Badge'));
    return $el('div', 'd-flex flex-wrap gap-2', $name, $children);
};

// ── The Portfolio blocks ────────────────────────────────────────────────
// The palette's Portfolio family (assets/js/style_designer_blocks_portfolio.js)
// drawn with its own structure and classes, filled with the designer's
// data; the block rules ship in the template's User Styles
// (pg_design_template_user_styles() in pinegrap-portfolio.php). Each
// section carries the block's label, so the operator finds it as the
// palette names it.

// Portfolio: Studio Hero — the home's way in. The words rise on load;
// beside them the latest site in a browser window, the same site on a
// phone over its corner, and the card saying when the next project can
// start, each coming in after the one before. The card stands on the
// page's own body colours, so it follows the palette and dark mode.
$studio_hero = function () use ($el, $heading, $para, $link, $span, $image, $icon, $container, $row, $col, $fx, $browser, $photo, $designer, $categories) {
    $made = array();
    foreach (array('website' => lang('Company sites'), 'shop' => lang('Online shops'), 'brand' => lang('Brand identities')) as $key => $text) {
        $made[] = $el('li', 'd-flex align-items-center gap-2', lang('List Item'), array(
            $icon($categories[$key]['icon'], 'text-primary'),
            $span($text, '', lang('Text')),
        ));
    }
    $words = $fx($el('div', '', lang('Body'), array(
        $para($designer['role'], 'pdp-eyebrow small text-uppercase fw-semibold text-primary mb-2'),
        $heading('h1', lang('Websites that look as good as your work'), 'pdp-display display-3 fw-bold mb-4'),
        $para($designer['bio'], 'lead text-body-secondary mb-4'),
        $el('div', 'd-flex flex-wrap gap-2 mb-4', lang('Buttons'), array(
            $link(lang('See my work'), '{{page:work}}', 'btn btn-primary btn-lg px-4'),
            $link(lang('Start a Project'), '{{page:brief}}', 'btn btn-outline-secondary btn-lg px-4'),
        )),
        $el('ul', 'list-unstyled d-flex flex-wrap column-gap-4 row-gap-2 small mb-0', lang('What I Make'), $made),
    )), array('effect' => 'slide-up', 'trigger' => 'load', 'duration' => 800));

    $slot = $fx($el('div', 'pg-portfolio-slot p-3 bg-body text-body border shadow', lang('Next Opening'), array(
        $el('div', 'd-flex align-items-center gap-2 mb-1', lang('Title'), array(
            $icon('bi-calendar-check', 'text-primary'),
            $heading('h2', lang('Next opening'), 'h6 fw-bold mb-0'),
        )),
        $para(lang('A new project can start in three weeks.'), 'small mb-1'),
        $para($designer['available'], 'small text-body-secondary mb-0'),
    )), array('effect' => 'fade', 'trigger' => 'load', 'duration' => 600, 'delay' => 600));

    return $el('section', 'pdp-hero py-5 overflow-hidden', lang('Portfolio Hero'), array(
        $container(array(
            $row(array(
                $col(array($words), '', '6', '', '12', ''),
                $col(array(
                    $el('div', 'pg-portfolio-stage ms-lg-4', lang('Picture Stack'), array(
                        $fx($browser($photo('harbour', 1280, 720), 'harbour-roasters.com', lang('The home page of a coffee roaster\'s online shop in a browser window')),
                            array('effect' => 'fade', 'trigger' => 'load', 'duration' => 700, 'delay' => 200)),
                        $fx($el('div', 'pg-portfolio-phone ratio', lang('Phone'), array(
                            $image($photo('harbour-phone', 360, 640), lang('The same website on a phone'), 'object-fit-cover', array('width' => '360', 'height' => '640')),
                        )), array('effect' => 'slide-up', 'trigger' => 'load', 'duration' => 700, 'delay' => 400)),
                        $slot,
                    )),
                ), '', '6'),
            ), '4', '', 'g-lg-5 align-items-center'),
        ), 'py-lg-4'),
    ));
};

// Portfolio: Case Study — one sample project told in three numbered parts
// (the list numbers them), the figures it moved and what was delivered,
// beside the site in a browser window. The header fades in, the browser
// and the story rise as the page scrolls.
$case_study = function ($key) use ($el, $heading, $para, $link, $span, $container, $row, $col, $fx, $rise, $fade_in, $browser, $photo, $projects, $categories, $query) {
    $p = $projects[$key];
    $phase = function ($name, $text) use ($el, $heading, $para) {
        return $el('li', '', $name, array(
            $heading('h3', $name, 'h6 fw-bold mb-1'),
            $para($text, 'small text-body-secondary mb-0'),
        ));
    };
    $result = function ($value, $name) use ($el) {
        return $el('div', 'justify-content-end', $name, array(
            $el('dt', '', lang('Term'), array(), array('text' => $name)),
            $el('dd', 'text-nowrap', lang('Value'), array(), array('text' => $value)),
        ));
    };
    $delivered = array();
    foreach (array(lang('Web design'), lang('Website build'), lang('Online shops'), lang('Photography direction')) as $text) {
        $delivered[] = $span($text, 'badge bg-body text-body border fw-normal', lang('Badge'));
    }
    return $el('section', 'py-5 bg-body-tertiary', lang('Portfolio (Case Study)'), array(
        $container(array(
            $fx($el('div', 'col-lg-8 mb-5', lang('Section Header'), array(
                $para(lang('Case study') . ' · ' . $p['client'], 'small text-uppercase fw-semibold text-body-secondary mb-2'),
                $heading('h2', $p['title'], 'pdp-display h2 fw-bold mb-2'),
                $para($p['summary'], 'lead text-body-secondary mb-0'),
            )), $fade_in),
            $row(array(
                $col(array(
                    $fx($browser($photo($key, 1280, 720), 'harbour-roasters.com/shop', $p['title']),
                        array('effect' => 'slide-up', 'trigger' => 'view', 'duration' => 800)),
                    $el('div', 'd-flex flex-wrap gap-2 mt-3', lang('Deliverables'), $delivered),
                ), '', '7'),
                $col(array(
                    $rise($el('ol', 'pg-portfolio-phases mb-4', lang('Story'), array(
                        $phase(lang('Challenge'), $p['challenge']),
                        $phase(lang('The approach'), $p['approach']),
                        $phase(lang('Result'), $p['results']),
                    ))),
                    $el('dl', 'pg-portfolio-results mb-4', lang('Results'), array(
                        $result('2×', lang('Online orders')),
                        $result(lang('50%'), lang('Subscriptions')),
                        $result(lang('0.9 s'), lang('Page load time')),
                    )),
                    $el('div', 'd-flex flex-wrap align-items-center gap-3', lang('Links'), array(
                        $link(lang('Start a project like this'), '{{page:brief}}?' . $query(array('type' => $categories[$p['category']]['title'])), 'btn btn-primary px-4'),
                        $link(lang('All Work'), '{{page:work}}', 'link-body-emphasis fw-semibold'),
                    )),
                ), '', '5'),
            ), '4', '', 'g-lg-5 align-items-center'),
        )),
    ));
};

// ── Home ────────────────────────────────────────────────────────────────

$client_names = array();
foreach ($clients as $c) $client_names[] = $span($c, 'pdp-display fs-5 fw-bold text-body-tertiary text-nowrap', lang('Client'));

$home_services = array();
foreach (array('design', 'build', 'shop', 'brand') as $key) $home_services[] = $service_card($key, '3', false);

$public_pages[] = array(
    'key'              => 'home',
    'name'             => lang('home'),
    'folder'           => 'public',
    'title'            => lang('Home Page'),
    'meta_description' => lang('An independent web designer: websites, online shops and brand identities for small companies, with case studies, packages and a way to start a project.'),
    'tree'             => $page(array(
        $studio_hero(),

        $el('section', 'py-4 border-top border-bottom', lang('Clients'), array(
            $container(array(
                $para(lang('Trusted by small companies in nine countries'), 'small text-uppercase fw-semibold text-body-secondary text-center mb-3'),
                $fx($el('div', 'd-flex flex-wrap justify-content-center column-gap-5 row-gap-2', lang('Client Names'), $client_names), $fade_in),
            )),
        )),

        $case_study('harbour'),

        $el('section', 'py-5', lang('Selected Work'), array(
            $container(array(
                $fx($section_header(lang('Selected work'), lang('Recent case studies'), lang('All Work'), '{{page:work}}'), $fade_in),
                $widget('home_projects'),
            )),
        )),

        $el('section', 'py-5 bg-body-tertiary', (lang(array('string' => 'Services (booked)', 'if_known' => true)) ?? lang('Services')), array(
            $container(array(
                $fx($section_header(lang('What I do'), lang('Design, build and look after'), lang('All services'), '{{page:services}}'), $fade_in),
                $rise($row($home_services, '4')),
            )),
        )),

        $el('section', 'py-5', lang('How I Work'), array(
            $container(array(
                $fx($section_header(lang('How I Work'), lang('From the first call to the launch in six weeks'), lang('The whole process'), '{{page:process}}'), $fade_in),
                $process_cards(),
            )),
        )),

        $el('section', 'py-5 border-top border-bottom', lang('Stats (Counter)'), array(
            $container(array($figure_row())),
        )),

        $el('section', 'py-5', lang('Packages'), array(
            $container(array(
                $fx($section_header(lang('Packages'), lang('A fixed price before the work begins'), lang('Compare the packages'), '{{page:services}}#packages'), $fade_in),
                $package_row(),
            )),
        )),

        $quotes_section('py-5 bg-body-tertiary'),

        $el('section', 'py-5', lang('Journal'), array(
            $container(array(
                $fx($section_header(lang('Journal'), lang('Notes on design and the web'), lang('All articles'), '{{page:blog}}'), $fade_in),
                $widget('home_posts'),
            )),
        )),

        $shared('brief_band'),
    )),
);

// ── Services and packages ───────────────────────────────────────────────

$service_cards = array();
foreach (array_keys($services) as $key) $service_cards[] = $service_card($key);

$public_pages[] = array(
    'key'              => 'services',
    'name'             => lang('services'),
    'folder'           => 'public',
    'title'            => (lang(array('string' => 'Services (booked)', 'if_known' => true)) ?? lang('Services')),
    'meta_description' => lang('Web design, website builds, online shops, brand identity and a monthly care plan, with three packages at a fixed price.'),
    'tree'             => $page(array(
        $page_header((lang(array('string' => 'Services (booked)', 'if_known' => true)) ?? lang('Services')), lang('Design, build and care for websites and shops, and the brand around them. Every project starts with a fixed price.')),
        $el('section', 'py-5', (lang(array('string' => 'Services (booked)', 'if_known' => true)) ?? lang('Services')), array(
            $container(array($rise($row($service_cards, '4')))),
        )),
        $el('section', 'py-5 bg-body-tertiary', lang('Packages'), array(
            $container(array(
                $fx($section_header(lang('Packages'), lang('Three ways to start')), $fade_in),
                $package_row(),
                $el('div', 'alert bg-body text-body border d-flex gap-2 mt-4 mb-0', lang('Note'), array(
                    $icon('bi-info-circle', 'mt-1'),
                    $span(lang('Not sure which one fits? Choose "Not sure yet" on the brief and I suggest one with the proposal.'), '', lang('Text')),
                )),
            )),
        ), $searchable('packages', lang('package, price, cost, quote, budget'))),
        $el('section', 'py-5', lang('Good to Know'), array(
            $container(array(
                $rise($row(array(
                    $col(array(
                        $para(lang('In every project'), 'pdp-eyebrow text-uppercase fw-semibold text-primary mb-1'),
                        $heading('h2', lang('What every package includes'), 'h3 fw-bold mb-3'),
                        $check_list(array(
                            lang('A fixed price and a timeline in writing before we start'),
                            lang('Design for phone, tablet and desktop'),
                            lang('Two rounds of changes at every stage'),
                            lang('An hour of training and a month of free changes after the launch'),
                            lang('The site and its content are yours, with every login handed over'),
                        )),
                    ), '', '6'),
                    $col(array(
                        $para(lang('Paying'), 'pdp-eyebrow text-uppercase fw-semibold text-primary mb-1'),
                        $heading('h2', lang('How payment works'), 'h3 fw-bold mb-3'),
                        $check_list(array(
                            lang('A third when the proposal is signed'),
                            lang('A third when you approve the design'),
                            lang('The last third at the launch'),
                            lang('The care plan is paid monthly and can be stopped at any time'),
                        )),
                    ), '', '6'),
                ), '4', '', 'g-lg-5'), 200),
            )),
        ), $searchable('included', lang('included, payment, deposit, invoice, ownership'))),
        $shared('brief_band'),
    )),
);

// ── How I work ──────────────────────────────────────────────────────────

$public_pages[] = array(
    'key'              => 'process',
    'name'             => lang('how-i-work'),
    'folder'           => 'public',
    'title'            => lang('How I Work'),
    'meta_description' => lang('Discover, design, build and launch: the four steps of a website project, how long each takes and what I need from you.'),
    'tree'             => $page(array(
        $page_header(lang('How I Work'), lang('Four steps, a fixed price and one person from the first call to the launch.')),
        $el('section', 'py-5', lang('Steps'), array(
            $container(array($process_cards())),
        ), $searchable('steps', lang('process, timeline, weeks, steps'))),
        $el('section', 'py-5 bg-body-tertiary', lang('Good to Know'), array(
            $container(array(
                $rise($row(array(
                    $col(array(
                        $para(lang('Before we start'), 'pdp-eyebrow text-uppercase fw-semibold text-primary mb-1'),
                        $heading('h2', lang('What I need from you'), 'h3 fw-bold mb-3'),
                        $check_list(array(
                            lang('A short brief: what the site is for and who visits it'),
                            lang('Your logo and colours, or the wish to have them made'),
                            lang('The words of the pages, or the facts I write them from'),
                            lang('One person who answers on your side within two working days'),
                        )),
                    ), '', '6'),
                    $col(array(
                        $para(lang('At the launch'), 'pdp-eyebrow text-uppercase fw-semibold text-primary mb-1'),
                        $heading('h2', lang('What you get'), 'h3 fw-bold mb-3'),
                        $check_list(array(
                            lang('A site that is fast, accessible and found by search engines'),
                            lang('Every page editable by you, without me'),
                            lang('A short guide to your site and an hour of training'),
                            lang('A month of free changes, then a care plan if you want one'),
                        )),
                    ), '', '6'),
                ), '4', '', 'g-lg-5'), 200),
            )),
        ), $searchable('needs', lang('content, logo, training, handover'))),
        $el('section', 'py-5', lang('Following a Brief'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $fx($icon_tile('bi-chat-square-text', 'mb-3'), array('effect' => 'scale', 'trigger' => 'view', 'duration' => 600)),
                        $heading('h2', lang('Follow your project from your account'), 'h3 fw-bold mb-3'),
                        $para(lang('The brief opens an account for you. Its page shows where the project stands, and we write to each other there: every message also comes by e-mail.'), 'text-body-secondary mb-4'),
                        $el('div', 'd-flex flex-wrap justify-content-center gap-2', lang('Buttons'), array(
                            $link(lang('Start a Project'), '{{page:brief}}', 'btn btn-primary px-4'),
                            $link(lang('My Briefs'), '{{page:my_briefs}}', 'btn btn-outline-secondary px-4'),
                        )),
                    ), '', '8', '', '12', 'text-center'),
                ), '4', 'center'),
            )),
        ), $searchable('follow', lang('status, account, messages, brief'))),
        $shared('brief_band'),
    )),
);

// ── About ───────────────────────────────────────────────────────────────

$experience_items = array();
foreach ($experience as $n => $x) {
    $experience_items[] = $el('li', 'd-flex flex-column flex-sm-row gap-1 gap-sm-4 py-3' . ($n > 0 ? ' border-top' : ''), $x['title'], array(
        $span($x['years'], 'small fw-semibold text-primary text-nowrap', lang('Years')),
        $el('div', '', lang('Text'), array(
            $heading('h3', $x['title'], 'h6 fw-bold mb-0'),
            $para($x['place'], 'small text-body-secondary mb-0'),
        )),
    ));
}

$public_pages[] = array(
    'key'              => 'about',
    'name'             => lang('about'),
    'folder'           => 'public',
    'title'            => lang('About'),
    'meta_description' => lang('The designer behind the studio: their story, skills, tools and experience, and what clients say about working together.'),
    'tree'             => $page(array(
        $page_header(lang('About'), $designer['role'] . ' · ' . $designer['city']),
        $el('section', 'py-5', lang('Our Story'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $fx($el('div', 'ratio ratio-1x1 rounded-4 overflow-hidden bg-body-tertiary', lang('Picture Frame'), array(
                            $image($portrait($designer['name'], 800), $designer['name'], 'object-fit-cover', array('_attrs' => array($attr('loading', 'lazy')))),
                        )), $fade_in),
                    ), '', '5'),
                    $col(array(
                        $para(lang('Hello, I am'), 'pdp-eyebrow text-uppercase fw-semibold text-primary mb-1'),
                        $heading('h2', $designer['name'], 'pdp-display h1 fw-bold mb-3'),
                        $para($designer['bio'], 'lead mb-3'),
                        $para(lang('I spent seven years in agencies and a travel company before opening my own studio in 2021. Working alone means you talk to the person who designs and builds your site, from the first call to the launch.'), 'text-body-secondary'),
                        $para(lang('I take on few projects at a time, so each one gets the attention it needs, and many clients stay with me for years on a care plan.'), 'text-body-secondary mb-4'),
                        $el('div', 'd-flex flex-wrap gap-2', lang('Buttons'), array(
                            $link(lang('Start a Project'), '{{page:brief}}', 'btn btn-primary px-4'),
                            $link(lang('See my work'), '{{page:work}}', 'btn btn-outline-secondary px-4'),
                        )),
                    ), '', '7'),
                ), '4', '', 'g-lg-5 align-items-center'),
            )),
        ), $searchable('story', lang('designer, story, freelance, studio'))),
        $el('section', 'py-5 border-top border-bottom', lang('Stats (Counter)'), array(
            $container(array($figure_row())),
        )),
        $el('section', 'py-5 bg-body-tertiary', lang('Skills and Tools'), array(
            $container(array(
                $rise($row(array(
                    $col(array(
                        $heading('h2', lang('Skills'), 'h4 fw-bold mb-3'),
                        $badges($skills, lang('Skills'), 'text-bg-primary'),
                        $heading('h2', lang('Tools'), 'h4 fw-bold mt-5 mb-3'),
                        $badges($tools, lang('Tools'), 'bg-body text-body border'),
                    ), '', '6'),
                    $col(array(
                        $heading('h2', lang('Experience'), 'h4 fw-bold mb-2'),
                        $el('ol', 'list-unstyled mb-0', lang('Experience'), $experience_items),
                    ), '', '6'),
                ), '4', '', 'g-lg-5'), 200),
            )),
        ), $searchable('skills', lang('skills, tools, experience, Figma, CV'))),
        $quotes_section('py-5'),
        $shared('brief_band'),
    )),
);

// ── FAQ ─────────────────────────────────────────────────────────────────

$public_pages[] = array(
    'key'              => 'faq',
    'name'             => lang('faq'),
    'folder'           => 'public',
    'title'            => lang('Questions and Answers'),
    'meta_description' => lang('Answers to what clients ask before a website project: prices, timelines, content, changes, hosting and the care plan.'),
    'tree'             => $page(array(
        $page_header(lang('Questions and Answers'), lang('What clients ask before we work together. Anything else? Send a brief or write to me.')),
        $el('section', 'py-5', lang('FAQ'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $el('div', 'accordion', lang('Questions'), array(
                            $faq(1, lang('How much does a website cost?'), lang('The packages start at the prices on the services page. After the brief you get a proposal with a fixed price, so the cost never grows during the work.'), lang('price, cost, quote, budget')),
                            $faq(2, lang('How long does a project take?'), lang('A landing page takes two to three weeks, a company site five to seven and a shop seven to ten. The proposal gives the dates of every step.'), lang('time, timeline, weeks, deadline')),
                            $faq(3, lang('Do you write the words of the pages?'), lang('The company site package includes copy editing: you give me the facts and I write the pages with you. Full copywriting can be added to any package.'), lang('content, copy, text, writing')),
                            $faq(4, lang('Can I change the site myself afterwards?'), lang('Yes. Every page is built so you can change the words and the pictures yourself, and the launch comes with an hour of training.'), lang('edit, update, CMS, training')),
                            $faq(5, lang('Who owns the site and the design?'), lang('You do, once the last payment is made: the design files, the site, the domain and every login are handed over to you.'), lang('ownership, rights, files, domain')),
                            $faq(6, lang('Do you take care of hosting?'), lang('I can set up hosting in your name and look after it with the care plan, or put the site on the hosting you already have.'), lang('hosting, server, domain, care plan')),
                            $faq(7, lang('Do you work with clients abroad?'), lang('Yes, clients from nine countries so far. We meet by video call and keep every message on your brief\'s page.'), lang('abroad, remote, video call, language')),
                            $faq(8, lang('How do I follow my project?'), lang('The brief opens an account for you. Your brief\'s page shows its status, and we write to each other there.'), lang('status, follow, account, message')),
                        ), array('id' => 'pd-faq')),
                    ), '', '8'),
                ), '4', 'center'),
            )),
        )),
        $shared('brief_band'),
    )),
);

return $public_pages;
