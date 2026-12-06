/**
 * Pinegrap - Enterprise Website Platform
 *
 * Portfolio block family: the sections a freelance web designer's or a
 * small studio's site needs that the general palette lacks. The studio
 * hero (the welcome beside the latest site shown in a browser window and on
 * a phone, with a card saying when the next project can start) and the
 * case study (one project told as its challenge, approach and result, with
 * the figures it moved, beside the site in a browser window). The services,
 * the packages, the way of working, the clients, the figures, the quotes
 * and the questions are general blocks (Services, Pricing, Steps, Logos,
 * Stats, Social Proof, FAQ).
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
        // A browser window around a screenshot: a bar with three dots and
        // the address, drawn in the theme's own surface and border colours.
        'pg-portfolio-browser': '.pg-portfolio-browser { overflow: hidden; border: 1px solid var(--bs-border-color); border-radius: var(--bs-border-radius-lg); background: var(--bs-body-bg); box-shadow: var(--bs-box-shadow); } ' +
                                '.pg-portfolio-browser .pg-portfolio-bar { display: flex; align-items: center; gap: .4rem; padding: .55rem .85rem; border-bottom: 1px solid var(--bs-border-color); background: var(--bs-tertiary-bg); } ' +
                                '.pg-portfolio-browser .pg-portfolio-dot { flex-shrink: 0; width: .6rem; height: .6rem; border-radius: 50%; background: var(--bs-secondary-bg); border: 1px solid var(--bs-border-color); } ' +
                                '.pg-portfolio-browser .pg-portfolio-url { flex-grow: 1; min-width: 0; margin-left: .5rem; padding: .15rem .75rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: .75rem; color: var(--bs-secondary-color); background: var(--bs-body-bg); border-radius: var(--bs-border-radius); }',
        // The hero's stage: the browser, a phone over its lower right
        // corner and the next-opening card. Under 992 px the card sits
        // under the pictures; from 992 px it hangs over the left edge.
        'pg-portfolio-stage':   '.pg-portfolio-stage { position: relative; padding-bottom: 2.5rem; } ' +
                                '.pg-portfolio-stage .pg-portfolio-phone { --bs-aspect-ratio: 177.78%; position: absolute; right: -.25rem; bottom: 0; width: 30%; max-width: 11rem; overflow: hidden; border: .4rem solid var(--bs-emphasis-color); border-radius: 1.5rem; background: var(--bs-body-bg); box-shadow: var(--bs-box-shadow-lg); } ' +
                                '.pg-portfolio-stage .pg-portfolio-slot { position: relative; margin-top: 1rem; max-width: 17rem; border-radius: var(--bs-border-radius-lg); } ' +
                                '@media (min-width: 992px) { .pg-portfolio-stage .pg-portfolio-slot { position: absolute; left: -2.5rem; bottom: 1rem; margin-top: 0; } }',
        // The case study's three parts, numbered by the list itself, and
        // the figures the project moved, in tabular numbers.
        'pg-portfolio-phases':  '.pg-portfolio-phases { counter-reset: pg-portfolio-phase; margin: 0; padding: 0; list-style: none; } ' +
                                '.pg-portfolio-phases > li { position: relative; padding: 1rem 0 1rem 3rem; counter-increment: pg-portfolio-phase; } ' +
                                '.pg-portfolio-phases > li + li { border-top: 1px solid var(--bs-border-color); } ' +
                                '.pg-portfolio-phases > li::before { content: counter(pg-portfolio-phase, decimal-leading-zero); position: absolute; left: 0; top: 1rem; font-weight: 700; font-size: 1.15rem; line-height: 1.3; color: var(--bs-primary-text-emphasis); font-variant-numeric: tabular-nums; }',
        'pg-portfolio-results': '.pg-portfolio-results { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 1rem; margin: 0; } ' +
                                '.pg-portfolio-results > div { display: flex; flex-direction: column-reverse; padding: 1rem; border: 1px solid var(--bs-border-color); border-radius: var(--bs-border-radius-lg); background: var(--bs-body-bg); } ' +
                                '.pg-portfolio-results dt { font-size: .8rem; font-weight: 400; color: var(--bs-secondary-color); } ' +
                                '.pg-portfolio-results dd { margin: 0 0 .15rem; font-size: 1.6rem; font-weight: 700; line-height: 1.1; color: var(--bs-emphasis-color); font-variant-numeric: tabular-nums; white-space: nowrap; }'
    };

    var _SD_BLOCK_CSS_NEEDS = {
        'portfolio-studio': ['pg-portfolio-browser', 'pg-portfolio-stage'],
        'portfolio-case':   ['pg-portfolio-browser', 'pg-portfolio-phases', 'pg-portfolio-results']
    };

    // An interaction the operator can change or remove in the Interactions
    // section; pg_fx keeps the node still under reduced motion.
    var fx = function (node, spec) {
        node.props._fx = spec;
        return node;
    };

    // A screenshot in a browser window: the bar's three dots and address,
    // then the picture at 16:10.
    var browser = function (seed, address, alt, name) {
        return kit.div('pg-portfolio-browser', name, [
            kit.div('pg-portfolio-bar', _sdT('Browser Bar'), [
                kit.tag('span', 'pg-portfolio-dot', _sdT('Dot')),
                kit.tag('span', 'pg-portfolio-dot', _sdT('Dot')),
                kit.tag('span', 'pg-portfolio-dot', _sdT('Dot')),
                kit.h('span', address, 'pg-portfolio-url')
            ], [{ name: 'aria-hidden', value: 'true' }]),
            kit.div('ratio ratio-16x9 bg-body-tertiary', _sdT('Picture Frame'), [
                kit.img(seed, 1280, 720, alt, 'object-fit-cover')
            ])
        ]);
    };

    // ── Studio hero ─────────────────────────────────────────────────────
    var made = function (icon, text) {
        return kit.tag('li', 'd-flex align-items-center gap-2', _sdT('List Item'), [
            kit.icon(icon, 'text-primary'),
            kit.h('span', text)
        ]);
    };
    var buildStudio = function () {
        // When the next project can start: a card on the page's own body
        // colours, so it follows the palette and dark mode.
        var slot = fx(kit.div('pg-portfolio-slot p-3 bg-body text-body border shadow', _sdT('Next Opening'), [
            kit.div('d-flex align-items-center gap-2 mb-1', _sdT('Title'), [
                kit.icon('bi-calendar-check', 'text-primary'),
                kit.h('h2', _sdT('Next opening'), 'h6 fw-bold mb-0')
            ]),
            kit.p(_sdT('A new project can start in three weeks.'), 'small mb-1'),
            kit.p(_sdT('Two places left this quarter'), 'small text-body-secondary mb-0')
        ]), { effect: 'fade', trigger: 'load', duration: 600, delay: 600 });

        return kit.tag('section', 'py-5 overflow-hidden', _sdT('Portfolio Hero'), [
            kit.createNode('container', { fluid: false, cssClass: 'py-lg-4' }, [
                kit.row(_sdT('Hero Row'), [
                    kit.col(_sdT('Hero Text'), [
                        fx(kit.div('', _sdT('Body'), [
                            kit.p(_sdT('Independent web designer'), 'small text-uppercase fw-semibold text-primary mb-2'),
                            kit.h('h1', _sdT('Websites that look as good as your work'), 'display-4 fw-bold mb-4'),
                            kit.p(_sdT('I design and build websites and online shops for small companies, from the first sketch to the launch, and look after them afterwards.'), 'lead text-body-secondary mb-4'),
                            kit.div('d-flex flex-wrap gap-2 mb-4', _sdT('Buttons'), [
                                kit.btn(_sdT('See my work'), 'primary', 'lg'),
                                kit.btn(_sdT('Start a Project'), 'outline-secondary', 'lg')
                            ]),
                            kit.tag('ul', 'list-unstyled d-flex flex-wrap column-gap-4 row-gap-2 small mb-0', _sdT('What I Make'), [
                                made('bi-window', _sdT('Company sites')),
                                made('bi-bag', _sdT('Online shops')),
                                made('bi-vector-pen', _sdT('Brand identities'))
                            ])
                        ]), { effect: 'slide-up', trigger: 'load', duration: 800 })
                    ], '6'),
                    kit.col(_sdT('Hero Picture'), [
                        kit.div('pg-portfolio-stage ms-lg-4', _sdT('Picture Stack'), [
                            fx(browser('portfolio-site', _sdT('northwind-bakery.com'), _sdT('The home page of a bakery\'s website in a browser window'), _sdT('Browser Window')),
                                { effect: 'fade', trigger: 'load', duration: 700, delay: 200 }),
                            fx(kit.div('pg-portfolio-phone ratio', _sdT('Phone'), [
                                kit.img('portfolio-phone', 360, 640, _sdT('The same website on a phone'), 'object-fit-cover')
                            ]), { effect: 'slide-up', trigger: 'load', duration: 700, delay: 400 }),
                            slot
                        ])
                    ], '6')
                ], 'align-items-center g-4 g-lg-5')
            ])
        ]);
    };

    // ── Case study ──────────────────────────────────────────────────────
    // A part of the story: what it is and what happened.
    var phase = function (name, text) {
        return kit.tag('li', '', name, [
            kit.h('h3', name, 'h6 fw-bold mb-1'),
            kit.p(text, 'small text-body-secondary mb-0')
        ]);
    };
    // A figure the project moved: the value above its name.
    var result = function (value, name) {
        return kit.div('', name, [
            kit.tag('dt', '', _sdT('Term'), [kit.h('span', name)]),
            kit.tag('dd', '', _sdT('Value'), [kit.h('span', value)])
        ]);
    };
    var delivered = function (text) {
        return kit.h('span', text, 'badge bg-body text-body border fw-normal');
    };
    var buildCase = function () {
        return kit.section('py-5 bg-body-tertiary', _sdT('Portfolio (Case Study)'), [
            fx(kit.div('col-lg-8 mb-5', _sdT('Section Header'), [
                kit.p(_sdT('Case study'), 'small text-uppercase fw-semibold text-body-secondary mb-2'),
                kit.h('h2', _sdT('Northwind Bakery: a new site and orders online'), 'h2 fw-bold mb-2'),
                kit.p(_sdT('A family bakery with three shops took orders by phone only. Six weeks later its customers order cakes and bread for collection on the website.'), 'lead text-body-secondary mb-0')
            ]), { effect: 'fade', trigger: 'view', duration: 700 }),
            kit.row(_sdT('Case Row'), [
                kit.col(_sdT('Case Picture'), [
                    fx(browser('portfolio-case', _sdT('northwind-bakery.com/order'), _sdT('The order page of the bakery\'s new website'), _sdT('Browser Window')),
                        { effect: 'slide-up', trigger: 'view', duration: 800 }),
                    kit.div('d-flex flex-wrap gap-2 mt-3', _sdT('Deliverables'), [
                        delivered(_sdT('Web design')),
                        delivered(_sdT('Website build')),
                        delivered(_sdT('Online orders')),
                        delivered(_sdT('Photography direction'))
                    ])
                ], '7'),
                kit.col(_sdT('Case Story'), [
                    fx(kit.tag('ol', 'pg-portfolio-phases mb-4', _sdT('Story'), [
                        phase(_sdT('Challenge'), _sdT('Half the calls were orders taken by hand at the busiest hour, and the old site did not work on a phone.')),
                        phase(_sdT('The approach'), _sdT('Two days in the shops, then a site built around the order: choose, pick a shop and a time, pay at collection.')),
                        phase(_sdT('Result'), _sdT('Orders come in at night and on Sundays, and the phone is free for the customers in the shop.'))
                    ]), { effect: 'slide-up', trigger: 'view', stagger: 120 }),
                    kit.tag('dl', 'pg-portfolio-results mb-4', _sdT('Results'), [
                        result(_sdT('+64%'), _sdT('Orders')),
                        result(_sdT('1.1 s'), _sdT('Page load time')),
                        result(_sdT('98'), _sdT('Accessibility score'))
                    ]),
                    kit.div('d-flex flex-wrap align-items-center gap-3', _sdT('Links'), [
                        kit.link(_sdT('Read the case study'), '#', 'btn btn-primary px-4', _sdT('Case Study Link')),
                        kit.link(_sdT('All work'), '#', 'link-body-emphasis fw-semibold', _sdT('Work Link'))
                    ])
                ], '5')
            ], 'g-4 g-lg-5 align-items-center')
        ]);
    };

    return {
        prefix: 'portfolio-',
        group: { title: _sdT('Portfolio'), icon: 'bi-vector-pen' },
        items: [
            { label: _sdT('Portfolio: Studio Hero'), type: 'component', icon: 'bi-window-stack', extra: { componentType: 'portfolio-studio' },
              desc: _sdT('A large headline and two buttons beside a website shown in a browser window and on a phone, with a card saying when the next project can start.') },
            { label: _sdT('Portfolio: Case Study'),  type: 'component', icon: 'bi-journal-richtext', extra: { componentType: 'portfolio-case' },
              desc: _sdT('One project beside its website in a browser window: the challenge, the approach and the result as numbered steps, the figures it moved and what was delivered.') }
        ],
        build: function (ctype) {
            if (ctype === 'portfolio-studio') return buildStudio();
            if (ctype === 'portfolio-case') return buildCase();
            return null;
        },
        css: _SD_BLOCK_CSS,
        needs: _SD_BLOCK_CSS_NEEDS
    };
});
