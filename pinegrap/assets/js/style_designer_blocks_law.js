/**
 * Pinegrap - Enterprise Website Platform
 *
 * Law Firm block family: the sections a law firm's, a notary's or a legal
 * adviser's site needs that the general palette lacks. The counsel hero
 * (the welcome beside what the first consultation promises: free, checked
 * for conflicts, confidential and priced in writing), the case results
 * (recent matters as a ledger, each with its area, what was done and how
 * it ended, under the note that a past result promises nothing) and the
 * conflict check (why the firm asks for the other side's name before it
 * takes a matter). The practice areas, the lawyers, the fees, the steps of
 * a matter, the clients' words, the offices and the questions are general
 * blocks (Services, Team, Pricing, Steps, Social Proof, Locations, FAQ).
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
        // The first consultation's promises: a card ruled in the palette's
        // primary on its starting edge, its points apart by a thin line.
        'pg-law-brief':  '.pg-law-brief { border: 1px solid var(--bs-border-color); border-inline-start: .25rem solid var(--bs-primary); border-radius: var(--bs-border-radius-lg); background: var(--bs-body-bg); } ' +
                         '.pg-law-brief li + li { border-top: 1px solid var(--bs-border-color-translucent); }',
        // Case results as a ledger: one matter a row, the area, the matter
        // and the outcome side by side from 768 px, stacked on a phone.
        'pg-law-ledger': '.pg-law-ledger > li { display: grid; gap: .5rem 2rem; padding: 1.5rem 0; border-top: 1px solid var(--bs-border-color); } ' +
                         '.pg-law-ledger > li:last-child { border-bottom: 1px solid var(--bs-border-color); } ' +
                         '@media (min-width: 768px) { .pg-law-ledger > li { grid-template-columns: 11rem 1fr 15rem; align-items: start; } } ' +
                         '.pg-law-ledger .pg-law-area { font-size: .75em; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; color: var(--bs-secondary-color); } ' +
                         '.pg-law-ledger .pg-law-outcome { padding-inline-start: .75rem; border-inline-start: 2px solid var(--bs-primary); }',
        // A step of the conflict check, numbered by the list itself.
        'pg-law-checks': '.pg-law-checks { counter-reset: pg-law-check; } ' +
                         '.pg-law-checks > li { counter-increment: pg-law-check; position: relative; padding-inline-start: 3.25rem; } ' +
                         '.pg-law-checks > li::before { content: counter(pg-law-check); position: absolute; inset-inline-start: 0; top: 0; display: inline-flex; align-items: center; justify-content: center; width: 2.25rem; height: 2.25rem; border: 1px solid var(--bs-primary); border-radius: 50%; font-weight: 600; color: var(--bs-emphasis-color); font-variant-numeric: tabular-nums; }'
    };

    var _SD_BLOCK_CSS_NEEDS = {
        'law-counsel':  ['pg-law-brief'],
        'law-results':  ['pg-law-ledger'],
        'law-conflict': ['pg-law-checks']
    };

    // An interaction the operator can change or remove in the Interactions
    // section; pg_fx keeps the node still under reduced motion. A firm's
    // pages stay quiet: one fade a block.
    var fx = function (node, spec) {
        node.props._fx = spec;
        return node;
    };

    // The small line above a title, in the body's second colour: the bare
    // primary is too faint for small text on a dark page without a palette.
    var eyebrow = function (text) {
        return kit.p(text, 'small text-uppercase fw-semibold text-body-secondary mb-2');
    };

    // A list item: an icon and the words beside it.
    var point = function (icon, title, text) {
        return kit.tag('li', 'd-flex gap-3 py-3', title, [
            kit.icon(icon, 'fs-5 text-primary flex-shrink-0'),
            kit.div('', _sdT('Text'), [
                kit.h('span', title, 'd-block fw-semibold'),
                kit.h('span', text, 'd-block small text-body-secondary')
            ])
        ]);
    };

    // ── Counsel hero ────────────────────────────────────────────────────
    var buildCounsel = function () {
        var brief = fx(kit.tag('aside', 'pg-law-brief p-4 shadow-sm', _sdT('First Consultation'), [
            kit.h('h2', _sdT('Your first consultation'), 'h5 fw-semibold mb-1'),
            kit.p(_sdT('What we promise before you tell us anything.'), 'small text-body-secondary mb-2'),
            kit.tag('ul', 'list-unstyled mb-3', _sdT('Promises'), [
                point('bi-clock', _sdT('Thirty minutes, free of charge'), _sdT('By video, by phone or at the office, without obligation.')),
                point('bi-shield-check', _sdT('A conflict check first'), _sdT('We make sure we do not act for the other side.')),
                point('bi-lock', _sdT('Confidential from the first line'), _sdT('Kept under professional secrecy, whether or not we take the matter.')),
                point('bi-file-earmark-text', _sdT('The fee in writing'), _sdT('A written offer before any work begins.'))
            ]),
            kit.div('d-flex align-items-center gap-2 small', _sdT('Phone'), [
                kit.icon('bi-telephone', 'text-primary'),
                kit.h('span', _sdT('A hearing this week? Call +90 555 000 00 00'), 'fw-semibold')
            ])
        ]), { effect: 'fade', trigger: 'load', duration: 700, delay: 200 });

        return kit.tag('section', 'py-5 border-bottom', _sdT('Law Firm Hero'), [
            kit.createNode('container', { fluid: false, cssClass: 'py-lg-4' }, [
                kit.row(_sdT('Hero Row'), [
                    kit.col(_sdT('Hero Text'), [
                        eyebrow(_sdT('Attorneys at law')),
                        kit.h('h1', _sdT('Clear advice when it matters most'), 'display-4 fw-semibold mb-4'),
                        kit.p(_sdT('Companies, employers, property owners and families come to us for advice they can act on, a fee agreed in advance and a lawyer who answers.'), 'lead text-body-secondary mb-4'),
                        kit.div('d-flex flex-wrap gap-2 mb-4', _sdT('Buttons'), [
                            kit.btn(_sdT('Book a Consultation'), 'primary', 'lg'),
                            kit.btn(_sdT('Practice Areas'), 'outline-secondary', 'lg')
                        ]),
                        kit.p(_sdT('Nothing on this site is legal advice until we agree in writing to act for you.'), 'small text-body-secondary mb-0')
                    ], '7'),
                    kit.col(_sdT('First Consultation'), [brief], '5')
                ], 'align-items-center g-4 g-lg-5')
            ])
        ]);
    };

    // ── Case results ────────────────────────────────────────────────────
    // A matter of the ledger: its area, what was at stake and what was
    // done, and how it ended with how long it took.
    var matter = function (area, title, text, outcome, length) {
        return kit.tag('li', '', title, [
            kit.h('span', area, 'pg-law-area'),
            kit.div('', _sdT('Matter'), [
                kit.h('h3', title, 'h5 fw-semibold mb-1'),
                kit.p(text, 'small text-body-secondary mb-0')
            ]),
            kit.div('pg-law-outcome', _sdT('Outcome'), [
                kit.h('span', outcome, 'd-block fw-semibold'),
                kit.h('span', length, 'd-block small text-body-secondary')
            ])
        ]);
    };
    var buildResults = function () {
        return kit.section('py-5', _sdT('Law Firm (Case Results)'), [
            fx(kit.div('row g-4 align-items-end mb-4', _sdT('Section Header'), [
                kit.div('col-lg-8', _sdT('Title'), [
                    eyebrow(_sdT('Track record')),
                    kit.h('h2', _sdT('Recent results'), 'h2 fw-semibold mb-2'),
                    kit.p(_sdT('A selection of recent matters, told with the clients\' permission and without their names.'), 'text-body-secondary mb-0')
                ]),
                kit.div('col-lg-4 text-lg-end', _sdT('Link'), [
                    kit.link(_sdT('All results'), '#', 'btn btn-outline-primary', _sdT('Results Link'))
                ])
            ]), { effect: 'fade', trigger: 'view', duration: 600 }),
            fx(kit.tag('ol', 'pg-law-ledger list-unstyled mb-4', _sdT('Matters'), [
                matter(_sdT('Corporate & Commercial'), _sdT('Sale of a family company'), _sdT('Due diligence, the share purchase agreement and the closing for the sellers.'), _sdT('Sold on the agreed terms'), _sdT('Closed in 5 months')),
                matter(_sdT('Employment'), _sdT('Dismissal of a senior manager'), _sdT('A claim for unpaid bonuses and severance against a logistics company.'), _sdT('Settled at mediation'), _sdT('Closed in 2 months')),
                matter(_sdT('Real Estate'), _sdT('A building contract left unfinished'), _sdT('Twelve flat owners against a contractor who stopped work.'), _sdT('Title deeds transferred'), _sdT('Closed in 14 months')),
                matter(_sdT('Intellectual Property'), _sdT('A copied brand name'), _sdT('An opposition and a court claim against a look-alike trade mark.'), _sdT('Registration cancelled'), _sdT('Closed in 9 months'))
            ]), { effect: 'fade', trigger: 'view', duration: 700, stagger: 100 }),
            kit.div('d-flex gap-2 small text-body-secondary', _sdT('Note'), [
                kit.icon('bi-info-circle'),
                kit.h('span', _sdT('Every matter is different; past results do not promise the outcome of another case.'))
            ], [{ name: 'role', value: 'note' }])
        ]);
    };

    // ── Conflict check ──────────────────────────────────────────────────
    var check = function (title, text) {
        return kit.tag('li', 'mb-4', title, [
            kit.h('h3', title, 'h6 fw-semibold mb-1'),
            kit.p(text, 'small text-body-secondary mb-0')
        ]);
    };
    var buildConflict = function () {
        return kit.section('py-5 bg-body-tertiary', _sdT('Law Firm (Conflict Check)'), [
            kit.row(_sdT('Conflict Row'), [
                kit.col(_sdT('Why We Ask'), [
                    fx(kit.div('', _sdT('Body'), [
                        eyebrow(_sdT('Before we take your matter')),
                        kit.h('h2', _sdT('Why we ask for the other side\'s name'), 'h3 fw-semibold mb-3'),
                        kit.p(_sdT('A lawyer may not advise both sides of the same matter. So before your first consultation we look for the other party among our clients, past and present.'), 'text-body-secondary mb-3'),
                        kit.p(_sdT('Only the name is checked; what you wrote stays with the lawyer who reads it.'), 'small text-body-secondary mb-4'),
                        kit.link(_sdT('Book a Consultation'), '#', 'btn btn-primary px-4', _sdT('Consultation Link'))
                    ]), { effect: 'fade', trigger: 'view', duration: 600 })
                ], '5'),
                kit.col(_sdT('The Check'), [
                    fx(kit.tag('ol', 'pg-law-checks list-unstyled mb-0', _sdT('Steps'), [
                        check(_sdT('You name the other party'), _sdT('A person or a company, on the form or by phone.')),
                        check(_sdT('We search our files'), _sdT('Clients, former clients and the parties of their matters.')),
                        check(_sdT('We answer within one working day'), _sdT('Clear: your consultation is booked. A conflict: we tell you, and suggest another firm.'))
                    ]), { effect: 'fade', trigger: 'view', duration: 700, delay: 150 })
                ], '6', '', '', 'offset-lg-1')
            ], 'align-items-center g-4')
        ]);
    };

    return {
        prefix: 'law-',
        group: { title: _sdT('Law Firm'), icon: 'bi-bank' },
        items: [
            { label: _sdT('Law Firm: Counsel Hero'), type: 'component', icon: 'bi-bank',         extra: { componentType: 'law-counsel' },
              desc: _sdT('A headline and two buttons beside a card of what the first consultation promises: free, checked, confidential, priced in writing.') },
            { label: _sdT('Law Firm: Case Results'), type: 'component', icon: 'bi-journal-check', extra: { componentType: 'law-results' },
              desc: _sdT('Recent matters as a ledger: practice area, what was done, the outcome and how long it took, under a note that results promise nothing.') },
            { label: _sdT('Law Firm: Conflict Check'), type: 'component', icon: 'bi-shield-check', extra: { componentType: 'law-conflict' },
              desc: _sdT('Why the firm asks for the other side\'s name before it takes a matter, with the check in three numbered steps.') }
        ],
        build: function (ctype) {
            if (ctype === 'law-counsel') return buildCounsel();
            if (ctype === 'law-results') return buildResults();
            if (ctype === 'law-conflict') return buildConflict();
            return null;
        },
        css: _SD_BLOCK_CSS,
        needs: _SD_BLOCK_CSS_NEEDS
    };
});
