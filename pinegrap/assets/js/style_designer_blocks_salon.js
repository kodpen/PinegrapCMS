/**
 * Pinegrap - Enterprise Website Platform
 *
 * The visual designer's Salon blocks (prefix salon-): the sections of a
 * beauty or hair salon's site the palette lacks. A hero whose picture
 * carries who is in the studio today, each stylist with the next free
 * chair; a treatment timeline, a signature treatment's two hours in the
 * chair laid out minute by minute, each stage as wide as the time it
 * takes; and an aftercare table, how long each treatment lasts, when to
 * come back and the care at home, beside the way to book the next visit
 * before leaving. The menu of services, the packages, the team, the
 * lookbook, booking steps, the loyalty card and the clients' words are
 * placed with general blocks. Motion comes from the nodes' interactions
 * (props._fx, played by pg_fx.src.js, which honours reduced motion).
 *
 * Registered with StyleDesigner.registerBlockFamily() and bundled after the
 * designer core (pg_designer_js_sources()); see
 * docs/memory/designer/designer-blocks-salon.md.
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
        // A portrait frame, taller than wide, on Bootstrap's ratio box.
        'pg-salon-tall':      '.pg-salon-tall { --bs-aspect-ratio: 125%; }',
        // Who is in today: under the picture on a phone, floating over its
        // lower corner from 992 px up.
        'pg-salon-float':     '.pg-salon-float { position: relative; margin-top: 1rem; } ' +
                              '@media (min-width: 992px) { .pg-salon-float { position: absolute; left: -2rem; bottom: 2rem; margin-top: 0; width: 20rem; } }',
        // A stylist's portrait: a round of one size.
        'pg-salon-avatar':    '.pg-salon-avatar { width: 3rem; height: 3rem; object-fit: cover; flex-shrink: 0; }',
        // A stage's share of the treatment's time: a bar as wide as its
        // column.
        'pg-salon-seg':       '.pg-salon-seg { height: 0.5rem; }',
        // Times that line up and never break.
        'pg-salon-figure':    '.pg-salon-figure { font-variant-numeric: tabular-nums; white-space: nowrap; }'
    };

    var _SD_BLOCK_CSS_NEEDS = {
        'salon-hero':      ['pg-salon-tall', 'pg-salon-float', 'pg-salon-avatar', 'pg-salon-figure'],
        'salon-ritual':    ['pg-salon-seg', 'pg-salon-figure'],
        'salon-aftercare': ['pg-salon-figure']
    };

    // A node with an interaction (props._fx, designer-interactions.md).
    var fx = function (node, effect) {
        node.props._fx = effect;
        return node;
    };
    // The small line above a title, in the body's second colour: the bare
    // primary is too faint for small text on a dark page without a palette.
    var eyebrow = function (text) {
        return kit.h('span', text, 'd-block mb-3 small fw-semibold text-uppercase text-body-secondary');
    };
    // A line with an icon in front.
    var fact = function (icon, text) {
        return kit.tag('li', 'd-flex align-items-start gap-2', _sdT('List Item'), [
            kit.icon(icon, 'text-primary'),
            kit.h('span', text)
        ]);
    };
    // A table cell; a head cell names its scope.
    var cell = function (tag, kids, cls, scope) {
        var attrs = scope ? [{ name: 'scope', value: scope }] : null;
        return kit.tag(tag, cls || '', tag === 'th' ? _sdT('Header Cell') : _sdT('Cell'), kids, attrs);
    };

    return {
        prefix: 'salon-',
        group: { title: _sdT('Salon'), icon: 'bi-scissors' },
        items: [
            { label: _sdT('Salon: In Today Hero'),         type: 'component', icon: 'bi-person-badge', extra: { componentType: 'salon-hero' },
              desc: _sdT('A large headline and the booking buttons beside a tall picture, with the stylists in the studio today and each one\'s next free time.') },
            { label: _sdT('Salon: Treatment Timeline'),    type: 'component', icon: 'bi-hourglass',    extra: { componentType: 'salon-ritual' },
              desc: _sdT('A signature treatment\'s time in the chair, stage by stage, each as wide as the minutes it takes, with its price and a booking button.') },
            { label: _sdT('Salon: Aftercare & Rebooking'), type: 'component', icon: 'bi-arrow-repeat', extra: { componentType: 'salon-aftercare' },
              desc: _sdT('How long each treatment lasts, when to come back and the care at home, beside the way to book the next visit before leaving.') }
        ],
        build: function (ctype) {

            // Salon: In Today Hero — the words and buttons rise on load.
            // Beside them a tall picture of the studio, and over its corner
            // the stylists in today fade in one after another, each with
            // the next free time as a booking link.
            if (ctype === 'salon-hero') {
                var _shStylist = function (seed, name, craft, time) {
                    return kit.tag('li', 'd-flex align-items-center gap-3', name, [
                        kit.img(seed, 120, 120, name, 'pg-salon-avatar rounded-circle'),
                        kit.div('flex-grow-1', _sdT('Text'), [
                            kit.h('h3', name, 'h6 fw-bold mb-0'),
                            kit.p(craft, 'small text-body-secondary mb-0')
                        ]),
                        kit.link(time, '#', 'pg-salon-figure small link-body-emphasis fw-semibold', _sdT('Booking Link'))
                    ]);
                };
                return kit.tag('section', 'py-5 overflow-hidden', _sdT('Salon Hero'), [
                    kit.createNode('container', { fluid: false, cssClass: 'py-lg-4' }, [
                        kit.row(_sdT('Hero Row'), [
                            kit.col(_sdT('Hero Text'), [
                                fx(kit.div('', _sdT('Body'), [
                                    eyebrow(_sdT('Hair · Nails · Skin · Make-up')),
                                    kit.h('h1', _sdT('Feel like yourself, only more so'), 'display-4 fw-bold mb-4'),
                                    kit.p(_sdT('A calm studio and a small team who listen first. Choose your treatment and your stylist, and we keep the chair for you.'), 'lead text-body-secondary mb-4'),
                                    kit.div('d-flex flex-wrap gap-2 mb-4', _sdT('Buttons'), [
                                        kit.btn(_sdT('Book a Chair'), 'primary', 'lg'),
                                        kit.btn(_sdT('See the Treatments'), 'secondary', 'lg')
                                    ]),
                                    kit.div('d-flex align-items-center gap-2 small', _sdT('Rating'), [
                                        kit.icon('bi-star-fill', 'text-primary'),
                                        kit.h('span', _sdT('4.9 from 320 client reviews'), 'text-body-secondary')
                                    ])
                                ]), { effect: 'slide-up', trigger: 'load', duration: 800 })
                            ], '6'),
                            kit.col(_sdT('Hero Picture'), [
                                kit.div('position-relative ms-lg-5', _sdT('Picture Stack'), [
                                    kit.div('ratio pg-salon-tall rounded-4 overflow-hidden bg-body-tertiary shadow-sm', _sdT('Picture Frame'), [
                                        kit.img('salon-hero', 800, 1000, _sdT('A stylist finishing a client\'s blow-dry by the window'), 'object-fit-cover')
                                    ]),
                                    kit.div('pg-salon-float p-3 rounded-4 bg-body shadow', _sdT('In Today'), [
                                        kit.div('d-flex align-items-center gap-2 mb-3', _sdT('Title'), [
                                            kit.icon('bi-scissors', 'text-primary'),
                                            kit.h('h2', _sdT('In the studio today'), 'h6 fw-bold mb-0')
                                        ]),
                                        fx(kit.tag('ul', 'list-unstyled d-grid gap-3 mb-0', _sdT('Stylists'), [
                                            _shStylist('salon-selin', 'Selin', _sdT('Colour and balayage'), _sdT('Free at 14:30')),
                                            _shStylist('salon-deniz', 'Deniz', _sdT('Cuts and curls'), _sdT('Free at 16:00')),
                                            _shStylist('salon-leyla', 'Leyla', _sdT('Nails and make-up'), _sdT('Free at 17:15'))
                                        ]), { effect: 'fade', trigger: 'load', duration: 600, delay: 500, stagger: 120 })
                                    ])
                                ])
                            ], '6')
                        ], 'align-items-center g-4 g-lg-5')
                    ])
                ]);
            }

            // Salon: Treatment Timeline — the words fade in on view. Under
            // them a signature treatment's stages side by side from 992 px
            // up, each column as wide as its share of the two hours (one
            // column of twelve is ten minutes), rising one after another;
            // on a phone they stack in order. The longest stage's bar wears
            // the palette's primary, the others its soft tint.
            if (ctype === 'salon-ritual') {
                var _srStage = function (cols, minutes, name, text, main) {
                    return kit.col(name, [
                        kit.div('h-100', _sdT('Stage'), [
                            kit.div('pg-salon-seg rounded-pill mb-3 ' + (main ? 'text-bg-primary' : 'bg-primary-subtle'), _sdT('Time Bar')),
                            kit.p(minutes, 'pg-salon-figure small fw-semibold text-body-secondary mb-1'),
                            kit.h('h3', name, 'h6 fw-bold mb-1'),
                            kit.p(text, 'small text-body-secondary mb-0')
                        ])
                    ], String(cols), '6');
                };
                return kit.section('py-5', _sdT('Salon Treatment Timeline'), [
                    fx(kit.div('mb-5', _sdT('Section Header'), [
                        kit.row(_sdT('Header Row'), [
                            kit.col(_sdT('Header Text'), [
                                eyebrow(_sdT('Signature treatment')),
                                kit.h('h2', _sdT('Two hours in the chair, stage by stage'), 'display-6 fw-bold mb-3'),
                                kit.p(_sdT('Balayage with a gloss and a finish, as it happens on the day. Nothing is rushed, and you see the colour before it goes on.'), 'lead text-body-secondary mb-0')
                            ], '7'),
                            kit.col(_sdT('Header Facts'), [
                                kit.div('d-flex flex-wrap gap-3 small', _sdT('Facts'), [
                                    kit.div('d-flex align-items-center gap-1', _sdT('Duration'), [ kit.icon('bi-clock', 'text-primary'), kit.h('span', _sdT('About 2 hours'), 'pg-salon-figure') ]),
                                    kit.div('d-flex align-items-center gap-1', _sdT('Price'), [ kit.icon('bi-tag', 'text-primary'), kit.h('span', _sdT('From $180'), 'pg-salon-figure fw-semibold') ])
                                ]),
                                kit.btn(_sdT('Book Balayage & Gloss'), 'primary', '')
                            ], '5', '', '', 'd-flex flex-column align-items-lg-end gap-2')
                        ], 'align-items-end g-4')
                    ]), { effect: 'fade', trigger: 'view', duration: 700 }),
                    fx(kit.row(_sdT('Stages'), [
                        _srStage(2, _sdT('20 min'), _sdT('Consultation'), _sdT('Your hair, your photos and the shade, chosen together.')),
                        _srStage(2, _sdT('20 min'), _sdT('Sectioning'), _sdT('Fine sections, painted where the sun would lighten them.')),
                        _srStage(4, _sdT('40 min'), _sdT('Colour'), _sdT('The lightener develops while you rest, with tea and a magazine.'), true),
                        _srStage(2, _sdT('20 min'), _sdT('Wash & gloss'), _sdT('A gloss evens the tone, then a head massage at the basin.')),
                        _srStage(2, _sdT('20 min'), _sdT('Cut & finish'), _sdT('A tidy of the ends and a blow-dry to take home.'))
                    ], 'g-4 g-lg-3'), { effect: 'slide-up', trigger: 'view', duration: 600, delay: 200, stagger: 120, distance: 20 }),
                    kit.tag('ul', 'list-unstyled d-flex flex-wrap gap-3 gap-lg-4 small mt-5 mb-0 pt-4 border-top', _sdT('Good to Know'), [
                        fact('bi-droplet-half', _sdT('A patch test at least 48 hours before a first colour')),
                        fact('bi-camera', _sdT('Bring photos of looks you like')),
                        fact('bi-cup-hot', _sdT('Tea, coffee and fresh juice while you wait'))
                    ])
                ]);
            }

            // Salon: Aftercare & Rebooking — the words fade in on view. A
            // table gives each treatment, how long it lasts, when to come
            // back and the care at home, the rows appearing one after
            // another; beside it a card asks to book the next visit before
            // leaving.
            if (ctype === 'salon-aftercare') {
                var _saRow = function (name, lasts, back, care) {
                    return kit.tag('tr', '', name, [
                        cell('th', [ kit.h('span', name) ], 'fw-semibold text-nowrap', 'row'),
                        cell('td', [ kit.h('span', lasts) ], 'pg-salon-figure'),
                        cell('td', [ kit.h('span', back) ], 'pg-salon-figure fw-semibold text-body-emphasis'),
                        cell('td', [ kit.h('span', care) ], 'small text-body-secondary')
                    ]);
                };
                var table = kit.tag('table', 'table align-middle mb-0', _sdT('Aftercare Table'), [
                    kit.tag('caption', 'visually-hidden', _sdT('Table Caption'), [ kit.h('span', _sdT('How long each treatment lasts and when to come back')) ]),
                    kit.tag('thead', '', _sdT('Table Head'), [
                        kit.tag('tr', '', _sdT('Head Row'), [
                            cell('th', [ kit.h('span', _sdT('Treatment')) ], '', 'col'),
                            cell('th', [ kit.h('span', _sdT('Lasts')) ], 'text-nowrap', 'col'),
                            cell('th', [ kit.h('span', _sdT('Come back')) ], 'text-nowrap', 'col'),
                            cell('th', [ kit.h('span', _sdT('At home')) ], 'text-nowrap', 'col')
                        ])
                    ]),
                    fx(kit.tag('tbody', '', _sdT('Table Body'), [
                        _saRow(_sdT('Cut & finish'), _sdT('6–8 weeks'), _sdT('Every 6 weeks'), _sdT('A heat spray before every blow-dry.')),
                        _saRow(_sdT('All-over colour'), _sdT('6–8 weeks'), _sdT('Every 6–8 weeks'), _sdT('Colour-safe shampoo and cool water.')),
                        _saRow(_sdT('Balayage'), _sdT('3–4 months'), _sdT('A gloss every 8 weeks'), _sdT('A purple shampoo once a week.')),
                        _saRow(_sdT('Gel manicure'), _sdT('2–3 weeks'), _sdT('Every 3 weeks'), _sdT('Cuticle oil every evening.')),
                        _saRow(_sdT('Lash lift & tint'), _sdT('6–8 weeks'), _sdT('Every 8 weeks'), _sdT('No water or steam for the first day.'))
                    ]), { effect: 'fade', trigger: 'view', duration: 500, stagger: 90 })
                ]);
                return kit.section('py-5', _sdT('Salon Aftercare'), [
                    fx(kit.div('mb-4', _sdT('Section Header'), [
                        eyebrow(_sdT('Aftercare')),
                        kit.h('h2', _sdT('Keep the look for longer'), 'display-6 fw-bold mb-2'),
                        kit.p(_sdT('How long each treatment lasts, when it is time to come back, and the one thing to do at home.'), 'lead text-body-secondary mb-0')
                    ]), { effect: 'fade', trigger: 'view', duration: 700 }),
                    kit.row(_sdT('Row'), [
                        kit.col(_sdT('Aftercare Chart'), [
                            kit.div('table-responsive position-relative rounded-4 border bg-body p-2 p-md-3', _sdT('Table Wrap'), [ table ], kit.region(_sdT('How long each treatment lasts')))
                        ], '8'),
                        kit.col(_sdT('Rebooking'), [
                            kit.div('card h-100 border-0 rounded-4 bg-primary-subtle text-primary-emphasis', _sdT('Rebooking Card'), [
                                kit.div('card-body d-flex flex-column p-4', _sdT('Card Body'), [
                                    kit.icon('bi-calendar2-heart', 'fs-2 mb-3'),
                                    kit.h('h3', _sdT('Book your next visit before you leave'), 'h5 fw-bold mb-3'),
                                    kit.tag('ul', 'list-unstyled d-grid gap-2 small mb-4', _sdT('Reasons'), [
                                        kit.tag('li', 'd-flex align-items-start gap-2', _sdT('List Item'), [ kit.icon('bi-check2'), kit.h('span', _sdT('The same stylist and your favourite time')) ]),
                                        kit.tag('li', 'd-flex align-items-start gap-2', _sdT('List Item'), [ kit.icon('bi-check2'), kit.h('span', _sdT('A reminder by e-mail a week before')) ]),
                                        kit.tag('li', 'd-flex align-items-start gap-2', _sdT('List Item'), [ kit.icon('bi-check2'), kit.h('span', _sdT('Change it any time under your booking')) ])
                                    ]),
                                    kit.div('mt-auto', _sdT('Button Wrap'), [ kit.btn(_sdT('Book Your Next Visit'), 'primary', '') ])
                                ])
                            ])
                        ], '4')
                    ], 'g-4')
                ]);
            }

            return null;
        },
        css: _SD_BLOCK_CSS,
        needs: _SD_BLOCK_CSS_NEEDS
    };
});
