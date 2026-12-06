/**
 * Pinegrap - Enterprise Website Platform
 *
 * Theatre block family (prefix theatre-): the sections of a theatre's site
 * the palette lacks. Curtain up (the production on stage now: its title,
 * credits, length and age guidance and two buttons, beside the stage drawn
 * in its frame, its drapes drawing back as the page opens, and tonight's running
 * order: doors, curtain up, the interval, curtain down), the season
 * playbill (the productions of the season one under another as on a
 * printed bill: poster, number, genre, title, credits, run, stage and
 * whether it is playing or coming), the seat plan (the house drawn from the
 * stage back, its price bands in tints of the theme's colour, beside the
 * bands' names, views and prices) and the cast and creatives (a programme
 * page: who plays whom and who made the show, each name after a dotted
 * leader, with a note from the director). Opening hours, spaces to hire,
 * friends tiers, the team and audiences' words are general blocks (Hours &
 * Locations, Pricing, Team, Social Proof). Motion comes from the nodes'
 * interactions (props._fx, played by pg_fx.src.js, which honours reduced
 * motion).
 *
 * Registered with StyleDesigner.registerBlockFamily() and bundled after the
 * designer core (pg_designer_js_sources()); see
 * docs/memory/designer/designer-blocks-theatre.md.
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
        // The stage in its frame: a picture of the scene under a pelmet, a
        // drape on each side in the theme's colour folded by a gradient of
        // the page's own colour, a row of footlights along the front. The
        // frame clips the drapes, which draw back to the sides as the scene
        // is revealed when the page opens (their interactions).
        'pg-theatre-stage':   '.pg-theatre-stage { position: relative; overflow: hidden; border-radius: var(--bs-border-radius-lg) var(--bs-border-radius-lg) 0 0; ' +
                              'background-color: var(--bs-secondary-bg); box-shadow: 0 0 0 1px var(--bs-border-color), var(--bs-box-shadow-lg); } ' +
                              '.pg-theatre-stage img { display: block; width: 100%; aspect-ratio: 4 / 3; object-fit: cover; } ' +
                              '.pg-theatre-stage .pg-theatre-pelmet { position: absolute; z-index: 2; inset: 0 0 auto 0; height: 12%; background-color: var(--bs-primary); ' +
                              'border-bottom: 3px solid var(--bs-emphasis-color); } ' +
                              '.pg-theatre-stage .pg-theatre-drape { position: absolute; z-index: 1; top: 0; bottom: 0; width: 18%; background-color: var(--bs-primary); ' +
                              'background-image: repeating-linear-gradient(90deg, transparent 0 .9rem, var(--bs-primary-border-subtle) .9rem 1.4rem, transparent 1.4rem 2.2rem); } ' +
                              '@supports (color: color-mix(in srgb, red 50%, blue)) { .pg-theatre-stage .pg-theatre-drape { ' +
                              'background-image: repeating-linear-gradient(90deg, transparent 0 .9rem, color-mix(in srgb, var(--bs-body-bg) 28%, transparent) .9rem 1.4rem, transparent 1.4rem 2.2rem); } } ' +
                              '.pg-theatre-stage .pg-theatre-drape-start { left: 0; border-bottom-right-radius: 70% 12%; } ' +
                              '.pg-theatre-stage .pg-theatre-drape-end { right: 0; border-bottom-left-radius: 70% 12%; } ' +
                              '.pg-theatre-lights { display: flex; justify-content: space-evenly; padding: .6rem 1rem; border-radius: 0 0 var(--bs-border-radius-lg) var(--bs-border-radius-lg); ' +
                              'background-color: var(--bs-tertiary-bg); box-shadow: 0 0 0 1px var(--bs-border-color); } ' +
                              '.pg-theatre-lights .pg-theatre-lamp { width: .6rem; aspect-ratio: 1 / 1; border-radius: 50%; background-color: var(--bs-warning); ' +
                              'box-shadow: 0 -.35rem .9rem .15rem var(--bs-warning-border-subtle); }',
        // Tonight's running order: each moment's time in a narrow column in
        // the heading face, on hairlines under a rule in the theme's colour.
        // The times are in the body's strongest colour, readable on a dark
        // band with any palette.
        'pg-theatre-running': '.pg-theatre-running { margin: 0; padding: 0; list-style: none; border-top: 2px solid var(--bs-primary); } ' +
                              '.pg-theatre-running li { display: grid; grid-template-columns: 4rem minmax(0, 1fr); gap: 1rem; align-items: baseline; padding: .6rem 0; ' +
                              'border-bottom: 1px solid var(--bs-border-color); } ' +
                              '.pg-theatre-running time { font-family: var(--pg-font-heading, inherit); font-size: 1.25rem; font-weight: 700; ' +
                              'font-variant-numeric: tabular-nums; color: var(--bs-emphasis-color); }',
        // The season playbill: a production a line, its poster at the
        // printed bill's ratio, its number large in the heading face.
        'pg-theatre-bill':    '.pg-theatre-bill { margin: 0; padding: 0; list-style: none; } ' +
                              '.pg-theatre-bill .pg-theatre-play { border-top: 1px solid var(--bs-border-color); } ' +
                              '.pg-theatre-bill .pg-theatre-poster { display: block; width: 100%; aspect-ratio: 2 / 3; object-fit: cover; border-radius: var(--bs-border-radius); ' +
                              'box-shadow: var(--bs-box-shadow-sm); } ' +
                              '.pg-theatre-bill .pg-theatre-no { font-family: var(--pg-font-heading, inherit); font-size: clamp(2rem, 5vw, 3.5rem); font-weight: 700; line-height: 1; ' +
                              'font-variant-numeric: tabular-nums; color: var(--bs-secondary-color); }',
        // The seat plan: the stage's edge as an arc, then a line of seats a
        // row, each row a little wider than the one in front. The seats are
        // drawn by a repeating radial gradient, one node a row; the band's
        // colour is a tint of the theme's colour (the legend beside the
        // plan names each band in words).
        'pg-theatre-plan':    '.pg-theatre-plan { display: flex; flex-direction: column; align-items: center; gap: .4rem; } ' +
                              '.pg-theatre-plan .pg-theatre-edge { width: 70%; padding: .5rem 0 .9rem; border-radius: 0 0 50% 50% / 0 0 100% 100%; ' +
                              'background-color: var(--bs-secondary-bg); border: 1px solid var(--bs-border-color); border-top: 0; text-align: center; } ' +
                              '.pg-theatre-plan .pg-theatre-tier { display: flex; flex-direction: column; align-items: center; gap: .35rem; width: 100%; margin-top: .9rem; } ' +
                              '.pg-theatre-plan .pg-theatre-seats { --pg-seat: var(--bs-primary); height: .9rem; max-width: 100%; ' +
                              'background: radial-gradient(circle at 50% 55%, var(--pg-seat) 0 .32rem, transparent .36rem) 0 0 / .95rem .9rem repeat-x; } ' +
                              '.pg-theatre-plan .pg-theatre-seats-w1 { width: 9.5rem; } .pg-theatre-plan .pg-theatre-seats-w2 { width: 11.4rem; } ' +
                              '.pg-theatre-plan .pg-theatre-seats-w3 { width: 13.3rem; } .pg-theatre-plan .pg-theatre-seats-w4 { width: 15.2rem; } ' +
                              '.pg-theatre-plan .pg-theatre-seats-w5 { width: 17.1rem; } .pg-theatre-plan .pg-theatre-seats-w6 { width: 19rem; }',
        // The price bands, shared by the plan's rows and the legend's
        // swatches: the theme's colour, then two lighter mixes of it with
        // the page's colour where the browser mixes colours (the subtle
        // border and the second surface where it does not).
        'pg-theatre-band':    '.pg-theatre-band, .pg-theatre-band-1 { --pg-seat: var(--bs-primary); } ' +
                              '.pg-theatre-band-2 { --pg-seat: var(--bs-primary-border-subtle); } ' +
                              '.pg-theatre-band-3 { --pg-seat: var(--bs-secondary-color); } ' +
                              '@supports (color: color-mix(in srgb, red 50%, blue)) { .pg-theatre-band-2 { --pg-seat: color-mix(in srgb, var(--bs-primary) 60%, var(--bs-body-bg)); } ' +
                              '.pg-theatre-band-3 { --pg-seat: color-mix(in srgb, var(--bs-primary) 32%, var(--bs-body-bg)); } } ' +
                              '.pg-theatre-swatch { display: inline-block; flex-shrink: 0; width: 1rem; aspect-ratio: 1 / 1; border-radius: 50%; background-color: var(--pg-seat); ' +
                              'box-shadow: 0 0 0 1px var(--bs-border-color); }',
        // The cast and creatives: each part or role, then a dotted leader,
        // then the name, as on a printed programme.
        'pg-theatre-credits': '.pg-theatre-credits { margin: 0; } ' +
                              '.pg-theatre-credits .pg-theatre-credit { display: flex; align-items: baseline; gap: .5rem; padding: .45rem 0; } ' +
                              '.pg-theatre-credits dt { display: flex; flex: 1 1 auto; align-items: baseline; min-width: 0; font-weight: 400; color: var(--bs-secondary-color); } ' +
                              '.pg-theatre-credits dt::after { content: ""; flex: 1 1 1.5rem; margin-left: .5rem; border-bottom: 2px dotted var(--bs-border-color); } ' +
                              '.pg-theatre-credits dd { margin: 0; font-weight: 600; text-align: right; color: var(--bs-emphasis-color); }',
        // The secondary button's focus ring, in the body's strongest colour:
        // a button without a colour variant has no ring colour of its own,
        // so the keyboard focus would not show.
        'pg-theatre-second':  '.pg-theatre-second { --bs-btn-focus-shadow-rgb: var(--bs-emphasis-color-rgb); }'
    };

    var _SD_BLOCK_CSS_NEEDS = {
        'theatre-curtain': ['pg-display-xl', 'pg-theatre-stage', 'pg-theatre-running', 'pg-theatre-second'],
        'theatre-season':  ['pg-theatre-bill', 'pg-theatre-second'],
        'theatre-seats':   ['pg-theatre-plan', 'pg-theatre-band', 'pg-theatre-second'],
        'theatre-cast':    ['pg-theatre-credits', 'pg-theatre-second']
    };

    // An interaction the operator can change or remove in the Interactions
    // section; pg_fx keeps the node still under reduced motion.
    var fx = function (node, spec) {
        node.props._fx = spec;
        return node;
    };
    var hidden = [{ name: 'aria-hidden', value: 'true' }];

    // The small spaced line above a title, in the body's second colour:
    // small text in the theme's colour is under 4.5:1 on a dark band or a
    // tinted surface with several of the theatre's palettes. Icons keep the
    // theme's colour, as a graphic needs 3:1.
    var eyebrow = function (text, cls) {
        return kit.p(text, 'small text-uppercase fw-semibold text-body-secondary ' + (cls || 'mb-2'));
    };
    // A secondary button: the body's text colour and a border, readable in
    // both modes, with its own focus ring (pg-theatre-second).
    var second = function (text, name, size) {
        return kit.link(text, '#', 'btn ' + (size ? size + ' ' : '') + 'border px-4 link-body-emphasis pg-theatre-second', name);
    };
    // A fact: an icon and its words.
    var fact = function (icon, text) {
        return kit.tag('li', 'd-flex align-items-center gap-2', text, [
            kit.icon(icon, 'text-primary-emphasis flex-shrink-0'),
            kit.h('span', text)
        ]);
    };

    // ── Curtain up ──────────────────────────────────────────────────────
    // A moment of tonight's performance: when, and what happens.
    var moment = function (time, text) {
        return kit.tag('li', '', text, [
            kit.time(time, time, '', _sdT('Time')),
            kit.p(text, 'mb-0')
        ]);
    };
    var buildCurtain = function () {
        var words = fx(kit.div('', _sdT('Hero Text'), [
            eyebrow(_sdT('Now Playing'), 'mb-3'),
            kit.h('h1', _sdT('The Lighthouse Keeper'), 'pg-display-xl mb-3'),
            kit.p(_sdT('Written by Elif Tan, directed by Kerem Aksoy'), 'fs-5 text-body-emphasis mb-3'),
            kit.p(_sdT('On a storm-bound island a keeper and his daughter wait for a ship that never comes. A new play about the people we keep the light on for.'), 'lead text-body-secondary mb-4'),
            kit.tag('ul', 'list-unstyled d-flex flex-wrap gap-3 gap-lg-4 small mb-4', _sdT('Details'), [
                fact('bi-clock', _sdT('2 hours 20 minutes, with one interval')),
                fact('bi-person-check', _sdT('Ages 12 and over')),
                fact('bi-geo-alt', _sdT('The Main House'))
            ]),
            kit.div('d-flex flex-wrap gap-2', _sdT('Buttons'), [
                kit.link(_sdT('Book Tickets'), '#', 'btn btn-primary btn-lg px-4', _sdT('Booking Link')),
                second(_sdT('About the Production'), _sdT('Production Link'), 'btn-lg')
            ])
        ]), { effect: 'slide-up', trigger: 'load', duration: 800 });

        var lamps = [];
        for (var n = 0; n < 9; n++) lamps.push(kit.tag('span', 'pg-theatre-lamp', _sdT('Lamp'), []));
        var stage = fx(kit.tag('figure', 'm-0', _sdT('Theatre Stage'), [
            kit.div('pg-theatre-stage', _sdT('Stage Frame'), [
                fx(kit.img('theatre-stage', 1200, 900, _sdT('The keeper and his daughter on the lighthouse stairs, lit by a single lamp'), ''),
                    { effect: 'reveal', trigger: 'load', duration: 1200, delay: 300, easing: 'ease-in-out' }),
                kit.div('pg-theatre-pelmet', _sdT('Pelmet'), [], hidden),
                fx(kit.div('pg-theatre-drape pg-theatre-drape-start', _sdT('Left Drape'), [], hidden),
                    { effect: 'slide-left', trigger: 'load', duration: 1400, delay: 300, distance: 160, easing: 'ease-in-out' }),
                fx(kit.div('pg-theatre-drape pg-theatre-drape-end', _sdT('Right Drape'), [], hidden),
                    { effect: 'slide-right', trigger: 'load', duration: 1400, delay: 300, distance: 160, easing: 'ease-in-out' })
            ]),
            kit.div('pg-theatre-lights', _sdT('Footlights'), lamps, hidden)
        ]), { effect: 'fade', trigger: 'load', duration: 600 });

        var tonight = fx(kit.div('mt-4', _sdT('Tonight'), [
            kit.h('h2', _sdT('Tonight'), 'h6 text-uppercase fw-bold mb-2'),
            kit.tag('ol', 'pg-theatre-running', _sdT('Running Order'), [
                moment('18:45', _sdT('Doors open and the bars serve')),
                moment('19:30', _sdT('Curtain up')),
                moment('20:40', _sdT('A twenty-minute interval')),
                moment('21:50', _sdT('Curtain down'))
            ])
        ]), { effect: 'fade', trigger: 'load', duration: 800, delay: 900 });

        return kit.tag('section', 'py-5 bg-body text-body overflow-hidden', _sdT('Theatre (Curtain Up)'), [
            kit.createNode('container', { fluid: false, cssClass: 'py-lg-5' }, [
                kit.row(_sdT('Hero Row'), [
                    kit.col(_sdT('Hero Text'), [words], '6'),
                    kit.col(_sdT('Theatre Stage'), [stage, tonight], '6')
                ], 'g-lg-5 align-items-center')
            ])
        ], [{ name: 'data-bs-theme', value: 'dark' }]);
    };

    // ── Season playbill ─────────────────────────────────────────────────
    // A production of the season: its poster, its number on the bill, its
    // genre, title, credits, run and stage, whether it plays now or is
    // coming, and a link to its dates.
    var play = function (no, seed, alt, genreIcon, genre, title, credits, run, stage, state, stateIcon) {
        return kit.tag('li', 'pg-theatre-play py-4', title, [
            kit.row(_sdT('Row'), [
                kit.createNode('col', { xs: '4', sm: '3', md: '', lg: '2', xl: '', xxl: '', offsetXs: '', offsetMd: '', order: '', cssClass: '', customName: _sdT('Poster') }, [
                    kit.img(seed, 400, 600, alt, 'pg-theatre-poster')
                ]),
                kit.createNode('col', { xs: '8', sm: '9', md: '', lg: '10', xl: '', xxl: '', offsetXs: '', offsetMd: '', order: '', cssClass: '', customName: _sdT('Text') }, [
                    kit.div('d-flex flex-column flex-lg-row gap-3 gap-lg-4', _sdT('The Production'), [
                        kit.p(no, 'pg-theatre-no mb-0'),
                        kit.div('flex-grow-1', _sdT('Text'), [
                            kit.h('h3', title, 'h2 mb-1'),
                            kit.p(credits, 'text-body-secondary mb-3'),
                            kit.tag('ul', 'list-unstyled d-flex flex-wrap gap-3 small mb-0', _sdT('Details'), [
                                fact(genreIcon, genre),
                                fact('bi-calendar3', run),
                                fact('bi-geo-alt', stage)
                            ])
                        ]),
                        kit.div('d-flex flex-column align-items-lg-end gap-3 flex-shrink-0', _sdT('Tickets'), [
                            kit.div('badge rounded-pill border bg-body text-body-emphasis fw-semibold d-inline-flex align-items-center gap-2 px-3 py-2 align-self-start align-self-lg-end', state, [
                                kit.icon(stateIcon, 'text-primary-emphasis'),
                                kit.h('span', state)
                            ]),
                            second(_sdT('Dates and Tickets'), _sdT('Production Link'), 'btn-sm')
                        ])
                    ])
                ])
            ], 'g-3 g-lg-4 align-items-start')
        ]);
    };
    var buildSeason = function () {
        var bill = fx(kit.tag('ol', 'pg-theatre-bill', _sdT('Productions'), [
            play('01', 'theatre-lighthouse', _sdT('The lighthouse lamp burning over a dark sea'), 'bi-mask', _sdT('Drama'),
                _sdT('The Lighthouse Keeper'), _sdT('Written by Elif Tan, directed by Kerem Aksoy'), _sdT('Until the end of spring'), _sdT('The Main House'),
                _sdT('Now Playing'), 'bi-play-circle'),
            play('02', 'theatre-honey', _sdT('Two bakers throwing flour at each other across a street'), 'bi-music-note-beamed', _sdT('Musicals'),
                _sdT('Salt and Honey'), _sdT('Music and words by Defne Ay, directed by Laura Grant'), _sdT('All summer long'), _sdT('The Main House'),
                _sdT('Now Playing'), 'bi-play-circle'),
            play('03', 'theatre-neighbours', _sdT('Four actors leaning out of windows over a washing line'), 'bi-emoji-laughing', _sdT('Comedy'),
                _sdT('A Comedy of Neighbours'), _sdT('Written by Sam Porter, directed by Elif Tan'), _sdT('For six weeks only'), _sdT('The Studio'),
                _sdT('Now Playing'), 'bi-play-circle'),
            play('04', 'theatre-swans', _sdT('Dancers in white on a frozen lake under blue light'), 'bi-person-arms-up', _sdT('Dance'),
                _sdT('Winter Swans'), _sdT('Choreographed by Mina Ward for a visiting company'), _sdT('Opens in the autumn'), _sdT('The Main House'),
                _sdT('Coming to the Stage'), 'bi-hourglass-split')
        ]), { effect: 'slide-up', trigger: 'view', duration: 700, stagger: 120 });
        return kit.section('py-5 bg-body-tertiary', _sdT('Theatre (Season Playbill)'), [
            kit.div('d-flex flex-column flex-md-row align-items-md-end justify-content-between gap-3 mb-4', _sdT('Section Header'), [
                kit.div('', _sdT('Text'), [
                    eyebrow(_sdT('The Season')),
                    kit.h('h2', _sdT('On our stages this season'), 'display-5 mb-2'),
                    kit.p(_sdT('New plays, musicals, dance and family shows on two stages in the heart of the city'), 'lead text-body-secondary mb-0')
                ]),
                second(_sdT('See the whole season'), _sdT('Season Link'), '')
            ]),
            bill
        ]);
    };

    // ── Seat plan ───────────────────────────────────────────────────────
    // The bands' classes and the rows' widths, each written whole.
    var bands = ['pg-theatre-band pg-theatre-band-1', 'pg-theatre-band pg-theatre-band-2', 'pg-theatre-band pg-theatre-band-3'];
    var widths = ['pg-theatre-seats-w1', 'pg-theatre-seats-w2', 'pg-theatre-seats-w3', 'pg-theatre-seats-w4', 'pg-theatre-seats-w5', 'pg-theatre-seats-w6'];
    // A row of seats in a price band; its width gives its number of seats.
    var seats = function (band, width) {
        return kit.div('pg-theatre-seats ' + bands[band - 1] + ' ' + widths[width - 1], _sdT('Seat Row'), []);
    };
    // A level of the house: its rows from the front back.
    var tier = function (name, band, sizes) {
        var rows = [];
        for (var i = 0; i < sizes.length; i++) rows.push(seats(band, sizes[i]));
        return kit.div('pg-theatre-tier', name, rows);
    };
    // A band of the legend: its colour, name, view and price a seat.
    var band = function (no, title, view, amount) {
        return kit.tag('li', 'd-flex gap-3 py-3 border-bottom', title, [
            kit.tag('span', 'pg-theatre-swatch ' + bands[no - 1] + ' mt-1', _sdT('Colour'), [], hidden),
            kit.div('flex-grow-1', _sdT('Text'), [
                kit.h('h3', title, 'h5 mb-1'),
                kit.p(view, 'small text-body-secondary mb-0')
            ]),
            kit.tag('p', 'text-nowrap mb-0', _sdT('Price'), [
                kit.h('span', amount, 'fs-4 fw-semibold text-body-emphasis'),
                kit.h('span', _sdT('a seat'), 'small text-body-secondary ms-1')
            ])
        ]);
    };
    var buildSeats = function () {
        var words = fx(kit.div('', _sdT('Text'), [
            eyebrow(_sdT('Tickets')),
            kit.h('h2', _sdT('Choose where you sit'), 'display-6 mb-3'),
            kit.p(_sdT('Three levels, one stage in full view. Every price is for one seat at any performance.'), 'lead text-body-secondary mb-3'),
            kit.tag('ul', 'list-unstyled mb-4', _sdT('Price Bands'), [
                band(1, _sdT('Stalls'), _sdT('Close to the stage, with step-free seats at the end of the rows'), '$45'),
                band(2, _sdT('Dress Circle'), _sdT('The whole stage in view, the best place to see a dance'), '$38'),
                band(3, _sdT('Upper Circle'), _sdT('High above the stage at the lowest price'), '$20')
            ]),
            kit.div('d-flex align-items-start gap-2 small text-body-secondary mb-4', _sdT('Access'), [
                kit.icon('bi-universal-access', 'text-primary-emphasis fs-5 flex-shrink-0'),
                kit.p(_sdT('Step-free entrance, lifts to every level and wheelchair spaces in the stalls and circle.'), 'mb-0')
            ]),
            kit.div('d-flex flex-wrap gap-2', _sdT('Buttons'), [
                kit.link(_sdT('Book Tickets'), '#', 'btn btn-primary px-4', _sdT('Booking Link')),
                second(_sdT('Concessions and Under 26'), _sdT('Concessions Link'), '')
            ])
        ]), { effect: 'slide-up', trigger: 'view', duration: 700 });
        var plan = fx(kit.div('pg-theatre-plan p-3 p-md-4 rounded-4 border bg-body', _sdT('Seat Plan'), [
            kit.div('pg-theatre-edge', _sdT('Theatre Stage'), [
                kit.p(_sdT('The stage'), 'small text-uppercase fw-semibold text-body-emphasis mb-0')
            ]),
            tier(_sdT('Stalls'), 1, [1, 2, 3, 4, 5]),
            tier(_sdT('Dress Circle'), 2, [5, 6, 6]),
            tier(_sdT('Upper Circle'), 3, [6, 6])
        ], hidden), { effect: 'fade', trigger: 'view', duration: 600, delay: 150, stagger: 150 });
        return kit.section('py-5', _sdT('Theatre (Seat Plan)'), [
            kit.row(_sdT('Row'), [
                kit.col(_sdT('Text'), [words], '5'),
                kit.col(_sdT('Seat Plan'), [plan], '7')
            ], 'g-4 g-lg-5 align-items-center')
        ]);
    };

    // ── Cast and creatives ──────────────────────────────────────────────
    // A credit: the part or role, a dotted leader, the name.
    var credit = function (role, name) {
        return kit.div('pg-theatre-credit', role, [
            kit.tag('dt', '', _sdT('Role'), [kit.h('span', role)]),
            kit.tag('dd', '', _sdT('Name'), [kit.h('span', name)])
        ]);
    };
    var buildCast = function () {
        var note = fx(kit.tag('figure', 'border-start border-3 border-primary ps-4 mb-0', _sdT('Note'), [
            kit.tag('blockquote', 'blockquote mb-3', _sdT('Quote'), [
                kit.p(_sdT('We made this play for everyone who has waited up for someone. Keep a light on for them tonight.'), 'fs-4 fst-italic text-body-emphasis mb-0')
            ]),
            kit.tag('figcaption', 'small text-body-secondary', _sdT('Caption'), [
                kit.h('span', _sdT('Kerem Aksoy'), 'fw-semibold text-body-emphasis'),
                kit.h('span', _sdT('Artistic Director'), 'd-block')
            ])
        ]), { effect: 'fade', trigger: 'view', duration: 800 });
        return kit.section('py-5', _sdT('Theatre (Cast and Creatives)'), [
            kit.div('mb-5', _sdT('Section Header'), [
                eyebrow(_sdT('The Production')),
                kit.h('h2', _sdT('Cast and Creatives'), 'display-5 mb-0')
            ]),
            kit.row(_sdT('Row'), [
                kit.col(_sdT('Cast'), [fx(kit.div('', _sdT('Cast'), [
                    kit.h('h3', _sdT('Cast'), 'h6 text-uppercase fw-bold mb-3'),
                    kit.tag('dl', 'pg-theatre-credits', _sdT('Credits'), [
                        credit(_sdT('The Keeper'), _sdT('Can Yıldız')),
                        credit(_sdT('His Daughter'), _sdT('Ada Kaya')),
                        credit(_sdT('The Stranger'), _sdT('Mert Uçar')),
                        credit(_sdT('Live Music'), _sdT('The Harbour Trio'))
                    ])
                ]), { effect: 'slide-up', trigger: 'view', duration: 700, stagger: 100 })], '4', '6'),
                kit.col(_sdT('Creative Team'), [fx(kit.div('', _sdT('Creative Team'), [
                    kit.h('h3', _sdT('Creative Team'), 'h6 text-uppercase fw-bold mb-3'),
                    kit.tag('dl', 'pg-theatre-credits', _sdT('Credits'), [
                        credit(_sdT('Writer'), _sdT('Elif Tan')),
                        credit(_sdT('Directed by'), _sdT('Kerem Aksoy')),
                        credit(_sdT('Designer'), _sdT('Nehir Su')),
                        credit(_sdT('Lighting'), _sdT('Ozan Kılıç')),
                        credit(_sdT('Sound'), _sdT('Arda Bulut'))
                    ])
                ]), { effect: 'slide-up', trigger: 'view', duration: 700, delay: 150 })], '4', '6'),
                kit.col(_sdT('Note'), [
                    note,
                    kit.div('d-flex flex-wrap gap-2 mt-4', _sdT('Buttons'), [
                        kit.link(_sdT('Book Tickets'), '#', 'btn btn-primary px-4', _sdT('Booking Link')),
                        second(_sdT('Buy a Programme'), _sdT('Programme Link'), '')
                    ])
                ], '4')
            ], 'g-4 g-lg-5')
        ]);
    };

    return {
        prefix: 'theatre-',
        group: { title: _sdT('Theatre'), icon: 'bi-ticket-perforated' },
        items: [
            { label: _sdT('Theatre: Curtain Up'),          type: 'component', icon: 'bi-mask',            extra: { componentType: 'theatre-curtain' },
              desc: _sdT('A dark band with the production on now, its credits and length, beside a stage whose drapes draw back and tonight\'s running order.') },
            { label: _sdT('Theatre: Season Playbill'),     type: 'component', icon: 'bi-list-ol',         extra: { componentType: 'theatre-season' },
              desc: _sdT('The season\'s productions as a printed bill: poster, number, title, credits, run, stage and whether it plays now or is coming.') },
            { label: _sdT('Theatre: Seat Plan'),           type: 'component', icon: 'bi-grid-3x3-gap',    extra: { componentType: 'theatre-seats' },
              desc: _sdT('The house drawn from the stage back in price bands of the theme\'s colour, beside each band\'s view and price a seat.') },
            { label: _sdT('Theatre: Cast and Creatives'),  type: 'component', icon: 'bi-people',          extra: { componentType: 'theatre-cast' },
              desc: _sdT('A programme page: who plays whom and who made the show, each name after a dotted leader, with a note from the director.') }
        ],
        build: function (ctype) {
            if (ctype === 'theatre-curtain') return buildCurtain();
            if (ctype === 'theatre-season') return buildSeason();
            if (ctype === 'theatre-seats') return buildSeats();
            if (ctype === 'theatre-cast') return buildCast();
            return null;
        },
        css: _SD_BLOCK_CSS,
        needs: _SD_BLOCK_CSS_NEEDS
    };
});
