/**
 * Pinegrap - Enterprise Website Platform
 *
 * Online Courses block family: the sections an online school's site needs
 * that the general palette lacks. The classroom hero (the welcome beside a
 * lesson as the student sees it: the video with its play button, where the
 * lesson stands in the course, how much of it is watched and the lessons
 * up next) and the syllabus (a course's modules with their lessons, each
 * with its length, the free preview marked and the others locked, the
 * project at the end, beside the card that says what the course includes
 * and how to enrol). The course cards, the subjects, the steps from the
 * first lesson to the project, the instructors, the plans, the students'
 * words and the questions are general blocks (Services, Features, Steps,
 * Team, Pricing, Social Proof, FAQ). The member's progress, lessons, Mark
 * as done and My courses are the Courses group's blocks, filled from the
 * member's data.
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
        // The round play button over the lesson's picture, on the
        // palette's primary with its own readable colour.
        'pg-courses-play':   '.pg-courses-play { position: absolute; inset: 0; display: flex; align-items: center; justify-content: center; pointer-events: none; } ' +
                             '.pg-courses-play span { display: inline-flex; align-items: center; justify-content: center; width: 4.5rem; height: 4.5rem; border-radius: 50%; font-size: 2rem; background: var(--bs-primary); color: var(--pg-on-primary, var(--bs-white)); box-shadow: var(--bs-box-shadow); }',
        // Lengths and counts that line up and never break.
        'pg-courses-time':   '.pg-courses-time { font-variant-numeric: tabular-nums; white-space: nowrap; }',
        // A module of the syllabus: its number in a square beside its title,
        // its lessons on rules drawn in the theme's border colour.
        'pg-courses-module': '.pg-courses-module { border: 1px solid var(--bs-border-color); border-radius: var(--bs-border-radius-lg); background: var(--bs-body-bg); } ' +
                             '.pg-courses-module .pg-courses-num { display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; width: 2.5rem; height: 2.5rem; border-radius: var(--bs-border-radius); font-weight: 700; background: var(--bs-primary-bg-subtle); color: var(--bs-primary-text-emphasis); font-variant-numeric: tabular-nums; } ' +
                             '.pg-courses-module li + li { border-top: 1px solid var(--bs-border-color); }',
        // The enrol card stays in view beside a long syllabus from 992 px.
        'pg-courses-enrol':  '@media (min-width: 992px) { .pg-courses-enrol { position: sticky; top: 1.5rem; } }'
    };

    var _SD_BLOCK_CSS_NEEDS = {
        'courses-hero':     ['pg-courses-play', 'pg-courses-time', 'pg-progress-12'],
        'courses-syllabus': ['pg-courses-module', 'pg-courses-time', 'pg-courses-enrol']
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
        return kit.p(text, 'small text-uppercase fw-semibold text-body-secondary mb-2');
    };

    // A line with an icon before its words.
    var fact = function (icon, text) {
        return kit.tag('li', 'd-flex align-items-center gap-2', text, [
            kit.icon(icon, 'text-primary flex-shrink-0'),
            kit.h('span', text)
        ]);
    };

    // ── Classroom hero ──────────────────────────────────────────────────
    // A lesson waiting after the one playing: a lock or a play icon, its
    // title and its length.
    var upNext = function (icon, title, length) {
        return kit.tag('li', 'd-flex align-items-center gap-3 py-2', title, [
            kit.icon(icon, 'text-body-secondary flex-shrink-0'),
            kit.h('span', title, 'flex-grow-1'),
            kit.h('span', length, 'pg-courses-time small text-body-secondary')
        ]);
    };
    var buildHero = function () {
        // The lesson as the student sees it: the video's picture with the
        // play button, where it stands, the part watched and what comes
        // next. A picture of the classroom, not a player.
        var lesson = fx(kit.div('card border-0 shadow-lg rounded-4 overflow-hidden', _sdT('Lesson Card'), [
            kit.div('position-relative', _sdT('Video'), [
                kit.div('ratio ratio-16x9 bg-body-tertiary', _sdT('Picture Frame'), [
                    kit.img('courses-lesson', 960, 540, _sdT('An instructor explaining a layout on a laptop screen in a video lesson'), 'object-fit-cover')
                ]),
                kit.div('pg-courses-play', _sdT('Play Button'), [
                    kit.tag('span', '', _sdT('Icon'), [kit.icon('bi-play-fill')], [{ name: 'aria-hidden', value: 'true' }])
                ])
            ]),
            kit.div('card-body p-4', _sdT('Card Body'), [
                kit.p(_sdT('Lesson 3 of 12'), 'small text-body-secondary mb-1'),
                kit.h('h2', _sdT('A layout that fits every screen'), 'h5 fw-bold mb-3'),
                kit.div('progress pg-progress-12 mb-2', _sdT('Bar'), [
                    kit.div('progress-bar w-50', _sdT('Fill'))
                ], [
                    { name: 'role', value: 'progressbar' }, { name: 'aria-label', value: _sdT('Lesson watched') },
                    { name: 'aria-valuemin', value: '0' }, { name: 'aria-valuemax', value: '100' }, { name: 'aria-valuenow', value: '50' }
                ]),
                kit.div('d-flex justify-content-between small text-body-secondary mb-4', _sdT('Watched'), [
                    kit.h('span', _sdT('Half watched'), ''),
                    kit.h('span', _sdT('12 min left'), 'pg-courses-time')
                ]),
                kit.p(_sdT('Up next'), 'small text-uppercase fw-semibold text-body-secondary mb-1'),
                kit.tag('ul', 'list-unstyled mb-0 border-top', _sdT('Next Lessons'), [
                    upNext('bi-play-circle', _sdT('Colours, fonts and spacing with CSS'), _sdT('22 min')),
                    upNext('bi-lock', _sdT('Publish your site'), _sdT('18 min'))
                ])
            ])
        ]), { effect: 'fade', trigger: 'load', duration: 700, delay: 300 });

        return kit.tag('section', 'py-5 overflow-hidden', _sdT('Online Courses Hero'), [
            kit.createNode('container', { fluid: false, cssClass: 'py-lg-4' }, [
                kit.row(_sdT('Hero Row'), [
                    kit.col(_sdT('Hero Text'), [
                        fx(kit.div('', _sdT('Body'), [
                            eyebrow(_sdT('Learn online, at your own pace')),
                            kit.h('h1', _sdT('Learn a skill you will use on Monday'), 'display-4 fw-bold mb-4'),
                            kit.p(_sdT('Short video lessons, a project in every course and instructors who answer your questions. Start with a free lesson; keep the course once you buy it.'), 'lead text-body-secondary mb-4'),
                            kit.div('d-flex flex-wrap gap-2 mb-4', _sdT('Buttons'), [
                                kit.btn(_sdT('Browse courses'), 'primary', 'lg'),
                                kit.btn(_sdT('Watch a free lesson'), 'secondary', 'lg')
                            ]),
                            kit.tag('ul', 'list-unstyled d-flex flex-wrap column-gap-4 row-gap-2 small mb-0', _sdT('Benefits'), [
                                fact('bi-collection-play', _sdT('Short video lessons')),
                                fact('bi-hammer', _sdT('A project in every course')),
                                fact('bi-chat-heart', _sdT('Instructors who answer'))
                            ])
                        ]), { effect: 'slide-up', trigger: 'load', duration: 800 })
                    ], '6'),
                    kit.col(_sdT('Lesson'), [lesson], '6')
                ], 'align-items-center g-4 g-lg-5')
            ])
        ]);
    };

    // ── Syllabus ────────────────────────────────────────────────────────
    // A lesson of a module: the play icon and a Free preview badge on the
    // first, a lock on the rest, and its length.
    var lessonRow = function (title, length, preview) {
        var kids = [
            kit.icon(preview ? 'bi-play-circle' : 'bi-lock', (preview ? 'text-primary' : 'text-body-secondary') + ' flex-shrink-0'),
            kit.h('span', title, 'flex-grow-1')
        ];
        if (preview) kids.push(kit.h('span', _sdT('Free preview'), 'badge bg-primary-subtle text-primary-emphasis text-wrap'));
        kids.push(kit.h('span', length, 'pg-courses-time small text-body-secondary'));
        return kit.tag('li', 'd-flex align-items-center gap-3 py-2', title, kids);
    };
    // A module: its number, title, how many lessons and minutes, and its
    // lessons.
    var module = function (n, title, summary, lessons) {
        return kit.tag('li', 'pg-courses-module p-3 p-md-4 mb-3', title, [
            kit.div('d-flex align-items-center gap-3 mb-2', _sdT('Module Title'), [
                kit.h('span', n, 'pg-courses-num'),
                kit.div('', _sdT('Text'), [
                    kit.h('h3', title, 'h6 fw-bold mb-0'),
                    kit.h('span', summary, 'pg-courses-time small text-body-secondary')
                ])
            ]),
            kit.tag('ul', 'list-unstyled mb-0', _sdT('Lessons'), lessons)
        ]);
    };
    var buildSyllabus = function () {
        var modules = [
            module('1', _sdT('Getting started'), _sdT('2 lessons · 30 min'), [
                lessonRow(_sdT('How a web page works'), _sdT('12 min'), true),
                lessonRow(_sdT('Your first page in HTML'), _sdT('18 min'), false)
            ]),
            module('2', _sdT('Layout and style'), _sdT('2 lessons · 47 min'), [
                lessonRow(_sdT('Colours, fonts and spacing with CSS'), _sdT('22 min'), false),
                lessonRow(_sdT('A layout that fits every screen'), _sdT('25 min'), false)
            ]),
            module('3', _sdT('Your project'), _sdT('1 lesson and feedback'), [
                lessonRow(_sdT('Publish your site'), _sdT('18 min'), false),
                kit.tag('li', 'd-flex align-items-center gap-3 py-2', _sdT('Project'), [
                    kit.icon('bi-hammer', 'text-body-secondary flex-shrink-0'),
                    kit.h('span', _sdT('Send your project and get written feedback'), 'flex-grow-1')
                ])
            ])
        ];
        var enrol = kit.tag('aside', 'card border-0 shadow rounded-4 pg-courses-enrol', _sdT('Enrol Box'), [
            kit.div('card-body p-4', _sdT('Card Body'), [
                kit.h('span', _sdT('$79'), 'd-block display-6 fw-bold mb-1'),
                kit.p(_sdT('One payment, no end date. Watch on any device.'), 'small text-body-secondary mb-3'),
                kit.h('h3', _sdT('This course includes'), 'h6 fw-bold mb-2'),
                kit.tag('ul', 'list-unstyled d-grid gap-2 small mb-4', _sdT('Includes'), [
                    fact('bi-collection-play', _sdT('5 video lessons')),
                    fact('bi-clock', _sdT('1 h 35 min of video')),
                    fact('bi-hammer', _sdT('A project with written feedback')),
                    fact('bi-chat-dots', _sdT('Questions under every lesson')),
                    fact('bi-phone', _sdT('Watch on any device'))
                ]),
                kit.div('d-grid gap-2', _sdT('Buttons'), [
                    kit.link(_sdT('Enrol now'), '#', 'btn btn-primary', _sdT('Enrol Link')),
                    kit.link(_sdT('Watch the free lesson'), '#', 'btn btn-secondary', _sdT('Preview Link'))
                ])
            ])
        ]);

        return kit.section('py-5', _sdT('Online Courses (Syllabus)'), [
            kit.row(_sdT('Syllabus Row'), [
                kit.col(_sdT('Curriculum'), [
                    fx(kit.div('mb-4', _sdT('Section Header'), [
                        eyebrow(_sdT('Curriculum')),
                        kit.h('h2', _sdT('What the course covers'), 'h2 fw-bold mb-2'),
                        kit.p(_sdT('Three modules, five lessons and a project. The first lesson is free to watch; the rest open when you enrol.'), 'text-body-secondary mb-0')
                    ]), { effect: 'fade', trigger: 'view', duration: 700 }),
                    fx(kit.tag('ol', 'list-unstyled mb-0', _sdT('Modules'), modules), { effect: 'slide-up', trigger: 'view', stagger: 120 })
                ], '8'),
                kit.col(_sdT('Enrol'), [enrol], '4')
            ], 'g-4 g-lg-5')
        ]);
    };

    return {
        prefix: 'courses-',
        group: { title: _sdT('Online Courses'), icon: 'bi-mortarboard' },
        items: [
            { label: _sdT('Online Courses: Classroom Hero'), type: 'component', icon: 'bi-play-btn',  extra: { componentType: 'courses-hero' },
              desc: _sdT('A large headline and two buttons beside a lesson as the student sees it: the video, how much of it is watched and the lessons up next.') },
            { label: _sdT('Online Courses: Syllabus'),       type: 'component', icon: 'bi-list-ol',   extra: { componentType: 'courses-syllabus' },
              desc: _sdT('A course\'s modules with their lessons and lengths, the free preview marked, beside a card of what it includes and how to enrol.') }
        ],
        build: function (ctype) {
            if (ctype === 'courses-hero') return buildHero();
            if (ctype === 'courses-syllabus') return buildSyllabus();
            return null;
        },
        css: _SD_BLOCK_CSS,
        needs: _SD_BLOCK_CSS_NEEDS
    };
});
