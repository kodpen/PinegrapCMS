/**
 * Pinegrap - Enterprise Website Platform
 *
 * The "Describe it" start of the New design window
 * (pg_designer_describe_pane()), loaded by assets/js/designer_home.js the
 * first time the start is chosen. The pane's fields are drawn on the
 * server; this part presses the tone and the page chips, adds a page of
 * the person's own, sets the chips the kind of site starts with while
 * none was pressed by hand, shows the brand colour, checks the brief and
 * keeps it in this browser (localStorage pg_site_brief), and draws the
 * foot's "Plan my site".
 *
 * "Plan my site" asks the plan of pages (designer › site_plan) and draws
 * the plan screen in the pane's .sd-sp (pg_site_plan_screen()): a row a
 * page to rename, reorder, remove, put in a menu, a page to add; the
 * theme as the five questions' answers; under "Pages the site needs to
 * work" the site kit's pages the plan adds by rule (pg_site_plan_kit()),
 * each with who may open it, renamed but never removed; under "Legal
 * pages" the legal check (pg_site_legal()): each item found, missing or
 * not needed, a missing one answered "Make it in this design", "It is
 * at…" a page of the site, or "Later"; under "What your brief asks for"
 * the capabilities' pages (pg_site_capability()), renamed as the kit's,
 * and what Describe it cannot make yet; the line on the day's drafts the
 * run takes, which stops "Make my site" when fewer are left. "Make my
 * site" hands the pages over as the new design's sketch (pg_proto_sketch_new,
 * which the design takes as its own when it opens; one empty frame a page with its address, as the Canva start does) and
 * the approved plan (pg_site_plan) for the editor's run, then opens the
 * design with the theme's answers. Nothing is kept on the server.
 *
 * check() is the twin of pg_site_brief_check() (includes/fn/site_brief.php):
 * tests/site_brief_test.php runs both on the same briefs. address(),
 * unique() and cost() are the twins of pg_site_plan_address(),
 * pg_site_plan_unique() and pg_site_plan_cost()
 * (includes/fn/site_plan.php): tests/site_plan_screen_test.php.
 * checkKit() makes the kit rows' addresses unique after the plan's, as
 * pg_site_plan_kit_rows() does (includes/fn/site_plan.php); checkCaps()
 * those of the capabilities' rows after both, as pg_site_capability_rows()
 * does (includes/fn/site_capability.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    var parts = window.sdStartParts = window.sdStartParts || {};

    if (parts.describe) {
        return;
    }

    var KEY = 'pg_site_brief';
    var PLAN_KEY = 'pg_site_plan';
    var SKETCH_KEY = 'pg_proto_sketch_new';
    var MENUS = ['main', 'footer', 'none'];
    // The sketch frame's width, the room between two frames and how far
    // right of the design's first page the first frame stands (the Canva
    // start's figures).
    var FRAME = { w: 480, gap: 96, left: 640 };
    // pg_site_plan_address()'s folding of Turkish letters and accents.
    var FOLD = {
        'ı': 'i', 'ğ': 'g', 'ü': 'u', 'ş': 's', 'ö': 'o', 'ç': 'c',
        'â': 'a', 'î': 'i', 'û': 'u', 'á': 'a', 'à': 'a', 'ä': 'a',
        'é': 'e', 'è': 'e', 'ê': 'e', 'ë': 'e', 'í': 'i', 'ó': 'o',
        'ú': 'u', 'ñ': 'n', 'ß': 'ss'
    };
    var PURPOSES = ['shop', 'company', 'association', 'school', 'clinic', 'agency', 'blog', 'other'];
    var TONES = ['friendly', 'formal', 'plain'];
    // The fields the check marks, in the pane's order.
    var FIELDS = ['name', 'what', 'customers', 'colour', 'pages'];

    function esc(value) {
        return String(value == null ? '' : value)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    function fill(text, values) {
        return String(text || '').replace(/\{var:(\d+)\}/g, function (all, n) {
            return values[n - 1] != null ? values[n - 1] : '';
        });
    }

    // pg_site_brief_text(): the same classes, no Unicode ones. Pure.
    function text(value, lines) {
        if (typeof value !== 'string') {
            return '';
        }
        value = value.replace(/\r\n|\r/g, '\n');
        if (lines) {
            return value.replace(/[ \t\x0B\f]+/g, ' ').replace(/ ?\n ?/g, '\n').replace(/\n{3,}/g, '\n\n').replace(/^[ \n]+|[ \n]+$/g, '');
        }
        return value.replace(/[ \t\n\x0B\f]+/g, ' ').replace(/^ +| +$/g, '');
    }

    // Characters as PHP's /./u counts them: code points, not UTF-16 units.
    function length(value) {
        return Array.from(String(value)).length;
    }

    // pg_site_brief_colour(). Pure.
    function colour(value) {
        value = (typeof value === 'string') ? value.trim() : '';
        if (value !== '' && value.charAt(0) !== '#') {
            value = '#' + value;
        }
        return /^#[0-9a-f]{6}$/i.test(value) ? value.toLowerCase() : '';
    }

    // pg_site_brief_check(): the brief made clean and a code a field that
    // must change (the words are the texts' errors). Pure.
    function check(input, limits) {
        input = (input && typeof input === 'object') ? input : {};
        var get = function (key) { return input[key] == null ? '' : input[key]; };
        var brief = {
            name: text(get('name')),
            what: text(get('what'), true),
            kind: PURPOSES.indexOf(get('kind')) >= 0 ? get('kind') : 'other',
            customers: text(get('customers')),
            tone: TONES.indexOf(get('tone')) >= 0 ? get('tone') : 'friendly',
            pages: [],
            colour: colour(get('colour'))
        };
        var codes = {};
        // No prototype: a page named "__proto__" is kept once, as on the server.
        var seen = Object.create(null);
        var long = false;

        (Array.isArray(input.pages) ? input.pages : []).forEach(function (page) {
            page = text(page);
            var fold = page.toLowerCase();
            if (page === '' || fold in seen) {
                return;
            }
            seen[fold] = true;
            if (length(page) > limits.page) {
                long = true;
            }
            brief.pages.push(page);
        });

        if (brief.name === '') {
            codes.name = 'name';
        } else if (length(brief.name) > limits.name) {
            codes.name = 'nameLong';
        }

        var what = length(brief.what);
        if (what < limits.what_min) {
            codes.what = 'what';
        } else if (what > limits.what) {
            codes.what = 'whatLong';
        }

        if (length(brief.customers) > limits.customers) {
            codes.customers = 'customers';
        }

        if (!brief.pages.length) {
            codes.pages = 'pages';
        } else if (brief.pages.length > limits.pages) {
            codes.pages = 'pagesMany';
        } else if (long) {
            codes.pages = 'pageLong';
        }

        var raw = get('colour');
        if (typeof raw === 'string' && raw.trim() !== '' && brief.colour === '') {
            codes.colour = 'colour';
        }

        return { brief: brief, codes: codes };
    }


    // pg_site_plan_address(): a page's address from text, at most `max`
    // characters, 'page' when nothing is left. Pure.
    function address(value, max) {
        var t = (typeof value === 'string' || typeof value === 'number') ? String(value).trim().toLowerCase() : '';

        t = t.replace(/[ığüşöçâîûáàäéèêëíóúñß]/g, function (c) { return FOLD[c]; });
        // The dotted capital I lowers to "i" with a combining dot.
        t = t.replace(/i̇/g, 'i');
        t = t.replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
        t = t.slice(0, max || 60).replace(/-+$/, '');

        return t === '' ? 'page' : t;
    }

    // pg_site_plan_unique(): `base`, or with -2, -3 when it is taken, the
    // base cut so the ending stays within `max` characters. Pure.
    function unique(base, taken, max) {
        var at = String(base);

        for (var n = 2; Object.prototype.hasOwnProperty.call(taken, at); n++) {
            var end = '-' + n;
            var cut = String(base).slice(0, Math.max(1, max - end.length)).replace(/-+$/, '');
            at = (cut === '' ? 'page' : cut) + end;
        }
        return at;
    }

    // pg_site_plan_cost(): one draft a page and one a section; a page with
    // no section in words (added here) counts `guess` sections. Pure.
    function cost(pages, guess) {
        return (Array.isArray(pages) ? pages : []).reduce(function (sum, p) {
            var n = (p && Array.isArray(p.sections)) ? p.sections.length : 0;
            return sum + 1 + (n > 0 ? n : guess);
        }, 0);
    }

    // The plan's rows as "Make my site" takes them: names made plain, an
    // address from the name for a row renamed or added (auto), every
    // address used once (-2, -3), a known menu place. codes.rows names the
    // rows without a name by index, codes.pages is 'none' or 'many'. Pure.
    function checkPlan(rows, limits) {
        var pages = [];
        var bad = {};
        var taken = {};
        var codes = {};

        (Array.isArray(rows) ? rows : []).forEach(function (p, i) {
            p = (p && typeof p === 'object') ? p : {};
            var name = text(p.name);
            var at = unique(address((p.auto || !p.address) ? name : p.address, limits.address), taken, limits.address || 60);

            if (name === '') {
                bad[i] = 'name';
            }
            taken[at] = true;
            pages.push({
                name: name,
                address: at,
                purpose: text(p.purpose),
                sections: Array.isArray(p.sections) ? p.sections.slice() : [],
                menu: MENUS.indexOf(p.menu) >= 0 ? p.menu : 'main'
            });
        });

        if (Object.keys(bad).length) {
            codes.rows = bad;
        }
        if (!pages.length) {
            codes.pages = 'none';
        } else if (pages.length > limits.pages) {
            codes.pages = 'many';
        }

        return { pages: pages, codes: codes };
    }

    // The kit's rows as "Make my site" takes them (kit: pg_site_plan_kit()):
    // a kit page a plan row stands for (its `kit`, the first one) waits
    // behind that row; every other row keeps its name, its address from
    // the name once renamed (auto), unique after the plan's addresses.
    // stands gives each stood-for kit key its plan row's index; codes.rows
    // names the rows without a name by key. Pure.
    function checkKit(rows, kit, limits) {
        var made = checkPlan(rows, limits).pages;
        var taken = {};
        var stands = {};
        var out = [];
        var bad = {};

        made.forEach(function (p) {
            taken[p.address] = true;
        });
        (Array.isArray(rows) ? rows : []).forEach(function (p, i) {
            if (p && typeof p.kit === 'string' && p.kit !== '' && !Object.prototype.hasOwnProperty.call(stands, p.kit)) {
                stands[p.kit] = i;
            }
        });
        ((kit && Array.isArray(kit.rows)) ? kit.rows : []).forEach(function (r) {
            if (!r || Object.prototype.hasOwnProperty.call(stands, r.key)) {
                return;
            }
            var name = text(r.name);
            var at = unique(address((r.auto || !r.address) ? name : r.address, limits.address), taken, limits.address || 60);

            if (name === '') {
                bad[r.key] = 'name';
            }
            taken[at] = true;
            out.push({ key: r.key, part: r.part, name: name, address: at, who: r.who, elsewhere: !!r.elsewhere });
        });

        return { rows: out, stands: stands, codes: Object.keys(bad).length ? { rows: bad } : {} };
    }

    // The capabilities' rows as "Make my site" takes them (caps:
    // capsOf()): after the plan's and the kit's addresses, a row a plan
    // page stands for (its `kit` names the row's key) held back, a renamed
    // row's address from its name. codes.rows names the rows without a
    // name by key. Pure.
    function checkCaps(rows, kit, caps, limits) {
        var taken = {};
        var stands = {};
        var out = [];
        var bad = {};

        checkPlan(rows, limits).pages.concat(checkKit(rows, kit, limits).rows).forEach(function (p) {
            taken[p.address] = true;
        });
        (Array.isArray(rows) ? rows : []).forEach(function (p, i) {
            if (p && typeof p.kit === 'string' && p.kit !== '' && !Object.prototype.hasOwnProperty.call(stands, p.kit)) {
                stands[p.kit] = i;
            }
        });
        ((caps && Array.isArray(caps.rows)) ? caps.rows : []).forEach(function (r) {
            if (!r || Object.prototype.hasOwnProperty.call(stands, r.key)) {
                return;
            }
            var name = text(r.name);
            var at = unique(address((r.auto || !r.address) ? name : r.address, limits.address), taken, limits.address || 60);

            if (name === '') {
                bad[r.key] = 'name';
            }
            taken[at] = true;
            out.push({ key: r.key, cap: r.cap, name: name, address: at, who: r.who, form: !!r.form, elsewhere: !!r.elsewhere });
        });

        return { rows: out, stands: stands, codes: Object.keys(bad).length ? { rows: bad } : {} };
    }

    // The capabilities of the plan's answer as the screen keeps it
    // (capabilities: pg_site_capability()), null when it asks for none and
    // names nothing it cannot make. Pure.
    function capsOf(caps) {
        if (!caps || !Array.isArray(caps.rows)) {
            return null;
        }

        var cannot = (Array.isArray(caps.cannot) ? caps.cannot : []).filter(function (c) {
            return typeof c === 'string' && c !== '';
        });

        if (!caps.rows.length && !cannot.length) {
            return null;
        }
        return {
            caps: (Array.isArray(caps.caps) ? caps.caps : []).map(function (c) {
                return { key: c.key, name: c.name, folders: c.folders || [], forms: c.forms || [] };
            }),
            rows: caps.rows.map(function (r) {
                return { key: r.key, cap: r.cap, name: r.name, address: r.address, who: r.who, form: !!r.form, elsewhere: !!r.elsewhere, auto: false };
            }),
            stands: (caps.stands && typeof caps.stands === 'object') ? caps.stands : {},
            cannot: cannot
        };
    }

    // The capabilities the approved plan carries for the run: their keys,
    // the rows shown (key, cap, name, address), the plan pages that stand
    // for a capability's page (key => index in the plan's pages) and what
    // cannot be made; null for none. Pure.
    function capsPlan(caps, checked) {
        if (!caps || !checked) {
            return null;
        }
        var names = {};
        caps.caps.forEach(function (c) { names[c.key] = c.name; });
        return {
            keys: caps.caps.map(function (c) { return c.key; }),
            names: names,
            pages: checked.rows.map(function (r) {
                return { key: r.key, cap: r.cap, name: r.name, address: r.address };
            }),
            stands: checked.stands,
            cannot: caps.cannot.slice()
        };
    }

    // The legal check of the plan's answer as the screen keeps it
    // (legal: pg_site_legal()), null for none. A missing row with a page
    // recognised by its name starts answered "It is at" that page; any
    // other missing row starts unanswered. Pure.
    function legalOf(legal) {
        if (!legal || !Array.isArray(legal.rows)) {
            return null;
        }
        return {
            pages: Array.isArray(legal.pages) ? legal.pages : [],
            rows: legal.rows.map(function (r) {
                var suggest = parseInt(r.suggest, 10) || 0;
                var answers = Array.isArray(r.answers) ? r.answers : [];
                var picked = r.status === 'missing' && suggest > 0 && answers.indexOf('page') >= 0;

                return {
                    key: r.key, name: r.name, status: r.status, page: r.page || null, answers: answers,
                    answer: picked ? 'page' : '', pageId: picked ? suggest : 0
                };
            })
        };
    }

    // The legal rows "Make my site" refuses: by key, 'answer' for a missing
    // row not answered, 'page' for "It is at" with no page chosen. Pure.
    function checkLegal(legal) {
        var bad = {};

        ((legal && Array.isArray(legal.rows)) ? legal.rows : []).forEach(function (r) {
            if (r.status !== 'missing') {
                return;
            }
            if (r.answers.indexOf(r.answer) < 0) {
                bad[r.key] = 'answer';
            } else if (r.answer === 'page' && !(r.pageId > 0)) {
                bad[r.key] = 'page';
            }
        });
        return bad;
    }

    // The legal check the approved plan carries for the run: a row a
    // needed item with its status and answer; a found row its page, an
    // "It is at" row the page chosen, a page made here its name and an
    // address unique after the plan's and the kit's (`taken`); null for
    // none. Pure.
    function legalPlan(legal, taken, limits) {
        if (!legal) {
            return null;
        }

        var used = {};

        Object.keys(taken || {}).forEach(function (k) {
            used[k] = true;
        });

        return legal.rows.filter(function (r) {
            return r.status !== 'none';
        }).map(function (r) {
            var out = { key: r.key, status: r.status, answer: r.status === 'missing' ? r.answer : '' };

            if (r.status === 'found' && r.page) {
                out.page = parseInt(r.page.id, 10) || 0;
            } else if (out.answer === 'page') {
                out.page = r.pageId;
            } else if (out.answer === 'make' && r.answers.indexOf('page') >= 0) {
                out.name = r.name;
                out.address = unique(address(r.name, limits.address), used, limits.address || 60);
                used[out.address] = true;
            }
            return out;
        });
    }

    // The new design's sketch: one empty frame a page, side by side right
    // of the design's first page, its name on the head and its address in
    // the page's details. Pure.
    function sketchOf(pages) {
        return {
            n: pages.length + 1,
            pages: pages.map(function (p, i) {
                return {
                    id: i + 1,
                    name: p.name,
                    x: FRAME.left + i * (FRAME.w + FRAME.gap),
                    y: 0,
                    boxes: [],
                    details: { address: p.address, typed: true, type: 'standard' }
                };
            })
        };
    }

    // The theme's answers the new design opens with (?answers=): the ones
    // given only. Pure.
    function answersOf(theme) {
        var out = {};

        ['brand', 'accent', 'look', 'type', 'room'].forEach(function (key) {
            if (theme && typeof theme[key] === 'string' && theme[key] !== '') {
                out[key] = theme[key];
            }
        });
        return out;
    }

    function read() {
        try {
            var kept = JSON.parse(window.localStorage.getItem(KEY) || 'null');
            return (kept && typeof kept === 'object') ? kept : null;
        } catch (e) {
            return null;
        }
    }

    function keep(brief) {
        try {
            window.localStorage.setItem(KEY, JSON.stringify(brief));
            return true;
        } catch (e) {
            return false;
        }
    }

    var state = null;

    function setup(pane, win) {
        var form = pane.querySelector('.sd-sb');

        if (!form) {
            return null;
        }

        var s = {
            pane: pane,
            win: win,
            form: form,
            T: JSON.parse(form.getAttribute('data-texts') || '{}'),
            limits: JSON.parse(form.getAttribute('data-limits') || '{}'),
            forKind: JSON.parse(form.getAttribute('data-for') || '{}'),
            chips: form.querySelector('.sd-sb-chips'),
            touched: false,
            tried: false,
            view: 'brief',
            sp: pane.querySelector('.sd-sp'),
            plan: null,
            planFor: '',
            busy: false
        };

        if (s.sp) {
            s.P = JSON.parse(s.sp.getAttribute('data-texts') || '{}');
            s.Q = JSON.parse(s.sp.getAttribute('data-theme') || '{}');
            s.PL = JSON.parse(s.sp.getAttribute('data-limits') || '{}');
            s.href = s.sp.getAttribute('data-href') || '';
            setupPlan(s);
        }

        form.addEventListener('submit', function (event) {
            event.preventDefault();
            plan(s);
        });

        form.addEventListener('click', function (event) {
            var tone = event.target.closest('[data-tone]');
            var chip = event.target.closest('.sd-sb-chip');

            if (tone) {
                form.querySelectorAll('[data-tone]').forEach(function (b) {
                    b.setAttribute('aria-pressed', b === tone ? 'true' : 'false');
                });
            } else if (chip) {
                s.touched = true;
                if (chip.hasAttribute('data-own')) {
                    chip.remove();
                    focusAdd(s);
                } else {
                    chip.setAttribute('aria-pressed', chip.getAttribute('aria-pressed') === 'true' ? 'false' : 'true');
                }
                recheck(s);
            } else if (event.target.closest('.sd-sb-page-add')) {
                addOwn(s);
            }
        });

        form.addEventListener('keydown', function (event) {
            if (event.key === 'Enter' && event.target.id === 'sd-sb-page') {
                event.preventDefault();
                addOwn(s);
            }
        });

        form.addEventListener('change', function (event) {
            if (event.target.id === 'sd-sb-kind' && !s.touched) {
                pressFor(s, event.target.value);
            }
            // A colour typed without its # or in capitals is written back
            // as the brief keeps it.
            if (event.target.id === 'sd-sb-colour' && colour(event.target.value)) {
                event.target.value = colour(event.target.value);
            }
            if (event.target.type === 'color') {
                form.querySelector('#sd-sb-colour').value = event.target.value;
                paintColour(s);
                recheck(s);
            }
        });

        form.addEventListener('input', function (event) {
            if (event.target.id === 'sd-sb-colour') {
                paintColour(s);
            }
            if (event.target.id === 'sd-sb-what') {
                count(s);
            }
            recheck(s);
        });

        restore(s, read());
        count(s);
        paintColour(s);

        return s;
    }

    // The chips a kind starts with; a page of the person's own stays.
    function pressFor(s, kind) {
        var list = s.forKind[kind] || s.forKind.other || [];
        s.chips.querySelectorAll('.sd-sb-chip[data-page]').forEach(function (chip) {
            chip.setAttribute('aria-pressed', list.indexOf(chip.getAttribute('data-page')) >= 0 ? 'true' : 'false');
        });
    }

    function ownChip(s, name) {
        return '<button type="button" class="pg-button pg-button-quiet pg-button-sm sd-sb-chip" data-own="' + esc(name) + '"'
            + ' aria-label="' + esc(fill(s.T.remove, [name])) + '"><i class="bi bi-check-lg" aria-hidden="true"></i>' + esc(name)
            + '<i class="bi bi-x sd-sb-x" aria-hidden="true"></i></button>';
    }

    function focusAdd(s) {
        var input = s.form.querySelector('#sd-sb-page');
        if (input) {
            input.focus();
        }
    }

    function addOwn(s) {
        var input = s.form.querySelector('#sd-sb-page');
        var name = text(input.value);

        if (name === '') {
            return;
        }

        var fold = name.toLowerCase();
        var same = null;

        s.chips.querySelectorAll('.sd-sb-chip').forEach(function (chip) {
            if (text(chip.textContent).toLowerCase() === fold) {
                same = chip;
            }
        });

        s.touched = true;
        // A name a chip already carries presses that chip; one of the
        // person's own is there once.
        if (!same) {
            s.chips.insertAdjacentHTML('beforeend', ownChip(s, name));
        } else if (same.hasAttribute('data-page')) {
            same.setAttribute('aria-pressed', 'true');
        }
        input.value = '';
        recheck(s);
        input.focus();
    }

    function paintColour(s) {
        var value = colour(s.form.querySelector('#sd-sb-colour').value);
        var swatch = s.form.querySelector('.sd-sb-swatch');
        var pick = s.form.querySelector('.sd-sb-pick input[type="color"]');

        swatch.classList.toggle('is-set', value !== '');
        swatch.style.setProperty('--sd-sb-colour', value || 'transparent');
        if (value && pick) {
            pick.value = value;
        }
    }

    function count(s) {
        var what = s.form.querySelector('#sd-sb-what');
        var help = s.form.querySelector('#sd-sb-what-count');
        if (!help) {
            help = document.createElement('span');
            help.id = 'sd-sb-what-count';
            help.className = 'pg-text-meta sd-sb-count';
            help.setAttribute('aria-hidden', 'true');
            what.parentNode.insertBefore(help, what.nextSibling);
        }
        var n = length(what.value);
        help.textContent = fill(s.T.chars, [n, s.limits.what]);
        help.classList.toggle('is-over', n > s.limits.what);
    }

    // The brief as the fields hold it, before the check.
    function collect(s) {
        var f = s.form;
        var tone = f.querySelector('[data-tone][aria-pressed="true"]');
        var pages = [];
        var names = {};

        // Document order: a page of the person's own stays where it was added.
        s.chips.querySelectorAll('.sd-sb-chip[aria-pressed="true"], .sd-sb-chip[data-own]').forEach(function (chip) {
            pages.push(chip.hasAttribute('data-own') ? chip.getAttribute('data-own') : text(chip.textContent));
            if (chip.hasAttribute('data-page')) {
                names[text(chip.textContent)] = chip.getAttribute('data-page');
            }
        });

        return {
            name: f.querySelector('#sd-sb-name').value,
            what: f.querySelector('#sd-sb-what').value,
            kind: f.querySelector('#sd-sb-kind').value,
            customers: f.querySelector('#sd-sb-customers').value,
            tone: tone ? tone.getAttribute('data-tone') : 'friendly',
            pages: pages,
            keys: names,
            colour: f.querySelector('#sd-sb-colour').value
        };
    }

    function restore(s, kept) {
        if (!kept) {
            return;
        }
        var f = s.form;
        ['name', 'what', 'customers', 'colour'].forEach(function (field) {
            if (typeof kept[field] === 'string' && (field !== 'name' || kept[field] !== '')) {
                f.querySelector('#sd-sb-' + field).value = kept[field];
            }
        });
        if (PURPOSES.indexOf(kept.kind) >= 0) {
            f.querySelector('#sd-sb-kind').value = kept.kind;
        }
        if (TONES.indexOf(kept.tone) >= 0) {
            f.querySelectorAll('[data-tone]').forEach(function (b) {
                b.setAttribute('aria-pressed', b.getAttribute('data-tone') === kept.tone ? 'true' : 'false');
            });
        }
        if (Array.isArray(kept.pages) && kept.pages.length) {
            var keys = (kept.keys && typeof kept.keys === 'object') ? kept.keys : {};
            var wanted = {};
            kept.pages.forEach(function (name) {
                wanted[keys[name] || ('own:' + String(name).toLowerCase())] = name;
            });
            s.chips.querySelectorAll('.sd-sb-chip[data-page]').forEach(function (chip) {
                var key = chip.getAttribute('data-page');
                chip.setAttribute('aria-pressed', wanted.hasOwnProperty(key) ? 'true' : 'false');
                delete wanted[key];
            });
            Object.keys(wanted).forEach(function (key) {
                s.chips.insertAdjacentHTML('beforeend', ownChip(s, wanted[key]));
            });
            s.touched = true;
        }
    }

    // The first marked field in the pane's order, '' for none: the colour
    // stands above the pages, while the codes list the pages first. Pure.
    function firstMarked(codes) {
        return FIELDS.filter(function (field) {
            return Object.prototype.hasOwnProperty.call(codes || {}, field);
        })[0] || '';
    }

    // A field's words under it; aria-invalid on the field.
    function mark(s, codes) {
        FIELDS.forEach(function (field) {
            var box = s.form.querySelector('#sd-sb-' + field + '-error');
            var input = s.form.querySelector('#sd-sb-' + field);
            var code = codes[field] || '';

            if (box) {
                box.textContent = code ? (s.T.errors[code] || '') : '';
                box.hidden = !code;
            }
            if (input) {
                if (code) {
                    input.setAttribute('aria-invalid', 'true');
                } else {
                    input.removeAttribute('aria-invalid');
                }
            }
        });
    }

    // After a first "Plan my site" the marks follow the fields as they change.
    function recheck(s) {
        if (s.tried) {
            mark(s, check(collect(s), s.limits).codes);
        }
    }

    // The footer's line; `more` (the plan request's hint) goes under it,
    // `over` paints the words as past the day's drafts. The line and the
    // foot are the window's, shared by every start: while another start is
    // shown (a plan answer arriving late) the words are only kept, and
    // show() puts them back with sayAgain().
    function say(s, words, more, over) {
        s.said = { words: words || '', more: more || '', over: !!over };
        sayAgain(s);
    }

    function sayAgain(s) {
        var line = s.win.querySelector('.sd-ns-count');
        var foot = s.win.querySelector('.sd-ns-part-foot');
        var said = s.said || { words: '', more: '', over: false };

        if (!line || !foot || foot.getAttribute('data-part') !== 'describe') {
            return;
        }
        line.textContent = '';
        // The colour sits on the words, not on the shared line, so the
        // start that writes the line next does not wear it.
        var words = document.createElement('span');
        words.className = said.over ? 'sd-sp-over' : '';
        words.textContent = said.words;
        line.appendChild(words);
        if (said.words && said.more) {
            line.appendChild(document.createElement('br'));
            line.appendChild(document.createTextNode(said.more));
        }
        line.hidden = !said.words;
    }

    function plan(s) {
        var input = collect(s);
        var result = check(input, s.limits);
        var first = firstMarked(result.codes);

        s.tried = true;
        mark(s, result.codes);

        if (first) {
            say(s, s.T.fix);
            var at = s.form.querySelector(first === 'pages' ? '.sd-sb-chip' : '#sd-sb-' + first);
            if (at) {
                at.focus();
            }
            return;
        }

        var brief = JSON.parse(JSON.stringify(result.brief));

        result.brief.keys = input.keys;
        keep(result.brief);

        if (s.sp) {
            ask(s, brief);
        } else {
            say(s, s.T.kept);
        }
    }

    function token() {
        return (typeof software_token !== 'undefined') ? software_token : '';
    }

    // The plan of pages for a checked brief: one request, unless the same
    // brief was planned already in this window (Back, then "Plan my site"
    // again without a change keeps the rows as the person left them).
    function ask(s, brief) {
        var key = JSON.stringify(brief);

        if (s.plan && s.planFor === key) {
            showPlan(s);
            return;
        }
        if (s.busy) {
            return;
        }

        s.busy = true;
        drawFoot(s);
        say(s, s.P.planning);

        fetch('api.php', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'designer', sub_action: 'site_plan', token: token(), brief: brief })
        }).then(function (response) {
            return response.json();
        }).then(function (answer) {
            s.busy = false;
            if (!answer || answer.status !== 'success' || !answer.plan || !Array.isArray(answer.plan.pages)) {
                drawFoot(s);
                say(s, (answer && answer.message) || s.P.network, (answer && answer.message && answer.hint) || '');
                return;
            }
            s.plan = {
                brief: brief,
                pages: answer.plan.pages.map(function (p) {
                    return { name: p.name, address: p.address, purpose: p.purpose, sections: p.sections, menu: p.menu, auto: false };
                }),
                theme: answer.plan.theme || {},
                kit: kitOf(answer.plan.kit),
                legal: legalOf(answer.plan.legal),
                caps: capsOf(answer.plan.capabilities),
                drafts: answer.drafts || { cap: 0, left: 0, run: 0 }
            };
            standsOn(s.plan.pages, answer.plan.kit);
            standsOn(s.plan.pages, s.plan.caps);
            s.planFor = key;
            showPlan(s);
        }).catch(function () {
            s.busy = false;
            drawFoot(s);
            say(s, s.P.network);
        });
    }

    // The kit of the plan's answer as the screen keeps it, null for none.
    function kitOf(kit) {
        if (!kit || !Array.isArray(kit.rows)) {
            return null;
        }
        return {
            parts: Array.isArray(kit.parts) ? kit.parts : [],
            rows: kit.rows.map(function (r) {
                return { key: r.key, part: r.part, name: r.name, address: r.address, who: r.who, elsewhere: !!r.elsewhere, auto: false };
            })
        };
    }

    // Marks the plan's rows that stand for a kit page (stands: kit key =>
    // the row's address, pg_site_plan_kit_rows()).
    function standsOn(pages, kit) {
        var stands = (kit && kit.stands && typeof kit.stands === 'object') ? kit.stands : {};

        Object.keys(stands).forEach(function (key) {
            pages.some(function (p) {
                if (p.address === stands[key] && !p.kit) {
                    p.kit = key;
                    return true;
                }
                return false;
            });
        });
    }

    function kitRow(s, key) {
        var found = null;

        (s.plan.kit ? s.plan.kit.rows : []).concat(s.plan.caps ? s.plan.caps.rows : []).some(function (r) {
            found = r.key === key ? r : null;
            return !!found;
        });
        return found;
    }

    function legalRow(s, key) {
        var found = null;

        (s.plan.legal ? s.plan.legal.rows : []).some(function (r) {
            found = r.key === key ? r : null;
            return !!found;
        });
        return found;
    }

    function setupPlan(s) {
        var sp = s.sp;

        sp.addEventListener('click', function (event) {
            var said = event.target.closest('[data-sp-legal]');

            if (said) {
                var lr = legalRow(s, said.getAttribute('data-sp-legal'));
                if (lr) {
                    lr.answer = said.getAttribute('data-answer');
                    drawPlan(s, '[data-sp-legal="' + lr.key + '"][data-answer="' + lr.answer + '"]');
                }
                return;
            }

            var act = event.target.closest('[data-sp-act]');

            if (!act || act.disabled) {
                return;
            }

            var what = act.getAttribute('data-sp-act');
            var at = parseInt(act.getAttribute('data-at'), 10);
            var pages = s.plan.pages;

            if (what === 'up' && at > 0) {
                pages.splice(at - 1, 0, pages.splice(at, 1)[0]);
                drawPlan(s, '[data-sp-act="' + (at - 1 > 0 ? 'up' : 'down') + '"][data-at="' + (at - 1) + '"]');
            } else if (what === 'down' && at < pages.length - 1) {
                pages.splice(at + 1, 0, pages.splice(at, 1)[0]);
                drawPlan(s, '[data-sp-act="' + (at + 1 < pages.length - 1 ? 'down' : 'up') + '"][data-at="' + (at + 1) + '"]');
            } else if (what === 'remove') {
                pages.splice(at, 1);
                drawPlan(s, pages.length ? '[data-sp-name="' + Math.min(at, pages.length - 1) + '"]' : '[data-sp-act="add"]');
            } else if (what === 'add' && pages.length < s.PL.pages) {
                pages.push({ name: s.P.newPage, address: '', purpose: '', sections: [], menu: 'main', auto: true });
                drawPlan(s, '[data-sp-name="' + (pages.length - 1) + '"]');
                var input = sp.querySelector('[data-sp-name="' + (pages.length - 1) + '"]');
                if (input) {
                    input.select();
                }
            }
        });

        sp.addEventListener('input', function (event) {
            var t = event.target;

            if (t.hasAttribute('data-sp-name')) {
                var i = parseInt(t.getAttribute('data-sp-name'), 10);
                var p = s.plan.pages[i];
                p.name = t.value;
                p.auto = true;
                paintAddresses(s);
                if (text(t.value) !== '') {
                    markRow(s, i, '');
                }
            } else if (t.hasAttribute('data-sp-kit-name')) {
                var r = kitRow(s, t.getAttribute('data-sp-kit-name'));
                if (r) {
                    r.name = t.value;
                    r.auto = true;
                    paintAddresses(s);
                    if (text(t.value) !== '') {
                        markKit(s, r.key, '');
                    }
                }
            } else if (t.id === 'sd-sp-brand') {
                s.plan.theme.brand = t.value.toLowerCase();
                sp.querySelector('#sd-sp-brand-value').textContent = s.plan.theme.brand;
            } else if (t.id === 'sd-sp-accent-pick') {
                s.plan.theme.accent = t.value.toLowerCase();
            }
        });

        sp.addEventListener('change', function (event) {
            var t = event.target;

            if (t.hasAttribute('data-sp-menu')) {
                s.plan.pages[parseInt(t.getAttribute('data-sp-menu'), 10)].menu = t.value;
            } else if (t.hasAttribute('data-sp-legal-page')) {
                var lr = legalRow(s, t.getAttribute('data-sp-legal-page'));
                if (lr) {
                    lr.pageId = parseInt(t.value, 10) || 0;
                    markLegal(s, lr.key, '');
                }
            } else if (t.id === 'sd-sp-accent') {
                var pick = sp.querySelector('#sd-sp-accent-pick');
                pick.hidden = t.value !== 'own';
                s.plan.theme.accent = t.value === 'own' ? pick.value.toLowerCase() : 'auto';
            } else if (t.hasAttribute('data-sp-theme')) {
                s.plan.theme[t.getAttribute('data-sp-theme')] = t.value;
            }
        });
    }

    function options(list, current, unset) {
        return '<option value=""' + (current ? '' : ' selected') + '>' + esc(unset) + '</option>'
            + (list || []).map(function (o) {
                return '<option value="' + esc(o.key) + '"' + (o.key === current ? ' selected' : '') + '>' + esc(o.name) + '</option>';
            }).join('');
    }

    function themeRow(label, id, control) {
        return '<div class="pg-value-row sd-sp-var"><span class="pg-value-row-text"><label class="pg-value-row-name" for="' + id + '">' + esc(label) + '</label></span>'
            + '<span class="sd-sp-var-v">' + control + '</span></div>';
    }

    function drawTheme(s) {
        var P = s.P;
        var Q = s.Q;
        var steps = Q.steps || {};
        var t = s.plan.theme;
        var own = /^#[0-9a-f]{6}$/.test(t.accent || '');
        var brand = t.brand || '';

        return themeRow(steps.brand, 'sd-sp-brand', '<span class="sd-sp-colour"><input type="color" id="sd-sp-brand" value="' + esc(brand || '#2563eb') + '">'
                + '<span class="pg-text-meta" id="sd-sp-brand-value">' + esc(brand || P.unset) + '</span></span>')
            + themeRow(steps.accent, 'sd-sp-accent', '<span class="sd-sp-colour"><select class="pg-input" id="sd-sp-accent">'
                + '<option value="auto"' + (own ? '' : ' selected') + '>' + esc(P.auto) + '</option>'
                + '<option value="own"' + (own ? ' selected' : '') + '>' + esc(P.own) + '</option></select>'
                + '<input type="color" id="sd-sp-accent-pick" value="' + esc(own ? t.accent : '#0f766e') + '" aria-label="' + esc(steps.accent) + '"' + (own ? '' : ' hidden') + '></span>')
            + themeRow(steps.look, 'sd-sp-look', '<select class="pg-input" id="sd-sp-look" data-sp-theme="look">' + options(Q.looks, t.look, P.unset) + '</select>')
            + themeRow(steps.type, 'sd-sp-type', '<select class="pg-input" id="sd-sp-type" data-sp-theme="type">' + options(Q.types, t.type, P.unset) + '</select>')
            + themeRow(steps.room, 'sd-sp-room', '<select class="pg-input" id="sd-sp-room" data-sp-theme="room">' + options(Q.rooms, t.room, P.unset) + '</select>');
    }

    function drawRow(s, p, i, last, at) {
        var P = s.P;
        var id = 'sd-sp-row-' + i;
        var n = p.sections.length;
        var icon = function (act, bi, label, off) {
            return '<button type="button" class="pg-icon-button pg-icon-button-sm" data-sp-act="' + act + '" data-at="' + i + '"'
                + ' aria-label="' + esc(fill(label, [text(p.name) || P.newPage])) + '"' + (off ? ' disabled' : '') + '><i class="bi ' + bi + '" aria-hidden="true"></i></button>';
        };
        var menus = MENUS.map(function (m) {
            return '<option value="' + m + '"' + (m === p.menu ? ' selected' : '') + '>' + esc(P.menus[m]) + '</option>';
        }).join('');

        return '<li class="pg-card-inner-row sd-sp-row">'
            + '<span class="sd-sp-no" aria-hidden="true">' + (i + 1) + '</span>'
            + '<div class="pg-look-grow sd-sp-main">'
            + '<input type="text" class="pg-input sd-sp-name" value="' + esc(p.name) + '" maxlength="' + s.PL.name + '" data-sp-name="' + i + '"'
            + ' aria-label="' + esc(P.name + ' ' + (i + 1)) + '" aria-describedby="' + id + '-error ' + id + '-line">'
            + '<div class="pg-field-help pg-field-error" id="' + id + '-error" hidden></div>'
            + '<div class="pg-text-meta sd-sp-line" id="' + id + '-line"><span id="' + id + '-address">/' + esc(at) + '</span>'
            + ' · <span' + (n ? ' title="' + esc(p.sections.join('\n')) + '"' : '') + '>' + esc(n ? (n === 1 ? P.section1 : fill(P.sections, [n])) : P.added) + '</span>'
            + (p.kit && P.stands && P.stands[p.kit] ? '<span class="sd-sp-purpose">' + esc(P.stands[p.kit]) + '</span>' : '')
            + (p.purpose ? '<span class="sd-sp-purpose">' + esc(p.purpose) + '</span>' : '') + '</div>'
            + '</div>'
            + '<select class="pg-input sd-sp-menu" data-sp-menu="' + i + '" aria-label="' + esc(P.menuLabel) + '">' + menus + '</select>'
            + '<span class="sd-sp-acts">' + icon('up', 'bi-arrow-up', P.up, i === 0) + icon('down', 'bi-arrow-down', P.down, i === last)
            + icon('remove', 'bi-trash3', P.remove, false) + '</span>'
            + '</li>';
    }

    // A kit page's row: its name to rename, its address, who may open it,
    // and a word when the site has such a page in another design. No
    // move and no Remove: the site needs it to work.
    function drawKitRow(s, r) {
        var P = s.P;
        var id = 'sd-sp-kit-' + r.key;
        var tone = { everyone: 'gray', members: 'blue', staff: 'amber' }[r.who] || 'amber';

        return '<li class="pg-card-inner-row sd-sp-row">'
            + '<div class="pg-look-grow sd-sp-main">'
            + '<input type="text" class="pg-input sd-sp-name" value="' + esc(r.name) + '" maxlength="' + s.PL.name + '" data-sp-kit-name="' + esc(r.key) + '"'
            + ' aria-label="' + esc(P.name + ': ' + r.name) + '" aria-describedby="' + id + '-error ' + id + '-line">'
            + '<div class="pg-field-help pg-field-error" id="' + id + '-error" hidden></div>'
            + '<div class="pg-text-meta sd-sp-line" id="' + id + '-line"><span id="' + id + '-address">/' + esc(r.address) + '</span>'
            + (r.form ? '<span class="sd-sp-purpose">' + esc(P.withForm) + '</span>' : '')
            + (r.elsewhere ? '<span class="sd-sp-purpose">' + esc(P.elsewhere) + '</span>' : '') + '</div>'
            + '</div>'
            + '<span class="pg-pill pg-tone-' + tone + ' sd-sp-who">' + esc((P.who || {})[r.who] || r.who) + '</span>'
            + '</li>';
    }

    // "Pages the site needs to work": the kit's rows by part, in the
    // parts' order; '' when the plan has no kit.
    function drawKit(s) {
        var P = s.P;

        if (!s.plan.kit) {
            return '';
        }

        var rows = checkKit(s.plan.pages, s.plan.kit, s.PL).rows;
        var html = '';

        s.plan.kit.parts.forEach(function (part) {
            var mine = rows.filter(function (r) { return r.part === part; });
            if (mine.length) {
                html += '<div class="pg-group-label sd-sp-part">' + esc((P.parts || {})[part] || part) + '</div>'
                    + '<ul class="pg-card sd-sp-pages">' + mine.map(function (r) { return drawKitRow(s, r); }).join('') + '</ul>';
            }
        });

        return '<div class="sd-sp-head mt-4"><h3 class="sd-sp-title">' + esc(P.kit) + '</h3><p class="pg-text-meta mb-0">' + esc(P.kitLead) + '</p></div>' + html;
    }

    // "What your brief asks for": the capabilities' rows by capability,
    // then what Describe it cannot make yet; '' when there is neither.
    function drawCaps(s) {
        var P = s.P;
        var caps = s.plan.caps;

        if (!caps) {
            return '';
        }

        var rows = checkCaps(s.plan.pages, s.plan.kit, caps, s.PL).rows;
        var html = '';

        caps.caps.forEach(function (c) {
            var mine = rows.filter(function (r) { return r.cap === c.key; });
            if (mine.length) {
                html += '<div class="pg-group-label sd-sp-part">' + esc(c.name) + '</div>'
                    + '<ul class="pg-card sd-sp-pages">' + mine.map(function (r) { return drawKitRow(s, r); }).join('') + '</ul>';
            }
        });
        if (caps.cannot.length) {
            html += '<ul class="pg-card sd-sp-pages mt-3"><li class="pg-card-inner-row sd-sp-row sd-sp-cannot">'
                + '<div class="pg-look-grow sd-sp-main"><span class="pg-value-row-name">' + esc(fill(P.cannot, [caps.cannot.join(', ')])) + '</span>'
                + '<div class="pg-text-meta sd-sp-line"><span>' + esc(P.cannotLead) + '</span></div></div>'
                + '<span class="pg-pill pg-tone-amber sd-sp-who">' + esc(P.notMade) + '</span></li></ul>';
        }

        return '<div class="sd-sp-head mt-4"><h3 class="sd-sp-title">' + esc(P.caps) + '</h3><p class="pg-text-meta mb-0">' + esc(P.capsLead) + '</p></div>' + html;
    }

    // A legal row: its name, whether it was found (with its page), is
    // missing or not needed; a missing row's answers, and for "It is at"
    // the site's pages to choose from.
    function drawLegalRow(s, r, pages) {
        var P = s.P;
        var id = 'sd-sp-legal-' + r.key;
        var tone = { found: 'teal', missing: 'amber' }[r.status] || 'gray';
        var line = '';
        var asks = '';

        if (r.status === 'found') {
            line = r.page ? fill(P.foundAt, [r.page.name]) : P.switchOn;
        } else if (r.status === 'missing') {
            asks = '<span class="pg-seg sd-sp-answers" role="group" aria-label="' + esc(r.name) + '">'
                + r.answers.map(function (a) {
                    var label = (a === 'make' && r.answers.indexOf('page') < 0) ? P.makeOn : (P.answers || {})[a];
                    return '<button type="button" class="pg-seg-item" data-sp-legal="' + esc(r.key) + '" data-answer="' + a + '" aria-pressed="' + (r.answer === a ? 'true' : 'false') + '">' + esc(label) + '</button>';
                }).join('') + '</span>';
            if (r.answer === 'page') {
                asks += '<select class="pg-input sd-sp-pick" data-sp-legal-page="' + esc(r.key) + '" aria-label="' + esc(P.pickPage + ': ' + r.name) + '">'
                    + '<option value="0">' + esc(P.pickPage) + '</option>'
                    + pages.map(function (p) {
                        return '<option value="' + p.id + '"' + (p.id === r.pageId ? ' selected' : '') + '>/' + esc(p.name) + '</option>';
                    }).join('') + '</select>';
            }
        }

        return '<li class="pg-card-inner-row sd-sp-row sd-sp-legal">'
            + '<div class="pg-look-grow sd-sp-main"><span class="pg-value-row-name">' + esc(r.name) + '</span>'
            + (line ? '<div class="pg-text-meta sd-sp-line"><span>' + esc(line) + '</span></div>' : '')
            + (asks ? '<div class="sd-sp-asks">' + asks + '</div>' : '')
            + '<div class="pg-field-help pg-field-error" id="' + id + '-error" hidden></div>'
            + '</div>'
            + '<span class="pg-pill pg-tone-' + tone + ' sd-sp-who">' + esc((P.status || {})[r.status] || r.status) + '</span>'
            + '</li>';
    }

    // "Legal pages": a row an item, needed ones first; '' when the plan
    // has no legal check.
    function drawLegal(s) {
        var P = s.P;
        var legal = s.plan.legal;

        if (!legal || !legal.rows.length) {
            return '';
        }

        var rows = legal.rows.filter(function (r) { return r.status !== 'none'; })
            .concat(legal.rows.filter(function (r) { return r.status === 'none'; }));

        return '<div class="sd-sp-head mt-4"><h3 class="sd-sp-title">' + esc(P.legal) + '</h3><p class="pg-text-meta mb-0">' + esc(P.legalLead) + '</p></div>'
            + '<ul class="pg-card sd-sp-pages">' + rows.map(function (r) { return drawLegalRow(s, r, legal.pages); }).join('') + '</ul>';
    }

    // The plan screen drawn again from s.plan; `focus` is the selector of
    // the control to focus after a move, a removal or an addition.
    function drawPlan(s, focus) {
        var P = s.P;
        var pages = s.plan.pages;
        var made = checkPlan(pages, s.PL).pages;

        s.sp.innerHTML = '<div class="sd-sp-head"><h3 class="sd-sp-title" id="sd-sp-title" tabindex="-1">' + esc(P.heading) + '</h3>'
            + '<p class="pg-text-meta mb-0">' + esc(P.lead) + '</p></div>'
            + '<ol class="pg-card sd-sp-pages">' + pages.map(function (p, i) { return drawRow(s, p, i, pages.length - 1, made[i].address); }).join('') + '</ol>'
            + '<div class="pg-field-help pg-field-error" id="sd-sp-pages-error" hidden></div>'
            + '<button type="button" class="pg-button pg-button-quiet sd-sp-add" data-sp-act="add"' + (pages.length >= s.PL.pages ? ' disabled' : '') + '>'
            + '<i class="bi bi-plus-lg" aria-hidden="true"></i>' + esc(P.add) + '</button>'
            + drawKit(s)
            + drawCaps(s)
            + drawLegal(s)
            + '<div class="sd-sp-head mt-4"><h3 class="sd-sp-title">' + esc(P.theme) + '</h3><p class="pg-text-meta mb-0">' + esc(P.themeLead) + '</p></div>'
            + '<div class="pg-card sd-sp-theme">' + drawTheme(s) + '</div>';

        drafts(s);
        drawFoot(s);

        var at = focus ? s.sp.querySelector(focus) : null;
        if (at) {
            at.focus();
        }
    }

    // The line on the day's drafts in the foot; true while the run fits.
    function drafts(s) {
        var run = cost(s.plan.pages, s.PL.guess);
        var left = parseInt(s.plan.drafts.left, 10) || 0;
        var fits = run <= left;

        say(s, fill(fits ? s.P.drafts : s.P.tooMany, [run, left]), '', !fits);
        return fits;
    }

    // Each row's line shows the address "Make my site" makes it with: a
    // repeated one with its -2, -3, as checkPlan() gives it.
    function paintAddresses(s) {
        checkPlan(s.plan.pages, s.PL).pages.forEach(function (p, i) {
            var where = s.sp.querySelector('#sd-sp-row-' + i + '-address');
            if (where) {
                where.textContent = '/' + p.address;
            }
        });
        if (s.plan.kit) {
            checkKit(s.plan.pages, s.plan.kit, s.PL).rows.forEach(function (r) {
                var at = s.sp.querySelector('#sd-sp-kit-' + r.key + '-address');
                if (at) {
                    at.textContent = '/' + r.address;
                }
            });
        }
        if (s.plan.caps) {
            checkCaps(s.plan.pages, s.plan.kit, s.plan.caps, s.PL).rows.forEach(function (r) {
                var at = s.sp.querySelector('#sd-sp-kit-' + r.key + '-address');
                if (at) {
                    at.textContent = '/' + r.address;
                }
            });
        }
    }

    function markRow(s, i, code) {
        var input = s.sp.querySelector('[data-sp-name="' + i + '"]');
        var box = s.sp.querySelector('#sd-sp-row-' + i + '-error');

        if (box) {
            box.textContent = code ? s.P.nameEmpty : '';
            box.hidden = !code;
        }
        if (input) {
            if (code) {
                input.setAttribute('aria-invalid', 'true');
            } else {
                input.removeAttribute('aria-invalid');
            }
        }
    }

    function markKit(s, key, code) {
        var input = s.sp.querySelector('[data-sp-kit-name="' + key + '"]');
        var box = s.sp.querySelector('#sd-sp-kit-' + key + '-error');

        if (box) {
            box.textContent = code ? s.P.nameEmpty : '';
            box.hidden = !code;
        }
        if (input) {
            if (code) {
                input.setAttribute('aria-invalid', 'true');
            } else {
                input.removeAttribute('aria-invalid');
            }
        }
    }

    function markLegal(s, key, code) {
        var box = s.sp.querySelector('#sd-sp-legal-' + key + '-error');

        if (box) {
            box.textContent = code ? (code === 'page' ? s.P.pickOne : s.P.answer) : '';
            box.hidden = !code;
        }
    }

    function showPlan(s) {
        s.view = 'plan';
        s.form.hidden = true;
        s.sp.hidden = false;
        drawPlan(s, '#sd-sp-title');
    }

    function showBrief(s) {
        s.view = 'brief';
        s.sp.hidden = true;
        s.form.hidden = false;
        drawFoot(s);
        say(s, '');
        var what = s.form.querySelector('#sd-sb-what');
        if (what) {
            what.focus();
        }
    }

    // "Make my site": the rows checked, then the sketch and the plan kept
    // in this browser and the new design opened with the theme's answers.
    function make(s) {
        var result = checkPlan(s.plan.pages, s.PL);
        var box = s.sp.querySelector('#sd-sp-pages-error');
        var rows = result.codes.rows || {};
        var kit = s.plan.kit ? checkKit(s.plan.pages, s.plan.kit, s.PL) : null;
        var caps = s.plan.caps ? checkCaps(s.plan.pages, s.plan.kit, s.plan.caps, s.PL) : null;
        var kitBad = Object.assign({}, (kit && kit.codes.rows) || {}, (caps && caps.codes.rows) || {});
        var legalBad = checkLegal(s.plan.legal);

        s.plan.pages.forEach(function (p, i) {
            markRow(s, i, rows[i] || '');
        });
        (s.plan.kit ? s.plan.kit.rows : []).concat(s.plan.caps ? s.plan.caps.rows : []).forEach(function (r) {
            markKit(s, r.key, kitBad[r.key] || '');
        });
        (s.plan.legal ? s.plan.legal.rows : []).forEach(function (r) {
            markLegal(s, r.key, legalBad[r.key] || '');
        });
        if (box) {
            box.textContent = result.codes.pages === 'none' ? s.P.noPages : '';
            box.hidden = result.codes.pages !== 'none';
        }
        if (Object.keys(rows).length || result.codes.pages || Object.keys(kitBad).length) {
            var first = Object.keys(rows)[0];
            var at = first != null ? s.sp.querySelector('[data-sp-name="' + first + '"]')
                : (result.codes.pages ? s.sp.querySelector('[data-sp-act="add"]') : s.sp.querySelector('[data-sp-kit-name="' + Object.keys(kitBad)[0] + '"]'));
            if (at) {
                at.focus();
            }
            return;
        }
        if (Object.keys(legalBad).length) {
            var key = Object.keys(legalBad)[0];
            var to = s.sp.querySelector(legalBad[key] === 'page' ? '[data-sp-legal-page="' + key + '"]' : '[data-sp-legal="' + key + '"]');
            if (to) {
                to.focus();
            }
            return;
        }
        if (!drafts(s)) {
            return;
        }

        var theme = answersOf(s.plan.theme);
        var taken = {};

        result.pages.concat(kit ? kit.rows : [], caps ? caps.rows : []).forEach(function (p) {
            taken[p.address] = true;
        });

        try {
            window.localStorage.setItem(PLAN_KEY, JSON.stringify({ brief: s.plan.brief, pages: result.pages, theme: theme, kit: kitPlan(s.plan.kit, kit), legal: legalPlan(s.plan.legal, taken, s.PL), capabilities: capsPlan(s.plan.caps, caps) }));
            window.localStorage.setItem(SKETCH_KEY, JSON.stringify(sketchOf(result.pages)));
        } catch (e) { }

        window.location.href = s.href + (Object.keys(theme).length ? '&answers=' + encodeURIComponent(JSON.stringify(theme)) : '');
    }

    // The kit the approved plan carries for the run: its parts, the rows
    // shown (key, name, address) and the plan pages that stand for a kit
    // page (kit key => index in the plan's pages); null for none. Pure.
    function kitPlan(kit, checked) {
        if (!kit || !checked) {
            return null;
        }
        return {
            parts: kit.parts.slice(),
            pages: checked.rows.map(function (r) {
                return { key: r.key, name: r.name, address: r.address };
            }),
            stands: checked.stands
        };
    }

    function drawFoot(s) {
        var foot = s.win.querySelector('.sd-ns-part-foot');
        var view = s.view + (s.busy ? ':busy' : '');

        // The window calls show() again on a field's change, which comes
        // between the press and the click on the button: buttons already
        // there for this view are kept, or the click lands on nothing.
        if (!foot || foot.getAttribute('data-part') !== 'describe') {
            return;
        }
        if (foot.getAttribute('data-sb-view') === view && foot.querySelector('[data-sb-act]')) {
            if (s.view === 'plan') {
                foot.querySelector('[data-sb-act="make"]').disabled = cost(s.plan.pages, s.PL.guess) > (parseInt(s.plan.drafts.left, 10) || 0);
            }
            return;
        }
        foot.setAttribute('data-sb-view', view);

        if (s.view === 'plan') {
            var over = cost(s.plan.pages, s.PL.guess) > (parseInt(s.plan.drafts.left, 10) || 0);
            foot.innerHTML = '<button type="button" class="pg-button pg-button-ghost" data-sb-act="back"><i class="bi bi-arrow-left" aria-hidden="true"></i>' + esc(s.P.back) + '</button>'
                + '<button type="button" class="pg-button pg-button-fill" data-sb-act="make"' + (over ? ' disabled' : '') + '><i class="bi bi-stars" aria-hidden="true"></i>' + esc(s.P.make) + '</button>';
        } else {
            if (!s.busy) {
                say(s, '');
            }
            foot.innerHTML = '<button type="button" class="pg-button pg-button-fill" data-sb-act="plan"' + (s.busy ? ' disabled aria-busy="true"' : '') + '>'
                + '<i class="bi bi-stars" aria-hidden="true"></i>' + esc(s.T.plan) + '</button>';
        }
        foot.onclick = function (event) {
            var act = event.target.closest('[data-sb-act]');

            if (!act || act.disabled) {
                return;
            }

            var what = act.getAttribute('data-sb-act');

            if (what === 'plan') {
                plan(s);
            } else if (what === 'back') {
                showBrief(s);
            } else if (what === 'make') {
                make(s);
            }
        };
    }

    parts.describe = {
        show: function (pane, win) {
            if (!state || state.pane !== pane) {
                state = setup(pane, win);
            }
            if (state) {
                drawFoot(state);
                sayAgain(state);
            }
        },
        // The pure parts, for tests/site_brief_test.php and
        // tests/site_plan_screen_test.php.
        check: check,
        firstMarked: firstMarked,
        say: say,
        sayAgain: sayAgain,
        text: text,
        colour: colour,
        address: address,
        unique: unique,
        cost: cost,
        checkPlan: checkPlan,
        checkKit: checkKit,
        checkCaps: checkCaps,
        capsOf: capsOf,
        capsPlan: capsPlan,
        kitPlan: kitPlan,
        legalOf: legalOf,
        checkLegal: checkLegal,
        legalPlan: legalPlan,
        standsOn: standsOn,
        sketchOf: sketchOf,
        answersOf: answersOf
    };
}());
