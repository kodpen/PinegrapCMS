/**
 * Pinegrap - Enterprise Website Platform
 *
 * Bookshop block family: the sections a bookshop needs that the general
 * palette and the Online Store family lack. Staff picks (the book of the
 * week on a panel in the palette's colour with the bookseller's note,
 * beside three more picks, each with the shelf talker the staff wrote for
 * it), the first page (a book's opening page to read before buying, beside
 * its cover, its facts and its price) and read along (the book club's book
 * of the month cut into weekly readings, with the next meeting and the way
 * to join). The shop's categories, promises, offers, reviews, questions,
 * events, blog and newsletter are general or Online Store blocks.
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
        'pg-bookshop-price':   '.pg-bookshop-price { font-variant-numeric: tabular-nums; white-space: nowrap; }',
        // A book's cover: the shape of a book, the theme's corner, a shadow
        // so it stands off the page like a book on a table.
        'pg-bookshop-cover':   '.pg-bookshop-cover { display: block; width: 100%; height: auto; aspect-ratio: 2 / 3; object-fit: cover; border-radius: var(--bs-border-radius-sm); background: var(--bs-tertiary-bg); box-shadow: var(--bs-box-shadow); }',
        // The shelf talker: the card a bookseller writes and clips to the
        // shelf, set off by a bar in the palette's colour.
        'pg-bookshop-talker':  '.pg-bookshop-talker { margin: 0; padding: .75rem 1rem; border-inline-start: .25rem solid var(--bs-primary); border-radius: var(--bs-border-radius); background: var(--bs-tertiary-bg); }',
        // The bookseller's note on the primary panel: a bar in the panel's
        // own text colour.
        'pg-bookshop-quote':   '.pg-bookshop-quote { margin: 0; padding-inline-start: 1rem; border-inline-start: .25rem solid currentColor; }',
        // The opening page: a line length a reader keeps, the first letter
        // dropped over three lines.
        'pg-bookshop-page':    '.pg-bookshop-page { max-width: 42rem; border: var(--bs-border-width) solid var(--bs-border-color); } ' +
                               '.pg-bookshop-page p { line-height: 1.8; } ' +
                               '.pg-bookshop-dropcap::first-letter { float: left; margin: .1em .5rem 0 0; font-size: 3.4em; line-height: .8; font-weight: 700; color: var(--bs-emphasis-color); }',
        // A book's facts: label on the left, value on the right.
        'pg-bookshop-facts':   '.pg-bookshop-facts { display: grid; grid-template-columns: auto 1fr; gap: .35rem 1rem; margin: 0; } ' +
                               '.pg-bookshop-facts dt { font-weight: 400; color: var(--bs-secondary-color); } ' +
                               '.pg-bookshop-facts dd { margin: 0; text-align: end; color: var(--bs-emphasis-color); }',
        // The weekly readings, joined by a line down their numbers.
        'pg-bookshop-weeks':   '.pg-bookshop-weeks { position: relative; } ' +
                               '.pg-bookshop-weeks::before { content: ""; position: absolute; top: 1rem; bottom: 1rem; left: 1.25rem; border-inline-start: 2px solid var(--bs-border-color); } ' +
                               '.pg-bookshop-weeks > li { position: relative; }',
        // A week's number on the line, ringed in the body background so the
        // line stops at it.
        'pg-bookshop-week':    '.pg-bookshop-week { width: 2.5rem; height: 2.5rem; flex-shrink: 0; display: grid; place-items: center; border-radius: 50%; font-weight: 700; box-shadow: 0 0 0 .25rem var(--bs-body-bg); }'
    };

    var _SD_BLOCK_CSS_NEEDS = {
        'bookshop-picks':     ['pg-bookshop-cover', 'pg-bookshop-quote', 'pg-bookshop-talker', 'pg-bookshop-price'],
        'bookshop-excerpt':   ['pg-bookshop-cover', 'pg-bookshop-page', 'pg-bookshop-facts', 'pg-bookshop-price'],
        'bookshop-readalong': ['pg-bookshop-cover', 'pg-bookshop-weeks', 'pg-bookshop-week']
    };

    // An interaction the operator can change or remove in the Interactions
    // section; pg_fx keeps the node still under reduced motion.
    var fx = function (node, spec) {
        node.props._fx = spec;
        return node;
    };

    // Small primary text keeps its contrast on bg-body only; on a grey or
    // tinted surface the line takes the second text colour.
    var eyebrow = function (text, cls) {
        return kit.p(text, 'small text-uppercase fw-semibold mb-2 ' + (cls || 'text-primary'));
    };

    // A span that carries its own text (a number, a price).
    var span = function (text, cls, name, attrs) {
        var props = { tag: 'span', cssClass: cls, text: text, customName: name };
        if (attrs) props._attrs = attrs;
        return kit.createNode('semantic', props, []);
    };

    var cover = function (seed, alt) {
        return kit.img(seed, 400, 600, alt, 'pg-bookshop-cover');
    };

    // ── Staff picks ─────────────────────────────────────────────────────
    // A smaller pick: its cover, title, author, the shelf talker the
    // bookseller wrote and who wrote it, its price.
    var pick = function (seed, title, author, note, who, price) {
        return kit.col(title, [
            kit.tag('article', 'card h-100 border-0 shadow-sm', title, [
                kit.div('card-body d-flex flex-column', _sdT('Card Body'), [
                    kit.div('col-5 col-sm-4 col-md-12 mb-3', _sdT('Cover'), [cover(seed, title)]),
                    kit.h('h3', title, 'h6 fw-bold mb-1'),
                    kit.p(author, 'small text-body-secondary mb-3'),
                    kit.tag('blockquote', 'pg-bookshop-talker small mb-2', _sdT('Shelf Talker'), [
                        kit.p(note, 'fst-italic mb-0')
                    ]),
                    kit.p(who, 'small text-body-secondary mb-3'),
                    span(price, 'pg-bookshop-price fw-bold mt-auto', _sdT('Price'))
                ])
            ])
        ], '', '4');
    };
    var buildPicks = function () {
        // The cover over the words: the panel is a third of the row on a
        // wide screen, too narrow for the two side by side.
        var featured = kit.tag('article', 'h-100 rounded-4 p-4 p-lg-5 text-bg-primary', _sdT('Book of the week'), [
            kit.div('col-6 col-sm-4 col-lg-6 mb-4', _sdT('Cover'), [cover('bookshop-lighthouse', _sdT('The Lighthouse Year'))]),
            kit.h('span', _sdT('Book of the week'), 'badge text-bg-secondary mb-3'),
            kit.h('h3', _sdT('The Lighthouse Year'), 'h2 fw-bold mb-1'),
            kit.p(_sdT('by Jane Cooper'), 'mb-3'),
            // On the primary panel the note takes the panel's own text
            // colour: no grey, no opacity.
            kit.tag('blockquote', 'pg-bookshop-quote mb-2', _sdT('Shelf Talker'), [
                kit.p(_sdT('“Quiet, funny and impossible to put down.”'), 'lead fst-italic mb-0')
            ]),
            kit.p(_sdT('Picked by Jane, the counter'), 'small fw-semibold mb-4'),
            kit.div('d-flex flex-wrap align-items-center gap-2', _sdT('Buttons'), [
                span(_sdT('$18.00'), 'pg-bookshop-price fs-4 fw-bold me-2', _sdT('Price')),
                kit.link(_sdT('Add to basket'), '#', 'btn btn-secondary px-4', _sdT('Basket Link')),
                kit.link(_sdT('Read the first page'), '#', 'btn btn-link text-reset', _sdT('Excerpt Link'))
            ])
        ]);
        var picks = fx(kit.row(_sdT('More Picks'), [
            pick('bookshop-orchard', _sdT('The Salt Orchard'), _sdT('by Mira Holt'),
                _sdT('“A family, an island and one long summer. I read it in two evenings.”'), _sdT('Picked by Alex, stationery'), _sdT('$14.00')),
            pick('bookshop-trains', _sdT('Night Trains of the North'), _sdT('by Tomas Berg'),
                _sdT('“Travel writing that smells of coffee and cold air.”'), _sdT('Picked by Sam, workshops'), _sdT('$19.00')),
            pick('bookshop-questions', _sdT('A Small Book of Big Questions'), _sdT('by Ada Lin'),
                _sdT('“The book I give to anyone who says they do not read.”'), _sdT('Picked by Jane, the counter'), _sdT('$14.00'))
        ], 'g-3'), { effect: 'slide-up', trigger: 'view', stagger: 120 });

        return kit.section('py-5', _sdT('Bookshop (Staff Picks)'), [
            kit.div('mb-4', _sdT('Section Header'), [
                eyebrow(_sdT('Staff picks of the week')),
                kit.h('h2', _sdT('Books we cannot stop talking about'), 'h2 fw-bold mb-2'),
                kit.p(_sdT('Every week the people behind the counter choose the books, notebooks and pens they would press into your hands.'), 'text-body-secondary mb-0')
            ]),
            kit.row(_sdT('Picks Row'), [
                kit.col(_sdT('Book of the week'), [
                    fx(featured, { effect: 'fade', trigger: 'view', duration: 700 })
                ], '5'),
                kit.col(_sdT('More Picks'), [picks], '7')
            ], 'g-4')
        ]);
    };

    // ── First page ──────────────────────────────────────────────────────
    // A fact of the book: its label and value.
    var fact = function (term, value) {
        return [
            kit.tag('dt', '', _sdT('Term'), [kit.h('span', term)]),
            kit.tag('dd', '', _sdT('Value'), [kit.h('span', value)])
        ];
    };
    var buildExcerpt = function () {
        var book = kit.div('', _sdT('Book'), [
            kit.div('col-6 col-sm-5 col-lg-8 mx-auto mb-4', _sdT('Cover'), [cover('bookshop-lighthouse', _sdT('The Lighthouse Year'))]),
            kit.tag('dl', 'pg-bookshop-facts small mb-0', _sdT('Book Facts'), [].concat(
                fact(_sdT('Author'), _sdT('Jane Cooper')),
                fact(_sdT('Format'), _sdT('Hardback')),
                fact(_sdT('Pages'), '312'),
                fact(_sdT('Reading time'), _sdT('About 9 hours'))
            ))
        ]);
        var page = kit.tag('article', 'pg-bookshop-page bg-body rounded-3 shadow-sm p-4 p-lg-5 mb-4', _sdT('Opening Page'), [
            kit.h('h3', _sdT('Chapter One'), 'small text-uppercase fw-semibold text-body-secondary mb-3'),
            kit.p(_sdT('The lamp went out on the first night of the year, and nobody on the island noticed but me.'), 'pg-bookshop-dropcap mb-3'),
            kit.p(_sdT('I had come for the quiet. My aunt had kept the light for thirty winters, and when she left it to me I thought I would stay a season, write a little and leave before the storms.'), 'mb-3'),
            kit.p(_sdT('Instead I climbed the hundred and twelve steps that evening with a torch in my teeth, and found a letter waiting at the top.'), 'mb-0')
        ]);

        return kit.section('py-5 bg-body-tertiary', _sdT('Bookshop (First Page)'), [
            kit.row(_sdT('Excerpt Row'), [
                kit.col(_sdT('Book'), [
                    fx(book, { effect: 'fade', trigger: 'view', duration: 700 })
                ], '4'),
                kit.col(_sdT('Opening Page'), [
                    eyebrow(_sdT('Before you buy'), 'text-body-secondary'),
                    kit.h('h2', _sdT('Read the first page'), 'h2 fw-bold mb-2'),
                    kit.p(_sdT('The opening of the book of the week, as it is printed. If it keeps you reading, the rest is on the shelf.'), 'text-body-secondary mb-4'),
                    fx(page, { effect: 'slide-up', trigger: 'view', duration: 800 }),
                    kit.div('d-flex flex-wrap align-items-center gap-2', _sdT('Buttons'), [
                        span(_sdT('$18.00'), 'pg-bookshop-price fs-4 fw-bold text-body-emphasis me-2', _sdT('Price')),
                        kit.link(_sdT('Add to basket'), '#', 'btn btn-primary px-4', _sdT('Basket Link')),
                        // A second action on the grey band: solid, as an
                        // outline button loses its contrast there.
                        kit.link(_sdT('Reserve a copy'), '#', 'btn btn-secondary px-4', _sdT('Reserve Link'))
                    ])
                ], '8')
            ], 'g-4 g-lg-5 align-items-center')
        ]);
    };

    // ── Read along ──────────────────────────────────────────────────────
    // A week of the reading: its number on the line (hidden from a screen
    // reader, which reads the heading), the chapters and what to look for.
    var week = function (n, title, prompt, pages, current) {
        var head = [kit.h('h3', title, 'h6 fw-bold mb-0')];
        if (current) head.push(kit.h('span', _sdT('This week'), 'badge text-bg-secondary'));
        return kit.tag('li', 'd-flex gap-3', title, [
            span(n, 'pg-bookshop-week ' + (current ? 'text-bg-primary' : 'bg-body-secondary text-body-emphasis'), _sdT('Week Number'), [{ name: 'aria-hidden', value: 'true' }]),
            kit.div('pt-2', _sdT('Text'), [
                kit.div('d-flex flex-wrap align-items-center gap-2 mb-1', _sdT('Week Heading'), head),
                kit.p(prompt, 'text-body-secondary mb-1'),
                kit.p(pages, 'small fw-semibold text-body-emphasis mb-0')
            ])
        ]);
    };
    var buildReadAlong = function () {
        var side = kit.div('', _sdT('Club Book'), [
            kit.div('d-flex gap-3 align-items-center mb-4', _sdT('Book Row'), [
                kit.div('col-4 col-sm-3 col-lg-4', _sdT('Cover'), [cover('bookshop-lighthouse', _sdT('The Lighthouse Year'))]),
                kit.div('flex-grow-1 min-w-0', _sdT('Details'), [
                    eyebrow(_sdT('The book club')),
                    kit.h('h2', _sdT('Read along with us'), 'h2 fw-bold mb-2'),
                    kit.p(_sdT('This month we read The Lighthouse Year together, a few chapters a week, and talk it over on Thursday evenings.'), 'text-body-secondary mb-0')
                ])
            ]),
            kit.div('d-flex gap-3 rounded-3 p-3 mb-4 bg-primary-subtle text-primary-emphasis', _sdT('Next meeting'), [
                kit.icon('bi-calendar-event', 'fs-4'),
                kit.div('', _sdT('Text'), [
                    kit.p(_sdT('Next meeting'), 'fw-bold mb-1'),
                    kit.p(_sdT('Thursday at 19:00 in the reading room upstairs. Coffee and cake are on us.'), 'mb-0')
                ])
            ]),
            kit.div('d-flex flex-wrap gap-2', _sdT('Buttons'), [
                kit.link(_sdT('Join the book club'), '#', 'btn btn-primary px-4', _sdT('Club Link')),
                kit.link(_sdT('Buy the book'), '#', 'btn btn-outline-primary px-4', _sdT('Book Link'))
            ])
        ]);
        var weeks = kit.tag('ol', 'pg-bookshop-weeks list-unstyled d-grid gap-4 mb-0', _sdT('Weekly Readings'), [
            week('1', _sdT('Week 1: chapters 1 to 6'), _sdT('The island, the lamp and the letter. Who wrote it, do you think?'), _sdT('About 70 pages'), false),
            week('2', _sdT('Week 2: chapters 7 to 12'), _sdT('Winter comes in. Watch how the town talks about the aunt.'), _sdT('About 80 pages'), true),
            week('3', _sdT('Week 3: chapters 13 to 19'), _sdT('The storm chapters. Mark the line that stayed with you.'), _sdT('About 85 pages'), false),
            week('4', _sdT('Week 4: chapters 20 to the end'), _sdT('The last letter. Bring your theory to the meeting.'), _sdT('About 75 pages'), false)
        ]);

        return kit.section('py-5', _sdT('Bookshop (Read Along)'), [
            kit.row(_sdT('Read Along Row'), [
                kit.col(_sdT('Club Book'), [
                    fx(side, { effect: 'fade', trigger: 'view', duration: 700 })
                ], '5'),
                kit.col(_sdT('Weekly Readings'), [
                    fx(weeks, { effect: 'slide-up', trigger: 'view', stagger: 100 })
                ], '7')
            ], 'g-4 g-lg-5')
        ]);
    };

    return {
        prefix: 'bookshop-',
        group: { title: _sdT('Bookshop'), icon: 'bi-book-half' },
        items: [
            { label: _sdT('Bookshop: Staff Picks'), type: 'component', icon: 'bi-bookmark-heart', extra: { componentType: 'bookshop-picks' },
              desc: _sdT('The book of the week on a panel in the palette\'s colour with the bookseller\'s note, beside three more picks, each with its shelf talker.') },
            { label: _sdT('Bookshop: First Page'),  type: 'component', icon: 'bi-file-text',      extra: { componentType: 'bookshop-excerpt' },
              desc: _sdT('A book\'s opening page to read before buying, with a dropped first letter, beside its cover, its facts, its price and two buttons.') },
            { label: _sdT('Bookshop: Read Along'),  type: 'component', icon: 'bi-journal-bookmark', extra: { componentType: 'bookshop-readalong' },
              desc: _sdT('The book club\'s book of the month cut into four weekly readings on a line, beside the next meeting and the way to join.') }
        ],
        build: function (ctype) {
            if (ctype === 'bookshop-picks') return buildPicks();
            if (ctype === 'bookshop-excerpt') return buildExcerpt();
            if (ctype === 'bookshop-readalong') return buildReadAlong();
            return null;
        },
        css: _SD_BLOCK_CSS,
        needs: _SD_BLOCK_CSS_NEEDS
    };
});
