/**
 * Pinegrap - Enterprise Website Platform
 *
 * Marketplace block family: the sections a market of independent makers
 * needs that the general palette lacks. The makers' hero (the market in
 * one line, the ways in by category, beside a collage of pieces each
 * tagged with the maker who made it and the note that they all come in
 * one delivery), the maker spotlight (one maker's shop: its cover and
 * portrait, the maker, the city and the craft, the rating in words, the
 * story, a few facts and three of its pieces with their prices) and the
 * one cart (the way many makers make one order: three points beside a
 * sample basket whose pieces are grouped under their makers, with one
 * delivery and one total). The categories, the steps, the promises, the
 * reviews, the questions, the invitation to sell, the Journal and the
 * newsletter are general blocks (Services, Content, Social Proof, FAQ,
 * CTA, Blog, Newsletter).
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
        'pg-market-price':   '.pg-market-price { font-variant-numeric: tabular-nums; white-space: nowrap; }',
        // The hero's collage: one tall picture beside two short ones, the
        // theme's corner on each; one column on a phone.
        'pg-market-collage': '.pg-market-collage { display: grid; grid-template-columns: 1fr; gap: 1rem; } ' +
                             '@media (min-width: 576px) { .pg-market-collage { grid-template-columns: 3fr 2fr; grid-template-rows: 1fr 1fr; } .pg-market-collage > :first-child { grid-row: span 2; } } ' +
                             '.pg-market-collage > figure { position: relative; margin: 0; min-height: 12rem; border-radius: var(--bs-border-radius-lg); overflow: hidden; background: var(--bs-tertiary-bg); } ' +
                             '.pg-market-collage > figure > img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; }',
        // The maker's name on a piece of the collage: a small card on the
        // body background over the picture's lower left corner.
        'pg-market-tag':     '.pg-market-tag { position: absolute; left: .75rem; bottom: .75rem; max-width: calc(100% - 1.5rem); padding: .35rem .65rem; font-size: .8125rem; line-height: 1.3; border-radius: var(--bs-border-radius); background: var(--bs-body-bg); color: var(--bs-body-color); box-shadow: var(--bs-box-shadow-sm); }',
        // A maker's portrait half over the lower edge of the shop's cover.
        'pg-market-avatar':  '.pg-market-avatar { width: 5.5rem; height: 5.5rem; margin-top: -2.75rem; margin-left: 1.25rem; position: relative; border: .25rem solid var(--bs-body-bg); border-radius: 50%; background: var(--bs-body-bg); object-fit: cover; }',
        // A row of a maker's facts: label over value, side by side.
        // A maker's pieces: three across at every width, so a phone sees
        // them side by side instead of three screens of pictures.
        'pg-market-pieces':  '.pg-market-pieces { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .75rem; } ' +
                             '@media (min-width: 768px) { .pg-market-pieces { gap: 1rem; } }',
        'pg-market-facts':   '.pg-market-facts { display: flex; flex-wrap: wrap; gap: .75rem 2rem; margin: 0; } ' +
                             '.pg-market-facts dt { font-size: .75em; font-weight: 600; text-transform: uppercase; letter-spacing: .06em; color: var(--bs-secondary-color); } ' +
                             '.pg-market-facts dd { margin: 0; font-weight: 700; color: var(--bs-emphasis-color); font-variant-numeric: tabular-nums; }',
        // The sample basket: a maker's name over its pieces, each group
        // parted by a line; the total under a stronger one.
        'pg-market-basket':  '.pg-market-basket .pg-market-group + .pg-market-group { border-top: 1px solid var(--bs-border-color); } ' +
                             '.pg-market-basket .pg-market-group { padding: 1rem 0; } ' +
                             '.pg-market-basket .pg-market-thumb { width: 3.5rem; height: 3.5rem; flex-shrink: 0; border-radius: var(--bs-border-radius); object-fit: cover; background: var(--bs-tertiary-bg); } ' +
                             '.pg-market-basket .pg-market-sum { display: grid; grid-template-columns: 1fr auto; gap: .35rem 1rem; margin: 0; padding-top: 1rem; border-top: 2px solid var(--bs-border-color); } ' +
                             '.pg-market-basket .pg-market-sum dd { margin: 0; text-align: end; font-variant-numeric: tabular-nums; }'
    };

    var _SD_BLOCK_CSS_NEEDS = {
        'market-hero':   ['pg-market-collage', 'pg-market-tag'],
        'market-maker':  ['pg-market-avatar', 'pg-market-pieces', 'pg-market-facts', 'pg-market-price'],
        'market-basket': ['pg-market-basket', 'pg-market-price']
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

    // ── Makers' hero ────────────────────────────────────────────────────
    // A piece of the collage: its picture and the maker's name over it.
    var piece = function (seed, w, h, alt, maker, city) {
        return kit.tag('figure', '', maker, [
            kit.img(seed, w, h, alt, ''),
            kit.tag('figcaption', 'pg-market-tag', _sdT('Maker'), [
                kit.h('span', maker, 'd-block fw-semibold text-body-emphasis'),
                kit.h('span', city, 'd-block text-body-secondary')
            ])
        ]);
    };
    var buildHero = function () {
        var cats = [
            ['bi-house-heart', _sdT('Home and Living')], ['bi-gem', _sdT('Jewellery')], ['bi-palette', _sdT('Art and Prints')],
            ['bi-bag-heart', _sdT('Bags and Clothing')], ['bi-cup-hot', _sdT('Pantry')]
        ].map(function (c) {
            return kit.tag('a', 'btn btn-sm btn-secondary d-inline-flex align-items-center gap-1', c[1], [
                kit.icon(c[0]),
                kit.h('span', c[1])
            ], [{ name: 'href', value: '#' }]);
        });
        var note = fx(kit.tag('aside', 'card border shadow-sm p-3 mt-3 d-flex flex-row align-items-center gap-3', _sdT('One Cart Note'), [
            kit.icon('bi-basket', 'fs-3 text-primary'),
            kit.div('', _sdT('Text'), [
                kit.h('h2', _sdT('One cart for every shop'), 'h6 fw-semibold mb-1'),
                kit.p(_sdT('Buy from several makers and pay once; we send it all.'), 'small text-body-secondary mb-0')
            ])
        ]), { effect: 'fade', trigger: 'load', duration: 600, delay: 400 });

        return kit.tag('section', 'py-5 overflow-hidden', _sdT('Marketplace Hero'), [
            kit.createNode('container', { fluid: false, cssClass: 'py-lg-4' }, [
                kit.row(_sdT('Hero Row'), [
                    kit.col(_sdT('Hero Text'), [
                        fx(kit.div('', _sdT('Body'), [
                            eyebrow(_sdT('Made by hand, sold by us')),
                            kit.h('h1', _sdT('Things made by people you can name'), 'display-4 fw-semibold mb-3'),
                            kit.p(_sdT('Bowls, rings, prints and pantry goods from independent makers, in one cart and one delivery.'), 'lead text-body-secondary mb-4'),
                            kit.div('d-flex flex-wrap gap-2 mb-4', _sdT('Buttons'), [
                                kit.link(_sdT('Shop by category'), '#', 'btn btn-primary btn-lg px-4', _sdT('Categories Link')),
                                kit.link(_sdT('Meet the makers'), '#', 'btn btn-secondary btn-lg px-4', _sdT('Makers Link'))
                            ]),
                            kit.p(_sdT('Browse'), 'small fw-semibold text-body-secondary mb-2'),
                            kit.div('d-flex flex-wrap gap-2', _sdT('Categories'), cats)
                        ]), { effect: 'slide-up', trigger: 'load', duration: 800 })
                    ], '6'),
                    kit.col(_sdT('Hero Pictures'), [
                        kit.div('pg-market-collage', _sdT('Collage'), [
                            piece('market-bowl', 900, 1100, _sdT('Speckled Breakfast Bowl'), _sdT('Tide and Clay Studio'), _sdT('Lisbon')),
                            piece('market-ring', 700, 500, _sdT('Hammered Silver Ring'), _sdT('Little Silver Works'), _sdT('Bristol')),
                            piece('market-print', 700, 500, _sdT('Harbour at Dawn, Linocut'), _sdT('Inkwell Press'), _sdT('Izmir'))
                        ]),
                        note
                    ], '6')
                ], 'align-items-center g-4 g-lg-5')
            ])
        ]);
    };

    // ── Maker spotlight ─────────────────────────────────────────────────
    // The rating as five stars read out in words, beside its figures.
    var rating = function (score, count) {
        var stars = [];
        for (var i = 0; i < 5; i++) stars.push(kit.icon('bi-star-fill'));
        return kit.div('d-flex flex-wrap align-items-center gap-2 mb-3', _sdT('Rating'), [
            kit.tag('span', 'text-primary d-inline-flex gap-1', _sdT('Stars'), stars, [
                { name: 'role', value: 'img' },
                { name: 'aria-label', value: _sdT('{var} out of 5 stars', score) }
            ]),
            kit.h('span', score, 'fw-semibold text-body-emphasis'),
            kit.h('span', _sdT('{var} reviews', count), 'small text-body-secondary')
        ]);
    };
    // A piece of the maker's shop: its picture, name and price.
    var shopPiece = function (seed, title, price) {
        return kit.tag('article', 'card h-100 border-0 shadow-sm overflow-hidden', title, [
            kit.div('ratio ratio-1x1 bg-body-tertiary', _sdT('Picture Frame'), [
                kit.img(seed, 600, 600, title, 'object-fit-cover')
            ]),
            kit.div('card-body p-2 p-md-3', _sdT('Card Body'), [
                kit.h('h3', title, 'small fw-semibold mb-1'),
                kit.p(price, 'pg-market-price fw-bold mb-0')
            ])
        ]);
    };
    var buildMaker = function () {
        var shop = kit.tag('article', 'card border-0 shadow-sm overflow-hidden h-100', _sdT('Maker Card'), [
            kit.div('ratio ratio-21x9 bg-body-tertiary', _sdT('Cover'), [
                kit.img('market-studio', 1200, 514, _sdT('Stoneware thrown by the sea.'), 'object-fit-cover')
            ]),
            kit.img('market-ines', 176, 176, _sdT('Inês Duarte'), 'pg-market-avatar shadow-sm'),
            kit.div('card-body p-4 pt-3', _sdT('Card Body'), [
                eyebrow(_sdT('Maker of the month')),
                kit.h('h2', _sdT('Tide and Clay Studio'), 'h3 fw-semibold mb-1'),
                kit.p(_sdT('Inês Duarte') + ' · ' + _sdT('Lisbon'), 'text-body-secondary mb-2'),
                rating('4.9', '128'),
                kit.p(_sdT('Inês throws every bowl and cup on one wheel in a studio by the river, and glazes them in the colours of the coast.'), 'mb-4'),
                kit.tag('dl', 'pg-market-facts mb-4', _sdT('Facts'), [
                    kit.div('', _sdT('Category'), [
                        kit.tag('dt', '', _sdT('Term'), [kit.h('span', _sdT('Category'))]),
                        kit.tag('dd', '', _sdT('Value'), [kit.h('span', _sdT('Home and Living'))])
                    ]),
                    kit.div('', _sdT('Pieces'), [
                        kit.tag('dt', '', _sdT('Term'), [kit.h('span', _sdT('Pieces'))]),
                        kit.tag('dd', '', _sdT('Value'), [kit.h('span', '24')])
                    ]),
                    kit.div('', _sdT('Ships in'), [
                        kit.tag('dt', '', _sdT('Term'), [kit.h('span', _sdT('Ships in'))]),
                        kit.tag('dd', '', _sdT('Value'), [kit.h('span', _sdT('{var} days', '2'))])
                    ])
                ]),
                kit.div('d-flex flex-wrap gap-2', _sdT('Buttons'), [
                    kit.link(_sdT('Visit the shop'), '#', 'btn btn-primary px-4', _sdT('Shop Link')),
                    kit.link(_sdT('Read the reviews'), '#', 'btn btn-secondary px-4', _sdT('Reviews Link'))
                ])
            ])
        ]);
        var pieces = fx(kit.div('pg-market-pieces', _sdT('Pieces'), [
            shopPiece('market-bowl', _sdT('Speckled Breakfast Bowl'), _sdT('$34')),
            shopPiece('market-cups', _sdT('Pair of Tide Cups'), _sdT('$42')),
            shopPiece('market-plate', _sdT('Stoneware Serving Plate'), _sdT('$58'))
        ]), { effect: 'slide-up', trigger: 'view', stagger: 120 });

        return kit.section('py-5 bg-body-tertiary', _sdT('Marketplace (Maker Spotlight)'), [
            kit.row(_sdT('Spotlight Row'), [
                kit.col(_sdT('Maker'), [
                    fx(shop, { effect: 'fade', trigger: 'view', duration: 700 })
                ], '6'),
                kit.col(_sdT('From the shop'), [
                    kit.p(_sdT('From the shop'), 'small text-uppercase fw-semibold text-body-secondary mb-3'),
                    pieces,
                    kit.div('mt-4', _sdT('More'), [
                        kit.link(_sdT('All Makers'), '#', 'btn btn-primary px-4', _sdT('Makers Link'))
                    ])
                ], '6')
            ], 'g-4 g-lg-5 align-items-center')
        ]);
    };

    // ── One cart ────────────────────────────────────────────────────────
    // A point of the left column: its icon, title and line.
    var point = function (icon, title, text) {
        return kit.tag('li', 'd-flex gap-3', title, [
            kit.icon(icon, 'fs-4 text-primary'),
            kit.div('', _sdT('Text'), [
                kit.h('h3', title, 'h6 fw-semibold mb-1'),
                kit.p(text, 'small text-body-secondary mb-0')
            ])
        ]);
    };
    // A maker's part of the basket: the shop's name over its piece.
    var group = function (maker, seed, title, price) {
        return kit.div('pg-market-group', maker, [
            kit.tag('p', 'small fw-semibold text-body-secondary d-flex align-items-center gap-2 mb-2', _sdT('Maker'), [
                kit.icon('bi-shop'),
                kit.h('span', maker)
            ]),
            kit.div('d-flex align-items-center gap-3', _sdT('Piece'), [
                kit.img(seed, 112, 112, title, 'pg-market-thumb'),
                kit.h('span', title, 'flex-grow-1 fw-semibold text-body-emphasis'),
                kit.h('span', price, 'pg-market-price fw-semibold')
            ])
        ]);
    };
    var buildBasket = function () {
        var basket = kit.tag('aside', 'pg-market-basket card border shadow-sm p-4', _sdT('Basket'), [
            kit.div('d-flex align-items-center justify-content-between gap-2', _sdT('Basket Header'), [
                kit.h('span', _sdT('Your basket'), 'fw-semibold text-body-emphasis'),
                kit.h('span', _sdT('{var} makers', '3'), 'badge text-bg-primary')
            ]),
            group(_sdT('Tide and Clay Studio'), 'market-bowl', _sdT('Speckled Breakfast Bowl'), _sdT('$34')),
            group(_sdT('Little Silver Works'), 'market-ring', _sdT('Hammered Silver Ring'), _sdT('$65')),
            group(_sdT('Olive Grove Pantry'), 'market-oil', _sdT('Early Harvest Olive Oil'), _sdT('$24')),
            kit.tag('dl', 'pg-market-sum mb-4', _sdT('Summary'), [
                kit.tag('dt', 'fw-normal text-body-secondary', _sdT('Term'), [kit.h('span', _sdT('Subtotal'))]),
                kit.tag('dd', '', _sdT('Value'), [kit.h('span', _sdT('$123'), 'pg-market-price')]),
                kit.tag('dt', 'fw-normal text-body-secondary', _sdT('Term'), [kit.h('span', _sdT('One delivery'))]),
                kit.tag('dd', '', _sdT('Value'), [kit.h('span', _sdT('$6'), 'pg-market-price')]),
                kit.tag('dt', 'fw-bold text-body-emphasis', _sdT('Term'), [kit.h('span', _sdT('Total'))]),
                kit.tag('dd', 'fw-bold text-body-emphasis', _sdT('Value'), [kit.h('span', _sdT('$129'), 'pg-market-price')])
            ]),
            kit.link(_sdT('Checkout'), '#', 'btn btn-primary w-100', _sdT('Checkout Link'))
        ]);

        return kit.section('py-5', _sdT('Marketplace (One Cart)'), [
            kit.row(_sdT('Cart Row'), [
                kit.col(_sdT('Points (in a list)', null, 'Points'), [
                    fx(kit.div('', _sdT('Section Header'), [
                        eyebrow(_sdT('How it works')),
                        kit.h('h2', _sdT('Many makers, one order'), 'h2 fw-semibold mb-3'),
                        kit.p(_sdT('Everything goes into one cart and one checkout.'), 'lead text-body-secondary mb-4')
                    ]), { effect: 'fade', trigger: 'view', duration: 700 }),
                    fx(kit.tag('ul', 'list-unstyled d-grid gap-4 mb-0', _sdT('Points (in a list)', null, 'Points'), [
                        point('bi-basket', _sdT('One cart for every shop'), _sdT('Buy from several makers and pay once; we send it all.')),
                        point('bi-truck', _sdT('Tracked delivery'), _sdT('Every order is packed with care and tracked to your door.')),
                        point('bi-arrow-counterclockwise', _sdT('Easy returns'), _sdT('Not right? Send it back, whichever shop it came from.'))
                    ]), { effect: 'slide-up', trigger: 'view', stagger: 100 })
                ], '6'),
                kit.col(_sdT('Basket'), [
                    fx(basket, { effect: 'slide-up', trigger: 'view', duration: 700, delay: 150 })
                ], '5', '', '', 'offset-lg-1')
            ], 'g-4 g-lg-5 align-items-center')
        ]);
    };

    return {
        prefix: 'market-',
        group: { title: _sdT('Marketplace'), icon: 'bi-shop' },
        items: [
            { label: _sdT('Marketplace: Makers\' Hero'),   type: 'component', icon: 'bi-shop',     extra: { componentType: 'market-hero' },
              desc: _sdT('Ways in by category beside a collage of pieces, each tagged with its maker, and a note that every shop shares one cart.') },
            { label: _sdT('Marketplace: Maker Spotlight'), type: 'component', icon: 'bi-person-badge', extra: { componentType: 'market-maker' },
              desc: _sdT('One maker\'s shop: cover and portrait, the city, the rating, the story and a few facts, beside three of its pieces with their prices.') },
            { label: _sdT('Marketplace: One Cart'),        type: 'component', icon: 'bi-basket',   extra: { componentType: 'market-basket' },
              desc: _sdT('How many makers make one order: three points beside a sample basket with its pieces under their makers, one delivery and one total.') }
        ],
        build: function (ctype) {
            if (ctype === 'market-hero') return buildHero();
            if (ctype === 'market-maker') return buildMaker();
            if (ctype === 'market-basket') return buildBasket();
            return null;
        },
        css: _SD_BLOCK_CSS,
        needs: _SD_BLOCK_CSS_NEEDS
    };
});
