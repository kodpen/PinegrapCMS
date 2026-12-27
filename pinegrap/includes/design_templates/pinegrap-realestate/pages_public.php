<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Design template "Real Estate Agency", its public pages: home, the
 * neighbourhoods and one page for each, the agents, the services, about,
 * the questions clients ask and the buyer's guide. Included after
 * parts.php in the same scope (its builders and the agency's data);
 * returns the list of pages. The listing lists these pages place
 * (home_listings, area_listings_<key>) are the widgets of listings.php.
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

// ── The Real Estate blocks ──────────────────────────────────────────────
// The palette's Real Estate family (assets/js/style_designer_blocks_realestate.js)
// drawn with its own structure and classes, filled with the agency's data;
// the block rules ship in the template's User Styles
// (pg_design_template_user_styles() in pinegrap-realestate.php). Each
// section carries the block's label, so the operator finds it as the
// palette names it.

// A small fact of a row (pg-realestate-specs): an icon and its words.
$spec = function ($icon_name, $text) use ($el, $icon, $span) {
    return $el('li', '', $text, array($icon($icon_name, 'text-body-secondary'), $span($text, '', lang('Text'))));
};

// The search panel of the Real Estate: Search Hero: the deals, the kinds of
// home and the neighbourhoods, each a link that opens $target with the
// filter set (?type=, ?area=). The list pages place it above their list
// with an All link first in each row, which clears that filter.
$search_panel = function ($target = 'listings', $with_all = false) use ($el, $para, $link, $icon, $span, $query, $deals, $property_types, $areas) {
    $kinds = array();
    if ($with_all) $kinds[] = $link(lang('All'), '{{page:' . $target . '}}', 'btn btn-sm btn-outline-secondary');
    foreach ($property_types as $t) {
        $kinds[] = $el('a', 'btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1', $t['title'], array(
            $icon($t['icon']),
            $span($t['title'], '', lang('Link Text')),
        ), array('href' => '{{page:' . $target . '}}?' . $query(array('type' => $t['title']))));
    }
    $places = array($span(lang('Neighbourhoods'), 'text-body-secondary', lang('Label')));
    if ($with_all) $places[] = $link(lang('All'), '{{page:' . $target . '}}', 'link-body-emphasis');
    foreach ($areas as $a) {
        $places[] = $link($a['title'], '{{page:' . $target . '}}?' . $query(array('area' => $a['title'])), 'link-body-emphasis');
    }
    return $el('div', 'card border shadow-sm p-3 p-lg-4', lang('Search Box'), array(
        $el('div', 'd-flex flex-wrap gap-2 mb-3', lang('Buttons'), array(
            $link(lang('Homes to Buy'), '{{page:buy}}', 'btn btn-primary px-4'),
            $link(lang('Homes to Rent'), '{{page:rent}}', 'btn btn-secondary px-4'),
            $link(lang('All Listings'), '{{page:listings}}', 'btn btn-link link-body-emphasis'),
        )),
        $para(lang('Property Types'), 'small fw-semibold text-body-secondary mb-2'),
        $el('div', 'd-flex flex-wrap gap-2 mb-3', lang('Property Types'), $kinds),
        $el('div', 'd-flex flex-wrap align-items-center column-gap-3 row-gap-1 small', lang('Neighbourhoods'), $places),
    ));
};

// Real Estate: Search Hero — the home's way in. The words and the search
// rise on load; beside them the picture of the bay with the newest sample
// listing pinned over its corner (under it on a phone), fading in after.
$search_hero = function () use ($el, $heading, $para, $image, $container, $row, $col, $fx, $photo, $spec, $search_panel, $listings, $areas) {
    $l = $listings['seaview'];
    $pin = $fx($el('article', 'pg-realestate-pin card border shadow p-3', lang('Newest Listing'), array(
        $el('div', 'd-flex align-items-center justify-content-between gap-2 mb-2', lang('Badges'), array(
            $el('span', 'badge text-bg-primary', lang('Newly listed'), array(), array('text' => lang('Newly listed'))),
            $el('span', 'small text-body-secondary', lang('Neighbourhood'), array(), array('text' => $areas[$l['area']]['title'])),
        )),
        $heading('h2', $l['title'], 'h6 fw-semibold mb-1'),
        $para($l['price_label'], 'pg-realestate-price h4 fw-bold mb-2'),
        $el('ul', 'pg-realestate-specs small text-body-secondary', lang('Facts'), array(
            // The sample's own rooms (two bedrooms, one bathroom).
            $spec('bi-door-closed', lang('2 bedrooms')),
            $spec('bi-droplet', lang('1 bathroom')),
            $spec('bi-arrows-angle-expand', str_replace('{var}', (string)$l['size'], lang('{var} m²'))),
        )),
    )), array('effect' => 'fade', 'trigger' => 'load', 'duration' => 600, 'delay' => 400));

    $words = $fx($el('div', '', lang('Body'), array(
        $para(lang('Estate agents · Istanbul'), 'small text-uppercase fw-semibold mb-2 text-primary'),
        $heading('h1', lang('Find the home that fits your life'), 'display-4 fw-bold mb-3'),
        $para(lang('Flats by the sea, stone houses in the old town and family homes by the park, shown by agents who live in the neighbourhood.'), 'lead text-body-secondary mb-4'),
        $search_panel(),
    )), array('effect' => 'slide-up', 'trigger' => 'load', 'duration' => 800));

    return $el('section', 'py-5 overflow-hidden', lang('Real Estate Hero'), array(
        $container(array(
            $row(array(
                $col(array($words), '', '6'),
                $col(array(
                    $el('div', 'position-relative ms-lg-5', lang('Picture Stack'), array(
                        $el('div', 'ratio ratio-4x3 rounded-4 overflow-hidden bg-body-tertiary shadow-sm', lang('Picture Frame'), array(
                            $image($photo('hero', 1200, 900), lang('A bright living room with a view over the bay'), 'object-fit-cover'),
                        )),
                        $pin,
                    )),
                ), '', '6'),
            ), '4', '', 'g-lg-5 align-items-center'),
        ), 'py-lg-4'),
    ));
};

// What a home costs in a neighbourhood: to buy a square metre, to rent a
// flat a month (pg-realestate-costs, inside a pg-realestate-area card).
$area_costs = function ($a) use ($el, $span) {
    $cell = function ($term, $value, $name) use ($el, $span) {
        return $el('div', '', $name, array(
            $el('dt', '', lang('Term'), array($span($term, '', lang('Text')))),
            $el('dd', '', lang('Value'), array($span($value, '', lang('Text')))),
        ));
    };
    return $el('dl', 'pg-realestate-costs', lang('Prices'), array(
        $cell(lang('To buy, per m²'), $a['buy_m2'], lang('Buy')),
        $cell(lang('To rent, a month'), $a['rent_from'], lang('Rent')),
    ));
};
// The minutes on foot to what is close (pg-realestate-specs).
$area_walks = function ($a, $class = 'pg-realestate-specs small mb-3') use ($el, $para, $spec) {
    $items = array();
    foreach ($a['walks'] as $w) $items[] = $spec($w[0], $w[1]);
    return array(
        $para(lang('On foot'), 'small fw-semibold text-body-secondary mb-2'),
        $el('ul', $class, lang('Walking Times'), $items),
    );
};

// A card of the Real Estate: Neighbourhood Guide: the picture, the name
// linking the neighbourhood's page, a line, what a home costs there, the
// minutes on foot and the way to its homes on the market (?area=).
$area_card = function ($key) use ($el, $para, $link, $span, $icon, $image, $col, $attr, $areas, $photo, $query, $area_costs, $area_walks) {
    $a = $areas[$key];
    return $col(array(
        $el('article', 'pg-realestate-area d-flex flex-column', $a['title'], array(
            $el('div', 'ratio pg-ratio-16x9 bg-body-tertiary', lang('Picture Frame'), array(
                $image($photo('area-' . $key, 800, 450), $a['title'], 'object-fit-cover', array('_attrs' => array($attr('loading', 'lazy')))),
            )),
            $el('div', 'p-4 pb-3', lang('Card Body'), array(
                $el('h3', 'h5 fw-semibold d-flex align-items-center gap-2 mb-2', lang('Title'), array(
                    $icon($a['icon'], 'text-primary'),
                    $link($a['title'], '{{page:area_' . $key . '}}', 'link-body-emphasis text-decoration-none'),
                )),
                $para($a['text'], 'small text-body-secondary mb-0'),
            )),
            $area_costs($a),
            $el('div', 'd-flex flex-column flex-grow-1 p-4 pt-3', lang('Card Footer'), array_merge($area_walks($a), array(
                $link(lang('Homes here'), '{{page:listings}}?' . $query(array('area' => $a['title'])), 'btn btn-outline-primary align-self-start mt-auto'),
            ))),
        )),
    ), '6', '4');
};

// Real Estate: Neighbourhood Guide — the heading fades in, the cards rise
// one after another. $keys: the neighbourhoods shown; $more adds the link
// to all of them under the cards.
$area_guide = function ($keys, $more = true, $class = 'py-5 bg-body-tertiary') use ($el, $heading, $para, $link, $container, $row, $fx, $rise, $fade_in, $area_card) {
    $cards = array();
    foreach ($keys as $key) $cards[] = $area_card($key);
    $children = array(
        $fx($el('div', 'text-center col-lg-8 mx-auto mb-5', lang('Section Header'), array(
            $para(lang('Where to live'), 'small text-uppercase fw-semibold mb-2 text-body-secondary'),
            $heading('h2', lang('What living there costs, and what is close'), 'h2 fw-bold mb-2'),
            $para(lang('The price a square metre to buy, the rent of a flat a month, and how far the sea, the metro and a school are on foot.'), 'lead text-body-secondary mb-0'),
        )), $fade_in),
        $rise($row($cards, '4')),
    );
    if ($more) {
        $children[] = $el('div', 'text-center mt-4', lang('Note'), array(
            $link(lang('All neighbourhoods'), '{{page:neighbourhoods}}', 'btn btn-primary px-4'),
        ));
    }
    return $el('section', $class, lang('Real Estate (Neighbourhood Guide)'), array($container($children)));
};

// The agency's figures in a row.
$figure_row = function ($class = '') use ($el, $para, $row, $col, $figures) {
    $cols = array();
    foreach ($figures as $f) {
        $cols[] = $col(array(
            $el('div', 'text-center', $f['label'], array(
                $para($f['value'], 'display-6 fw-semibold text-primary mb-1'),
                $para($f['label'], 'small text-body-secondary mb-0'),
            )),
        ), '3', '', '', '6');
    }
    return $el('div', $class, lang('Figures'), array($row($cols, '4')));
};

// A service card: what the agency does, its points and the way to start.
$service_card = function ($key, $lg = '6') use ($el, $heading, $para, $link, $icon_tile, $check_list, $col, $searchable, $services) {
    $s = $services[$key];
    return $col(array(
        $el('article', 'card h-100 shadow-sm rounded-3', $s['title'], array(
            $el('div', 'card-body d-flex flex-column p-4', lang('Card Body'), array(
                $icon_tile($s['icon'], 'mb-3 align-self-start'),
                $heading('h3', $s['title'], 'h5 fw-semibold mb-2'),
                $para($s['text'], 'text-body-secondary mb-3'),
                $check_list($s['points'], 'list-unstyled small mb-4'),
                $link($s['page'] === 'listings' ? lang('See the listings') : ($s['page'] === 'contact' ? lang('Write to us') : lang('Ask for a valuation')),
                    '{{page:' . $s['page'] . '}}', 'btn btn-outline-primary align-self-start mt-auto'),
            )),
        ), $searchable('service-' . $key)),
    ), '6', $lg);
};

// What clients say.
$testimonial = function ($quote, $who, $what) use ($el, $para, $stars, $col) {
    return $col(array(
        $el('figure', 'h-100 p-4 rounded-3 border bg-body-tertiary mb-0', lang('Testimonial'), array(
            $stars(),
            $el('blockquote', 'mb-3', lang('Quote'), array($para($quote, 'mb-0'))),
            $el('figcaption', 'small', lang('Author'), array(
                $para($who, 'fw-semibold mb-0'),
                $para($what, 'text-body-secondary mb-0'),
            )),
        )),
    ), '', '4');
};

// How buying goes, from the first viewing to the keys.
$buying_steps = function () use ($el, $step) {
    return $el('ol', 'list-unstyled mb-0', lang('List'), array(
        $step(1, lang('Ask for a viewing'), lang('Choose a day and a time of day on the listing; an agent confirms within a working day.')),
        $step(2, lang('See it with an agent'), lang('We show you the home and the street, and answer what the photos cannot.')),
        $step(3, lang('Make an offer'), lang('We check the title deed and zoning, then take your offer to the owner.')),
        $step(4, lang('Collect the keys'), lang('Contract, title deed transfer and the keys, with your agent beside you.')),
    ));
};

$agent_cards = array();
foreach (array_keys($agents) as $key) $agent_cards[] = $agent_card($key);

// ── Home ────────────────────────────────────────────────────────────────

$public_pages[] = array(
    'key'              => 'home',
    'name'             => lang('home'),
    'folder'           => 'public',
    'title'            => lang('Home Page'),
    'meta_description' => lang('Homes to buy and to rent in the city\'s best neighbourhoods, local agents who know every street and a free valuation for owners.'),
    'tree'             => $page(array(
        // The way in: the Real Estate: Search Hero.
        $search_hero(),

        $el('section', 'py-5', lang('Featured Listings'), array(
            $container(array(
                $fx($section_header(lang('Just listed'), lang('Featured homes'), lang('All listings'), '{{page:listings}}'), $fade_in),
                $widget('home_listings'),
            )),
        )),

        // Three neighbourhoods of the guide; all five on their own page.
        $area_guide(array('seafront', 'oldtown', 'parkside')),

        $el('section', 'py-5', (lang(array('string' => 'Services (booked)', 'if_known' => true)) ?? lang('Services')), array(
            $container(array(
                $fx($section_header(lang('What we do'), lang('Buy, sell, let or manage'), lang('All services'), '{{page:services}}'), $fade_in),
                $rise($row(array($service_card('sell', '3'), $service_card('let', '3'), $service_card('manage', '3'), $service_card('buy', '3')), '4')),
            )),
        )),

        $el('section', 'py-5 border-top', lang('How It Works'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $fx($el('div', '', lang('Text'), array(
                            $para(lang('Buying with us'), 'pre-eyebrow text-uppercase fw-semibold text-primary mb-1'),
                            $heading('h2', lang('From the first viewing to the keys'), 'h3 fw-semibold mb-3'),
                            $para(lang('No account needed to begin: the viewing form opens one for you, so you can follow your requests and write to your agent afterwards.'), 'text-body-secondary mb-4'),
                            $link(lang('Read the buyer\'s guide'), '{{page:guide}}', 'btn btn-outline-primary px-4'),
                        )), $fade_in),
                    ), '', '5'),
                    $col(array($rise($buying_steps(), 150)), '', '7'),
                ), '4', '', 'g-lg-5 align-items-center'),
            )),
        )),

        $el('section', 'py-5 bg-body-tertiary', lang('Our Agents'), array(
            $container(array(
                $fx($section_header(lang('The team'), lang('Your local agents'), lang('All agents'), '{{page:agents}}'), $fade_in),
                $rise($row($agent_cards, '4')),
            )),
        )),

        // What clients say: sample words for the agency to replace, and
        // beside them its own Google reviews, which show once Google Reviews
        // is set up under Site Settings.
        $el('section', 'py-5', lang('Testimonials'), array(
            $container(array(
                $fx($section_header(lang('Our clients'), lang('What clients say')), $fade_in),
                $rise($row(array(
                    $testimonial(lang('“Deniz priced our flat right the first time; it sold in three weeks to a buyer who had already seen the paperwork.”'), lang('Murat and Elif T.'), lang('Sold in Seafront')),
                    $testimonial(lang('“We saw six houses in one morning and Leyla had checked every title deed before we asked.”'), lang('Anna P.'), lang('Bought in the Old Town')),
                    $testimonial(lang('“We live abroad; Emre finds the tenants, arranges the repairs and sends a statement every month.”'), lang('The Yıldız family'), lang('Managed in Parkside')),
                ), '4')),
                $widget('google_reviews'),
            )),
        )),

        $el('section', 'py-5 border-top', lang('Market News'), array(
            $container(array(
                $fx($section_header(lang('From the market'), lang('Market News'), lang('All articles'), '{{page:blog}}'), $fade_in),
                $widget('home_posts'),
            )),
        )),

        $shared('valuation_band'),
    )),
);

// ── Neighbourhoods ──────────────────────────────────────────────────────

$public_pages[] = array(
    'key'              => 'neighbourhoods',
    'name'             => lang('neighbourhoods'),
    'folder'           => 'public',
    'title'            => lang('Neighbourhoods'),
    'meta_description' => lang('Seafront, Old Town, Parkside, Hillside and the Business District: what living in each is like and what homes cost there.'),
    'tree'             => $page(array(
        $page_header(lang('Neighbourhoods'), lang('Five parts of the city we know street by street: what living there is like, and what a home costs.')),
        $area_guide(array_keys($areas), false, 'py-5'),
        $shared('valuation_band'),
    )),
);

// ── One page for each neighbourhood ─────────────────────────────────────
// What living there is like, its typical prices, the agent who knows it,
// its listings and the way to see all of them. The page names (addresses)
// follow the site's language.
$area_slugs = array(
    'seafront' => lang('seafront'),
    'oldtown'  => lang('old-town'),
    'parkside' => lang('parkside'),
    'hillside' => lang('hillside'),
    'business' => lang('business-district'),
);
foreach ($areas as $key => $a) {
    $area_agents = array();
    foreach ($agents as $akey => $ag) {
        if (in_array($key, $ag['areas'], true)) $area_agents[] = $agent_card($akey);
    }
    $agent = $agents[$a['agent']];
    $all = '{{page:listings}}?' . $query(array('area' => $a['title']));

    $public_pages[] = array(
        'key'              => 'area_' . $key,
        'name'             => $area_slugs[$key],
        'folder'           => 'public',
        'title'            => $a['title'],
        'meta_description' => $a['text'],
        'tree'             => $page(array(
            $page_header($a['title'], $a['text'], array(
                $el('div', 'd-flex flex-wrap gap-2 mt-4', lang('Buttons'), array(
                    $link(lang('Listings here'), $all, 'btn btn-primary px-4'),
                    $link(lang('Free Valuation'), '{{page:valuation}}?' . $query(array('area' => $a['title'])), 'btn btn-outline-secondary px-4'),
                )),
            )),
            $el('section', 'py-5', lang('Living Here'), array(
                $container(array(
                    $row(array(
                        $col(array(
                            $el('div', 'ratio ratio-16x9 rounded-3 overflow-hidden mb-4', lang('Picture Frame'), array(
                                $image($photo('area-' . $key, 1200, 675), $a['title'], 'object-fit-cover', array('_attrs' => array($attr('loading', 'lazy')))),
                            )),
                            $para(lang('Living here'), 'pre-eyebrow text-uppercase fw-semibold text-primary mb-1'),
                            $heading('h2', lang('What the neighbourhood offers'), 'h3 fw-semibold mb-3'),
                            $check_list($a['highlights']),
                        ), '', '7'),
                        $col(array(
                            // The neighbourhood's prices and walking times as a card
                            // of the Neighbourhood Guide, then its agent.
                            $fx($el('aside', 'pg-realestate-area d-flex flex-column h-auto', lang('Local Agent'), array(
                                $el('div', 'p-4 pb-3', lang('Card Body'), array(
                                    $para(lang('Typical prices'), 'small text-uppercase fw-semibold text-body-secondary mb-2'),
                                    $para($a['price'], 'fw-semibold mb-0'),
                                )),
                                $area_costs($a),
                                $el('div', 'p-4 pt-3 border-bottom', lang('Card Footer'), $area_walks($a, 'pg-realestate-specs small mb-0')),
                                $el('div', 'p-4', lang('Agent'), array(
                                    $para(lang('Your agent here'), 'small text-uppercase fw-semibold text-body-secondary mb-2'),
                                    $heading('h3', $agent['name'], 'h5 fw-semibold mb-1'),
                                    $para($agent['role'], 'small text-primary mb-3'),
                                    $link($agent['phone'], 'tel:' . preg_replace('/[^0-9+]/', '', $agent['phone']), 'd-block small link-body-emphasis text-decoration-none mb-3'),
                                    $link(lang('Ask for a valuation'), '{{page:valuation}}?' . $query(array('area' => $a['title'], 'agent' => $agent['name'])), 'btn btn-sm btn-outline-primary'),
                                )),
                            )), $fade_in),
                        ), '', '5'),
                    ), '4', '', 'g-lg-5'),
                )),
            ), $searchable('living-here', $a['topics'])),
            $el('section', 'py-5 bg-body-tertiary', lang('Listings'), array(
                $container(array(
                    $fx($section_header(lang('On the market'), lang('Homes in this neighbourhood'), lang('All listings here'), $all), $fade_in),
                    $widget('area_listings_' . $key),
                )),
            )),
            $el('section', 'py-5', lang('Our Agents'), array(
                $container(array(
                    $fx($section_header(lang('The team'), lang('Agents who know it')), $fade_in),
                    $rise($row($area_agents, '4')),
                )),
            )),
            $shared('valuation_band'),
        )),
    );
}

// ── Agents ──────────────────────────────────────────────────────────────

$public_pages[] = array(
    'key'              => 'agents',
    'name'             => lang('agents'),
    'folder'           => 'public',
    'title'            => lang('Our Agents'),
    'meta_description' => lang('The agency\'s agents: the neighbourhoods they know, the languages they speak and how to reach them.'),
    'tree'             => $page(array(
        $page_header(lang('Our Agents'), lang('Every client has one agent who answers the phone, and every agent knows their streets.')),
        $el('section', 'py-5', lang('Agents'), array(
            $container(array(
                $rise($row($agent_cards, '4')),
                $el('div', 'alert alert-secondary d-flex gap-2 mt-4 mb-0', lang('Note'), array(
                    $icon('bi-info-circle', 'mt-1'),
                    $span(lang('No preference? Choose "No preference" on the form and the agent of the neighbourhood takes your request.'), '', lang('Text')),
                )),
            )),
        ), $searchable('agents', lang('agent, realtor, team, languages'))),
        $shared('valuation_band'),
    )),
);

// ── Services ────────────────────────────────────────────────────────────

$service_cards = array();
foreach (array_keys($services) as $key) $service_cards[] = $service_card($key);

$public_pages[] = array(
    'key'              => 'services',
    'name'             => lang('services'),
    'folder'           => 'public',
    'title'            => lang('Our Services'),
    'meta_description' => lang('Selling, letting, property management and finding a home: what the agency does for owners, buyers and tenants.'),
    'tree'             => $page(array(
        $page_header(lang('Our Services'), lang('For owners who sell or let, for buyers and tenants, and for those who want someone to look after their home.')),
        $el('section', 'py-5', (lang(array('string' => 'Services (booked)', 'if_known' => true)) ?? lang('Services')), array(
            $container(array($rise($row($service_cards, '4')))),
        )),
        $el('section', 'py-5 bg-body-tertiary', lang('Our Fees'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $para(lang('Good to know'), 'small text-uppercase fw-semibold text-primary mb-1'),
                        $heading('h2', lang('Our fees, in plain words'), 'h3 fw-semibold mb-3'),
                        $check_list(array(
                            lang('Selling: a share of the price, agreed in writing, paid only when the title deed is transferred'),
                            lang('Letting: one month\'s rent, paid when the contract is signed'),
                            lang('Management: a share of the monthly rent, with repairs passed on at cost'),
                            lang('Valuations and viewings are always free'),
                        )),
                    ), '', '7'),
                    $col(array($figure_row()), '', '5'),
                ), '4', '', 'g-lg-5 align-items-center'),
            )),
        ), $searchable('fees', lang('fee, commission, cost, price'))),
        $shared('valuation_band'),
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
    'meta_description' => lang('How the agency began, how we work and what owners, buyers and tenants can expect from us.'),
    'tree'             => $page(array(
        $page_header(lang('About'), lang('A local agency founded on a simple idea: an honest price and an agent who knows the street.')),
        $el('section', 'py-5', lang('Our Story'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $el('div', 'ratio ratio-4x3 rounded-3 overflow-hidden', lang('Picture Frame'), array(
                            $image($photo('about', 1200, 900), lang('The agency\'s shop front on a sunny street'), 'object-fit-cover', array('_attrs' => array($attr('loading', 'lazy')))),
                        )),
                    ), '', '6'),
                    $col(array(
                        $para(lang('Our story'), 'small text-uppercase fw-semibold text-primary mb-1'),
                        $heading('h2', lang('Eighteen years on the same street'), 'h3 fw-semibold mb-3'),
                        $para(lang('Deniz Aydın opened the office in 2008 with one desk and a list of flats by the sea. Today four agents cover five neighbourhoods, and many of our sellers first came to us as buyers.'), 'text-body-secondary'),
                        $para(lang('We list fewer homes than the big portals, and we know each one: we have been inside, measured the rooms and read the title deed.'), 'text-body-secondary mb-0'),
                    ), '', '6'),
                ), '4', '', 'g-lg-5 align-items-center'),
            )),
        ), $searchable('our-story', lang('story, founder, history'))),
        $el('section', 'py-4 border-top border-bottom', lang('Figures'), array(
            $container(array($figure_row())),
        )),
        $el('section', 'py-5 bg-body-tertiary', lang('Our Values'), array(
            $container(array(
                $section_header(lang('How we work'), lang('Our principles')),
                $rise($row(array(
                    $value('bi-tag', lang('Honest prices'), lang('A price we can explain with recent sales, never one set to win the listing.')),
                    $value('bi-file-earmark-check', lang('Checked papers'), lang('Title deed and zoning read before a home goes on the market.')),
                    $value('bi-telephone', lang('One agent'), lang('The same person from the first call to the keys, and a phone that is answered.')),
                    $value('bi-camera', lang('True photos'), lang('Photos and plans that show the home as it is, rooms measured on site.')),
                ), '4')),
            )),
        ), $searchable('values', lang('honesty, trust, title deed, photos'))),
        $shared('valuation_band'),
    )),
);

// ── FAQ ─────────────────────────────────────────────────────────────────
$public_pages[] = array(
    'key'              => 'faq',
    'name'             => lang('faq'),
    'folder'           => 'public',
    'title'            => lang('Questions and Answers'),
    'meta_description' => lang('Answers to what buyers, tenants and owners ask: viewings, offers, deposits, fees and valuations.'),
    'tree'             => $page(array(
        $page_header(lang('Questions and Answers'), lang('What buyers, sellers and tenants ask before they come to us. Anything else? Write to us and the answer comes to your inbox.')),
        $el('section', 'py-5', lang('FAQ'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $el('div', 'accordion', lang('Questions'), array(
                            $faq(1, lang('How do I book a viewing?'), lang('Open the listing and press "Ask for a viewing". Choose a day and a time of day; an agent confirms within a working day.'), lang('viewing, visit, appointment, see the house')),
                            $faq(2, lang('Do buyers pay a fee?'), lang('Not on our own listings. On a home we find for you elsewhere, the fee is agreed in writing before the first viewing.'), lang('fee, commission, buyer, cost')),
                            $faq(3, lang('How is a valuation done?'), lang('An agent visits, measures the rooms, reads the title deed and compares recent sales nearby. You get a price in writing, free of charge.'), lang('valuation, price, worth, appraisal')),
                            $faq(4, lang('What deposit does a tenant pay?'), lang('Usually one or two months\' rent, written in the contract and returned at the end of the lease once the keys are back.'), lang('deposit, rent, tenant, lease')),
                            $faq(5, lang('Can you help with a mortgage?'), lang('Yes. We work with several banks and can tell you what a lender will need before you make an offer.'), lang('mortgage, loan, bank, credit')),
                            $faq(6, lang('How do I follow my requests?'), lang('The viewing and valuation forms open an account for you. Your requests\' pages show their status, and you can write to your agent there.'), lang('status, follow, account, message')),
                        ), array('id' => 're-faq')),
                    ), '', '8'),
                ), '4', 'center'),
            )),
        )),
        $shared('valuation_band'),
    )),
);

// ── Buyer's guide ───────────────────────────────────────────────────────
// The steps of a purchase and what to check at each, one search section
// per part so a search for "title deed" opens the page at it.
$guide_part = function ($id, $title, $points, $topics) use ($el, $heading, $check_list, $searchable) {
    return $el('section', 'mb-5', $title, array(
        $heading('h2', $title, 'h4 fw-semibold mb-3'),
        $check_list($points),
    ), $searchable($id, $topics));
};

$public_pages[] = array(
    'key'              => 'guide',
    'name'             => lang('buyers-guide'),
    'folder'           => 'public',
    'title'            => lang('Buyer\'s Guide'),
    'meta_description' => lang('Buying a home step by step: the budget, viewings, the offer, the title deed checks and the day you collect the keys.'),
    'tree'             => $page(array(
        $page_header(lang('Buyer\'s Guide'), lang('What to do, and what to check, from the first budget to the day you collect the keys.')),
        $el('section', 'py-5', lang('Guide'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $guide_part('budget', lang('1. Set your budget'), array(
                            lang('Add taxes, the title deed fee and moving costs to the price'),
                            lang('Ask a bank what it would lend before you start viewing'),
                            lang('Keep a reserve for the first repairs'),
                        ), lang('budget, mortgage, costs, tax')),
                        $guide_part('viewings', lang('2. View with care'), array(
                            lang('See the home in daylight and once in the evening'),
                            lang('Look at the building\'s shared parts, the roof and the damp corners'),
                            lang('Ask what the monthly building fees are'),
                        ), lang('viewing, visit, inspection')),
                        $guide_part('checks', lang('3. Check the papers'), array(
                            lang('The title deed: owner, shares and any mortgage on it'),
                            lang('Zoning and the building\'s occupancy permit'),
                            lang('Earthquake safety report for older buildings'),
                        ), lang('title deed, zoning, permit, earthquake')),
                        $guide_part('offer', lang('4. Offer and contract'), array(
                            lang('Make the offer in writing, through your agent'),
                            lang('Agree the deposit and the date of transfer'),
                            lang('Read the contract with a lawyer if anything is unclear'),
                        ), lang('offer, contract, deposit, negotiate')),
                        $guide_part('keys', lang('5. Transfer and keys'), array(
                            lang('Transfer at the land registry, with the price paid on the day'),
                            lang('Move the electricity, water and gas into your name'),
                            lang('Collect the keys and read the meters with your agent'),
                        ), lang('land registry, transfer, keys, utilities')),
                    ), '', '7'),
                    $col(array(
                        $el('aside', 'card border-0 bg-body-tertiary rounded-3 position-sticky top-0', lang('Ask an Agent'), array(
                            $el('div', 'card-body p-4', lang('Card Body'), array(
                                $heading('h2', lang('From the first viewing to the keys'), 'h5 fw-semibold mb-3'),
                                $buying_steps(),
                                $link(lang('See the listings'), '{{page:listings}}', 'btn btn-primary w-100 mt-2'),
                            )),
                        )),
                    ), '', '5'),
                ), '4', '', 'g-lg-5'),
            )),
        )),
        $shared('valuation_band'),
    )),
);

return $public_pages;
