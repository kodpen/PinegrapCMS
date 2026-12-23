/**
 * Pinegrap - Enterprise Website Platform
 *
 * Cafe block family: the sections a café's, a coffee bar's or a roaster's
 * site needs that the general palette lacks. The counter hero (the welcome
 * beside a picture of the café, with what is on the counter today written
 * on a dark board: the coffee, the soup and the cake of the day, each with
 * its price, and today's hours) and the brew guide (the ways the bar makes
 * coffee, each with its recipe: dose, water, time and grind, and how full
 * the cup tastes). The menu, this season's coffee, the catering packages,
 * the stamp card, the events, the cafés, the guests' words and the
 * questions are general blocks (Menu, Catering, Loyalty, Events,
 * Locations, Social Proof, FAQ).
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
        // A picture frame taller than wide, on Bootstrap's ratio box.
        'pg-cafe-tall':   '.pg-cafe-tall { --bs-aspect-ratio: 120%; }',
        // Today's board: under the picture on a phone, hung over its lower
        // corner from 992 px up; a dashed rule between its lines, drawn in
        // the board's own border colour.
        'pg-cafe-board':  '.pg-cafe-board { position: relative; margin-top: 1rem; border-radius: var(--bs-border-radius-lg); } ' +
                          '.pg-cafe-board li + li { border-top: 1px dashed var(--bs-border-color); } ' +
                          '@media (min-width: 992px) { .pg-cafe-board { position: absolute; left: -2.5rem; bottom: 2rem; margin-top: 0; width: 19rem; } }',
        // Prices and times that line up and never break.
        'pg-cafe-figure': '.pg-cafe-figure { font-variant-numeric: tabular-nums; white-space: nowrap; }',
        // A brewing method's card: its recipe as a two by two grid of
        // facts, and the body of the cup as five dots.
        'pg-cafe-brew':   '.pg-cafe-brew { height: 100%; border: 1px solid var(--bs-border-color); border-radius: var(--bs-border-radius-lg); background: var(--bs-body-bg); } ' +
                          '.pg-cafe-brew .pg-cafe-method { display: inline-flex; align-items: center; justify-content: center; width: 3rem; height: 3rem; border-radius: 50%; font-size: 1.35rem; background: var(--bs-primary-bg-subtle); color: var(--bs-primary-text-emphasis); } ' +
                          '.pg-cafe-brew .pg-cafe-recipe { display: grid; grid-template-columns: 1fr 1fr; gap: .75rem 1rem; margin: 0; padding: 1rem 0; border-top: 1px solid var(--bs-border-color); border-bottom: 1px solid var(--bs-border-color); } ' +
                          '.pg-cafe-brew .pg-cafe-recipe dt { font-size: .75em; font-weight: 600; text-transform: uppercase; color: var(--bs-secondary-color); } ' +
                          '.pg-cafe-brew .pg-cafe-recipe dd { margin: 0; font-weight: 600; color: var(--bs-emphasis-color); font-variant-numeric: tabular-nums; } ' +
                          '.pg-cafe-brew .pg-cafe-body { display: inline-flex; gap: .3rem; } ' +
                          '.pg-cafe-brew .pg-cafe-dot { width: .7rem; height: .7rem; border-radius: 50%; border: 2px solid var(--bs-primary); } ' +
                          '.pg-cafe-brew .pg-cafe-dot.pg-cafe-on { background: var(--bs-primary); }'
    };

    var _SD_BLOCK_CSS_NEEDS = {
        'cafe-counter': ['pg-cafe-tall', 'pg-cafe-board', 'pg-cafe-figure'],
        'cafe-brew':    ['pg-cafe-brew']
    };

    // An interaction the operator can change or remove in the Interactions
    // section; pg_fx keeps the node still under reduced motion.
    var fx = function (node, spec) {
        node.props._fx = spec;
        return node;
    };

    // The small line above a title, in the body's second colour: the bare
    // primary is too faint for small text on a dark page without a palette.
    var eyebrow = function (text) {
        return kit.p(text, 'small text-uppercase fw-semibold text-body-secondary mb-2');
    };

    // ── Counter hero ────────────────────────────────────────────────────
    // A line of today's board: what it is, its name and its price.
    var today = function (icon, kind, name, price) {
        return kit.tag('li', 'd-flex align-items-center gap-3 py-2', name, [
            kit.icon(icon, 'fs-5 flex-shrink-0'),
            kit.div('flex-grow-1', _sdT('Text'), [
                kit.h('span', kind, 'd-block small text-body-secondary'),
                kit.h('span', name, 'd-block fw-semibold')
            ]),
            kit.h('span', price, 'pg-cafe-figure fw-bold')
        ]);
    };
    var buildCounter = function () {
        // The board is a dark card in every palette: the palette's own dark
        // colours under data-bs-theme="dark", never a fixed black.
        var board = fx(kit.div('pg-cafe-board p-4 bg-body text-body border shadow', _sdT('Today\'s Board'), [
            kit.div('d-flex align-items-center gap-2 mb-2', _sdT('Title'), [
                kit.icon('bi-cup-hot', 'text-primary'),
                kit.h('h2', _sdT('Today at the counter'), 'h6 fw-bold mb-0')
            ]),
            kit.tag('ul', 'list-unstyled mb-3', _sdT('Today\'s Choices'), [
                today('bi-cup-straw', _sdT('Filter of the day'), _sdT('Ethiopia Guji, washed'), _sdT('$4.20')),
                today('bi-egg-fried', _sdT('Soup of the day'), _sdT('Roasted tomato and basil'), _sdT('$7.50')),
                today('bi-cake2', _sdT('Cake of the day'), _sdT('Carrot cake with walnuts'), _sdT('$5.80'))
            ]),
            kit.div('d-flex align-items-center gap-2 small', _sdT('Hours'), [
                kit.icon('bi-clock'),
                kit.h('span', _sdT('Open today 7:30 to 19:00'), 'pg-cafe-figure')
            ])
        ], [{ name: 'data-bs-theme', value: 'dark' }]), { effect: 'fade', trigger: 'load', duration: 600, delay: 400 });

        return kit.tag('section', 'py-5 overflow-hidden', _sdT('Cafe Hero'), [
            kit.createNode('container', { fluid: false, cssClass: 'py-lg-4' }, [
                kit.row(_sdT('Hero Row'), [
                    kit.col(_sdT('Hero Text'), [
                        fx(kit.div('', _sdT('Body'), [
                            eyebrow(_sdT('Roasted in our own roastery')),
                            kit.h('h1', _sdT('Good coffee, slow mornings and a table for everyone'), 'display-4 fw-bold mb-4'),
                            kit.p(_sdT('Coffee we roast every Monday, breakfast and lunch from our own kitchen, and a seat by the window. Come in, or book a table.'), 'lead text-body-secondary mb-4'),
                            kit.div('d-flex flex-wrap gap-2 mb-4', _sdT('Buttons'), [
                                kit.btn(_sdT('See the Menu'), 'primary', 'lg'),
                                kit.btn(_sdT('Book a Table'), 'outline-secondary', 'lg')
                            ]),
                            kit.tag('ul', 'list-unstyled d-flex flex-wrap column-gap-4 row-gap-2 small mb-0', _sdT('Benefits'), [
                                kit.tag('li', 'd-flex align-items-center gap-2', _sdT('List Item'), [kit.icon('bi-egg-fried', 'text-primary'), kit.h('span', _sdT('Breakfast until noon'))]),
                                kit.tag('li', 'd-flex align-items-center gap-2', _sdT('List Item'), [kit.icon('bi-leaf', 'text-primary'), kit.h('span', _sdT('Vegan choices every day'))]),
                                kit.tag('li', 'd-flex align-items-center gap-2', _sdT('List Item'), [kit.icon('bi-wifi', 'text-primary'), kit.h('span', _sdT('Wi-Fi and sockets at every table'))])
                            ])
                        ]), { effect: 'slide-up', trigger: 'load', duration: 800 })
                    ], '6'),
                    kit.col(_sdT('Hero Picture'), [
                        kit.div('position-relative ms-lg-5', _sdT('Picture Stack'), [
                            kit.div('ratio pg-cafe-tall rounded-4 overflow-hidden bg-body-tertiary shadow-sm', _sdT('Picture Frame'), [
                                kit.img('cafe-counter', 800, 960, _sdT('Coffee being poured at the counter of the café'), 'object-fit-cover')
                            ]),
                            board
                        ])
                    ], '6')
                ], 'align-items-center g-4 g-lg-5')
            ])
        ]);
    };

    // ── Brew guide ──────────────────────────────────────────────────────
    // A fact of the recipe: its name and its value.
    var fact = function (name, value) {
        return kit.div('', name, [
            kit.tag('dt', '', _sdT('Term'), [kit.h('span', name)]),
            kit.tag('dd', '', _sdT('Value'), [kit.h('span', value)])
        ]);
    };
    // How full the cup tastes: five dots, `body` of them filled, read out
    // as words.
    var body = function (level, words) {
        var dots = [];
        for (var i = 1; i <= 5; i++) {
            dots.push(kit.tag('span', 'pg-cafe-dot' + (i <= level ? ' pg-cafe-on' : ''), _sdT('Dot')));
        }
        return kit.div('d-flex align-items-center justify-content-between gap-2 small mt-3', _sdT('Body'), [
            kit.h('span', _sdT('Body'), 'text-body-secondary'),
            kit.tag('span', 'pg-cafe-body', _sdT('Body Scale'), dots, [
                { name: 'role', value: 'img' },
                { name: 'aria-label', value: words }
            ])
        ]);
    };
    // A way of brewing: its icon, name, a line, the recipe and the body.
    var method = function (icon, name, lead, facts, level, words) {
        return kit.col(name, [
            kit.div('pg-cafe-brew d-flex flex-column p-4', name, [
                kit.tag('span', 'pg-cafe-method mb-3', _sdT('Icon'), [kit.icon(icon)]),
                kit.h('h3', name, 'h5 fw-bold mb-2'),
                kit.p(lead, 'text-body-secondary mb-3'),
                kit.tag('dl', 'pg-cafe-recipe mt-auto', _sdT('Recipe'), [
                    fact(_sdT('Dose'), facts[0]),
                    fact(_sdT('Water'), facts[1]),
                    fact(_sdT('Brew time'), facts[2]),
                    fact(_sdT('Grind'), facts[3])
                ]),
                body(level, words)
            ])
        ], '3', '6');
    };
    var buildBrew = function () {
        var cards = [
            method('bi-cup-hot', _sdT('Espresso'), _sdT('Short and thick, the base of every milk drink at the bar.'),
                [_sdT('18 g'), _sdT('36 g'), _sdT('28 s'), _sdT('Finely ground')], 5, _sdT('Body: 5 of 5')),
            method('bi-funnel', _sdT('Pour-over'), _sdT('Poured by hand through a paper filter: clear, light and fruity.'),
                [_sdT('15 g'), _sdT('250 ml'), _sdT('3 min'), _sdT('Medium grind')], 2, _sdT('Body: 2 of 5')),
            method('bi-filter-circle', _sdT('AeroPress'), _sdT('Pressed through a small filter: round, sweet and quick.'),
                [_sdT('17 g'), _sdT('220 ml'), _sdT('2 min'), _sdT('Medium-fine grind')], 3, _sdT('Body: 3 of 5')),
            method('bi-snow', _sdT('Cold Brew'), _sdT('Steeped overnight in cold water: smooth, low in acid, served over ice.'),
                [_sdT('100 g'), _sdT('1 l'), _sdT('16 h'), _sdT('Coarse grind')], 4, _sdT('Body: 4 of 5'))
        ];
        return kit.section('py-5 bg-body-tertiary', _sdT('Cafe (Brew Guide)'), [
            fx(kit.div('text-center col-lg-8 mx-auto mb-5', _sdT('Section Header'), [
                kit.p(_sdT('At the bar'), 'small text-uppercase fw-semibold text-body-secondary mb-2'),
                kit.h('h2', _sdT('Four ways we brew your coffee'), 'h2 fw-bold mb-2'),
                kit.p(_sdT('The same beans taste different in every one. Here is how the bar makes each, so you can choose, or try it at home.'), 'lead text-body-secondary mb-0')
            ]), { effect: 'fade', trigger: 'view', duration: 700 }),
            fx(kit.row(_sdT('Methods'), cards, 'g-4'), { effect: 'slide-up', trigger: 'view', stagger: 120 }),
            kit.div('d-flex flex-wrap align-items-center justify-content-center gap-3 mt-4', _sdT('Note'), [
                kit.p(_sdT('Every coffee on the menu can be brewed any of these ways.'), 'small text-body-secondary mb-0'),
                kit.link(_sdT('See the coffee menu'), '#', 'btn btn-primary px-4', _sdT('Menu Link'))
            ])
        ]);
    };

    return {
        prefix: 'cafe-',
        group: { title: _sdT('Cafe'), icon: 'bi-cup-hot' },
        items: [
            { label: _sdT('Cafe: Counter Hero'), type: 'component', icon: 'bi-cup-hot',   extra: { componentType: 'cafe-counter' },
              desc: _sdT('A large headline and two buttons beside a tall picture of the café, with today\'s coffee, soup and cake and their prices on a dark board.') },
            { label: _sdT('Cafe: Brew Guide'),   type: 'component', icon: 'bi-funnel',    extra: { componentType: 'cafe-brew' },
              desc: _sdT('Four ways of brewing coffee as cards, each with its dose, water, time and grind, and how full the cup tastes as five dots.') }
        ],
        build: function (ctype) {
            if (ctype === 'cafe-counter') return buildCounter();
            if (ctype === 'cafe-brew') return buildBrew();
            return null;
        },
        css: _SD_BLOCK_CSS,
        needs: _SD_BLOCK_CSS_NEEDS
    };
});
