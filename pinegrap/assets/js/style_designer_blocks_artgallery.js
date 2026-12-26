/**
 * Pinegrap - Enterprise Website Platform
 *
 * The visual designer's Art Gallery blocks (prefix artgallery-): the
 * sections of a gallery's site the palette lacks. The hang (works on the
 * wall in a row at their own sizes, each in a thin frame with its wall
 * label: artist, title, medium and size, and whether it is still
 * available, the red dot of the art trade), the artist roster (the
 * artists a gallery represents as a typographic list, a work of each
 * shown beside the name under the pointer or keyboard focus) and the
 * private view invitation (the printed card of an opening night: the
 * exhibition, its artist, the evening, how long it runs and where). The
 * exhibitions and the works themselves stay collection lists; figures,
 * advisory, collectors' words and questions are general blocks. The
 * prefix is not gallery-: the core Creative group already owns it.
 * Motion comes from the nodes' interactions (props._fx, played by
 * pg_fx.src.js, which honours reduced motion).
 *
 * Registered with StyleDesigner.registerBlockFamily() and bundled after the
 * designer core (pg_designer_js_sources()); see
 * docs/memory/designer/designer-blocks-gallery.md.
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
        // The hang: the works side by side at their own widths, tops on one
        // line, scrolling sideways inside the band when they do not fit; a
        // large work is wider, a small one narrower, none wider than most
        // of a phone screen.
        'pg-ag-wall':   '.pg-ag-wall { display: flex; align-items: flex-start; gap: 2.5rem; margin: 0; padding: .5rem .25rem 1.5rem; list-style: none; overflow-x: auto; scroll-snap-type: x proximity; } ' +
                        '.pg-ag-wall .pg-ag-work { flex: 0 0 auto; width: 15rem; max-width: 78vw; margin: 0; scroll-snap-align: start; } ' +
                        '.pg-ag-wall .pg-ag-large { width: 23rem; } ' +
                        '.pg-ag-wall .pg-ag-small { width: 11rem; } ' +
                        '.pg-ag-wall .pg-ag-canvas { padding: .625rem; border: 1px solid var(--bs-border-color); background-color: var(--bs-body-bg); box-shadow: var(--bs-box-shadow-sm); } ' +
                        '.pg-ag-wall .pg-ag-canvas img { display: block; width: 100%; height: auto; }',
        // The wall label under a work: small, even type.
        'pg-ag-label':  '.pg-ag-label { margin-top: .875rem; font-size: .8125rem; line-height: 1.45; letter-spacing: .01em; }',
        // A work's state as a dot in the theme's colour of that state; the
        // word beside it says it.
        'pg-ag-dot':    '.pg-ag-dot { display: inline-block; flex: 0 0 auto; width: .5rem; height: .5rem; border-radius: 50%; background-color: currentColor; }',
        // The roster: one artist a line between hairlines, the name large.
        // From lg up the line is name, medium and studio, and a picture of
        // a work that shows while the pointer or keyboard focus is on the
        // line (its place is kept, so nothing moves); below lg the picture
        // is left out.
        'pg-ag-roster': '.pg-ag-roster { margin: 0; padding: 0; list-style: none; border-top: 1px solid var(--bs-border-color); } ' +
                        '.pg-ag-roster .pg-ag-artist { padding: 1.25rem 0; border-bottom: 1px solid var(--bs-border-color); } ' +
                        '.pg-ag-roster .pg-ag-peek { display: none; } ' +
                        '@media (min-width: 992px) { .pg-ag-roster .pg-ag-artist { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 15rem) 5.5rem; align-items: center; gap: 1.5rem; } ' +
                        '.pg-ag-roster .pg-ag-peek { display: block; width: 5.5rem; aspect-ratio: 1 / 1; object-fit: cover; visibility: hidden; } ' +
                        '.pg-ag-roster .pg-ag-artist:hover .pg-ag-peek, .pg-ag-roster .pg-ag-artist:focus-within .pg-ag-peek { visibility: visible; } }',
        // The invitation: a card of paper on the band, its words centred.
        'pg-ag-card':   '.pg-ag-card { max-width: 42rem; margin-inline: auto; padding: 3rem 1.5rem; border: 1px solid var(--bs-border-color); ' +
                        'background-color: var(--bs-body-bg); color: var(--bs-body-color); box-shadow: var(--bs-box-shadow); text-align: center; } ' +
                        '@media (min-width: 768px) { .pg-ag-card { padding: 4rem 3.5rem; } } ' +
                        '.pg-ag-card .pg-ag-spaced { letter-spacing: .2em; }'
    };

    var _SD_BLOCK_CSS_NEEDS = {
        'artgallery-wall':       ['pg-ag-wall', 'pg-ag-label', 'pg-ag-dot'],
        'artgallery-roster':     ['pg-ag-roster'],
        'artgallery-invitation': ['pg-ag-card']
    };

    // A node with an interaction (props._fx, designer-interactions.md).
    var fx = function (node, effect) {
        node.props._fx = effect;
        return node;
    };
    // The dot is decoration: the word beside it says the state.
    var hidden = [{ name: 'aria-hidden', value: 'true' }];
    // The spaced capitals over a title. Small primary text keeps its
    // contrast on the body only, so it takes the secondary text colour.
    var eyebrow = function (text, cls) {
        return kit.h('span', text, 'd-block small fw-semibold text-uppercase text-body-secondary ' + (cls || 'mb-2'));
    };

    // ── Hang ────────────────────────────────────────────────────────────
    // A picture's own size, so its frame keeps its height while it loads.
    var sized = function (img, w, h) {
        img.props.width = String(w);
        img.props.height = String(h);
        return img;
    };
    // A state's dot colour: Available green, Reserved amber, Sold red.
    var dots = { available: 'text-success', reserved: 'text-warning', sold: 'text-danger' };
    // A work on the wall: the picture in its frame, then the wall label;
    // a work that is not sold has an enquiry link that names it.
    var work = function (size, seed, w, h, alt, artist, title, medium, state, stateText) {
        var status = [
            kit.tag('span', 'pg-ag-dot ' + dots[state], _sdT('Dot'), [], hidden),
            kit.h('span', stateText)
        ];
        if (state !== 'sold') {
            status.push(kit.createNode('semantic', { tag: 'a', cssClass: 'link-body-emphasis ms-auto', href: '#', target: '', text: _sdT('Enquire'), customName: _sdT('Enquiry Link'),
                _attrs: [{ name: 'aria-label', value: _sdT('Enquire about {var}', title) }] }));
        }
        return kit.tag('li', 'pg-ag-work' + (size ? ' pg-ag-' + size : ''), title, [
            kit.tag('figure', 'm-0', _sdT('Work (of art)', null, 'Work'), [
                kit.div('pg-ag-canvas', _sdT('Frame'), [
                    sized(kit.img(seed, w, h, alt, 'w-100'), w, h)
                ]),
                kit.tag('figcaption', 'pg-ag-label', _sdT('Wall Label'), [
                    kit.h('span', artist, 'd-block fw-semibold'),
                    kit.h('span', title, 'd-block fst-italic'),
                    kit.h('span', medium, 'd-block text-body-secondary'),
                    kit.div('d-flex align-items-center gap-2 mt-2', _sdT('Availability (of a work)', null, 'Availability'), status)
                ])
            ])
        ]);
    };

    // ── Artist roster ───────────────────────────────────────────────────
    // An artist: the name as a link over the whole line, the medium and
    // where the studio is, and a work's picture (decoration: the name says
    // where the link goes).
    var artist = function (name, medium, based, seed) {
        return kit.tag('li', 'pg-ag-artist position-relative', name, [
            kit.tag('h3', 'display-6 mb-1 mb-lg-0', name, [
                kit.createNode('semantic', { tag: 'a', cssClass: 'link-body-emphasis text-decoration-none stretched-link', href: '#', target: '', text: name, customName: _sdT('Artist Link') })
            ]),
            kit.div('small', _sdT('Details'), [
                kit.h('span', medium, 'd-block fw-semibold'),
                kit.h('span', based, 'd-block text-body-secondary')
            ]),
            kit.img(seed, 240, 240, '', 'pg-ag-peek')
        ]);
    };

    // ── Private view invitation ─────────────────────────────────────────
    // One fact of the evening: its label over the words.
    var fact = function (label, text) {
        return kit.div('col', label, [
            kit.h('dt', label, 'small fw-semibold text-uppercase text-body-secondary mb-1'),
            kit.tag('dd', 'mb-0', _sdT('Value'), [kit.h('span', text, 'fw-semibold')])
        ]);
    };

    return {
        prefix: 'artgallery-',
        group: { title: _sdT('Art Gallery'), icon: 'bi-easel2' },
        items: [
            { label: _sdT('Art Gallery: Hang'),                type: 'component', icon: 'bi-easel2',          extra: { componentType: 'artgallery-wall' },
              desc: _sdT('Works hung side by side at their own sizes, each in a thin frame with its wall label and a dot that says whether it is still available.') },
            { label: _sdT('Art Gallery: Artist Roster'),       type: 'component', icon: 'bi-person-lines-fill', extra: { componentType: 'artgallery-roster' },
              desc: _sdT('The artists a gallery represents as large names with their medium and studio, a work of each beside the name under the pointer.') },
            { label: _sdT('Art Gallery: Private View Invitation'), type: 'component', icon: 'bi-envelope-open', extra: { componentType: 'artgallery-invitation' },
              desc: _sdT('A printed invitation card to an opening night: the exhibition and its artist, the evening, how long it runs, where, and two buttons.') }
        ],
        build: function (ctype) {

            // Art Gallery: Hang — the header fades in; the works rise into
            // place one after another, as if hung in turn.
            if (ctype === 'artgallery-wall') {
                return kit.tag('section', 'py-5 overflow-hidden', _sdT('Art Gallery Hang'), [
                    kit.createNode('container', { fluid: false, cssClass: '' }, [
                        fx(kit.div('d-md-flex align-items-end justify-content-between gap-4 mb-4', _sdT('Section Header'), [
                            kit.div('', _sdT('Text'), [
                                eyebrow(_sdT('In the rooms')),
                                kit.h('h2', _sdT('On the walls now'), 'display-6 mb-2'),
                                kit.p(_sdT('Every work with its wall label, and whether it is still available.'), 'text-body-secondary mb-3 mb-md-0')
                            ]),
                            kit.link(_sdT('Browse the Works'), '#', 'btn btn-secondary rounded-0 px-4 flex-shrink-0', _sdT('Works Link'))
                        ]), { effect: 'fade', trigger: 'view', duration: 700 }),
                        fx(kit.tag('ul', 'pg-ag-wall', _sdT('Works'), [
                            work('large', 'artgallery-table', 1200, 960, _sdT('A large painting of a café table after closing time'),
                                _sdT('Lena Varga'), _sdT('The Last Table'), _sdT('Oil on linen') + ', 120 × 150 cm', 'available', _sdT('Available (work for sale)', null, 'Available')),
                            work('', 'artgallery-window', 800, 1000, _sdT('A painting of an empty chair turned to a window'),
                                _sdT('Lena Varga'), _sdT('Window Seat'), _sdT('Oil on linen') + ', 90 × 70 cm', 'reserved', _sdT('Reserved')),
                            work('small', 'artgallery-gate', 600, 800, _sdT('A small forged steel sculpture shaped like a gate'),
                                _sdT('Tomás Reyes'), _sdT('Small Gate'), _sdT('Forged steel') + ', 48 × 30 × 12 cm', 'sold', _sdT('Sold (work)', null, 'Sold')),
                            work('', 'artgallery-vessel', 900, 900, _sdT('A wood-fired stoneware vessel with an ash glaze'),
                                _sdT('Mira Novak'), _sdT('Ash Vessel'), _sdT('Wood-fired stoneware') + ', 38 × 26 cm', 'available', _sdT('Available (work for sale)', null, 'Available')),
                            work('', 'artgallery-river', 1000, 800, _sdT('An ink drawing of a river layered with cut paper'),
                                _sdT('Deniz Aksoy'), _sdT('River Map'), _sdT('Ink and cut paper on handmade paper') + ', 70 × 100 cm', 'available', _sdT('Available (work for sale)', null, 'Available'))
                        ], kit.region(_sdT('Works on the walls'))), { effect: 'slide-up', trigger: 'view', stagger: 120 })
                    ])
                ]);
            }

            // Art Gallery: Artist Roster — the header fades in, the names
            // rise one after another.
            if (ctype === 'artgallery-roster') {
                return kit.tag('section', 'py-5', _sdT('Art Gallery Artist Roster'), [
                    kit.createNode('container', { fluid: false, cssClass: '' }, [
                        kit.row(_sdT('Row'), [
                            kit.col(_sdT('Header'), [
                                fx(kit.div('', _sdT('Section Header'), [
                                    eyebrow(_sdT('Represented artists')),
                                    kit.h('h2', _sdT('The artists'), 'display-6 mb-3'),
                                    kit.p(_sdT('The artists we work with for years, not for one season: each with a page of their own and their works.'), 'text-body-secondary mb-4'),
                                    kit.link(_sdT('All artists'), '#', 'btn btn-secondary rounded-0 px-4', _sdT('Artists Link'))
                                ]), { effect: 'fade', trigger: 'view', duration: 700 })
                            ], '4'),
                            kit.col(_sdT('Artists'), [
                                fx(kit.tag('ol', 'pg-ag-roster', _sdT('Artists'), [
                                    artist(_sdT('Lena Varga'), _sdT('Painting'), _sdT('Lives and works in Istanbul'), 'artgallery-lena'),
                                    artist(_sdT('Tomás Reyes'), _sdT('Sculpture'), _sdT('Lives and works between Izmir and Lisbon'), 'artgallery-tomas'),
                                    artist(_sdT('Aiko Tanabe'), _sdT('Photography'), _sdT('Lives and works in Ankara'), 'artgallery-aiko'),
                                    artist(_sdT('Deniz Aksoy'), _sdT('Works on Paper'), _sdT('Lives and works in Bursa'), 'artgallery-deniz'),
                                    artist(_sdT('Mira Novak'), _sdT('Ceramics'), _sdT('Lives and works in Çanakkale'), 'artgallery-mira')
                                ]), { effect: 'slide-up', trigger: 'view', stagger: 80 })
                            ], '8')
                        ], 'g-4 g-lg-5')
                    ])
                ]);
            }

            // Art Gallery: Private View Invitation — the card grows into
            // place on the band as it scrolls in.
            if (ctype === 'artgallery-invitation') {
                return kit.tag('section', 'py-5 bg-body-tertiary', _sdT('Art Gallery Private View'), [
                    kit.createNode('container', { fluid: false, cssClass: 'py-lg-4' }, [
                        fx(kit.div('pg-ag-card', _sdT('Invitation'), [
                            eyebrow(_sdT('Private View'), 'pg-ag-spaced mb-4'),
                            kit.p(_sdT('You are invited to the opening of'), 'mb-2'),
                            kit.h('h2', _sdT('Night Lines'), 'display-4 mb-2'),
                            kit.p(_sdT('New photographs by Aiko Tanabe'), 'lead mb-0'),
                            kit.div('border-top w-25 mx-auto my-4', _sdT('Rule (a drawn line)', null, 'Rule'), [], hidden),
                            kit.tag('dl', 'row row-cols-1 row-cols-md-3 g-3 mb-4', _sdT('The Evening'), [
                                fact(_sdT('Opening night'), _sdT('Thursday, 6 to 9 pm')),
                                fact(_sdT('On view'), _sdT('Seven weeks, Tuesday to Saturday')),
                                fact(_sdT('Where'), _sdT('The front room, 12 Quay Street'))
                            ]),
                            kit.div('d-flex flex-wrap justify-content-center gap-2 mb-4', _sdT('Buttons'), [
                                kit.link(_sdT('Request a Private Viewing'), '#', 'btn btn-primary rounded-0 px-4', _sdT('Viewing Link')),
                                kit.link(_sdT('Read the Press Release'), '#', 'btn btn-secondary rounded-0 px-4', _sdT('Press Release Link'))
                            ]),
                            kit.p(_sdT('Entry is free and everyone is welcome; no need to book for the opening night.'), 'small text-body-secondary mb-0')
                        ]), { effect: 'scale', trigger: 'view', duration: 900 })
                    ])
                ]);
            }

            return null;
        },
        css: _SD_BLOCK_CSS,
        needs: _SD_BLOCK_CSS_NEEDS
    };
});
