/**
 * Pinegrap - Enterprise Website Platform
 *
 * Charity block family: the sections a charity's site needs that the
 * general palette lacks. The appeal hero (one campaign in one line and its
 * story, beside a gift card: what is raised of the goal on a progress
 * bar, the donors, the gift amounts to choose from and the Donate button,
 * over the campaign's picture tagged with its cause and place), the
 * campaign cards (three campaigns, each with its cause, place, line and a
 * progress bar with what is raised of its goal) and the gift amounts (what
 * each suggested amount pays for, the most given one marked). The impact
 * figures, the steps of a gift, the promises, the spending split, the
 * team, the questions, the News and the newsletter are general blocks
 * (Stats, Content, Services, Team, FAQ, Blog, Newsletter).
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
        // Amounts and figures that line up and never break.
        'pg-charity-figure':   '.pg-charity-figure { font-variant-numeric: tabular-nums; white-space: nowrap; }',
        // A campaign's progress: a <progress> in the palette's colour on a
        // quiet track, drawn the same in every browser.
        'pg-charity-progress': '.pg-charity-progress { -webkit-appearance: none; appearance: none; display: block; width: 100%; height: .625rem; border: 0; border-radius: var(--bs-border-radius-pill); background-color: var(--bs-secondary-bg); color: var(--bs-primary); overflow: hidden; } ' +
                               '.pg-charity-progress::-webkit-progress-bar { background-color: var(--bs-secondary-bg); border-radius: var(--bs-border-radius-pill); } ' +
                               '.pg-charity-progress::-webkit-progress-value { background-color: var(--bs-primary); border-radius: var(--bs-border-radius-pill); } ' +
                               '.pg-charity-progress::-moz-progress-bar { background-color: var(--bs-primary); border-radius: var(--bs-border-radius-pill); }',
        // The gift amounts of the appeal's card: two across on a phone,
        // four across from 576 px, each the same width.
        'pg-charity-amounts':  '.pg-charity-amounts { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .5rem; } ' +
                               '@media (min-width: 576px) { .pg-charity-amounts { grid-template-columns: repeat(4, minmax(0, 1fr)); } }',
        // The cause and place of the appeal's picture: a small card on the
        // body background over its lower left corner.
        'pg-charity-tag':      '.pg-charity-tag { position: absolute; left: 1rem; bottom: 1rem; max-width: calc(100% - 2rem); padding: .4rem .75rem; font-size: .875rem; line-height: 1.3; border-radius: var(--bs-border-radius); background: var(--bs-body-bg); color: var(--bs-body-color); box-shadow: var(--bs-box-shadow-sm); }'
    };

    var _SD_BLOCK_CSS_NEEDS = {
        'charity-appeal':    ['pg-charity-figure', 'pg-charity-progress', 'pg-charity-amounts', 'pg-charity-tag'],
        'charity-campaigns': ['pg-charity-figure', 'pg-charity-progress'],
        'charity-gifts':     ['pg-charity-figure']
    };

    // An interaction the operator can change or remove in the Interactions
    // section; pg_fx keeps the node still under reduced motion.
    var fx = function (node, spec) {
        node.props._fx = spec;
        return node;
    };

    // Small primary text keeps its contrast on bg-body only; on the grey
    // band the line takes the second text colour.
    var eyebrow = function (text, cls) {
        return kit.p(text, 'small text-uppercase fw-semibold mb-2 ' + (cls || 'text-primary'));
    };

    // A campaign's progress: a <progress> whose value is the percent
    // raised, named by the campaign, so a screen reader hears both.
    var progress = function (percent, name) {
        return kit.tag('progress', 'pg-charity-progress', _sdT('Progress Bar'), [], [
            { name: 'value', value: String(percent) },
            { name: 'max', value: '100' },
            { name: 'aria-label', value: name }
        ]);
    };

    // ── Appeal hero ─────────────────────────────────────────────────────
    var buildAppeal = function () {
        var amounts = ['$25', '$50', '$100', '$250'].map(function (a) {
            return kit.link(a, '#', 'btn btn-outline-primary pg-charity-figure', _sdT('Amount'));
        });
        var card = fx(kit.tag('aside', 'card border shadow-sm p-4', _sdT('Gift Card'), [
            kit.h('h2', _sdT('Give to This Campaign'), 'h5 fw-semibold mb-3'),
            kit.div('d-flex flex-wrap align-items-baseline column-gap-2 mb-2', _sdT('Figures'), [
                kit.h('span', '$43,200', 'h3 fw-bold text-body-emphasis mb-0 pg-charity-figure'),
                kit.h('span', _sdT('of a goal of'), 'text-body-secondary'),
                kit.h('span', '$60,000', 'fw-semibold pg-charity-figure')
            ]),
            progress(72, _sdT('Ten Wells for the Dry Valley')),
            kit.div('d-flex justify-content-between small text-body-secondary mt-2 mb-4', _sdT('Figures'), [
                kit.h('span', _sdT('{var}% of the goal', '72'), 'pg-charity-figure'),
                kit.h('span', _sdT('{var} donors', '318'), 'pg-charity-figure')
            ]),
            kit.p(_sdT('Choose Your Gift'), 'small fw-semibold text-body-secondary mb-2'),
            kit.div('pg-charity-amounts mb-3', _sdT('Amounts'), amounts),
            kit.link(_sdT('Donate'), '#', 'btn btn-primary btn-lg w-100 mb-3', _sdT('Link')),
            kit.tag('p', 'small text-body-secondary d-flex align-items-center gap-2 mb-0', _sdT('Note'), [
                kit.icon('bi-shield-check', 'text-primary'),
                kit.h('span', _sdT('Your gift is paid through the site\'s secure checkout.'))
            ])
        ]), { effect: 'slide-up', trigger: 'load', duration: 700, delay: 200 });

        return kit.tag('section', 'py-5 overflow-hidden', _sdT('Charity Appeal'), [
            kit.createNode('container', { fluid: false, cssClass: 'py-lg-4' }, [
                kit.row(_sdT('Hero Row'), [
                    kit.col(_sdT('Hero Text'), [
                        fx(kit.div('', _sdT('Body'), [
                            eyebrow(_sdT('Clean Water') + ' · ' + _sdT('The Dry Valley')),
                            kit.h('h1', _sdT('Ten Wells for the Dry Valley'), 'display-5 fw-bold mb-3'),
                            kit.p(_sdT('Ten deep wells for villages that walk two hours a day for water.'), 'lead text-body-emphasis mb-3'),
                            kit.p(_sdT('In the dry season the river bed of the valley is sand. Ten wells, each with a pump the village keeps itself, bring water to four thousand people all year round.'), 'text-body-secondary mb-4')
                        ]), { effect: 'slide-up', trigger: 'load', duration: 800 }),
                        card
                    ], '6'),
                    kit.col(_sdT('Hero Picture'), [
                        fx(kit.tag('figure', 'position-relative m-0 overflow-hidden rounded-4 bg-body-tertiary', _sdT('Picture'), [
                            kit.div('ratio ratio-1x1', _sdT('Picture Frame'), [
                                kit.img('charity-appeal', 1000, 1000, _sdT('Children carrying water home along the dry river bed'), 'object-fit-cover')
                            ]),
                            kit.tag('figcaption', 'pg-charity-tag', _sdT('Cause'), [
                                kit.h('span', _sdT('Clean Water'), 'd-block fw-semibold text-body-emphasis'),
                                kit.h('span', _sdT('The Dry Valley'), 'd-block text-body-secondary')
                            ])
                        ]), { effect: 'fade', trigger: 'load', duration: 900, delay: 300 })
                    ], '6')
                ], 'align-items-center g-4 g-lg-5')
            ])
        ]);
    };

    // ── Campaign cards ──────────────────────────────────────────────────
    // A campaign: its picture, cause and place, title, line, progress and
    // what is raised of its goal.
    var campaign = function (seed, cause, place, title, text, percent, raised, goal) {
        return kit.col(title, [
            kit.tag('article', 'card h-100 border-0 shadow-sm overflow-hidden', _sdT('Campaign Card'), [
                kit.div('ratio ratio-16x9 bg-body-tertiary', _sdT('Picture Frame'), [
                    kit.img(seed, 800, 450, title, 'object-fit-cover')
                ]),
                kit.div('card-body d-flex flex-column p-4', _sdT('Card Body'), [
                    kit.p(cause + ' · ' + place, 'small text-body-secondary mb-1'),
                    kit.h('h3', title, 'h5 fw-bold mb-2'),
                    kit.p(text, 'small text-body-secondary mb-4'),
                    kit.div('mt-auto', _sdT('Progress'), [
                        progress(percent, title),
                        kit.div('d-flex flex-wrap justify-content-between column-gap-2 small mt-2 mb-3', _sdT('Figures'), [
                            kit.h('span', raised, 'fw-bold text-body-emphasis pg-charity-figure'),
                            kit.h('span', _sdT('{var}% of the goal', String(percent)), 'text-body-secondary pg-charity-figure')
                        ]),
                        kit.p(_sdT('of a goal of') + ' ' + goal, 'small text-body-secondary pg-charity-figure mb-3'),
                        kit.link(_sdT('Give to This Campaign'), '#', 'btn btn-outline-primary w-100', _sdT('Link'))
                    ])
                ])
            ])
        ], '4', '6');
    };
    var buildCampaigns = function () {
        var cards = fx(kit.row(_sdT('Campaigns'), [
            campaign('charity-meals', _sdT('Food and Farming'), _sdT('River District'), _sdT('A Hot Meal at School'),
                _sdT('A warm lunch every school day for twelve hundred children.'), 88, '$22,000', '$25,000'),
            campaign('charity-wells', _sdT('Clean Water'), _sdT('The Dry Valley'), _sdT('Ten Wells for the Dry Valley'),
                _sdT('Ten deep wells for villages that walk two hours a day for water.'), 72, '$43,200', '$60,000'),
            campaign('charity-classroom', _sdT('Education'), _sdT('Hill Country Schools'), _sdT('A Classroom for Every Grade'),
                _sdT('Four new classrooms, so that no grade learns under a tree.'), 45, '$18,000', '$40,000')
        ], 'g-4'), { effect: 'slide-up', trigger: 'view', stagger: 120 });

        return kit.section('py-5 bg-body-tertiary', _sdT('Charity (Campaigns)'), [
            kit.div('d-flex flex-wrap align-items-end justify-content-between gap-3 mb-4', _sdT('Section Header'), [
                kit.div('', _sdT('Section Title'), [
                    eyebrow(_sdT('Campaigns'), 'text-body-secondary'),
                    kit.h('h2', _sdT('Campaigns that need you now'), 'h2 fw-bold mb-0')
                ]),
                kit.link(_sdT('All Campaigns'), '#', 'btn btn-secondary px-4', _sdT('Link'))
            ]),
            cards
        ]);
    };

    // ── Gift amounts ────────────────────────────────────────────────────
    // A suggested amount: its icon, the amount, what it pays for and a
    // link to give it; the most given one carries a badge.
    var gift = function (icon, amount, text, most) {
        var head = [kit.icon(icon, 'fs-3 text-primary')];
        if (most) head.push(kit.h('span', _sdT('Most given'), 'badge text-bg-primary'));
        return kit.col(amount, [
            kit.tag('article', 'card h-100 border p-4 d-flex flex-column', _sdT('Gift Amount'), [
                kit.div('d-flex align-items-start justify-content-between gap-2 mb-3', _sdT('Card Head'), head),
                kit.h('h3', amount, 'display-6 fw-bold mb-2 pg-charity-figure'),
                kit.p(text, 'text-body-secondary mb-4'),
                kit.link(_sdT('Give {var}', amount), '#', 'btn btn-outline-primary mt-auto align-self-start', _sdT('Link'))
            ])
        ], '', '6');
    };
    var buildGifts = function () {
        return kit.section('py-5', _sdT('Charity (Gift Amounts)'), [
            kit.row(_sdT('Row'), [
                kit.col(_sdT('Section Header'), [
                    fx(kit.div('', _sdT('Body'), [
                        eyebrow(_sdT('Choose Your Gift')),
                        kit.h('h2', _sdT('What your gift does'), 'h2 fw-bold mb-3'),
                        kit.p(_sdT('Every amount is put to work in the field. These are a few of the things a gift pays for.'), 'lead text-body-secondary mb-4'),
                        kit.link(_sdT('Give another amount'), '#', 'btn btn-primary px-4', _sdT('Link'))
                    ]), { effect: 'fade', trigger: 'view', duration: 700 })
                ], '4'),
                kit.col(_sdT('Amounts'), [
                    fx(kit.row(_sdT('Amounts'), [
                        gift('bi-journal-text', '$25', _sdT('Books and a school bag for one child for a year.'), false),
                        gift('bi-droplet', '$50', _sdT('A water filter for a family of six.'), true),
                        gift('bi-egg-fried', '$100', _sdT('School lunches for ten children for a month.'), false),
                        gift('bi-house-heart', '$250', _sdT('Two flood relief kits for families who lost their homes.'), false)
                    ], 'g-4'), { effect: 'slide-up', trigger: 'view', stagger: 100 })
                ], '8')
            ], 'g-4 g-lg-5')
        ]);
    };

    return {
        prefix: 'charity-',
        group: { title: _sdT('Charity'), icon: 'bi-heart' },
        items: [
            { label: _sdT('Charity: Appeal Hero'),    type: 'component', icon: 'bi-heart',         extra: { componentType: 'charity-appeal' },
              desc: _sdT('One campaign\'s story beside a gift card: what is raised of the goal on a progress bar, the donors, four gift amounts and the Donate button.') },
            { label: _sdT('Charity: Campaign Cards'), type: 'component', icon: 'bi-bar-chart-line', extra: { componentType: 'charity-campaigns' },
              desc: _sdT('Three campaigns, each with its cause and place, a line, a progress bar and what is raised of its goal.') },
            { label: _sdT('Charity: Gift Amounts'),   type: 'component', icon: 'bi-gift',          extra: { componentType: 'charity-gifts' },
              desc: _sdT('What each suggested amount pays for, the most given one marked, beside a link to give another amount.') }
        ],
        build: function (ctype) {
            if (ctype === 'charity-appeal') return buildAppeal();
            if (ctype === 'charity-campaigns') return buildCampaigns();
            if (ctype === 'charity-gifts') return buildGifts();
            return null;
        },
        css: _SD_BLOCK_CSS,
        needs: _SD_BLOCK_CSS_NEEDS
    };
});
