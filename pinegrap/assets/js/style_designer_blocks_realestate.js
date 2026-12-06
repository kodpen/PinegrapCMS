/**
 * Pinegrap - Enterprise Website Platform
 *
 * Real Estate block family: the sections an estate agency's site needs
 * that the general palette lacks. The search hero (the way into the homes
 * by deal, kind of home and neighbourhood, beside a picture with the
 * newest listing pinned over its corner: its price, bedrooms, bathrooms
 * and floor area), the key facts of one listing (what a buyer weighs
 * first, set out as a grid of facts with the energy rating as the A to G
 * scale, beside the asking price, the price a square metre, the two ways
 * to see it and the agent) and the neighbourhood guide (what living in
 * each part of the city costs to buy and to rent, and how many minutes on
 * foot the sea, the metro and a school are). The figures of the agency,
 * the services, the agents, the steps of a purchase, the clients' words,
 * the questions, the offices on a map and the valuation call are general
 * blocks (Marketing, Services, Team, Social Proof, FAQ, Hours &
 * Locations, CTA).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     Proprietary, see license-editors.txt
 */
StyleDesigner.registerBlockFamily(function (kit) {
    'use strict';
    var _sdT = kit._sdT;

    var _SD_BLOCK_CSS = {
        // Prices and measures that line up and never break.
        'pg-realestate-price': '.pg-realestate-price { font-variant-numeric: tabular-nums; white-space: nowrap; letter-spacing: -.01em; }',
        // The newest listing pinned on the hero picture: under it on a
        // phone, over its lower left corner from 992 px up.
        'pg-realestate-pin':   '.pg-realestate-pin { position: relative; margin-top: 1rem; border-radius: var(--bs-border-radius-lg); } ' +
                               '@media (min-width: 992px) { .pg-realestate-pin { position: absolute; left: -2.5rem; bottom: 2rem; margin-top: 0; width: 20rem; } }',
        // A row of small facts (bedrooms, bathrooms, floor area, minutes on
        // foot): an icon and a figure each, spaced apart; a wrapped line
        // starts flush, with no rule before it.
        'pg-realestate-specs': '.pg-realestate-specs { display: flex; flex-wrap: wrap; gap: .25rem 1.25rem; margin: 0; padding: 0; list-style: none; } ' +
                               '.pg-realestate-specs li { display: inline-flex; align-items: center; gap: .35rem; font-variant-numeric: tabular-nums; }',
        // A listing's facts: a grid of label over value, two across on a
        // phone, four from 768 px; each in a cell with the theme's corner.
        'pg-realestate-facts': '.pg-realestate-facts { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .75rem; margin: 0; } ' +
                               '@media (min-width: 768px) { .pg-realestate-facts { grid-template-columns: repeat(4, minmax(0, 1fr)); } } ' +
                               '.pg-realestate-facts .pg-realestate-fact { padding: 1rem; border: 1px solid var(--bs-border-color); border-radius: var(--bs-border-radius); background: var(--bs-body-bg); } ' +
                               '.pg-realestate-facts dt { margin-bottom: .25rem; font-size: .75em; font-weight: 600; text-transform: uppercase; letter-spacing: .06em; color: var(--bs-secondary-color); } ' +
                               '.pg-realestate-facts dd { margin: 0; font-weight: 600; color: var(--bs-emphasis-color); font-variant-numeric: tabular-nums; }',
        // The energy rating: the seven classes as bars that grow longer from
        // A to G, all on the theme's second background; the home's own
        // class is text-bg-primary, the palette's colour with its text.
        'pg-realestate-energy': '.pg-realestate-energy { display: grid; gap: .25rem; margin: 0; padding: 0; list-style: none; } ' +
                                '.pg-realestate-energy li { display: flex; align-items: center; min-height: 1.6rem; padding: 0 .6rem; font-size: .8125rem; font-weight: 700; border-radius: var(--bs-border-radius-sm); background: var(--bs-secondary-bg); color: var(--bs-body-color); } ' +
                                '.pg-realestate-energy li:nth-child(1) { width: 40%; } .pg-realestate-energy li:nth-child(2) { width: 50%; } .pg-realestate-energy li:nth-child(3) { width: 60%; } ' +
                                '.pg-realestate-energy li:nth-child(4) { width: 70%; } .pg-realestate-energy li:nth-child(5) { width: 80%; } .pg-realestate-energy li:nth-child(6) { width: 90%; } .pg-realestate-energy li:nth-child(7) { width: 100%; } ' +
                                '.pg-realestate-energy li.pg-realestate-here { box-shadow: var(--bs-box-shadow-sm); }',
        // The price card beside the facts stays in view while the facts
        // scroll, from 992 px up.
        'pg-realestate-aside': '@media (min-width: 992px) { .pg-realestate-aside { position: sticky; top: 1.5rem; } }',
        // A neighbourhood card: its two prices as a pair of cells.
        'pg-realestate-area':  '.pg-realestate-area { height: 100%; border: 1px solid var(--bs-border-color); border-radius: var(--bs-border-radius-lg); background: var(--bs-body-bg); overflow: hidden; } ' +
                               '.pg-realestate-area .pg-realestate-costs { display: grid; grid-template-columns: 1fr 1fr; gap: 1px; margin: 0; background: var(--bs-border-color); border-top: 1px solid var(--bs-border-color); border-bottom: 1px solid var(--bs-border-color); } ' +
                               '.pg-realestate-area .pg-realestate-costs > div { padding: .75rem 1rem; background: var(--bs-body-bg); } ' +
                               '.pg-realestate-area .pg-realestate-costs dt { font-size: .75em; font-weight: 600; color: var(--bs-secondary-color); } ' +
                               '.pg-realestate-area .pg-realestate-costs dd { margin: 0; font-weight: 700; color: var(--bs-emphasis-color); font-variant-numeric: tabular-nums; }'
    };

    var _SD_BLOCK_CSS_NEEDS = {
        'realestate-search': ['pg-realestate-price', 'pg-realestate-pin', 'pg-realestate-specs'],
        'realestate-facts':  ['pg-realestate-price', 'pg-realestate-facts', 'pg-realestate-energy', 'pg-realestate-aside'],
        'realestate-areas':  ['pg-realestate-area', 'pg-realestate-specs', 'pg-ratio-16x9']
    };

    // An interaction the operator can change or remove in the Interactions
    // section; pg_fx keeps the node still under reduced motion.
    var fx = function (node, spec) {
        node.props._fx = spec;
        return node;
    };

    // Small primary text keeps its contrast on bg-body only; on the grey
    // band the line takes the second text colour.
    var eyebrow = function (text, cls) {
        return kit.p(text, 'small text-uppercase fw-semibold mb-2 ' + (cls || 'text-primary'));
    };

    // A small fact: an icon and its figure, named for a screen reader by
    // the icon's word.
    var spec = function (icon, text) {
        return kit.tag('li', '', text, [
            kit.icon(icon, 'text-body-secondary'),
            kit.h('span', text)
        ]);
    };

    // ── Search hero ─────────────────────────────────────────────────────
    var buildSearch = function () {
        var kinds = [
            ['bi-building', _sdT('Apartment')], ['bi-house', _sdT('House')], ['bi-house-heart', _sdT('Villa')],
            ['bi-briefcase', _sdT('Office')], ['bi-map', _sdT('Land')]
        ].map(function (k) {
            return kit.tag('a', 'btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1', k[1], [
                kit.icon(k[0]),
                kit.h('span', k[1])
            ], [{ name: 'href', value: '#' }]);
        });
        var areas = [_sdT('Seafront'), _sdT('Old Town'), _sdT('Parkside'), _sdT('Hillside')].map(function (a) {
            return kit.link(a, '#', 'link-body-emphasis', a);
        });
        var panel = kit.div('card border shadow-sm p-3 p-lg-4', _sdT('Search Box'), [
            kit.div('d-flex flex-wrap gap-2 mb-3', _sdT('Buttons'), [
                kit.link(_sdT('Homes to Buy'), '#', 'btn btn-primary px-4', _sdT('Buy Link')),
                kit.link(_sdT('Homes to Rent'), '#', 'btn btn-secondary px-4', _sdT('Rent Link')),
                kit.link(_sdT('All Listings'), '#', 'btn btn-link link-body-emphasis', _sdT('Listings Link'))
            ]),
            kit.p(_sdT('Property Types'), 'small fw-semibold text-body-secondary mb-2'),
            kit.div('d-flex flex-wrap gap-2 mb-3', _sdT('Property Types'), kinds),
            kit.div('d-flex flex-wrap align-items-center column-gap-3 row-gap-1 small', _sdT('Neighbourhoods'), [
                kit.h('span', _sdT('Neighbourhoods'), 'text-body-secondary')
            ].concat(areas))
        ]);

        var pin = fx(kit.tag('article', 'pg-realestate-pin card border shadow p-3', _sdT('Newest Listing'), [
            kit.div('d-flex align-items-center justify-content-between gap-2 mb-2', _sdT('Badges'), [
                kit.h('span', _sdT('Newly listed'), 'badge text-bg-primary'),
                kit.h('span', _sdT('Seafront'), 'small text-body-secondary')
            ]),
            kit.h('h2', _sdT('Bright two-bedroom flat with a sea view'), 'h6 fw-semibold mb-1'),
            kit.p(_sdT('$385,000'), 'pg-realestate-price h4 fw-bold mb-2'),
            kit.tag('ul', 'pg-realestate-specs small text-body-secondary', _sdT('Facts'), [
                spec('bi-door-closed', _sdT('2 bedrooms')),
                spec('bi-droplet', _sdT('1 bathroom')),
                spec('bi-arrows-angle-expand', _sdT('{var} m²', '95'))
            ])
        ]), { effect: 'fade', trigger: 'load', duration: 600, delay: 400 });

        return kit.tag('section', 'py-5 overflow-hidden', _sdT('Real Estate Hero'), [
            kit.createNode('container', { fluid: false, cssClass: 'py-lg-4' }, [
                kit.row(_sdT('Hero Row'), [
                    kit.col(_sdT('Hero Text'), [
                        fx(kit.div('', _sdT('Body'), [
                            eyebrow(_sdT('Estate agents · Istanbul')),
                            kit.h('h1', _sdT('Find the home that fits your life'), 'display-4 fw-bold mb-3'),
                            kit.p(_sdT('Flats by the sea, stone houses in the old town and family homes by the park, shown by agents who live in the neighbourhood.'), 'lead text-body-secondary mb-4'),
                            panel
                        ]), { effect: 'slide-up', trigger: 'load', duration: 800 })
                    ], '6'),
                    kit.col(_sdT('Hero Picture'), [
                        kit.div('position-relative ms-lg-5', _sdT('Picture Stack'), [
                            kit.div('ratio ratio-4x3 rounded-4 overflow-hidden bg-body-tertiary shadow-sm', _sdT('Picture Frame'), [
                                kit.img('realestate-living', 1200, 900, _sdT('A bright living room with a view over the bay'), 'object-fit-cover')
                            ]),
                            pin
                        ])
                    ], '6')
                ], 'align-items-center g-4 g-lg-5')
            ])
        ]);
    };

    // ── Key facts ───────────────────────────────────────────────────────
    // A fact of the listing: its name over its value.
    var fact = function (name, value) {
        return kit.div('pg-realestate-fact', name, [
            kit.tag('dt', '', _sdT('Term'), [kit.h('span', name)]),
            kit.tag('dd', '', _sdT('Value'), [kit.h('span', value)])
        ]);
    };
    // The energy rating: A to G, the home's class marked, read out in
    // words as one picture.
    var energy = function (here) {
        var bars = ['A', 'B', 'C', 'D', 'E', 'F', 'G'].map(function (c) {
            return kit.tag('li', c === here ? 'pg-realestate-here text-bg-primary' : '', c, [kit.h('span', c)]);
        });
        return kit.div('mt-4', _sdT('Energy Rating'), [
            kit.h('h3', _sdT('Energy rating'), 'h6 fw-semibold mb-2'),
            kit.tag('ol', 'pg-realestate-energy col-sm-8 col-lg-6', _sdT('Energy Scale'), bars, [
                { name: 'role', value: 'img' },
                { name: 'aria-label', value: _sdT('Energy rating: {var}', here) }
            ])
        ]);
    };
    var buildFacts = function () {
        var facts = kit.tag('dl', 'pg-realestate-facts', _sdT('Key Facts'), [
            fact(_sdT('Bedrooms'), '2'),
            fact(_sdT('Bathrooms'), '1'),
            fact(_sdT('Floor Area'), _sdT('{var} m²', '95')),
            fact(_sdT('Floor'), _sdT('{var:1} of {var:2}', ['4', '6'])),
            fact(_sdT('Building age'), _sdT('{var} years', '8')),
            fact(_sdT('Heating'), _sdT('Gas boiler')),
            fact(_sdT('Parking'), _sdT('One space')),
            fact(_sdT('Title deed'), _sdT('Freehold'))
        ]);
        var aside = kit.tag('aside', 'pg-realestate-aside card border shadow-sm p-4', _sdT('Price Card'), [
            kit.p(_sdT('Asking price'), 'small text-uppercase fw-semibold text-body-secondary mb-1'),
            kit.h('h3', _sdT('$385,000'), 'pg-realestate-price display-6 fw-bold mb-1'),
            kit.p(_sdT('{var} per m²', '$4,050'), 'pg-realestate-price small text-body-secondary mb-4'),
            kit.div('d-grid gap-2 mb-4', _sdT('Buttons'), [
                kit.link(_sdT('Ask for a viewing'), '#', 'btn btn-primary', _sdT('Viewing Link')),
                kit.link(_sdT('Book a Viewing Online'), '#', 'btn btn-secondary', _sdT('Booking Link'))
            ]),
            kit.div('d-flex align-items-center gap-3 pt-3 border-top', _sdT('Agent'), [
                kit.img('realestate-agent', 96, 96, _sdT('Deniz Aydın'), 'rounded-circle flex-shrink-0 object-fit-cover'),
                kit.div('', _sdT('Text'), [
                    kit.h('span', _sdT('Deniz Aydın'), 'd-block fw-semibold'),
                    kit.link('+90 555 000 00 01', 'tel:+905550000001', 'small link-body-emphasis text-decoration-none', _sdT('Phone'))
                ])
            ])
        ]);
        return kit.section('py-5', _sdT('Real Estate (Key Facts)'), [
            kit.row(_sdT('Facts Row'), [
                kit.col(_sdT('Facts'), [
                    fx(kit.div('', _sdT('Section Header'), [
                        eyebrow(_sdT('For sale · Apartment')),
                        kit.h('h2', _sdT('Bright two-bedroom flat with a sea view'), 'h2 fw-bold mb-2'),
                        kit.p(_sdT('Seafront, five minutes on foot from the shore'), 'text-body-secondary mb-4')
                    ]), { effect: 'fade', trigger: 'view', duration: 700 }),
                    fx(facts, { effect: 'slide-up', trigger: 'view', stagger: 60 }),
                    energy('B')
                ], '8'),
                kit.col(_sdT('Price'), [aside], '4')
            ], 'g-4 g-lg-5')
        ]);
    };

    // ── Neighbourhood guide ─────────────────────────────────────────────
    // A part of the city: its picture, name, a line, what a home costs to
    // buy and to rent there, and the minutes on foot to what matters.
    var area = function (seed, icon, name, lead, buy, rent, walks) {
        return kit.col(name, [
            kit.tag('article', 'pg-realestate-area d-flex flex-column', name, [
                kit.div('ratio pg-ratio-16x9 bg-body-tertiary', _sdT('Picture Frame'), [
                    kit.img(seed, 800, 450, name, 'object-fit-cover')
                ]),
                kit.div('p-4 pb-3', _sdT('Card Body'), [
                    kit.tag('h3', 'h5 fw-semibold d-flex align-items-center gap-2 mb-2', _sdT('Title'), [
                        kit.icon(icon, 'text-primary'),
                        kit.h('span', name)
                    ]),
                    kit.p(lead, 'small text-body-secondary mb-0')
                ]),
                kit.tag('dl', 'pg-realestate-costs', _sdT('Prices'), [
                    kit.div('', _sdT('Buy'), [
                        kit.tag('dt', '', _sdT('Term'), [kit.h('span', _sdT('To buy, per m²'))]),
                        kit.tag('dd', '', _sdT('Value'), [kit.h('span', buy)])
                    ]),
                    kit.div('', _sdT('Rent'), [
                        kit.tag('dt', '', _sdT('Term'), [kit.h('span', _sdT('To rent, a month'))]),
                        kit.tag('dd', '', _sdT('Value'), [kit.h('span', rent)])
                    ])
                ]),
                kit.div('d-flex flex-column flex-grow-1 p-4 pt-3', _sdT('Card Footer'), [
                    kit.p(_sdT('On foot'), 'small fw-semibold text-body-secondary mb-2'),
                    kit.tag('ul', 'pg-realestate-specs small mb-3', _sdT('Walking Times'), walks.map(function (w) {
                        return spec(w[0], w[1]);
                    })),
                    kit.link(_sdT('Homes here'), '#', 'btn btn-outline-primary align-self-start mt-auto', _sdT('Listings Link'))
                ])
            ])
        ], '4', '6');
    };
    var buildAreas = function () {
        var cards = [
            area('realestate-seafront', 'bi-water', _sdT('Seafront'), _sdT('Flats with balconies over the promenade, cafés below and the ferry five minutes away.'),
                _sdT('$4,050'), _sdT('from $1,400'),
                [['bi-water', _sdT('Sea {var} min', '3')], ['bi-train-front', _sdT('Metro {var} min', '9')], ['bi-backpack', _sdT('School {var} min', '7')]]),
            area('realestate-oldtown', 'bi-buildings', _sdT('Old Town'), _sdT('Stone houses on quiet lanes, the market square and the old harbour.'),
                _sdT('$3,600'), _sdT('from $1,600'),
                [['bi-shop', _sdT('Market {var} min', '2')], ['bi-train-front', _sdT('Metro {var} min', '12')], ['bi-backpack', _sdT('School {var} min', '5')]]),
            area('realestate-parkside', 'bi-tree', _sdT('Parkside'), _sdT('Family flats round the big park, with playgrounds, schools and room to park.'),
                _sdT('$2,900'), _sdT('from $1,200'),
                [['bi-tree', _sdT('Park {var} min', '1')], ['bi-train-front', _sdT('Metro {var} min', '6')], ['bi-backpack', _sdT('School {var} min', '3')]])
        ];
        return kit.section('py-5 bg-body-tertiary', _sdT('Real Estate (Neighbourhood Guide)'), [
            fx(kit.div('text-center col-lg-8 mx-auto mb-5', _sdT('Section Header'), [
                eyebrow(_sdT('Where to live'), 'text-body-secondary'),
                kit.h('h2', _sdT('What living there costs, and what is close'), 'h2 fw-bold mb-2'),
                kit.p(_sdT('The price a square metre to buy, the rent of a flat a month, and how far the sea, the metro and a school are on foot.'), 'lead text-body-secondary mb-0')
            ]), { effect: 'fade', trigger: 'view', duration: 700 }),
            fx(kit.row(_sdT('Neighbourhoods'), cards, 'g-4'), { effect: 'slide-up', trigger: 'view', stagger: 120 }),
            kit.div('text-center mt-4', _sdT('Note'), [
                kit.link(_sdT('All neighbourhoods'), '#', 'btn btn-primary px-4', _sdT('Neighbourhoods Link'))
            ])
        ]);
    };

    return {
        prefix: 'realestate-',
        group: { title: _sdT('Real Estate Agency'), icon: 'bi-house-door' },
        items: [
            { label: _sdT('Real Estate: Search Hero'),        type: 'component', icon: 'bi-house-door', extra: { componentType: 'realestate-search' },
              desc: _sdT('Search by deal, kind and neighbourhood under a headline, beside a picture with the newest listing and its price pinned over it.') },
            { label: _sdT('Real Estate: Key Facts'),          type: 'component', icon: 'bi-card-list',  extra: { componentType: 'realestate-facts' },
              desc: _sdT('A home\'s facts as a grid with its energy rating from A to G, beside the asking price, the viewing buttons and the agent.') },
            { label: _sdT('Real Estate: Neighbourhood Guide'), type: 'component', icon: 'bi-geo-alt',    extra: { componentType: 'realestate-areas' },
              desc: _sdT('Three neighbourhoods as cards, each with the price a square metre, the rent a month and the minutes on foot to what is close.') }
        ],
        build: function (ctype) {
            if (ctype === 'realestate-search') return buildSearch();
            if (ctype === 'realestate-facts') return buildFacts();
            if (ctype === 'realestate-areas') return buildAreas();
            return null;
        },
        css: _SD_BLOCK_CSS,
        needs: _SD_BLOCK_CSS_NEEDS
    };
});
