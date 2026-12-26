/**
 * Pinegrap - Enterprise Website Platform
 *
 * Store block family: the sections a single-brand online shop needs that
 * the general palette lacks. The campaign hero (the season's offer on a
 * large panel in the palette's colour with the store's three promises,
 * beside two smaller offers that each open a category with its picture),
 * shop the look (one room or outfit photographed with numbered pins over
 * the pieces in it, beside the same pieces listed with their prices, the
 * whole look's total and one button that puts it all in the cart) and
 * bought together (a product with the two others most often bought with
 * it, joined by plus signs, beside the price of the three together, the
 * price apart and what is saved). The categories, the promises, the
 * reviews, the questions, the blog and the newsletter are general blocks
 * (Services, Social Proof, FAQ, Blog, Newsletter).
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
        // Prices that line up and never break.
        'pg-store-price':     '.pg-store-price { font-variant-numeric: tabular-nums; white-space: nowrap; }',
        // An offer's picture: a square with the theme's corner, smaller on
        // a phone so the offer's words keep their width.
        'pg-store-offer-pic': '.pg-store-offer-pic { width: 4.5rem; height: 4.5rem; flex-shrink: 0; object-fit: cover; border-radius: var(--bs-border-radius-lg); background: var(--bs-tertiary-bg); } ' +
                              '@media (min-width: 576px) { .pg-store-offer-pic { width: 6rem; height: 6rem; } }',
        // The look's photo: the pins are placed over it in per cent, so
        // they stay on their pieces at every width.
        'pg-store-look':      '.pg-store-look { position: relative; margin: 0; overflow: hidden; border-radius: var(--bs-border-radius-xl); background: var(--bs-tertiary-bg); } ' +
                              '.pg-store-look img { display: block; width: 100%; height: auto; aspect-ratio: 6 / 5; object-fit: cover; }',
        // A pin over a piece of the look, ringed in the body background so
        // it reads on a light or a dark photo.
        'pg-store-pin':       '.pg-store-pin { position: absolute; z-index: 1; width: 2rem; height: 2rem; display: grid; place-items: center; transform: translate(-50%, -50%); border-radius: 50%; font-size: .875rem; font-weight: 700; box-shadow: 0 0 0 .25rem var(--bs-body-bg); } ' +
                              '.pg-store-pin-1 { top: 30%; left: 22%; } .pg-store-pin-2 { top: 62%; left: 44%; } .pg-store-pin-3 { top: 24%; left: 72%; } .pg-store-pin-4 { top: 74%; left: 80%; }',
        // The pin's number again at the start of its line in the list.
        'pg-store-num':       '.pg-store-num { width: 1.75rem; height: 1.75rem; flex-shrink: 0; display: inline-grid; place-items: center; border-radius: 50%; font-size: .8125rem; font-weight: 700; }',
        // A small square picture of a piece in a list.
        'pg-store-thumb':     '.pg-store-thumb { width: 3.5rem; height: 3.5rem; flex-shrink: 0; object-fit: cover; border-radius: var(--bs-border-radius); background: var(--bs-tertiary-bg); }',
        // Three products in a line joined by plus signs, three across at
        // every width so a phone does not stack three screens of pictures.
        'pg-store-bundle':    '.pg-store-bundle { display: grid; grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr) auto minmax(0, 1fr); align-items: center; gap: .25rem; } ' +
                              '@media (min-width: 768px) { .pg-store-bundle { gap: .75rem; } } ' +
                              '.pg-store-plus { font-size: 1.25rem; color: var(--bs-secondary-color); }',
        // A price summary: label on the left, figure on the right, the last
        // line under a stronger rule.
        // No column gap, so the total's rule runs unbroken under both cells.
        'pg-store-sum':       '.pg-store-sum { display: grid; grid-template-columns: 1fr auto; gap: .35rem 0; margin: 0; } ' +
                              '.pg-store-sum dd { margin: 0; padding-left: 1rem; text-align: end; font-variant-numeric: tabular-nums; } ' +
                              '.pg-store-sum .pg-store-total { padding-top: .5rem; border-top: 2px solid var(--bs-border-color); }'
    };

    var _SD_BLOCK_CSS_NEEDS = {
        'store-campaign': ['pg-store-offer-pic'],
        'store-look':     ['pg-store-look', 'pg-store-pin', 'pg-store-num', 'pg-store-thumb', 'pg-store-price', 'pg-store-sum'],
        'store-bundle':   ['pg-store-bundle', 'pg-store-price', 'pg-store-sum']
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

    // A span that carries its own text (a number, a price).
    var span = function (text, cls, name, attrs) {
        var props = { tag: 'span', cssClass: cls, text: text, customName: name };
        if (attrs) props._attrs = attrs;
        return kit.createNode('semantic', props, []);
    };

    // A label and its figure in a price summary.
    var sumLine = function (term, value, termCls, valueCls) {
        return [
            kit.tag('dt', termCls || 'fw-normal text-body-secondary', _sdT('Term'), [kit.h('span', term)]),
            kit.tag('dd', valueCls || '', _sdT('Value'), [kit.h('span', value, 'pg-store-price')])
        ];
    };

    // ── Campaign hero ───────────────────────────────────────────────────
    // A smaller offer beside the campaign: its words and a category's
    // picture, the whole tile one link.
    var offer = function (surface, kicker, kickerCls, title, more, seed, alt) {
        return kit.tag('a', 'flex-fill rounded-4 p-4 ' + surface + ' text-decoration-none link-body-emphasis d-flex align-items-center gap-3', _sdT('Offer'), [
            kit.div('flex-grow-1', _sdT('Text'), [
                kit.p(kicker, 'small text-uppercase fw-semibold mb-1 ' + kickerCls),
                kit.h('h3', title, 'h4 fw-bold mb-2'),
                kit.tag('span', 'small fw-semibold d-inline-flex align-items-center gap-1', _sdT('Link Text'), [
                    kit.h('span', more),
                    kit.icon('bi-arrow-right')
                ])
            ]),
            kit.img(seed, 240, 240, alt, 'pg-store-offer-pic')
        ], [{ name: 'href', value: '#' }]);
    };
    var buildCampaign = function () {
        var promise = function (icon, text) {
            return kit.tag('li', 'd-flex align-items-center gap-2', text, [
                kit.icon(icon),
                kit.h('span', text)
            ]);
        };
        var campaign = kit.div('h-100 rounded-4 p-4 p-lg-5 text-bg-primary d-flex flex-column justify-content-center', _sdT('Campaign'), [
            kit.h('span', _sdT('New season'), 'badge text-bg-secondary align-self-start mb-3'),
            kit.h('h1', _sdT('Everything you love, delivered to your door'), 'display-5 fw-bold mb-3'),
            kit.p(_sdT('Fresh arrivals in every category, sent the same working day, and no fuss if you send something back.'), 'lead mb-4'),
            kit.div('d-flex flex-wrap gap-2 mb-4', _sdT('Buttons'), [
                // On the primary panel: a solid second-colour button and a
                // link in the panel's own text colour.
                kit.link(_sdT('Shop Now'), '#', 'btn btn-secondary btn-lg px-4', _sdT('Shop Link')),
                kit.link(_sdT('See the Offers'), '#', 'btn btn-link btn-lg text-reset', _sdT('Offers Link'))
            ]),
            kit.tag('ul', 'list-unstyled d-flex flex-wrap gap-3 small fw-semibold mb-0', _sdT('Promises'), [
                promise('bi-truck', _sdT('Fast dispatch')),
                promise('bi-arrow-repeat', _sdT('Easy returns')),
                promise('bi-shield-check', _sdT('Secure payment'))
            ])
        ]);
        var offers = kit.tag('aside', 'd-flex flex-column gap-4 h-100', _sdT('Side Offers'), [
            kit.h('h2', _sdT('This week\'s offers'), 'small text-uppercase fw-semibold text-body-secondary mb-0'),
            offer('bg-secondary-subtle', _sdT('This week'), 'text-secondary-emphasis', _sdT('Up to 30% off fashion'),
                _sdT('Shop the collection'), 'store-fashion', _sdT('Fashion')),
            offer('bg-body-tertiary', _sdT('New in'), 'text-body-secondary', _sdT('Make your home yours'),
                _sdT('Shop home & living'), 'store-home', _sdT('Home & Living'))
        ]);

        return kit.tag('section', 'py-4 py-lg-5', _sdT('Store Campaign'), [
            kit.createNode('container', { fluid: false, cssClass: '' }, [
                kit.row(_sdT('Campaign Row'), [
                    kit.col(_sdT('Campaign'), [
                        fx(campaign, { effect: 'slide-up', trigger: 'load', duration: 800 })
                    ], '8'),
                    kit.col(_sdT('Side Offers'), [
                        fx(offers, { effect: 'fade', trigger: 'load', duration: 600, delay: 300 })
                    ], '4')
                ], 'g-4')
            ])
        ]);
    };

    // ── Shop the look ───────────────────────────────────────────────────
    // The photo's pins repeat the list's numbers, so they are hidden from a
    // screen reader, which reads the list.
    var pin = function (n) {
        return span(n, 'pg-store-pin pg-store-pin-' + n + ' text-bg-primary', _sdT('Pin (on a picture)', null, 'Pin'), [{ name: 'aria-hidden', value: 'true' }]);
    };
    // A piece of the look in the list: its number, picture, name, kind and
    // price.
    var lookPiece = function (n, seed, title, kind, price) {
        return kit.tag('li', 'd-flex align-items-center gap-3', title, [
            span(n, 'pg-store-num text-bg-primary', _sdT('Number (in a list)', null, 'Number')),
            kit.img(seed, 112, 112, title, 'pg-store-thumb'),
            kit.div('flex-grow-1 min-w-0', _sdT('Text'), [
                kit.h('h3', title, 'h6 fw-semibold mb-0'),
                kit.p(kind, 'small text-body-secondary mb-0')
            ]),
            span(price, 'pg-store-price fw-semibold', _sdT('Price'))
        ]);
    };
    var buildLook = function () {
        var photo = kit.tag('figure', 'pg-store-look', _sdT('Look Photo'), [
            kit.img('store-look', 1200, 1000, _sdT('A reading corner with a brass lamp, a mug, a wall clock and a plant'), ''),
            pin('1'), pin('2'), pin('3'), pin('4')
        ]);
        var list = kit.tag('ol', 'list-unstyled d-grid gap-3 mb-4', _sdT('Pieces'), [
            lookPiece('1', 'store-lamp', _sdT('Brass Reading Lamp'), _sdT('Home & Living'), _sdT('$59.00')),
            lookPiece('2', 'store-mug', _sdT('Stoneware Mug'), _sdT('Home & Living'), _sdT('$14.00')),
            lookPiece('3', 'store-clock', _sdT('Oak Wall Clock'), _sdT('Home & Living'), _sdT('$39.00')),
            lookPiece('4', 'store-pot', _sdT('Ceramic Plant Pot'), _sdT('Home & Living'), _sdT('$26.00'))
        ]);

        return kit.section('py-5', _sdT('Store (Shop the Look)'), [
            kit.row(_sdT('Look Row'), [
                kit.col(_sdT('Look Photo'), [
                    fx(photo, { effect: 'fade', trigger: 'view', duration: 700 })
                ], '7'),
                kit.col(_sdT('Look Pieces'), [
                    eyebrow(_sdT('Shop the look')),
                    kit.h('h2', _sdT('A corner for slow Sundays'), 'h2 fw-bold mb-3'),
                    kit.p(_sdT('Everything in the picture is in the store today: find its number below.'), 'text-body-secondary mb-4'),
                    fx(list, { effect: 'slide-up', trigger: 'view', stagger: 100 }),
                    kit.tag('dl', 'pg-store-sum mb-4', _sdT('Summary'),
                        sumLine(_sdT('The whole look'), _sdT('$138.00'), 'pg-store-total fw-bold text-body-emphasis', 'pg-store-total fw-bold text-body-emphasis')),
                    kit.div('d-flex flex-wrap gap-2', _sdT('Buttons'), [
                        kit.link(_sdT('Add the whole look'), '#', 'btn btn-primary px-4', _sdT('Cart Link')),
                        kit.link(_sdT('Shop home & living'), '#', 'btn btn-secondary px-4', _sdT('Category Link'))
                    ])
                ], '5')
            ], 'g-4 g-lg-5 align-items-center')
        ]);
    };

    // ── Bought together ─────────────────────────────────────────────────
    // A product of the set: its picture, name and price.
    var setItem = function (seed, title, price) {
        return kit.tag('article', 'card h-100 border-0 shadow-sm overflow-hidden', title, [
            kit.div('ratio ratio-1x1 bg-body-tertiary', _sdT('Picture Frame'), [
                kit.img(seed, 600, 600, title, 'object-fit-cover')
            ]),
            kit.div('card-body p-2 p-md-3', _sdT('Card Body'), [
                kit.h('h3', title, 'small fw-semibold mb-1'),
                kit.p(price, 'pg-store-price fw-bold mb-0')
            ])
        ]);
    };
    var plus = function () {
        return kit.tag('span', 'pg-store-plus', _sdT('Plus'), [kit.icon('bi-plus-lg')], [{ name: 'aria-hidden', value: 'true' }]);
    };
    var buildBundle = function () {
        var set = fx(kit.div('pg-store-bundle', _sdT('Products'), [
            setItem('store-headphones', _sdT('Wireless Headphones'), _sdT('$79.00')),
            plus(),
            setItem('store-case', _sdT('Travel Case'), _sdT('$19.00')),
            plus(),
            setItem('store-speaker', _sdT('Bluetooth Speaker'), _sdT('$69.00'))
        ]), { effect: 'slide-up', trigger: 'view', stagger: 120 });
        var price = kit.tag('aside', 'card border-0 shadow-sm p-4 h-100 d-flex flex-column justify-content-center', _sdT('Set Price'), [
            kit.p(_sdT('All three together'), 'fw-semibold text-body-emphasis mb-3'),
            kit.tag('dl', 'pg-store-sum mb-3', _sdT('Summary'), [].concat(
                // Apart: struck through, read out by its label.
                sumLine(_sdT('Bought apart'), _sdT('$167.00'), '', 'text-body-secondary text-decoration-line-through'),
                sumLine(_sdT('Together'), _sdT('$149.00'), 'pg-store-total fw-bold text-body-emphasis', 'pg-store-total fw-bold text-body-emphasis')
            )),
            kit.h('span', _sdT('You save {var}', _sdT('$18.00')), 'badge text-bg-primary align-self-start mb-4'),
            kit.link(_sdT('Add all three to cart'), '#', 'btn btn-primary w-100', _sdT('Cart Link')),
            kit.p(_sdT('Sent together in one parcel.'), 'small text-body-secondary text-center mt-2 mb-0')
        ]);

        return kit.section('py-5 bg-body-tertiary', _sdT('Store (Bought Together)'), [
            kit.div('mb-4', _sdT('Section Header'), [
                eyebrow(_sdT('Bought together')),
                kit.h('h2', _sdT('Complete the set'), 'h2 fw-bold mb-2'),
                kit.p(_sdT('Customers who bought the headphones often took these two as well.'), 'text-body-secondary mb-0')
            ]),
            kit.row(_sdT('Set Row'), [
                kit.col(_sdT('Products'), [set], '8'),
                kit.col(_sdT('Set Price'), [
                    fx(price, { effect: 'fade', trigger: 'view', duration: 700, delay: 200 })
                ], '4')
            ], 'g-4 align-items-stretch')
        ]);
    };

    return {
        prefix: 'store-',
        group: { title: _sdT('Online Store'), icon: 'bi-bag' },
        items: [
            { label: _sdT('Online Store: Campaign Hero'),  type: 'component', icon: 'bi-megaphone',   extra: { componentType: 'store-campaign' },
              desc: _sdT('The season\'s offer on a large panel in the palette\'s colour with three promises, beside two smaller offers that each open a category.') },
            { label: _sdT('Online Store: Shop the Look'),  type: 'component', icon: 'bi-pin-map',     extra: { componentType: 'store-look' },
              desc: _sdT('A photo with numbered pins over the pieces in it, beside the same pieces with their prices, the whole look\'s total and one button.') },
            { label: _sdT('Online Store: Bought Together'), type: 'component', icon: 'bi-plus-square', extra: { componentType: 'store-bundle' },
              desc: _sdT('A product and the two most often bought with it, joined by plus signs, beside the price of the three together and what is saved.') }
        ],
        build: function (ctype) {
            if (ctype === 'store-campaign') return buildCampaign();
            if (ctype === 'store-look') return buildLook();
            if (ctype === 'store-bundle') return buildBundle();
            return null;
        },
        css: _SD_BLOCK_CSS,
        needs: _SD_BLOCK_CSS_NEEDS
    };
});
