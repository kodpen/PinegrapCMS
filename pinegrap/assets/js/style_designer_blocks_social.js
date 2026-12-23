/**
 * Pinegrap - Enterprise Website Platform
 *
 * Social Community block family: the sections a members' photo community
 * needs that the general palette lacks. The community hero (the
 * invitation to join beside a mosaic of members' photos, with the faces of
 * a few members and one post pinned over its corner: who took it, where,
 * its caption, topic and comment count), the feed post (one member's photo
 * as the feed shows it: the member, the place and the topic over the
 * picture, the comments, save, share and report actions, the caption, the
 * tags and the first comments, beside the trending tags and the topics)
 * and the member profile (a member's picture, name, words, counts and
 * interests beside a grid of their latest photos, each with its comment
 * count). The community's figures, the steps to the first post, the
 * guidelines, the questions, the news and the newsletter are general
 * blocks (Marketing, Features, FAQ, Blog, Newsletter).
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
        // A member's picture keeps its frame whatever the photo's shape:
        // small beside a name, large on a profile.
        'pg-social-avatar':   '.pg-social-avatar { width: 2.5rem; height: 2.5rem; } .pg-social-avatar-lg { width: 6rem; height: 6rem; }',
        // A row of members' faces, each over the last; the ring is the
        // page's own background, so it reads in a light and a dark theme.
        'pg-social-faces':    '.pg-social-faces { display: flex; margin: 0; padding: 0; list-style: none; } ' +
                              '.pg-social-faces li + li { margin-left: -.75rem; } ' +
                              '.pg-social-faces img { width: 2.75rem; height: 2.75rem; border: 3px solid var(--bs-body-bg); }',
        // The hero's photos: a large one over two rows and five beside and
        // under it, three across.
        'pg-social-mosaic':   '.pg-social-mosaic { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); grid-auto-rows: 6.5rem; gap: .5rem; } ' +
                              '@media (min-width: 768px) { .pg-social-mosaic { grid-auto-rows: 9rem; gap: .75rem; } } ' +
                              '.pg-social-mosaic > :first-child { grid-column: span 2; grid-row: span 2; }',
        // A photo tile: the photo fills it and grows a little under the
        // pointer; it stays still under reduced motion.
        'pg-social-tile':     '.pg-social-tile { position: relative; display: block; overflow: hidden; border-radius: var(--bs-border-radius-lg); background: var(--bs-secondary-bg); } ' +
                              '.pg-social-tile img { display: block; width: 100%; height: 100%; object-fit: cover; transition: transform .3s ease; } ' +
                              '.pg-social-tile:hover img, .pg-social-tile:focus-visible img { transform: scale(1.04); } ' +
                              '@media (prefers-reduced-motion: reduce) { .pg-social-tile img { transition: none; } .pg-social-tile:hover img, .pg-social-tile:focus-visible img { transform: none; } }',
        // A tile's comment count: a small chip on the page's background in
        // its corner, so its words read on any photo and in either theme.
        'pg-social-count':    '.pg-social-count { position: absolute; right: .5rem; bottom: .5rem; display: inline-flex; align-items: center; gap: .3rem; padding: .15rem .5rem; font-size: .75rem; font-weight: 600; border-radius: var(--bs-border-radius); background: var(--bs-body-bg); color: var(--bs-body-color); font-variant-numeric: tabular-nums; box-shadow: var(--bs-box-shadow-sm); }',
        // The post pinned on the hero's mosaic: under it on a phone, over
        // its lower left corner from 992 px up.
        'pg-social-pin':      '.pg-social-pin { position: relative; margin-top: 1rem; } ' +
                              '@media (min-width: 992px) { .pg-social-pin { position: absolute; left: -2.5rem; bottom: -1.5rem; margin-top: 0; width: 19rem; } }',
        // A post's actions in a row; the report link sits apart at its end.
        'pg-social-actions':  '.pg-social-actions { display: flex; flex-wrap: wrap; align-items: center; gap: .25rem 1.25rem; margin: 0; padding: 0; list-style: none; } ' +
                              '.pg-social-actions li { display: inline-flex; align-items: center; gap: .35rem; font-variant-numeric: tabular-nums; } ' +
                              '.pg-social-actions li:last-child { margin-left: auto; }',
        // The first comments under a post: a small picture beside each.
        'pg-social-comments': '.pg-social-comments { display: grid; gap: .75rem; margin: 0; padding: 0; list-style: none; } ' +
                              '.pg-social-comments li { display: flex; align-items: flex-start; gap: .6rem; } ' +
                              '.pg-social-comments img { width: 2rem; height: 2rem; }',
        // The trending tags: a rank, the tag and its post count on a line,
        // a hairline between them.
        'pg-social-tags':     '.pg-social-tags { margin: 0; padding: 0; list-style: none; counter-reset: pg-social-tag; } ' +
                              '.pg-social-tags li { display: flex; align-items: baseline; gap: .75rem; padding: .6rem 0; border-bottom: 1px solid var(--bs-border-color); } ' +
                              '.pg-social-tags li::before { counter-increment: pg-social-tag; content: counter(pg-social-tag); min-width: 1.25rem; font-weight: 700; color: var(--bs-secondary-color); font-variant-numeric: tabular-nums; } ' +
                              '.pg-social-tags li > span { margin-left: auto; font-size: .875em; color: var(--bs-secondary-color); font-variant-numeric: tabular-nums; white-space: nowrap; }',
        // The column beside a post stays in view while it scrolls, from
        // 992 px up.
        'pg-social-aside':    '@media (min-width: 992px) { .pg-social-aside { position: sticky; top: 1.5rem; } }',
        // A member's counts: three cells, the figure over its name.
        'pg-social-counts':   '.pg-social-counts { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); margin: 0; border-top: 1px solid var(--bs-border-color); border-bottom: 1px solid var(--bs-border-color); } ' +
                              '.pg-social-counts > div { display: flex; flex-direction: column-reverse; padding: .75rem .25rem; } ' +
                              '.pg-social-counts > div + div { border-left: 1px solid var(--bs-border-color); } ' +
                              '.pg-social-counts dt { font-size: .75em; font-weight: 600; color: var(--bs-secondary-color); } ' +
                              '.pg-social-counts dd { margin: 0; font-size: 1.25rem; font-weight: 700; color: var(--bs-emphasis-color); font-variant-numeric: tabular-nums; }',
        // A member's photos: two across on a phone, three from 768 px.
        'pg-social-grid':     '.pg-social-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .5rem; } ' +
                              '@media (min-width: 768px) { .pg-social-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .75rem; } }'
    };

    var _SD_BLOCK_CSS_NEEDS = {
        'social-hero':    ['pg-social-avatar', 'pg-social-faces', 'pg-social-mosaic', 'pg-social-tile', 'pg-social-pin'],
        'social-feed':    ['pg-social-avatar', 'pg-social-actions', 'pg-social-comments', 'pg-social-tags', 'pg-social-aside'],
        'social-profile': ['pg-social-avatar', 'pg-social-counts', 'pg-social-grid', 'pg-social-tile', 'pg-social-count', 'pg-ratio-1x1']
    };

    // An interaction the operator can change or remove in the Interactions
    // section; pg_fx keeps the node still under reduced motion.
    var fx = function (node, spec) {
        node.props._fx = spec;
        return node;
    };

    var eyebrow = function (text) {
        return kit.p(text, 'small text-uppercase fw-semibold text-body-secondary mb-2');
    };

    // A member's round picture. The name beside it says who it is, so its
    // alternative text is empty unless one is given.
    var avatar = function (seed, cls, alt) {
        return kit.img('social-' + seed, 160, 160, alt || '', ('rounded-circle object-fit-cover flex-shrink-0 ' + (cls === undefined ? 'pg-social-avatar' : cls)).trim());
    };

    // A topic as the template shows it: a soft badge of the palette.
    var topic = function (text) {
        return kit.h('span', text, 'badge bg-primary-subtle text-primary-emphasis');
    };

    // ── Community hero ──────────────────────────────────────────────────
    var buildHero = function () {
        var faces = kit.tag('ul', 'pg-social-faces', _sdT('Members'), ['ayse', 'mert', 'elif', 'can'].map(function (seed) {
            return kit.tag('li', '', _sdT('Member'), [avatar('face-' + seed, '')]);
        }));
        var photos = [
            ['harbour', _sdT('Fishing boats in the harbour at sunrise')],
            ['tram', _sdT('A red tram in the rain')],
            ['market', _sdT('Spices piled high at the market')],
            ['cat', _sdT('A cat asleep on a sunny step')],
            ['bridge', _sdT('A bridge lit up at night')],
            ['coffee', _sdT('Coffee and a book by the window')]
        ].map(function (p) {
            return kit.div('pg-social-tile', _sdT('Photo'), [kit.img('social-' + p[0], 800, 800, p[1], '')]);
        });
        var pin = fx(kit.tag('article', 'pg-social-pin card border shadow p-3', _sdT('Pinned Post'), [
            kit.div('d-flex align-items-center gap-2 mb-2', _sdT('Member'), [
                avatar('ayse'),
                kit.div('flex-grow-1', _sdT('Text'), [
                    kit.h('span', 'Ayşe Kaya', 'd-block small fw-semibold'),
                    kit.h('span', _sdT('Old Town'), 'd-block small text-body-secondary')
                ]),
                topic(_sdT('Street'))
            ]),
            kit.h('h2', _sdT('Morning light on the old harbour'), 'h6 fw-semibold mb-2'),
            kit.div('d-flex align-items-center gap-1 small text-body-secondary', _sdT('Comments'), [
                kit.icon('bi-chat', ''),
                kit.h('span', _sdT('{var} comments', '24'))
            ])
        ]), { effect: 'fade', trigger: 'load', duration: 600, delay: 400 });

        return kit.tag('section', 'py-5 overflow-hidden', _sdT('Community Hero'), [
            kit.createNode('container', { fluid: false, cssClass: 'py-lg-4' }, [
                kit.row(_sdT('Hero Row'), [
                    kit.col(_sdT('Hero Text'), [
                        fx(kit.div('', _sdT('Body'), [
                            eyebrow(_sdT('A photo community')),
                            kit.h('h1', _sdT('Share the photos you love, meet the people who take them'), 'display-5 fw-bold mb-3'),
                            kit.p(_sdT('Post a picture with its story, explore by topic and tag, and talk about it with people who see the world the same way.'), 'lead text-body-secondary mb-4'),
                            kit.div('d-flex flex-wrap gap-2 mb-4', _sdT('Buttons'), [
                                kit.link(_sdT('Join the Community'), '#', 'btn btn-primary btn-lg px-4', _sdT('Join Link')),
                                kit.link(_sdT('Look around first'), '#', 'btn btn-outline-primary btn-lg px-4', _sdT('Explore Link'))
                            ]),
                            kit.div('d-flex align-items-center gap-3', _sdT('Members'), [
                                faces,
                                kit.p(_sdT('{var} members share their photos here', '4,800'), 'small text-body-secondary mb-0')
                            ])
                        ]), { effect: 'slide-up', trigger: 'load', duration: 800 })
                    ], '6'),
                    kit.col(_sdT('Hero Pictures'), [
                        kit.div('position-relative ms-lg-5', _sdT('Picture Stack'), [
                            fx(kit.div('pg-social-mosaic', _sdT('Photos'), photos), { effect: 'fade', trigger: 'load', duration: 700, stagger: 80 }),
                            pin
                        ])
                    ], '6')
                ], 'align-items-center g-4 g-lg-5')
            ])
        ]);
    };

    // ── Feed post ───────────────────────────────────────────────────────
    var action = function (icon, text) {
        return kit.tag('li', '', text, [kit.icon(icon, ''), kit.h('span', text)]);
    };
    var comment = function (seed, name, text) {
        return kit.tag('li', '', _sdT('Comment'), [
            avatar(seed, ''),
            kit.div('small', _sdT('Text'), [
                kit.h('span', name, 'fw-semibold me-1'),
                kit.h('span', text)
            ])
        ]);
    };
    var buildFeed = function () {
        var post = kit.tag('article', 'card border shadow-sm overflow-hidden', _sdT('Post'), [
            kit.div('d-flex align-items-center gap-2 p-3', _sdT('Member'), [
                avatar('mert'),
                kit.div('flex-grow-1', _sdT('Text'), [
                    kit.link('Mert Demir', '#', 'd-block small fw-semibold link-body-emphasis text-decoration-none', _sdT('Member Link')),
                    kit.h('span', 'Kadıköy', 'd-block small text-body-secondary')
                ]),
                topic(_sdT('Street'))
            ]),
            kit.div('ratio ratio-4x3 bg-body-tertiary', _sdT('Picture Frame'), [
                kit.img('social-tram', 1200, 900, _sdT('A red tram in the rain'), 'object-fit-cover')
            ]),
            kit.div('p-3 p-lg-4', _sdT('Card Body'), [
                kit.tag('ul', 'pg-social-actions small text-body-secondary mb-3', _sdT('Actions'), [
                    action('bi-chat', _sdT('{var} comments', '18')),
                    action('bi-bookmark', _sdT('Save')),
                    action('bi-share', _sdT('Share')),
                    kit.tag('li', '', _sdT('Report'), [
                        kit.link(_sdT('Report'), '#', 'link-body-emphasis', _sdT('Report Link'))
                    ])
                ]),
                kit.h('h3', _sdT('Rain on the tram lines'), 'h5 fw-semibold mb-2'),
                kit.p(_sdT('Waited twenty minutes under an awning for the tram to come round the corner with its lights on.'), 'mb-2'),
                kit.div('d-flex flex-wrap gap-2 small mb-3', _sdT('Tags'), ['#rain', '#tram', '#streetphotography'].map(function (t) {
                    return kit.link(t, '#', 'link-body-emphasis text-decoration-none', t);
                })),
                kit.tag('ul', 'pg-social-comments border-top pt-3 mb-3', _sdT('Comments'), [
                    comment('elif', 'Elif Şahin', _sdT('The reflections on the rails are lovely.')),
                    comment('can', 'Can Öztürk', _sdT('Which lens did you use for this one?'))
                ]),
                kit.link(_sdT('Read all comments'), '#', 'btn btn-sm btn-outline-primary', _sdT('Post Link'))
            ])
        ]);

        var tags = kit.tag('ol', 'pg-social-tags mb-4', _sdT('Trending tags'), [
            ['#goldenhour', '312'], ['#streetphotography', '268'], ['#citycats', '190'], ['#coastline', '154'], ['#markets', '97']
        ].map(function (t) {
            return kit.tag('li', '', t[0], [
                kit.link(t[0], '#', 'fw-semibold link-body-emphasis text-decoration-none', t[0]),
                kit.h('span', _sdT('{var} posts', t[1]))
            ]);
        }));
        var topics = [_sdT('Street'), _sdT('Nature'), _sdT('Travel'), _sdT('Animals'), _sdT('Food')].map(function (t) {
            return kit.link(t, '#', 'btn btn-sm btn-outline-secondary', t);
        });
        var aside = kit.tag('aside', 'pg-social-aside', _sdT('Sidebar'), [
            kit.h('h3', _sdT('Trending tags'), 'h6 fw-semibold text-uppercase mb-2'),
            tags,
            kit.h('h3', _sdT('Topics'), 'h6 fw-semibold text-uppercase mb-3'),
            kit.div('d-flex flex-wrap gap-2', _sdT('Topics'), topics)
        ]);

        return kit.section('py-5', _sdT('Social (Feed Post)'), [
            fx(kit.div('mb-4 mb-lg-5', _sdT('Section Header'), [
                eyebrow(_sdT('Latest posts')),
                kit.h('h2', _sdT('Fresh from the community'), 'h2 fw-bold mb-2'),
                kit.p(_sdT('A photo, the story behind it and what the members say about it.'), 'text-body-secondary mb-0')
            ]), { effect: 'fade', trigger: 'view', duration: 700 }),
            kit.row(_sdT('Feed Row'), [
                kit.col(_sdT('Post'), [fx(post, { effect: 'slide-up', trigger: 'view', duration: 700 })], '7'),
                kit.col(_sdT('Sidebar'), [aside], '5', '', '', 'ps-lg-5')
            ], 'g-4')
        ]);
    };

    // ── Member profile ──────────────────────────────────────────────────
    var count = function (name, value) {
        return kit.div('', name, [
            kit.tag('dt', '', _sdT('Term'), [kit.h('span', name)]),
            kit.tag('dd', '', _sdT('Value'), [kit.h('span', value)])
        ]);
    };
    var tile = function (seed, alt, comments) {
        return kit.tag('a', 'pg-social-tile', alt, [
            kit.img('social-' + seed, 600, 600, alt, 'pg-ratio-1x1'),
            kit.div('pg-social-count', _sdT('Comments'), [
                kit.icon('bi-chat', ''),
                kit.h('span', _sdT('{var} comments', comments))
            ])
        ], [{ name: 'href', value: '#' }]);
    };
    var buildProfile = function () {
        var card = kit.div('card border shadow-sm p-4 text-center', _sdT('Profile'), [
            avatar('ayse', 'pg-social-avatar-lg mx-auto mb-3', 'Ayşe Kaya'),
            kit.h('h2', 'Ayşe Kaya', 'h4 fw-bold mb-1'),
            kit.p(_sdT('Izmir'), 'small text-body-secondary mb-3'),
            kit.p(_sdT('Early riser with a camera. Harbours, old streets and the light just after sunrise.'), 'mb-3'),
            kit.tag('dl', 'pg-social-counts mb-3', _sdT('Counts'), [
                count(_sdT('Posts'), '128'),
                count(_sdT('Comments'), '342'),
                count(_sdT('Saved'), '56')
            ]),
            kit.div('d-flex flex-wrap justify-content-center gap-2 mb-4', _sdT('Interests'), [
                topic(_sdT('Street')), topic(_sdT('Travel')), topic(_sdT('Nature'))
            ]),
            kit.div('d-grid gap-2', _sdT('Buttons'), [
                kit.link(_sdT('See all posts'), '#', 'btn btn-primary', _sdT('Posts Link')),
                kit.link(_sdT('Meet All the Members'), '#', 'btn btn-outline-secondary', _sdT('People Link'))
            ])
        ]);
        var grid = kit.div('pg-social-grid', _sdT('Photos'), [
            tile('harbour', _sdT('Fishing boats in the harbour at sunrise'), '24'),
            tile('lane', _sdT('A narrow lane with washing lines'), '9'),
            tile('ferry', _sdT('The evening ferry crossing the bay'), '15'),
            tile('bridge', _sdT('A bridge lit up at night'), '31'),
            tile('fountain', _sdT('Pigeons round an old fountain'), '6'),
            tile('coffee', _sdT('Coffee and a book by the window'), '12')
        ]);
        return kit.section('py-5', _sdT('Social (Member Profile)'), [
            kit.row(_sdT('Profile Row'), [
                kit.col(_sdT('Profile'), [fx(card, { effect: 'fade', trigger: 'view', duration: 700 })], '4'),
                kit.col(_sdT('Photos'), [
                    kit.div('d-flex align-items-baseline justify-content-between gap-3 mb-3', _sdT('Section Header'), [
                        kit.h('h3', _sdT('Latest posts'), 'h5 fw-semibold mb-0'),
                        kit.link(_sdT('See all posts'), '#', 'small link-body-emphasis', _sdT('Posts Link'))
                    ]),
                    fx(grid, { effect: 'slide-up', trigger: 'view', stagger: 80 })
                ], '8')
            ], 'g-4 g-lg-5')
        ]);
    };

    return {
        prefix: 'social-',
        group: { title: _sdT('Social Community'), icon: 'bi-people' },
        items: [
            { label: _sdT('Social: Community Hero'), type: 'component', icon: 'bi-people',       extra: { componentType: 'social-hero' },
              desc: _sdT('The invitation to join and a few members\' faces beside a mosaic of photos, with one post pinned over its corner.') },
            { label: _sdT('Social: Feed Post'),      type: 'component', icon: 'bi-card-image',   extra: { componentType: 'social-feed' },
              desc: _sdT('One member\'s photo as the feed shows it, with its actions, caption, tags and first comments, beside the trending tags and topics.') },
            { label: _sdT('Social: Member Profile'), type: 'component', icon: 'bi-person-badge', extra: { componentType: 'social-profile' },
              desc: _sdT('A member\'s picture, words, counts and interests beside a grid of their latest photos with comment counts.') }
        ],
        build: function (ctype) {
            if (ctype === 'social-hero') return buildHero();
            if (ctype === 'social-feed') return buildFeed();
            if (ctype === 'social-profile') return buildProfile();
            return null;
        },
        css: _SD_BLOCK_CSS,
        needs: _SD_BLOCK_CSS_NEEDS
    };
});
