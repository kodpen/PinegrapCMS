/**
 * Pinegrap - Enterprise Website Platform
 *
 * Boutique block family: the sections a small shop of jewellery, bags and
 * gifts needs that the general palette and the Online Store family lack.
 * The edit hero (the season's edit as a magazine opening: the words beside
 * a tall picture with a square one laid over its corner, and the edit's
 * pieces as a numbered index with their makers and prices), gift wrapping
 * (three wraps with their pictures and prices beside what every gift
 * parcel holds) and the ring size guide (six rings drawn close to their
 * true inside size, each with its US and EU size and its measurements,
 * beside how to measure a finger with a strip of paper). The campaign,
 * shop the look and bought together are the Online Store family's; the
 * categories, promises, reviews, questions, journal and newsletter are
 * general blocks.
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
        // Prices and measurements that line up and never break.
        'pg-boutique-price':  '.pg-boutique-price { font-variant-numeric: tabular-nums; white-space: nowrap; }',
        // The edit's pictures: a tall one, and from md a square one laid
        // over its lower left corner in a frame of the body background, so
        // it reads on any photo. The room it needs is kept by the padding.
        'pg-boutique-stack':  '.pg-boutique-stack { position: relative; margin: 0; } ' +
                              '.pg-boutique-stack .pg-boutique-tall { display: block; width: 100%; height: auto; aspect-ratio: 4 / 5; object-fit: cover; border-radius: var(--bs-border-radius-lg); background: var(--bs-tertiary-bg); } ' +
                              '.pg-boutique-stack .pg-boutique-small { display: none; } ' +
                              '@media (min-width: 768px) { .pg-boutique-stack { padding: 0 0 3rem 3rem; } ' +
                              '.pg-boutique-stack .pg-boutique-small { display: block; position: absolute; left: 0; bottom: 0; width: 42%; padding: .5rem; background: var(--bs-body-bg); border-radius: var(--bs-border-radius-lg); box-shadow: var(--bs-box-shadow); } ' +
                              '.pg-boutique-stack .pg-boutique-small img { display: block; width: 100%; height: auto; aspect-ratio: 1 / 1; object-fit: cover; border-radius: var(--bs-border-radius); } }',
        // A wrap's picture: beside its words on a phone, so three wraps do
        // not stack three screens of pictures; above them from 576 px.
        'pg-boutique-wrap-pic': '.pg-boutique-wrap-pic { width: 7rem; flex-shrink: 0; } ' +
                              '@media (min-width: 576px) { .pg-boutique-wrap-pic { width: auto; } }',
        // The edit's index: a numbered line a piece, ruled like the contents
        // page of a magazine.
        'pg-boutique-index':  '.pg-boutique-index { margin: 0; padding: 0; list-style: none; border-top: 1px solid var(--bs-border-color); } ' +
                              '.pg-boutique-index > li { border-bottom: 1px solid var(--bs-border-color); } ' +
                              '.pg-boutique-index .pg-boutique-no { width: 2rem; flex-shrink: 0; font-variant-numeric: tabular-nums; color: var(--bs-secondary-color); }',
        // A ring drawn at its inside diameter: the border sits outside the
        // width, so the hole is the size. CSS millimetres follow 96 pixels
        // an inch: near true size on a desk screen, about two thirds of it
        // on a phone. The check line is a bank card's short side (53.98 mm),
        // so a reader sees whether this screen can be trusted.
        'pg-boutique-ring':   '.pg-boutique-ring-box { height: 22mm; display: grid; place-items: center; } ' +
                              '.pg-boutique-ring { box-sizing: content-box; aspect-ratio: 1 / 1; border: 2mm solid var(--bs-primary); border-radius: 50%; } ' +
                              '.pg-boutique-ring-5 { width: 15.7mm; } .pg-boutique-ring-6 { width: 16.5mm; } .pg-boutique-ring-7 { width: 17.3mm; } ' +
                              '.pg-boutique-ring-8 { width: 18.1mm; } .pg-boutique-ring-9 { width: 19mm; } .pg-boutique-ring-10 { width: 19.8mm; } ' +
                              '.pg-boutique-ring-check { display: block; width: 54mm; max-width: 100%; height: .75rem; border: solid var(--bs-primary); border-width: 0 1px 2px; }'
    };

    var _SD_BLOCK_CSS_NEEDS = {
        'boutique-edit':  ['pg-boutique-stack', 'pg-boutique-index', 'pg-boutique-price'],
        'boutique-wrap':  ['pg-boutique-wrap-pic', 'pg-boutique-price'],
        'boutique-sizes': ['pg-boutique-ring', 'pg-boutique-price']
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
        return kit.p(text, 'small text-uppercase fw-semibold mb-2 text-body-secondary');
    };

    // A span that carries its own text (a number, a price, a size).
    var span = function (text, cls, name, attrs) {
        var props = { tag: 'span', cssClass: cls, text: text, customName: name };
        if (attrs) props._attrs = attrs;
        return kit.createNode('semantic', props, []);
    };

    // ── Edit hero ───────────────────────────────────────────────────────
    // A piece of the edit in the index: its number, name, maker and price,
    // the whole line one link.
    var indexLine = function (n, title, maker, price) {
        return kit.tag('li', '', title, [
            kit.tag('a', 'd-flex align-items-baseline gap-3 py-3 text-decoration-none link-body-emphasis', _sdT('Piece Link'), [
                span(n, 'pg-boutique-no small fw-semibold', _sdT('Number (in a list)', null, 'Number')),
                kit.div('flex-grow-1 min-w-0', _sdT('Text'), [
                    kit.h('h3', title, 'h6 fw-semibold mb-0'),
                    kit.p(maker, 'small text-body-secondary mb-0')
                ]),
                span(price, 'pg-boutique-price small fw-semibold', _sdT('Price'))
            ], [{ name: 'href', value: '#' }])
        ]);
    };
    var buildEdit = function () {
        var words = kit.div('', _sdT('Text'), [
            eyebrow(_sdT('The autumn edit')),
            kit.h('h1', _sdT('Small pieces, chosen to be kept for years'), 'display-4 mb-4'),
            kit.p(_sdT('Jewellery, bags and gifts from independent makers, wrapped by hand in our boutique.'), 'lead text-body-secondary mb-4'),
            kit.div('d-flex flex-wrap align-items-center gap-3', _sdT('Buttons'), [
                kit.link(_sdT('Shop the edit'), '#', 'btn btn-primary btn-lg px-4', _sdT('Shop Link')),
                kit.link(_sdT('See the lookbook'), '#', 'btn btn-link px-0 link-body-emphasis', _sdT('Lookbook Link'))
            ])
        ]);
        var stack = kit.tag('figure', 'pg-boutique-stack', _sdT('Picture Stack'), [
            kit.img('boutique-edit', 960, 1200, _sdT('A silver necklace laid on folded linen'), 'pg-boutique-tall'),
            kit.div('pg-boutique-small', _sdT('Small Picture'), [
                kit.img('boutique-edit-detail', 480, 480, _sdT('The clasp of the necklace, close up'), '')
            ])
        ]);
        var index = kit.div('mt-5', _sdT('Edit Index'), [
            kit.h('h2', _sdT('In this edit'), 'small text-uppercase fw-semibold text-body-secondary mb-3'),
            fx(kit.tag('ol', 'pg-boutique-index', _sdT('Pieces'), [
                indexLine('01', _sdT('Moonstone Pendant'), _sdT('Made by Ana Ruiz, Lisbon'), _sdT('$84.00')),
                indexLine('02', _sdT('Leather Day Bag'), _sdT('Made by Atelier Nord, Oslo'), _sdT('$168.00')),
                indexLine('03', _sdT('Round Acetate Frames'), _sdT('Made by Kato Optics, Osaka'), _sdT('$129.00')),
                indexLine('04', _sdT('Hand-poured Candle'), _sdT('Made by Wick & Clay, Bristol'), _sdT('$32.00'))
            ]), { effect: 'fade', trigger: 'load', duration: 600, delay: 500, stagger: 100 })
        ]);

        return kit.section('py-5', _sdT('Boutique (Edit Hero)'), [
            kit.row(_sdT('Edit Row'), [
                kit.col(_sdT('Text'), [
                    fx(words, { effect: 'slide-up', trigger: 'load', duration: 800 }),
                    index
                ], '5', '6'),
                kit.col(_sdT('Picture Stack'), [
                    fx(stack, { effect: 'fade', trigger: 'load', duration: 900, delay: 200 })
                ], '7', '6')
            ], 'g-4 g-lg-5 align-items-center')
        ]);
    };

    // ── Gift wrapping ───────────────────────────────────────────────────
    // A wrap: its picture, name, what it is and its price.
    var wrap = function (seed, title, text, price, badge) {
        var head = [kit.h('h3', title, 'h5 fw-semibold mb-0')];
        if (badge) head.push(kit.h('span', badge, 'badge text-bg-primary'));
        return kit.tag('article', 'card h-100 border-0 shadow-sm overflow-hidden flex-row flex-sm-column', title, [
            kit.div('pg-boutique-wrap-pic', _sdT('Picture'), [
                kit.div('ratio ratio-1x1 bg-body-tertiary', _sdT('Picture Frame'), [
                    kit.img(seed, 600, 600, title, 'object-fit-cover')
                ])
            ]),
            kit.div('card-body d-flex flex-column', _sdT('Card Body'), [
                kit.div('d-flex flex-wrap align-items-center gap-2 mb-2', _sdT('Title'), head),
                kit.p(text, 'small text-body-secondary mb-3'),
                span(price, 'pg-boutique-price fw-bold mt-auto', _sdT('Price'))
            ])
        ]);
    };
    var parcelItem = function (icon, text) {
        return kit.tag('li', 'd-flex align-items-start gap-2', text, [
            kit.icon(icon, 'text-body-secondary'),
            kit.h('span', text)
        ]);
    };
    var buildWrap = function () {
        var wraps = fx(kit.row(_sdT('Wraps'), [
            kit.col(_sdT('Wrap (for a gift)', null, 'Wrap'), [wrap('boutique-wrap-paper', _sdT('Paper and twine'), _sdT('Our recycled paper, tied with cotton twine and a sprig of dried lavender.'), _sdT('Free'))], '4', '4'),
            kit.col(_sdT('Wrap (for a gift)', null, 'Wrap'), [wrap('boutique-wrap-box', _sdT('Gift box and ribbon'), _sdT('A rigid box lined with tissue, closed with a silk ribbon in the season\'s colour.'), _sdT('$5.00'), _sdT('Most chosen'))], '4', '4'),
            kit.col(_sdT('Wrap (for a gift)', null, 'Wrap'), [wrap('boutique-wrap-pouch', _sdT('Linen pouch'), _sdT('A drawstring pouch that keeps the piece safe long after the gift is opened.'), _sdT('$8.00'))], '4', '4')
        ], 'g-3 g-lg-4'), { effect: 'slide-up', trigger: 'view', stagger: 120 });

        var parcel = kit.tag('aside', 'card border-0 shadow-sm p-4 h-100', _sdT('In Every Parcel'), [
            kit.p(_sdT('In every gift parcel'), 'fw-semibold text-body-emphasis mb-3'),
            kit.tag('ul', 'list-unstyled d-grid gap-2 small mb-4', _sdT('Parcel Contents'), [
                parcelItem('bi-pencil', _sdT('A handwritten card with your message')),
                parcelItem('bi-receipt', _sdT('A gift receipt without the prices')),
                parcelItem('bi-droplet', _sdT('A care card for the piece inside')),
                parcelItem('bi-arrow-repeat', _sdT('An easy exchange if it does not suit them'))
            ]),
            kit.link(_sdT('Send as a gift'), '#', 'btn btn-primary w-100', _sdT('Gift Link')),
            kit.p(_sdT('Choose the wrap and write the card at checkout.'), 'small text-body-secondary text-center mt-2 mb-0')
        ]);

        return kit.section('py-5 bg-body-tertiary', _sdT('Boutique (Gift Wrapping)'), [
            kit.div('mb-4', _sdT('Section Header'), [
                eyebrow(_sdT('Gift wrapping')),
                kit.h('h2', _sdT('Every piece, wrapped by hand'), 'h2 mb-2'),
                kit.p(_sdT('Pick a wrap for each piece: we tie it in the boutique the day it leaves.'), 'text-body-secondary mb-0')
            ]),
            kit.row(_sdT('Wrap Row'), [
                kit.col(_sdT('Wraps'), [wraps], '8'),
                kit.col(_sdT('In Every Parcel'), [
                    fx(parcel, { effect: 'fade', trigger: 'view', duration: 700, delay: 200 })
                ], '4')
            ], 'g-4 align-items-stretch')
        ]);
    };

    // ── Ring size guide ─────────────────────────────────────────────────
    // A size: the ring drawn at its inside diameter (hidden from a screen
    // reader, which reads the measurements), its US size, EU size,
    // diameter and circumference.
    var ring = function (us, eu, diameter, circumference) {
        return kit.tag('li', 'col', _sdT('Size {var}', us), [
            kit.div('h-100 rounded-3 border p-3 text-center', _sdT('Size Card (of a ring)', null, 'Size Card'), [
                kit.div('pg-boutique-ring-box mb-3', _sdT('Ring Drawing'), [
                    span('', 'pg-boutique-ring pg-boutique-ring-' + us, _sdT('Ring'), [{ name: 'aria-hidden', value: 'true' }])
                ]),
                kit.h('h3', _sdT('Size {var}', us), 'h6 fw-semibold mb-1'),
                kit.p(_sdT('EU {var}', eu), 'small text-body-secondary mb-1'),
                // Two lines, so the figures never run past a narrow card.
                span(diameter, 'pg-boutique-price small d-block', _sdT('Diameter')),
                span(circumference, 'pg-boutique-price small d-block text-body-secondary', _sdT('Circumference'))
            ])
        ]);
    };
    var step = function (text) {
        return kit.tag('li', 'mb-2', text, [kit.h('span', text)]);
    };
    var buildSizes = function () {
        var rings = fx(kit.tag('ol', 'row row-cols-2 row-cols-sm-3 g-3 list-unstyled mb-0', _sdT('Ring Sizes'), [
            ring('5', '49', _sdT('15.7 mm'), _sdT('49.3 mm')),
            ring('6', '52', _sdT('16.5 mm'), _sdT('51.8 mm')),
            ring('7', '54', _sdT('17.3 mm'), _sdT('54.4 mm')),
            ring('8', '57', _sdT('18.1 mm'), _sdT('56.9 mm')),
            ring('9', '60', _sdT('19.0 mm'), _sdT('59.7 mm')),
            ring('10', '62', _sdT('19.8 mm'), _sdT('62.2 mm'))
        ]), { effect: 'scale', trigger: 'view', stagger: 100 });

        var measure = kit.tag('aside', 'rounded-3 bg-body-tertiary p-4 h-100', _sdT('How to Measure'), [
            kit.p(_sdT('No ring to hand?'), 'fw-semibold text-body-emphasis mb-3'),
            kit.tag('ol', 'small ps-3 mb-4', _sdT('Steps'), [
                step(_sdT('Wrap a strip of paper around the base of your finger.')),
                step(_sdT('Mark where the paper meets and measure the length in millimetres.')),
                step(_sdT('Find the nearest circumference above: that is your size.'))
            ]),
            kit.link(_sdT('Ask for a free ring sizer'), '#', 'btn btn-secondary w-100', _sdT('Sizer Link'))
        ]);

        return kit.section('py-5', _sdT('Boutique (Ring Size Guide)'), [
            kit.row(_sdT('Header Row'), [
                kit.col(_sdT('Section Header'), [
                    eyebrow(_sdT('Ring sizes')),
                    kit.h('h2', _sdT('Find your ring size'), 'h2 mb-2'),
                    kit.p(_sdT('Lay a ring that fits on the circles: the one that fills its inside edge is your size. Between two sizes, take the larger.'), 'text-body-secondary mb-1'),
                    kit.p(_sdT('Check the scale first: lay the short side of a bank card on this line. If the two are not the same length, use a strip of paper instead.'), 'small text-body-secondary mb-2'),
                    span('', 'pg-boutique-ring-check', _sdT('Scale Check Line'), [{ name: 'aria-hidden', value: 'true' }])
                ], '8')
            ], 'mb-4'),
            kit.row(_sdT('Sizes Row (of rings)', null, 'Sizes Row'), [
                kit.col(_sdT('Ring Sizes'), [rings], '8'),
                kit.col(_sdT('How to Measure'), [
                    fx(measure, { effect: 'fade', trigger: 'view', duration: 700, delay: 200 })
                ], '4')
            ], 'g-4 align-items-stretch')
        ]);
    };

    return {
        prefix: 'boutique-',
        group: { title: _sdT('Boutique'), icon: 'bi-gem' },
        items: [
            { label: _sdT('Boutique: Edit Hero'),       type: 'component', icon: 'bi-journal-richtext', extra: { componentType: 'boutique-edit' },
              desc: _sdT('The season\'s edit as a magazine opening: the words beside two laid pictures, and the pieces as a numbered index with makers and prices.') },
            { label: _sdT('Boutique: Gift Wrapping'),   type: 'component', icon: 'bi-gift',             extra: { componentType: 'boutique-wrap' },
              desc: _sdT('Three wraps with their pictures and prices, beside what every gift parcel holds and one button.') },
            { label: _sdT('Boutique: Ring Size Guide'), type: 'component', icon: 'bi-circle',           extra: { componentType: 'boutique-sizes' },
              desc: _sdT('Six rings drawn close to their true inside size with their US and EU sizes and measurements, beside how to measure a finger.') }
        ],
        build: function (ctype) {
            if (ctype === 'boutique-edit') return buildEdit();
            if (ctype === 'boutique-wrap') return buildWrap();
            if (ctype === 'boutique-sizes') return buildSizes();
            return null;
        },
        css: _SD_BLOCK_CSS,
        needs: _SD_BLOCK_CSS_NEEDS
    };
});
