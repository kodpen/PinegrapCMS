/**
 * Pinegrap - Enterprise Website Platform
 *
 * The visual designer's Veterinary blocks (prefix veterinary-): the
 * sections of a veterinary practice's site the palette lacks. A hero whose
 * way in is the pet itself (a tile per kind of pet, each opening its own
 * booking), with the emergency line under it and the next free time
 * floating on the picture; a pet health passport, the record an owner
 * takes home (the pet, its weight against its ideal range, the microchip
 * and the vaccinations with when each is next due) beside what a visit
 * gives; and a pet age chart, a pet's years in human years for a cat, a
 * small dog and a large dog, each age with its life stage, beside the care
 * each stage needs. Services, vets, health plans, the first visit, the
 * emergency levels and the owners' words are placed with general blocks.
 * Motion comes from the nodes' interactions (props._fx, played by
 * pg_fx.src.js, which honours reduced motion).
 *
 * Registered with StyleDesigner.registerBlockFamily() and bundled after the
 * designer core (pg_designer_js_sources()); see
 * docs/memory/designer/designer-blocks-veterinary.md.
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
        // A pet tile: a card whose link covers it; its border takes the
        // primary colour under the pointer and with the keyboard on it.
        'pg-veterinary-pet':      '.pg-veterinary-pet { position: relative; border: var(--bs-border-width) solid var(--bs-border-color); } ' +
                                  '.pg-veterinary-pet:hover, .pg-veterinary-pet:focus-within { border-color: var(--bs-primary); }',
        // The pet's icon in a round of one size, whatever the icon.
        'pg-veterinary-round':    '.pg-veterinary-round { display: inline-flex; align-items: center; justify-content: center; width: 3.5rem; height: 3.5rem; flex-shrink: 0; }',
        // The next free time: under the picture on a phone, floating over
        // its lower corner from 992 px up.
        'pg-veterinary-float':    '.pg-veterinary-float { position: relative; margin-top: 1rem; } ' +
                                  '@media (min-width: 992px) { .pg-veterinary-float { position: absolute; left: -1.5rem; bottom: 1.5rem; margin-top: 0; max-width: 18rem; } }',
        // The passport's pet picture: a round of one size.
        'pg-veterinary-avatar':   '.pg-veterinary-avatar { width: 4.5rem; height: 4.5rem; object-fit: cover; flex-shrink: 0; }',
        // The passport's facts: a term above its value, two to a row.
        'pg-veterinary-facts':    '.pg-veterinary-facts { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1rem; margin: 0; } ' +
                                  '.pg-veterinary-facts dd { margin: 0; }',
        // Figures that line up and never break: weights, the microchip,
        // the ages.
        'pg-veterinary-figure':   '.pg-veterinary-figure { font-variant-numeric: tabular-nums; white-space: nowrap; }'
    };

    var _SD_BLOCK_CSS_NEEDS = {
        'veterinary-hero':     ['pg-veterinary-pet', 'pg-veterinary-round', 'pg-veterinary-float'],
        'veterinary-passport': ['pg-veterinary-avatar', 'pg-veterinary-facts', 'pg-veterinary-figure'],
        'veterinary-ages':     ['pg-veterinary-round', 'pg-veterinary-figure']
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
    var fact = function (icon, text, cls) {
        return kit.tag('li', 'd-flex align-items-start gap-2 ' + (cls || ''), _sdT('List Item'), [
            kit.icon(icon, 'text-primary'),
            kit.h('span', text)
        ]);
    };
    // An icon in its round on the primary's soft tint.
    var round = function (icon, cls) {
        return kit.div('pg-veterinary-round rounded-circle bg-primary-subtle text-primary-emphasis ' + (cls || ''), _sdT('Icon Round'), [ kit.icon(icon, 'fs-4') ]);
    };
    // A table cell; a head cell names its scope.
    var cell = function (tag, kids, cls, scope) {
        var attrs = scope ? [{ name: 'scope', value: scope }] : null;
        return kit.tag(tag, cls || '', tag === 'th' ? _sdT('Header Cell') : _sdT('Cell'), kids, attrs);
    };

    return {
        prefix: 'veterinary-',
        group: { title: _sdT('Veterinary'), icon: 'bi-heart-pulse' },
        items: [
            { label: _sdT('Veterinary: Pet Picker Hero'),    type: 'component', icon: 'bi-grid-1x2',        extra: { componentType: 'veterinary-hero' },
              desc: _sdT('A large headline over a tile per kind of pet, each opening its booking, the emergency line, and a picture with the next free time.') },
            { label: _sdT('Veterinary: Pet Health Passport'), type: 'component', icon: 'bi-postcard-heart', extra: { componentType: 'veterinary-passport' },
              desc: _sdT('A pet\'s health record as a passport card, with its weight, microchip and vaccinations, beside what every visit gives.') },
            { label: _sdT('Veterinary: Pet Age Chart'),       type: 'component', icon: 'bi-hourglass-split', extra: { componentType: 'veterinary-ages' },
              desc: _sdT('A pet\'s years in human years for a cat, a small dog and a large dog, each with its life stage, beside the care each stage needs.') }
        ],
        build: function (ctype) {

            // Veterinary: Pet Picker Hero — the words rise on load; under
            // them a tile per kind of pet, each a link that opens the
            // booking with its pet chosen, rising one after another. The
            // emergency line follows as a phone link. Beside them the
            // practice's picture, with the next free time fading in over
            // its corner.
            if (ctype === 'veterinary-hero') {
                var _vhPet = function (icon, title, line) {
                    return kit.tag('li', 'col', title, [
                        kit.div('pg-veterinary-pet h-100 d-flex flex-column align-items-center text-center gap-2 p-3 rounded-4 bg-body', _sdT('Pet'), [
                            round(icon),
                            kit.tag('h3', 'h6 fw-bold mb-0', _sdT('Pet Name'), [
                                kit.link(title, '#', 'stretched-link link-body-emphasis text-decoration-none', _sdT('Pet Link'))
                            ]),
                            kit.p(line, 'small text-body-secondary mb-0')
                        ])
                    ]);
                };
                return kit.tag('section', 'py-5 overflow-hidden', _sdT('Veterinary Hero'), [
                    kit.createNode('container', { fluid: false, cssClass: 'py-lg-4' }, [
                        kit.row(_sdT('Hero Row'), [
                            kit.col(_sdT('Hero Text'), [
                                fx(kit.div('', _sdT('Body'), [
                                    eyebrow(_sdT('Veterinary practice')),
                                    kit.h('h1', _sdT('Healthy pets, happy homes'), 'display-4 fw-bold mb-4'),
                                    kit.p(_sdT('A friendly neighbourhood vet for dogs, cats, rabbits and birds, with time for every pet and every question.'), 'lead text-body-secondary mb-4')
                                ]), { effect: 'slide-up', trigger: 'load', duration: 800 }),
                                kit.h('h2', _sdT('Who is coming in?'), 'h6 fw-bold text-uppercase mb-3'),
                                fx(kit.tag('ul', 'list-unstyled row row-cols-2 row-cols-md-4 g-2 mb-4', _sdT('Pets'), [
                                    _vhPet('bi-house-heart', _sdT('Dogs'), _sdT('Puppies to old friends')),
                                    _vhPet('bi-moon-stars', _sdT('Cats'), _sdT('A quiet waiting area')),
                                    _vhPet('bi-flower2', _sdT('Rabbits'), _sdT('Teeth and diet checks')),
                                    _vhPet('bi-feather', _sdT('Birds'), _sdT('Beak and claw care'))
                                ]), { effect: 'slide-up', trigger: 'load', duration: 600, delay: 300, stagger: 100, distance: 20 }),
                                kit.div('d-flex flex-wrap align-items-center gap-2 small', _sdT('Emergency Line'), [
                                    kit.icon('bi-telephone-plus', 'text-primary'),
                                    kit.h('span', _sdT('An emergency, day or night?'), 'text-body-secondary'),
                                    kit.link(_sdT('Call the emergency line'), 'tel:+905550000011', 'link-body-emphasis fw-semibold', _sdT('Emergency Link'))
                                ])
                            ], '7'),
                            kit.col(_sdT('Hero Picture'), [
                                kit.div('position-relative', _sdT('Picture Stack'), [
                                    kit.div('ratio ratio-4x3 rounded-4 overflow-hidden bg-body-tertiary shadow-sm', _sdT('Picture Frame'), [
                                        kit.img('vet-hero', 960, 720, _sdT('A vet listening to a dog\'s heart in the consulting room'), 'object-fit-cover')
                                    ]),
                                    fx(kit.div('pg-veterinary-float d-flex align-items-center gap-3 p-3 rounded-4 bg-body shadow', _sdT('Next Free Time'), [
                                        round('bi-calendar2-check'),
                                        kit.div('', _sdT('Text'), [
                                            kit.p(_sdT('Next free time'), 'small text-body-secondary mb-0'),
                                            kit.p(_sdT('Today, 16:30'), 'fw-bold text-body-emphasis mb-1'),
                                            kit.link(_sdT('Book this time'), '#', 'small link-body-emphasis fw-semibold', _sdT('Booking Link'))
                                        ])
                                    ]), { effect: 'fade', trigger: 'load', duration: 700, delay: 700 })
                                ])
                            ], '5')
                        ], 'align-items-center g-4 g-lg-5')
                    ])
                ]);
            }

            // Veterinary: Pet Health Passport — the words fade in on view;
            // beside them the passport card grows into place: the pet and
            // its picture, its facts as a list of terms, and its
            // vaccinations, each with when it was given and when it is next
            // due, the rows appearing one after another. Its state is a
            // word with an icon, never colour alone.
            if (ctype === 'veterinary-passport') {
                var _vpFact = function (term, value, note) {
                    var kids = [
                        kit.tag('dt', 'small fw-normal text-body-secondary', _sdT('Term'), [ kit.h('span', term) ]),
                        kit.tag('dd', 'pg-veterinary-figure fw-semibold text-body-emphasis', _sdT('Value'), [ kit.h('span', value) ])
                    ];
                    if (note) kids.push(kit.tag('dd', 'small text-body-secondary', _sdT('Note'), [ kit.h('span', note) ]));
                    return kit.div('', term, kids);
                };
                var _vpVaccine = function (name, given, due) {
                    return kit.tag('tr', '', name, [
                        cell('th', [ kit.h('span', name) ], 'fw-semibold', 'row'),
                        cell('td', [ kit.h('span', given) ], 'small text-body-secondary'),
                        cell('td', [ kit.h('span', due) ], 'small fw-semibold text-body-emphasis text-nowrap')
                    ]);
                };
                var card = kit.div('card h-100 border-0 shadow rounded-4 overflow-hidden', _sdT('Passport Card'), [
                    kit.div('card-header text-bg-primary d-flex align-items-center justify-content-between gap-2 py-3 border-0', _sdT('Passport Head'), [
                        kit.div('d-flex align-items-center gap-2 fw-semibold', _sdT('Passport Title'), [
                            kit.icon('bi-postcard-heart', 'fs-5'),
                            kit.h('span', _sdT('Pet Health Passport'))
                        ]),
                        kit.h('span', _sdT('No. 0427'), 'pg-veterinary-figure small font-monospace')
                    ]),
                    kit.div('card-body p-4', _sdT('Passport Body'), [
                        kit.div('d-flex align-items-center gap-3 mb-4', _sdT('Pet'), [
                            kit.img('vet-pet', 160, 160, _sdT('Biscuit, a golden retriever'), 'pg-veterinary-avatar rounded-circle'),
                            kit.div('flex-grow-1', _sdT('Pet Text'), [
                                kit.h('h3', _sdT('Biscuit'), 'h4 fw-bold mb-1'),
                                kit.p(_sdT('Golden retriever, female, neutered'), 'small text-body-secondary mb-0')
                            ]),
                            kit.tag('span', 'badge rounded-pill bg-primary-subtle text-primary-emphasis d-inline-flex align-items-center gap-1', _sdT('State Badge'), [
                                kit.icon('bi-check-circle-fill'),
                                kit.h('span', _sdT('Up to date'))
                            ])
                        ]),
                        kit.tag('dl', 'pg-veterinary-facts mb-4 pb-4 border-bottom', _sdT('Pet Facts'), [
                            _vpFact(_sdT('Age'), _sdT('4 years')),
                            _vpFact(_sdT('Weight'), _sdT('28.5 kg'), _sdT('Ideal: 27–31 kg')),
                            _vpFact(_sdT('Microchip'), '985 1120 0042 7310'),
                            _vpFact(_sdT('Vet'), _sdT('Dr. Elif Şahin'))
                        ]),
                        kit.h('h4', _sdT('Vaccinations'), 'h6 fw-bold mb-2'),
                        kit.div('table-responsive', _sdT('Table Wrap'), [
                            kit.tag('table', 'table table-sm align-middle mb-0', _sdT('Vaccination Table'), [
                                kit.tag('caption', 'visually-hidden', _sdT('Table Caption'), [ kit.h('span', _sdT('Biscuit\'s vaccinations')) ]),
                                kit.tag('thead', '', _sdT('Table Head'), [
                                    kit.tag('tr', '', _sdT('Head Row'), [
                                        cell('th', [ kit.h('span', _sdT('Vaccine')) ], 'small', 'col'),
                                        cell('th', [ kit.h('span', _sdT('Given')) ], 'small', 'col'),
                                        cell('th', [ kit.h('span', _sdT('Next due')) ], 'small', 'col')
                                    ])
                                ]),
                                fx(kit.tag('tbody', '', _sdT('Table Body'), [
                                    _vpVaccine(_sdT('Core booster'), _sdT('8 months ago'), _sdT('In 4 months')),
                                    _vpVaccine(_sdT('Rabies'), _sdT('8 months ago'), _sdT('In 4 months')),
                                    _vpVaccine(_sdT('Kennel cough'), _sdT('2 months ago'), _sdT('In 10 months'))
                                ]), { effect: 'fade', trigger: 'view', duration: 500, delay: 300, stagger: 120 })
                            ])
                        ])
                    ])
                ]);
                return kit.section('py-5', _sdT('Veterinary Pet Passport'), [
                    kit.row(_sdT('Row'), [
                        kit.col(_sdT('Text'), [
                            fx(kit.div('', _sdT('Body'), [
                                eyebrow(_sdT('After every visit')),
                                kit.h('h2', _sdT('Your pet\'s health, written down'), 'display-6 fw-bold mb-3'),
                                kit.p(_sdT('Every visit ends with a written summary in your pet\'s passport, so you always know what was done and what comes next.'), 'lead text-body-secondary mb-4')
                            ]), { effect: 'fade', trigger: 'view', duration: 700 }),
                            kit.tag('ul', 'list-unstyled d-grid gap-2 mb-4', _sdT('What You Get'), [
                                fact('bi-clipboard2-pulse', _sdT('Weight and body condition at every visit')),
                                fact('bi-shield-check', _sdT('Vaccinations recorded, with the next date')),
                                fact('bi-cpu', _sdT('Microchip checked and its number kept'))
                            ]),
                            kit.btn(_sdT('Book a First Visit'), 'primary', 'lg')
                        ], '5'),
                        kit.col(_sdT('Passport'), [
                            fx(card, { effect: 'scale', trigger: 'view', duration: 700 })
                        ], '7')
                    ], 'align-items-center g-4 g-lg-5')
                ]);
            }

            // Veterinary: Pet Age Chart — the words fade in on view; a table
            // gives a pet's age in human years for a cat, a small dog and a
            // large dog, each age with its life stage as an icon and a word,
            // the rows appearing one after another. Beside it the three
            // life stages, each with the care it needs.
            if (ctype === 'veterinary-ages') {
                var _vaStages = {
                    young:  ['bi-balloon-heart', _sdT('Young')],
                    adult:  ['bi-heart', _sdT('Adult')],
                    senior: ['bi-sunset', _sdT('Senior')]
                };
                var _vaStage = function (key) {
                    return kit.tag('span', 'badge rounded-pill bg-body text-body-emphasis border d-inline-flex align-items-center gap-1', _sdT('Life Stage'), [
                        kit.icon(_vaStages[key][0], 'text-primary'),
                        kit.h('span', _vaStages[key][1])
                    ]);
                };
                var _vaRow = function (age, cat, small, large, stage) {
                    return kit.tag('tr', '', age, [
                        cell('th', [ kit.h('span', age) ], 'pg-veterinary-figure fw-semibold', 'row'),
                        cell('td', [ kit.h('span', cat) ], 'pg-veterinary-figure'),
                        cell('td', [ kit.h('span', small) ], 'pg-veterinary-figure'),
                        cell('td', [ kit.h('span', large) ], 'pg-veterinary-figure'),
                        cell('td', [ _vaStage(stage) ], '')
                    ]);
                };
                var _vaCare = function (key, years, text) {
                    return kit.tag('li', 'd-flex gap-3', _vaStages[key][1], [
                        round(_vaStages[key][0]),
                        kit.div('', _sdT('Text'), [
                            kit.tag('h3', 'h6 fw-bold mb-1', _sdT('Stage Name'), [
                                kit.h('span', _vaStages[key][1]),
                                kit.h('span', ' · ', 'text-body-secondary fw-normal'),
                                kit.h('span', years, 'text-body-secondary fw-normal')
                            ]),
                            kit.p(text, 'small text-body-secondary mb-0')
                        ])
                    ]);
                };
                var ages = kit.tag('table', 'table align-middle mb-0', _sdT('Age Table'), [
                    kit.tag('caption', 'visually-hidden', _sdT('Table Caption'), [ kit.h('span', _sdT('A pet\'s age in human years')) ]),
                    kit.tag('thead', '', _sdT('Table Head'), [
                        kit.tag('tr', '', _sdT('Head Row'), [
                            cell('th', [ kit.h('span', _sdT('Pet\'s age')) ], 'text-nowrap', 'col'),
                            cell('th', [ kit.h('span', _sdT('Cat')) ], '', 'col'),
                            cell('th', [ kit.h('span', _sdT('Small dog')) ], 'text-nowrap', 'col'),
                            cell('th', [ kit.h('span', _sdT('Large dog')) ], 'text-nowrap', 'col'),
                            cell('th', [ kit.h('span', _sdT('Life stage')) ], 'text-nowrap', 'col')
                        ])
                    ]),
                    fx(kit.tag('tbody', '', _sdT('Table Body'), [
                        _vaRow(_sdT('1 year'), '15', '15', '14', 'young'),
                        _vaRow(_sdT('2 years'), '24', '24', '22', 'adult'),
                        _vaRow(_sdT('4 years'), '32', '32', '34', 'adult'),
                        _vaRow(_sdT('7 years (of age)', null, '7 years'), '44', '44', '50', 'senior'),
                        _vaRow(_sdT('10 years'), '56', '56', '66', 'senior'),
                        _vaRow(_sdT('14 years'), '72', '72', '88', 'senior')
                    ]), { effect: 'fade', trigger: 'view', duration: 500, stagger: 90 })
                ]);
                return kit.section('py-5', _sdT('Veterinary Pet Age Chart'), [
                    fx(kit.div('mb-4', _sdT('Section Header'), [
                        eyebrow(_sdT('Pet age chart')),
                        kit.h('h2', _sdT('How old is your pet in human years?'), 'display-6 fw-bold mb-2'),
                        kit.p(_sdT('A rough guide: big dogs age faster than small ones, and every stage needs its own care.'), 'lead text-body-secondary mb-0')
                    ]), { effect: 'fade', trigger: 'view', duration: 700 }),
                    kit.row(_sdT('Row'), [
                        kit.col(_sdT('Chart (of ages)', null, 'Chart'), [
                            kit.div('table-responsive position-relative rounded-4 border bg-body p-2 p-md-3', _sdT('Table Wrap'), [ ages ], kit.region(_sdT('A pet\'s age in human years')))
                        ], '8'),
                        kit.col(_sdT('Care by Stage'), [
                            kit.tag('ul', 'list-unstyled d-grid gap-4 mb-4', _sdT('Stages'), [
                                _vaCare('young', _sdT('first year'), _sdT('The first vaccinations, a microchip and a talk about neutering.')),
                                _vaCare('adult', _sdT('to seven years'), _sdT('A yearly check-up and booster, and the teeth and weight looked at.')),
                                _vaCare('senior', _sdT('from seven years'), _sdT('Two check-ups a year and a blood test, for joints, kidneys and heart.'))
                            ]),
                            kit.btn(_sdT('See the Health Plans'), 'secondary', '')
                        ], '4')
                    ], 'g-4 g-lg-5')
                ]);
            }

            return null;
        },
        css: _SD_BLOCK_CSS,
        needs: _SD_BLOCK_CSS_NEEDS
    };
});
