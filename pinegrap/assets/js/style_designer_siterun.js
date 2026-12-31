/**
 * Pinegrap - Enterprise Website Platform
 *
 * Visual Page Editor - the run of the New design window's "Describe it"
 * start. The plan of pages approved there waits in this browser
 * (localStorage pg_site_plan, assets/js/designer_describe.js) with one empty
 * sketch page each; the editor opens on them (?start=describe) and this part
 * makes them one after the other: the page's boxes drawn from the plan's
 * words ("Describe the page"), the page built as a draft tab ("Build the
 * page"), its sample pictures replaced by free photos found by the words
 * its picture bands carry (designer/site_photos), then its texts written
 * section by section ("Write the texts"). The pages the site needs to
 * work and those of the capabilities the plan names (a forum, booking)
 * follow in one request, cut from the design templates by the server.
 * The header and footer are made once, from the plan's menu, and placed on
 * every page; the theme came with the address (?answers=). A line at the
 * foot of the screen says how far the run is, with Stop, which keeps what
 * is made; a refused request ends the run with its reason. Nothing is
 * saved: Save keeps the drafts, as after "Build the page". Not needed to
 * open a page: the core runs this file when such a design opens
 * (_sdSiteRun(), pg_designer_parts()), or when the Assistant tab's "Build
 * the site from a description" hands it a plan (_sdSiteBuild()), whose
 * line then stands in the tab.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */
StyleDesigner.definePart('siterun', function (K) {
    'use strict';

    var _sdT = K._sdT;
    var esc = K.esc;

    var KEY = 'pg_site_plan';
    // What "Describe the page" takes (pg_sketch_ai_input() in
    // includes/fn/sketch_ai.php).
    var MAX_WORDS = 2000;
    var STEPS = ['draw', 'build', 'photos', 'write'];
    // What one photo request may ask (pg_site_photos_input()).
    var PHOTO_BANDS = 4;
    var PHOTO_BAND = 3;
    // Each capability's first page, which a plan page may stand for, and
    // the form its visitors fill in (pg_site_capability_items()). `own`:
    // the first page has no list of records, so a plan page standing for
    // it keeps the cards drawn on it.
    var CAPS = {
        forum: { first: 'forum', entry: 'new_topic' },
        listings: { first: 'listings', entry: '' },
        jobs: { first: 'jobs', entry: 'apply' },
        fleet: { first: 'fleet', entry: 'book' },
        booking: { first: 'book_online', entry: 'appointment' },
        events: { first: 'events', entry: '' },
        courses: { first: 'courses', entry: 'enrolment', own: true }
    };

    // The box kinds whose system widget the kit's list takes the place of.
    var CAPLISTS = ['catalog', 'blog', 'booking'];

    var host = null;
    var run = null;
    var card = null;

    // ── Pure ──

    // The words a page is drawn from: the business in a line, the page's
    // name and purpose, its sections in order between the header and the
    // footer. `t` holds the labels in the editor's language. At most
    // MAX_WORDS characters; the business's words are cut first.
    function words(page, brief, t) {
        var clean = function (v) { return String(v == null ? '' : v).replace(/\s+/g, ' ').trim(); };
        var secs = (Array.isArray(page && page.sections) ? page.sections : []).map(clean).filter(Boolean);
        var lines = [];
        lines.push(t.page + ': ' + clean(page && page.name) + (clean(page && page.purpose) ? '. ' + clean(page.purpose) : ''));
        lines.push(t.sections + ': ' + [t.header].concat(secs.map(function (s, i) { return (i + 1) + '. ' + s; })).concat([t.footer]).join('; '));
        var tail = lines.join('\n');
        var name = clean(brief && brief.name);
        var what = clean(brief && brief.what);
        var room = MAX_WORDS - tail.length - name.length - 4;
        if (room < 0) return tail.slice(0, MAX_WORDS);
        if (what.length > room) what = what.slice(0, Math.max(0, room - 1)).replace(/\s+\S*$/, '') + '…';
        var head = name + (what ? ': ' + what : '');
        return (head ? head + '\n' : '') + tail;
    }

    // The brief as "Write the texts" sends it: name, description,
    // customers and tone; null when it has neither a name nor a
    // description.
    function texts(brief) {
        var clean = function (v) { return String(v == null ? '' : v).replace(/\s+/g, ' ').trim(); };
        var b = brief || {};
        var out = { name: clean(b.name), what: clean(b.what), customers: clean(b.customers), tone: clean(b.tone) };
        return (out.name || out.what) ? out : null;
    }

    // The header's and the footer's pages from the plan: the main menu's
    // pages above, the main and the footer's below, in the plan's order.
    function menus(pages) {
        var link = function (p) { return { name: String(p.name || ''), address: String(p.address || '') }; };
        var list = Array.isArray(pages) ? pages : [];
        return {
            header: list.filter(function (p) { return p && p.menu === 'main'; }).map(link),
            footer: list.filter(function (p) { return p && (p.menu === 'main' || p.menu === 'footer'); }).map(link)
        };
    }

    // Each plan page with the sketch page it waits as: by address, else
    // the one at the same place; sketch pages in their stored order.
    function pair(planPages, sketchPages) {
        var plan = Array.isArray(planPages) ? planPages : [];
        var used = {};
        var out = [];
        (Array.isArray(sketchPages) ? sketchPages : []).forEach(function (sp, i) {
            var address = sp && sp.details ? String(sp.details.address || '') : '';
            var hit = -1;
            plan.forEach(function (p, k) { if (hit === -1 && !used[k] && address && p && p.address === address) hit = k; });
            if (hit === -1 && plan[i] && !used[i] && !(sp.details && sp.details.address)) hit = i;
            if (hit === -1) return;
            used[hit] = true;
            out.push({ plan: plan[hit], id: sp.id });
        });
        return out;
    }

    // Where a page's run starts again: no box yet, drawn but not built,
    // or built (its texts).
    function stepOf(page, built) {
        if (!page || !page.boxes || !page.boxes.length) return 'draw';
        return built ? 'write' : 'build';
    }

    // How far the run is, 0 to 100: done pages, then the page's step.
    function percent(index, total, step) {
        if (!total) return 0;
        var at = Math.max(0, STEPS.indexOf(step === 'banner' ? 'photos' : step));
        return Math.max(0, Math.min(100, Math.round((index + at / STEPS.length) * 100 / total)));
    }

    // The plan page each system widget belongs to, by index (-1 for none):
    // the first page whose name or address is the widget's noun on its own
    // ("Ürünler", urunler), else the first whose name or address holds it.
    // `R` is window.PGSketchReader.
    function owners(pages, R) {
        var list = Array.isArray(pages) ? pages : [];
        var said = function (p) { return [String((p && p.name) || ''), String((p && p.address) || '').replace(/[-_/]+/g, ' ')]; };
        var out = {};
        Object.keys(R.WIDGETS).forEach(function (kind) {
            var at = -1;
            list.forEach(function (p, i) { if (at === -1 && said(p).some(function (t) { return R.widgetWord(t) === kind; })) at = i; });
            list.forEach(function (p, i) { if (at === -1 && R.wordKinds(said(p).join(' ')).indexOf(kind) !== -1) at = i; });
            out[kind] = at;
        });
        return out;
    }

    // A drawn page's boxes with the system widgets of other pages made
    // cards: a widget given as the box's kind, or read from a heading that
    // is its noun alone. How many boxes changed.
    function keepWidgets(boxes, index, own, R) {
        var changed = 0;
        (Array.isArray(boxes) ? boxes : []).forEach(function (b) {
            var kind = R.WIDGETS[b.kind] ? b.kind : (!b.kind && b.from === 'words' ? R.widgetWord(b.text) : '');
            if (kind && own[kind] !== index) { b.kind = 'cards'; changed++; }
        });
        return changed;
    }

    // Whether the plan names pages the site needs to work. A plan made
    // before the kit names none.
    function kitDue(plan) {
        return !!(plan && plan.kit && Array.isArray(plan.kit.parts) && plan.kit.parts.length && Array.isArray(plan.kit.pages));
    }

    // The capabilities the plan names (capsPlan(), designer_describe.js),
    // made with the kit; null for a plan without them.
    function capsOf(plan) {
        var caps = plan && plan.capabilities;
        return (caps && Array.isArray(caps.keys) && caps.keys.length && Array.isArray(caps.pages)) ? caps : null;
    }

    // The capability plan page `index` stands for, '' for none.
    function capAt(plan, index) {
        var caps = capsOf(plan);
        var stands = (caps && caps.stands) || {};
        if (!caps || !kitDue(plan) || index < 0) return '';
        return caps.keys.filter(function (key) {
            var first = CAPS[key] ? CAPS[key].first : '';
            return first !== '' && stands[first] !== undefined && parseInt(stands[first], 10) === index;
        })[0] || '';
    }

    // The kind of the list plan page `index` shows because it stands for a
    // page of the kit (the shop, the blog) or of a capability: the sketch
    // box it goes in. '' for none.
    function listAt(plan, index) {
        var stands = (kitDue(plan) && plan.kit.stands) || {};
        var is = function (key) { return index >= 0 && stands[key] !== undefined && parseInt(stands[key], 10) === index; };
        if (is('shop')) return 'catalog';
        if (is('blog')) return 'blog';
        var cap = capAt(plan, index);
        return !cap || CAPS[cap].own ? '' : (cap === 'booking' ? 'booking' : 'blog');
    }

    // The capabilities' first pages for the menus, those no plan page
    // stands for: nothing else leads a visitor to them.
    function capsMenu(plan) {
        var caps = kitDue(plan) ? capsOf(plan) : null;
        if (!caps) return [];
        return caps.pages.filter(function (p) { return p && CAPS[p.cap] && CAPS[p.cap].first === p.key && p.name && p.address; })
            .map(function (p) { return { name: String(p.name), address: String(p.address) }; });
    }

    // ── A run in a design that has pages (the Assistant tab's) ──

    // The template widgets a tree places, those inside its shared
    // components too: { kind, origin, inside }, the origin
    // '<template>/<widget>'. `shared` is the editor's cache by id.
    function widgetsOf(tree, shared) {
        var out = [];
        var seen = {};
        (function walk(top, inside) {
            walkAll(top, function (n) { return refId(n) > 0; }).forEach(function (n) {
                var id = refId(n);
                var c = shared ? shared[id] : null;
                if (seen[id] || !c) return;
                seen[id] = true;
                var cfg = null;
                try { cfg = JSON.parse(c.system_region_config || 'null'); } catch (e) { cfg = null; }
                if (cfg) out.push({ kind: String(cfg.regionType || ''), origin: String(cfg.template_origin || ''), inside: !!inside });
                if (c.tree) walk(c.tree, true);
            });
        })(tree);
        return out;
    }

    // The design's tabs as the kit's request names them
    // (pg_site_held_tabs()): a saved page by its id, read by the server; an
    // unsaved one with the template page it opened from and its widgets,
    // each with its kind only when it is on the page itself (a sign-in
    // window in a shared header is on every page).
    function tabRows(pages, treeOf, shared) {
        return (Array.isArray(pages) ? pages : []).map(function (p) {
            var row = { tab: String(p.key), id: p.page_id > 0 ? p.page_id : 0, name: String(p.page_name || ''), title: String(p.page_title || '') };
            if (!row.id) {
                row.key = String(p.tplKey || '');
                row.from = widgetsOf(treeOf(p), shared).map(function (w) { return { kind: w.inside ? '' : w.kind, origin: w.origin }; });
            }
            return row;
        });
    }

    // The plan beside the design's own pages (`rows`: tabRows()): a
    // capability the design has is not made again. `there` keeps its page:
    // the menus lead to it, or the buttons of the plan page standing for
    // it (`index`, -1 for none). plan.held is what the server read of the
    // saved pages; an unsaved tab is told by its template.
    function beside(plan, rows) {
        var caps = capsOf(plan);
        if (!caps) return plan;
        var there = [];
        caps.keys.forEach(function (key) {
            var first = CAPS[key] ? CAPS[key].first : '';
            var from = String((caps.templates && caps.templates[key]) || '');
            var keys = caps.pages.filter(function (p) { return p && p.cap === key; }).map(function (p) { return p.key; }).concat(first);
            var open = from === '' ? [] : rows.filter(function (r) {
                return !r.id && (r.key === '' || keys.indexOf(r.key) !== -1) && r.from.some(function (w) { return w.origin.indexOf(from + '/') === 0; });
            });
            // Its first page, else the page standing for it, else any.
            var at = (plan.held && plan.held[key]) || open.filter(function (r) { return r.key === first; })[0] || open.filter(function (r) { return r.key === ''; })[0] || open[0];
            if (!at) return;
            var index = (caps.stands && caps.stands[first] !== undefined) ? parseInt(caps.stands[first], 10) : -1;
            there.push({ cap: key, name: String(at.title || (caps.names && caps.names[key]) || at.name), address: String(at.name), index: index });
        });
        if (!there.length) return plan;
        var gone = function (key) { return there.some(function (t) { return t.cap === key; }); };
        var stands = {};
        Object.keys(caps.stands || {}).forEach(function (k) {
            if (!there.some(function (t) { return CAPS[t.cap].first === k; })) stands[k] = caps.stands[k];
        });
        return Object.assign({}, plan, {
            there: there,
            capabilities: Object.assign({}, caps, {
                keys: caps.keys.filter(function (k) { return !gone(k); }),
                pages: caps.pages.filter(function (p) { return p && !gone(p.cap); }),
                stands: stands
            })
        });
    }

    // The plan with no address an unsaved tab has: the server kept them
    // apart from the saved pages only. `moved` gives each changed plan
    // page's old address its new one, for its sketch page.
    function apart(plan, names) {
        var taken = {};
        var moved = {};
        var give = function (p) {
            var base = String((p && p.address) || '');
            var address = base;
            for (var n = 2; base && taken[address]; n++) address = base.slice(0, 60 - String(n).length - 1).replace(/-+$/, '') + '-' + n;
            taken[address] = true;
            return address === base ? p : Object.assign({}, p, { address: address });
        };
        names.forEach(function (n) { if (n) taken[String(n).toLowerCase()] = true; });
        var out = Object.assign({}, plan, { pages: plan.pages.map(function (p) {
            var made = give(p);
            if (made !== p) moved[p.address] = made.address;
            return made;
        }) });
        if (kitDue(plan)) out.kit = Object.assign({}, plan.kit, { pages: plan.kit.pages.map(give) });
        if (capsOf(plan)) out.capabilities = Object.assign({}, plan.capabilities, { pages: plan.capabilities.pages.map(give) });
        return { plan: out, moved: moved };
    }

    // The page the design has already for the capability plan page `index`
    // is about; '' for none.
    function thereAt(plan, index) {
        var t = ((plan && plan.there) || []).filter(function (x) { return x.index === index && index >= 0; })[0];
        return t ? t.address : '';
    }

    // What came of the plan's capabilities, from the tabs the kit's
    // request added (`tabs`: their keys, "tpl…_<page key>", without the
    // e-mail pages, which come with their capability): how many pages, the
    // capabilities made and those of which no page came, by name.
    function capsMade(plan, tabs) {
        var out = { pages: 0, made: [], missed: [] };
        var caps = capsOf(plan);
        if (!caps) return out;
        var got = {};
        (Array.isArray(tabs) ? tabs : []).forEach(function (t) { got[String(t).replace(/^tpl[0-9a-f]+_/, '')] = true; });
        caps.keys.forEach(function (key) {
            var own = caps.pages.filter(function (p) { return p && p.cap === key; });
            var open = own.filter(function (p) { return got[p.key]; }).length;
            var name = String((caps.names && caps.names[key]) || key);
            if (!open) { out.missed.push(name); return; }
            out.made.push(name);
            out.pages += open + own.filter(function (p) { return String(p.key).indexOf('email_') === 0; }).length;
        });
        return out;
    }

    // A drawn page whose list comes with the kit (listAt()): the box it
    // goes in made one of its kind, in whose widget's place buildHost()
    // keeps a place free. A list already
    // drawn is that box, else the first row of cards, pictures or
    // features, else a form or a text; other lists become cards. False
    // when no box can hold it.
    function spotBox(boxes, kind, R) {
        var list = Array.isArray(boxes) ? boxes : [];
        var widget = function (b) { return !!(R.WIDGETS[b.kind] || (!b.kind && b.from === 'words' && R.widgetWord(b.text))); };
        var of = function (kinds) { return function (b) { return kinds.indexOf(b.kind) !== -1; }; };
        var pick = [widget, of(['cards', 'gallery', 'features']), of(['form', 'text', 'picture'])].reduce(function (hit, want) {
            return hit || list.filter(want)[0] || null;
        }, null);
        if (!pick) return false;
        list.forEach(function (b) { if (b !== pick && widget(b)) b.kind = 'cards'; });
        pick.kind = kind;
        return true;
    }

    function isSpot(node) {
        return !!(node && node.props && node.props._siteSpot);
    }

    // The empty places of `tree` taken out: no list came for them.
    function dropSpots(tree) {
        var kids = (tree && Array.isArray(tree.children)) ? tree.children : [];
        var kept = kids.filter(function (n) { return !isSpot(n); });
        if (kept.length === kids.length) return 0;
        tree.children = kept;
        return kids.length - kept.length;
    }

    // A sample picture of the builder's (picsum.photos), as an address and
    // inside a style's url().
    var SAMPLE = /^https:\/\/picsum\.photos\//;
    var SAMPLE_URL = /url\((['"]?)https:\/\/picsum\.photos\/[^)'"]*\1\)/;

    function styleOf(node) {
        var attrs = (node && node.props && Array.isArray(node.props._attrs)) ? node.props._attrs : [];
        for (var i = 0; i < attrs.length; i++) if (attrs[i] && String(attrs[i].name).toLowerCase() === 'style') return attrs[i];
        return null;
    }

    // The built page's bands marked with the words of a free photo
    // (props._sketchPhoto, PGSketchBuilder), each with its sample
    // pictures, all of them: an image, or a background in a style
    // attribute. A marked band without a sample picture is listed with none.
    function photoSpots(tree) {
        var out = [];
        ((tree && tree.children) || []).forEach(function (root) {
            var q = root && root.props && typeof root.props._sketchPhoto === 'string' ? root.props._sketchPhoto : '';
            if (!q) return;
            var slots = [];
            (function walk(node) {
                var p = node.props || {};
                if (node.type === 'content' && p.contentType === 'image' && SAMPLE.test(String(p.src || ''))) slots.push({ node: node, bg: false });
                else if (SAMPLE_URL.test(String((styleOf(node) || {}).value || ''))) slots.push({ node: node, bg: true });
                (node.children || []).forEach(walk);
            })(root);
            out.push({ root: root, q: q, slots: slots });
        });
        return out;
    }

    // The request for the spots' photos: { asks: [{q, n}], skip }. A band
    // asks at most PHOTO_BAND, one past the first PHOTO_BANDS none.
    function photoAsk(spots, skip) {
        return { asks: spots.map(function (s, i) { return { q: s.q, n: i < PHOTO_BANDS ? Math.min(s.slots.length, PHOTO_BAND) : 0 }; }), skip: (skip || []).slice(-60) };
    }

    // The photos found (one list a spot, {id, url, alt}) in the spots'
    // pictures, a band with fewer photos than pictures taking them in turn;
    // every mark taken away. The ids used, how many bands that asked kept
    // their samples (`missed`) and how many past the first PHOTO_BANDS,
    // which are not searched for, did (`past`).
    function photoFill(spots, photos) {
        var used = [];
        var missed = 0;
        var past = 0;
        spots.forEach(function (s, i) {
            delete s.root.props._sketchPhoto;
            var list = (Array.isArray(photos) && Array.isArray(photos[i]) ? photos[i] : []).filter(function (ph) { return ph && typeof ph.url === 'string' && ph.url; });
            if (!list.length) {
                if (s.slots.length) { if (i < PHOTO_BANDS) missed++; else past++; }
                return;
            }
            s.slots.forEach(function (slot, j) {
                var ph = list[j % list.length];
                if (ph.id && used.indexOf(String(ph.id)) === -1) used.push(String(ph.id));
                if (slot.bg) {
                    var st = styleOf(slot.node);
                    var safe = ph.url.replace(/[()'"\s]/g, function (ch) { return '%' + ('0' + ch.charCodeAt(0).toString(16).toUpperCase()).slice(-2); });
                    st.value = String(st.value).replace(SAMPLE_URL, function () { return 'url(' + safe + ')'; });
                    return;
                }
                slot.node.props.src = ph.url;
                if (ph.alt) slot.node.props.alt = String(ph.alt);
                // No size is written: the block's classes give the picture its
                // shape, and a height attribute would outrank their ratio. The
                // page keeps its place without one (pg_img_place_html()).
            });
        });
        return { used: used, missed: missed, past: past };
    }

    // Whether the answer says that searching stopped before its end
    // (`stopped`: 'busy', 'down' or another reason, '' for none;
    // pg_site_photos_request()).
    function photoStopped(res) {
        return !!(res && res.status === 'success' && res.stopped);
    }

    // Why a filled page still has sample pictures (photoFill()'s counts),
    // [] when it has none: 'stopped' when photos could not be searched,
    // now or earlier in the run (`stopped`), or the request failed; 'none'
    // found; 'past' the bands a page may ask for, left unsaid beside the
    // first.
    function photoWhy(got, res, stopped) {
        if (got.missed && (stopped || !(res && res.status === 'success'))) return ['stopped'];
        return (got.missed ? ['none'] : []).concat(got.past ? ['past'] : []);
    }

    // The last line's words on the pages that keep sample pictures: `rows`
    // is [{name, why}] in the run's order, one sentence a reason.
    function samplesLine(rows) {
        var of = function (why) { return loose((rows || []).filter(function (r) { return r.why === why; }).map(function (r) { return r.name; })); };
        var none = of('none');
        var past = of('past');
        var stopped = of('stopped');
        return [
            none ? _sdT('{var:1} keeps sample pictures: no free photo was found for them.', none) : '',
            past ? _sdT('Some sample pictures stay on {var:1}: free photos are searched for the first {var:2} picture sections of a page.', [past, PHOTO_BANDS]) : '',
            stopped ? _sdT('Sample pictures stay on {var:1}: free photos cannot be searched right now. Try again later.', stopped) : ''
        ].filter(Boolean).join(' ');
    }

    // The built fingerprint of each band the photos changed, taken again
    // (`fp`, sketchbuild's nodeFp()): the band still counts as sample, so
    // "Write the texts" writes it and "Build again" may build it again.
    function photoFp(tree, spots, fp) {
        var secs = tree && tree.props && tree.props._sketch && tree.props._sketch.secs;
        if (!secs || typeof fp !== 'function') return;
        spots.forEach(function (s) {
            var id = s.root.props._sketchId;
            if (id !== undefined && id !== null && secs[id]) secs[id].fp = fp(s.root);
        });
    }

    // The home page's banner: the request for its drawing on the Artifact
    // Canvas (designer/site_banner), from the intro band's photo words and
    // the brief.
    function bannerAsk(spot, brief) {
        var b = brief || {};
        return { q: String((spot && spot.q) || ''), name: String(b.name || ''), about: String(b.what || '') };
    }

    // The banner drawn ({url, alt, width, height}) or null, from the answer.
    function bannerOf(res) {
        var b = res && res.status === 'success' ? res.banner : null;
        return b && typeof b.url === 'string' && b.url ? b : null;
    }

    // The photo request with the intro band (the first spot) asking one
    // photo less: its first picture is the banner.
    function bannerTrim(ask) {
        if (ask && ask.asks && ask.asks.length) ask.asks[0].n = Math.max(0, ask.asks[0].n - 1);
        return ask;
    }

    // The photos found with the banner first in the intro band's list.
    function bannerMerge(photos, banner, count) {
        var out = [];
        for (var i = 0; i < count; i++) out.push(Array.isArray(photos) && Array.isArray(photos[i]) ? photos[i].slice() : []);
        if (banner && count) out[0].unshift(banner);
        return out;
    }

    // ── The check before "Site is ready" ──

    // Whether a node is a link or a button with an address of its own.
    function linkish(node) {
        var p = (node && node.props) || {};
        if (node.type === 'content') return p.contentType === 'link' || p.contentType === 'button';
        if (node.type === 'component') return p.componentType === 'btn';
        return node.type === 'semantic' && p.tag === 'a';
    }

    // Every node of `top` that passes `hit`, outside shared components.
    function walkAll(top, hit) {
        var out = [];
        (function walk(n) {
            if (!n || typeof n !== 'object') return;
            if (hit(n)) out.push(n);
            if (n.type !== 'shared_ref') (n.children || []).forEach(walk);
        })(top);
        return out;
    }

    // The addresses of the plan pages whose tab took another name than the
    // plan gave it: { old href: new href }, each with the site's path.
    // `rows` are { from, to } page names.
    function renames(rows, path) {
        var out = {};
        var base = String(path == null ? '/' : path);
        (Array.isArray(rows) ? rows : []).forEach(function (r) {
            var from = String((r && r.from) || '');
            var to = String((r && r.to) || '');
            if (from && to && from !== to) out[base + from] = base + to;
        });
        return out;
    }

    // The links and buttons of `tree` that lead to a renamed page's old
    // address made to lead to its new one. How many changed.
    function relink(tree, map) {
        var n = 0;
        walkAll(tree, linkish).forEach(function (node) {
            var href = String(node.props.href || '');
            if (Object.prototype.hasOwnProperty.call(map || {}, href)) { node.props.href = map[href]; n++; }
        });
        return n;
    }

    // The page a sample button of plan page `index` leads to: the page
    // standing for the kit's contact page, else the plan's first page,
    // else its second; never the page itself. -1 for none.
    function buttonTarget(plan, index) {
        var pages = (plan && Array.isArray(plan.pages)) ? plan.pages : [];
        var stands = (plan && plan.kit && plan.kit.stands) || {};
        var contact = stands.contact !== undefined ? parseInt(stands.contact, 10) : -1;
        var picks = [contact, 0, 1].filter(function (i) { return i >= 0 && i < pages.length && i !== index; });
        return picks.length ? picks[0] : -1;
    }

    // The address of the form the visitors of plan page `index` fill in
    // when the page stands for a capability (start a topic, request a
    // booking); '' for none or when the form's page did not come. For a
    // capability the design had already, the page it has.
    function entryAddress(plan, index, tabs) {
        var there = thereAt(plan, index);
        if (there) return there;
        var cap = capAt(plan, index);
        var entry = cap ? CAPS[cap].entry : '';
        if (!entry) return '';
        var page = capsOf(plan).pages.filter(function (p) { return p && p.key === entry; })[0];
        var came = (Array.isArray(tabs) ? tabs : []).some(function (t) { return String(t).replace(/^tpl[0-9a-f]+_/, '') === entry; });
        return (page && came) ? String(page.address || '') : '';
    }

    // The builder's sample buttons (a Button with "#" or no address) made
    // to lead to `href`. How many changed.
    function buttonLinks(tree, href) {
        if (!href) return 0;
        var list = walkAll(tree, function (node) {
            var p = node.props || {};
            return node.type === 'component' && p.componentType === 'btn' && (String(p.href || '') === '#' || String(p.href || '') === '');
        });
        list.forEach(function (node) { node.props.href = href; });
        return list.length;
    }

    // What the check leaves on a page, from its findings' codes: links
    // that lead nowhere, forms that send nothing, a missing H1 not fixed.
    function left(found, fixedH1) {
        var out = { links: 0, forms: 0, h1: 0 };
        (Array.isArray(found) ? found : []).forEach(function (f) {
            var code = f && f.code;
            if (code === 'link_broken' || code === 'link_empty') out.links++;
            else if (code === 'form_no_action') out.forms++;
            else if (code === 'h1_missing') out.h1 = 1;
        });
        if (fixedH1) out.h1 = 0;
        return out;
    }

    // The last line's words of what the check left, page by page; pages
    // already named for their form (`loosePages`) are not named for it
    // again. '' when nothing is left.
    function reviewLine(rows, loosePages) {
        var named = Array.isArray(loosePages) ? loosePages : [];
        var parts = [];
        (Array.isArray(rows) ? rows : []).forEach(function (r) {
            var bits = [];
            if (r.links === 1) bits.push(_sdT('1 link leads nowhere'));
            else if (r.links > 1) bits.push(_sdT('{var:1} links lead nowhere', r.links));
            if (r.forms && named.indexOf(r.name) === -1) bits.push(_sdT('a form sends nothing'));
            if (r.h1) bits.push(_sdT('no H1'));
            if (bits.length) parts.push(String(r.name || '') + ': ' + bits.join(', '));
        });
        return parts.length ? _sdT('Check before you publish: {var:1}.', parts.join('; ')) : '';
    }

    // The last line's words of the pages a check got no answer for: they
    // are not pages without findings. '' when every check answered.
    function unreadLine(rows) {
        var n = (Array.isArray(rows) ? rows : []).filter(function (r) { return r && r.unread; }).length;
        if (!n) return '';
        return n === 1 ? _sdT('1 page could not be checked: run the Publish check before you publish.') : _sdT('{var:1} pages could not be checked: run the Publish check before you publish.', n);
    }

    // The pages the site needs to work, counted apart from the plan's on
    // the last line (#17170); '' when the run added none.
    function counted(kitCount) {
        if (!(kitCount > 0)) return '';
        return kitCount === 1 ? _sdT('Also 1 page the site needs to work.') : _sdT('Also {var:1} pages the site needs to work: sign-in, account and the like.', kitCount);
    }

    // The capabilities' pages on the last line, counted apart and named;
    // `made` is capsMade()'s.
    function capsCounted(made) {
        if (!made || !(made.pages > 0)) return '';
        var names = made.made.join(', ');
        return made.pages === 1 ? _sdT('And 1 page for what your brief asks for: {var:1}.', names) : _sdT('And {var:1} pages for what your brief asks for: {var:2}.', [made.pages, names]);
    }

    // What the brief asks that was not made: what the plan screen said
    // Describe it cannot make, and a capability whose pages did not come.
    function capsMissed(plan, made) {
        var cannot = (plan && plan.capabilities && Array.isArray(plan.capabilities.cannot)) ? plan.capabilities.cannot.map(String) : [];
        var list = cannot.concat(made ? made.missed.filter(function (n) { return cannot.indexOf(n) === -1; }) : []);
        return list.length ? _sdT('Not made: {var:1}. You can add it later in the editor.', list.join(', ')) : '';
    }

    // ── The run ──

    // The approved plan, taken once: a reload does not make the site
    // again (and spend the day's drafts a second time).
    function take() {
        var plan = null;
        try {
            plan = JSON.parse(window.localStorage.getItem(KEY) || 'null');
            window.localStorage.removeItem(KEY);
        } catch (e) { plan = null; }
        return (plan && Array.isArray(plan.pages) && plan.pages.length) ? plan : null;
    }

    function labels() {
        return { page: _sdT('Page'), sections: _sdT('Sections from top to bottom'), header: _sdT('Header'), footer: _sdT('Footer') };
    }

    // `given` is a plan handed over by the Assistant tab's "Build the site
    // from a description"; without it the plan waits in this browser.
    // False when no run starts: one is under way, or nothing to make.
    function start(h, given) {
        if (run && !run.end) return false;
        // The line of a run that ended goes with the new run.
        if (run) close();
        host = h;
        var plan = given || take();
        if (!plan || !Array.isArray(plan.pages) || !plan.pages.length) return false;
        var tabs = (given && Array.isArray(K.pages)) ? K.pages.slice() : [];
        if (tabs.length) {
            var set = apart(beside(plan, tabRows(tabs, K._pgTreeOf, K.sharedCache)), tabs.filter(function (p) { return !(p.page_id > 0); }).map(function (p) { return p.page_name; }));
            plan = set.plan;
            host.pages().forEach(function (sp) {
                var to = sp.details ? set.moved[sp.details.address] : '';
                if (to) sp.details.address = to;
            });
        }
        var list = pair(plan.pages, host.pages());
        if (!list.length) return false;
        var m = menus(plan.pages);
        var more = capsMenu(plan).concat((plan.there || []).filter(function (t) { return t.index < 0; }).map(function (t) { return { name: t.name, address: t.address }; }));
        m.header = m.header.concat(more);
        m.footer = m.footer.concat(more);
        run = { plan: plan, tabs: tabs, list: list, i: 0, made: 0, loose: [], samples: [], photoIds: [], noPhotos: false, banner: null, step: '', tok: 0, end: null, building: null, asked: {}, shared: {}, kit: kitDue(plan) ? -1 : 0, kitKeys: [], caps: null, later: [], left: null, unchecked: false, site: { name: String((plan.brief && plan.brief.name) || ''), header: m.header, footer: m.footer } };
        if (!host.aiOn()) { finish('rose', _sdT('Pinegrap AI is off.'), false); return true; }
        next();
        return true;
    }

    // The build host with the run's header and footer: the plan's menu,
    // made once and placed on every page after the first.
    function buildHost() {
        var b = host.build();
        var site = b.site;
        var shared = b.shared;
        b.site = function () {
            var s = site();
            return { name: run.site.name || s.name, path: s.path, pages: run.site.header, footer: run.site.footer };
        };
        b.shared = function (kind, built) {
            var have = run.shared[kind];
            if (have) return Promise.resolve(host.ref(have.id, have.name));
            return shared(kind, built).then(function (ref) {
                if (ref && ref.props) run.shared[kind] = { id: ref.props.sharedId, name: ref.props.sharedName };
                return ref;
            });
        };
        // A plan page whose list comes with the kit keeps a place free
        // where it goes (formPlace()): the widget made here would know no
        // product page, no cart and no form.
        var c = current();
        if (c && listAt(run.plan, run.plan.pages.indexOf(c.it.plan))) {
            var widget = b.widget;
            var addPage = b.addPage;
            /* @pg-site-output */
            var spot = function () { return b.node('semantic', { tag: 'div', cssClass: '', customName: _sdT('List'), _siteSpot: true }, []); };
            b.widget = function (kind, section) { return CAPLISTS.indexOf(kind) !== -1 ? Promise.resolve(spot()) : widget(kind, section); };
            b.addPage = function (page, name, children, meta) {
                if (!children.some(isSpot)) children.splice(Math.max(0, children.length - 1), 0, spot());
                return addPage(page, name, children, meta);
            };
        }
        return b;
    }

    // A request that cannot be called back, asked once: after a Stop its
    // answer still comes (and its work is done), so "Go on" takes that
    // answer instead of asking again. The run forgets it (`answered()`)
    // once the answer is taken, so a refused one can be asked again.
    function askOnce(name, ask) {
        if (!run.asked[name]) run.asked[name] = ask();
        return run.asked[name];
    }

    function answered(name) {
        delete run.asked[name];
    }

    function current() {
        var it = run ? run.list[run.i] : null;
        var page = it ? host.page('k:' + it.id) : null;
        return page ? { it: it, page: page, frame: 'k:' + it.id } : null;
    }

    function next() {
        if (!run || run.end) return;
        // A build stopped but still under way: the builder takes one page
        // at a time, so the run goes on once that build has landed.
        if (run.building) {
            var wait = function () { next(); };
            run.building.then(wait, wait);
            return;
        }
        var c = current();
        while (!c && run.i < run.list.length) { run.i++; c = current(); }
        if (!c) { kit(); return; }
        var tok = ++run.tok;
        var mine = function () { return run && !run.end && run.tok === tok; };
        // The plan's name and purpose as the page's title and description,
        // unless "Page details" already holds them.
        var d = c.page.details || (c.page.details = {});
        if (!d.title) d.title = String(c.it.plan.name || '').slice(0, 255);
        if (!d.description) d.description = String(c.it.plan.purpose || '').slice(0, 255);
        host.zoom(c.frame);
        var built = !!(c.page.built && host.ai().pageOf(c.page.built.uid));
        run.step = stepOf(c.page, built);
        draw();
        var settle = function (r, why) {
            if (!mine()) return false;
            if (r && r.off) { finish('rose', _sdT('Pinegrap AI is off.'), false); return false; }
            if (r && r.stopped) { finish('blue', '', true); return false; }
            if (!r || !r.ok) { finish('rose', (r && r.message) || why, true); return false; }
            return true;
        };
        var write = function () {
            run.step = 'write';
            draw();
            host.part('sketchai').then(function (api) { return api.write(host.ai(), c.frame, texts(run.plan.brief)); }).then(function (r) {
                if (!settle(r, _sdT('The texts of {var:1} could not be written.', host.name(c.page)))) return;
                run.i++;
                next();
            }, function () { settle(null, _sdT('This part of the editor could not be loaded. Check the connection and try again.')); });
        };
        // The free photos of the page just built, then its texts. A photo
        // not found leaves the sample in its place, and the run goes on.
        var photos = function () {
            var ai = host.ai();
            var p = (c.page.built && ai.pageOf) ? ai.pageOf(c.page.built.uid) : null;
            var tree = (p && ai.treeOf) ? ai.treeOf(p) : null;
            var spots = (tree && typeof host.photos === 'function') ? photoSpots(tree) : [];
            if (!spots.length) { write(); return; }
            // The banner drawn before a Stop during the photos.
            var drawn = (run.banner && c.it === run.list[0]) ? run.banner.picture || null : null;
            var done = function (res) {
                if (!mine()) return;
                answered('photos');
                // The next pages' searches would stop too: the run asks for
                // no more photos.
                if (photoStopped(res)) run.noPhotos = true;
                var found = res && res.status === 'success' ? res.photos : null;
                var got = photoFill(spots, drawn ? bannerMerge(found, drawn, spots.length) : found);
                photoFp(tree, spots, ai.fp);
                run.photoIds = run.photoIds.concat(got.used);
                photoWhy(got, res, run.noPhotos).forEach(function (why) { run.samples.push({ name: host.name(c.page), why: why }); });
                if (ai.drawPage) ai.drawPage(p);
                write();
            };
            var find = function () {
                if (!mine()) return;
                if (run.noPhotos) { done({ status: 'success', photos: [] }); return; }
                run.step = 'photos';
                draw();
                var ask = photoAsk(spots, run.photoIds);
                if (drawn) bannerTrim(ask);
                var any = ask.asks.some(function (a) { return a.n > 0; });
                if (!any) { done({ status: 'success', photos: [] }); return; }
                askOnce('photos', function () { return host.photos(ask); }).then(done, function () { done(null); });
            };
            // The home page's intro band (the run's first page, its first
            // marked band) has a banner drawn on the Artifact Canvas when
            // Pinegrap AI may draw; without that right, or on any failure,
            // it takes a free photo as the other bands do.
            var intro = (run.banner === null && c.it === run.list[0] && spots[0].slots.length && typeof host.banner === 'function') ? spots[0] : null;
            if (!intro) { find(); return; }
            run.step = 'banner';
            draw();
            var landed = function (res) {
                if (!mine()) return;
                answered('banner');
                drawn = bannerOf(res);
                run.banner = drawn ? { drawn: true, why: '', picture: drawn } : { drawn: false, why: String((res && res.message) || '') };
                find();
            };
            askOnce('banner', function () { return host.banner(bannerAsk(intro, run.plan.brief)); }).then(landed, function () { landed(null); });
        };
        var build = function () {
            run.step = 'build';
            draw();
            var job = host.part('sketchbuild').then(function (api) {
                // The catalog, the blog and booking only on the plan page
                // that is for them, however the other pages' headings read.
                var R = window.PGSketchReader;
                if (R && R.widgetWord) {
                    var at = run.plan.pages.indexOf(c.it.plan);
                    var kind = listAt(run.plan, at);
                    if (kind) spotBox(c.page.boxes, kind, R);
                    // The design has the list this page is about.
                    else if (thereAt(run.plan, at)) keepWidgets(c.page.boxes, at, {}, R);
                    else keepWidgets(c.page.boxes, at, owners(run.plan.pages, R), R);
                }
                return api.auto(buildHost(), c.frame);
            });
            // A build cannot be called back: one that lands after Stop is
            // still a page made, and the line says so.
            var landed = function (r) {
                if (!run || run.building !== job) return;
                run.building = null;
                if (r && r.ok) run.made++;
                if (r && r.ok && r.loose) run.loose.push(host.name(c.page));
                if (run.end) draw();
            };
            run.building = job;
            job.then(landed, function () { landed(null); });
            job.then(function (r) {
                if (r && r.refused) r.message = _sdT('You may not add pages to this design. The sketch is kept; someone who may can build it.');
                if (!settle(r, _sdT('{var:1} could not be built. The sketch is kept as it is.', host.name(c.page)))) return;
                photos();
            }, function () { settle(null, _sdT('This part of the editor could not be loaded. Check the connection and try again.')); });
        };
        // A page stopped before its pictures came still has its bands' photo
        // words: they are found first. A page without them is written.
        if (run.step === 'write') { photos(); return; }
        if (run.step === 'build') { build(); return; }
        host.part('sketchai').then(function (api) { return api.draw(host.ai(), c.frame, words(c.it.plan, run.plan.brief, labels())); }).then(function (r) {
            if (!settle(r, _sdT('The sketch could not be drawn. Nothing was changed.'))) return;
            build();
        }, function () { settle(null, _sdT('This part of the editor could not be loaded. Check the connection and try again.')); });
    }

    // The pages the site needs to work (the plan's site kit), once every
    // plan page is made, and those of its capabilities: added as draft
    // tabs in one request, framed in the run's header and footer
    // (host.kit()). run.kit is -1 while they are due, then how many the
    // site needs were added; run.caps what came of the capabilities.
    function kit() {
        if (run.kit !== -1) { review(); return; }
        var tok = ++run.tok;
        run.step = 'kit';
        draw();
        var plan = run.plan;
        if (capsOf(plan)) plan = Object.assign({}, plan, { kit: Object.assign({}, plan.kit, { capabilities: plan.capabilities }) });
        // The pages the design had before the run, still open: the server
        // makes none of them again.
        var had = run.tabs.filter(function (p) { return K.pages.indexOf(p) !== -1; });
        if (had.length) plan = Object.assign({}, plan, { kit: Object.assign({}, plan.kit, { tabs: tabRows(had, K._pgTreeOf, K.sharedCache) }) });
        askOnce('kit', function () { return host.kit(plan, run.shared); }).then(function (r) {
            if (!run || run.end || run.tok !== tok) return;
            answered('kit');
            if (!r || !r.ok) { finish('rose', (r && r.message) || _sdT('The pages the site needs could not be added.'), true); return; }
            run.kitKeys = Array.isArray(r.keys) ? r.keys.slice() : [];
            run.caps = capsMade(run.plan, run.kitKeys);
            run.kit = Math.max(0, (r.count || 0) - run.caps.pages);
            run.later = Array.isArray(r.later) ? r.later.slice() : [];
            review();
        }, function () {
            if (!run || run.end || run.tok !== tok) return;
            answered('kit');
            finish('rose', _sdT('The pages the site needs could not be added.'), true);
        });
    }

    // The check before "Site is ready": the sample buttons of the plan's
    // pages lead to a page of the plan, links to a renamed page to its new
    // address, then every made page (the plan's and the kit's) goes
    // through the Publish check (host.review()), which fixes a missing H1;
    // what is left is named on the last line. A failed check leaves the
    // pages as they are and the site is ready all the same; the last line
    // says that the pages were not checked, or how many got no answer.
    function review() {
        if (typeof host.review !== 'function' || run.left) { finish('teal', '', false); return; }
        var tok = ++run.tok;
        run.step = 'check';
        draw();
        var ai = host.ai();
        var path = '/';
        try { path = String(host.build().site().path || '/'); } catch (e) { path = '/'; }
        var made = [];
        run.list.forEach(function (it) {
            var sp = host.page('k:' + it.id);
            var p = (sp && sp.built && ai.pageOf) ? ai.pageOf(sp.built.uid) : null;
            var tab = p && host.tab ? host.tab(p) : null;
            if (tab) made.push({ it: it, p: p, tab: tab, index: run.plan.pages.indexOf(it.plan), name: host.name(sp) });
        });
        var map = renames(made.map(function (m) { return { from: String(m.it.plan.address || ''), to: m.tab.name }; }), path);
        made.forEach(function (m) {
            var tree = ai.treeOf ? ai.treeOf(m.p) : null;
            if (!tree) return;
            var to = buttonTarget(run.plan, m.index);
            var target = to >= 0 ? made.filter(function (x) { return x.index === to; })[0] : null;
            var entry = entryAddress(run.plan, m.index, run.kitKeys);
            var changed = dropSpots(tree) + relink(tree, map) + buttonLinks(tree, entry ? path + entry : (target ? path + target.tab.name : ''));
            if (changed && ai.drawPage) ai.drawPage(m.p);
        });
        ['header', 'footer'].forEach(function (kind) {
            var s = run.shared[kind];
            var tree = (s && typeof host.shared === 'function') ? host.shared(s.id) : null;
            if (tree && relink(tree, map) && typeof host.sharedChanged === 'function') host.sharedChanged(s.id);
        });
        var keys = made.map(function (m) { return m.tab.key; }).concat(run.kitKeys);
        var done = function (rows) {
            if (!run || run.end || run.tok !== tok) return;
            run.unchecked = keys.length > 0 && !(Array.isArray(rows) && rows.length);
            run.left = (Array.isArray(rows) ? rows : []).map(function (r) {
                var l = left(r.found, r.fixed > 0);
                // A plan page goes by the name the run's line gave it.
                var own = made.filter(function (m) { return m.tab.key === r.key; })[0];
                l.name = own ? own.name : String(r.name || '');
                l.unread = !!r.unread;
                return l;
            });
            finish('teal', '', false);
        };
        host.review(keys).then(done, function () { done([]); });
    }

    // The first node of `top` (itself included) for which `hit(node)` is
    // true, with its parent and place: { node, parent, at } or null.
    function findIn(top, hit, parent, at) {
        if (!top || typeof top !== 'object') return null;
        if (hit(top)) return { node: top, parent: parent || null, at: at === undefined ? -1 : at };
        var kids = Array.isArray(top.children) ? top.children : [];
        for (var i = 0; i < kids.length; i++) {
            var f = findIn(kids[i], hit, top, i);
            if (f) return f;
        }
        return null;
    }

    function refId(node) {
        return (node && node.type === 'shared_ref' && node.props) ? (parseInt(node.props.sharedId, 10) || 0) : 0;
    }

    function hasClass(node, cls) {
        var c = (node && node.props && typeof node.props.cssClass === 'string') ? node.props.cssClass : '';
        return (' ' + c + ' ').indexOf(' ' + cls + ' ') !== -1;
    }

    // The kit's header widgets (the sign-in region, the cart link) in the
    // run's header: `wrap(refs)` placed at the end of the navbar's
    // collapse, after the menu, else of its container, else of the
    // header. False when the header already places one of them. A header the
    // design had keeps its own: a widget of a kind it holds is not added.
    function headerPlace(head, refs, wrap) {
        if (!head || !Array.isArray(refs)) return false;
        var has = {};
        widgetsOf(head, K.sharedCache).forEach(function (w) { has[w.kind] = true; });
        refs = refs.filter(function (r) {
            return !widgetsOf(r, K.sharedCache).some(function (w) { return !w.inside && w.kind && has[w.kind]; });
        });
        if (!refs.length) return false;
        var ids = refs.map(refId);
        if (findIn(head, function (n) { return ids.indexOf(refId(n)) !== -1 && refId(n) > 0; })) return false;
        var at = findIn(head, function (n) { return hasClass(n, 'navbar-collapse'); })
            || findIn(head, function (n) { return hasClass(n, 'container') || hasClass(n, 'container-fluid'); });
        var box = at ? at.node : head;
        if (!Array.isArray(box.children)) box.children = [];
        box.children.push(wrap(refs));
        return true;
    }

    // Whether a placed component stands inside the page's width by itself:
    // its layout holds a container, or places a component that does.
    function contained(node, deep) {
        var c = (K.sharedCache || {})[refId(node)];
        if (!c || !c.tree || deep > 7) return false;
        return !!findIn(c.tree, function (n) {
            return n.type === 'container' || hasClass(n, 'container') || hasClass(n, 'container-fluid') || (refId(n) > 0 && contained(n, (deep || 0) + 1));
        });
    }

    // The words of the page's band `node` in the sketch it was built from,
    // '' for none.
    function bandWords(page, node) {
        var sketch = page.props && page.props._sketch && page.props._sketch.page;
        var id = node && node.props ? node.props._sketchId : '';
        var box = ((sketch && sketch.boxes) || []).filter(function (b) { return id && String(b.id) === String(id); })[0];
        return box ? String(box.text || '').trim() : '';
    }

    // What the kit places on a page (`ref`), in a section of its own unless
    // its layout stands inside the page's width already: `wrap(kids)` with
    // the spacing of the built sections. A form stands in the column the
    // built text sections take, under `heading`.
    /* @pg-site-output */
    function sectioned(ref, form, heading, wrap) {
        if (contained(ref, 0)) return ref;
        var kids = [ref];
        if (form) {
            kids = [{ type: 'row', props: { gutter: '', justify: 'center', align: '', cssClass: '' }, children: [
                { type: 'col', props: { xs: '12', sm: '', md: '', lg: '8', xl: '', xxl: '', offsetXs: '', offsetMd: '', order: '', cssClass: '' }, children: [
                    { type: 'content', props: { contentType: 'heading', tag: 'h2', text: esc(heading || _sdT('Write to us')), cssClass: 'fw-bold mb-4' }, children: [] },
                    ref
                ] }
            ] }];
        }
        var section = wrap(kids);
        if (window.PGSketchBuilder && window.PGSketchBuilder.rhythm) window.PGSketchBuilder.rhythm(section);
        return section;
    }

    // The kit's contact form on the plan page that stands for its contact
    // page: in place of the page's Form band (`isForm(node)`), or a
    // page's list in the place kept for it, else before the footer (the
    // reference to `footId`), else at the end of the page. The page's bands
    // are its children, so what stands there takes a section
    // (sectioned()); a band inside another element has one around it.
    function formPlace(page, ref, isForm, wrap, footId) {
        if (!page || !ref) return false;
        var form = isForm(ref);
        var f = findIn(page, isSpot) || findIn(page, isForm);
        if (f && f.parent) {
            f.parent.children.splice(f.at, 1, f.parent === page ? sectioned(ref, form, bandWords(page, f.node), wrap) : ref);
            return true;
        }
        if (!Array.isArray(page.children)) page.children = [];
        var kids = page.children;
        var at = kids.length;
        if (footId && kids.length && refId(kids[kids.length - 1]) === parseInt(footId, 10)) at = kids.length - 1;
        kids.splice(at, 0, sectioned(ref, form, '', wrap));
        return true;
    }

    // Stop: what is under way stops as its own Stop does (the drawing
    // drops its answer, the writing keeps the texts written); the pages
    // made stay.
    function stop() {
        if (!run || run.end) return;
        if (run.step === 'build' || run.step === 'banner' || run.step === 'photos' || run.step === 'kit') { run.tok++; finish('blue', '', true); return; }
        // Stop during the check: the site is ready, unchecked.
        if (run.step === 'check') { run.tok++; run.left = []; run.unchecked = true; finish('teal', '', false); return; }
        host.part('sketchai').then(function (api) { api.stop(); });
    }

    function finish(tone, why, more) {
        if (!run) return;
        run.end = { tone: tone, why: why || '', more: !!more && host.aiOn() };
        draw();
        host.announce(text().title);
    }

    // "Go on" after Stop or a refusal: the run starts again where it was.
    function resume() {
        if (!run || !run.end) return;
        run.end = null;
        next();
    }

    function close() {
        if (card && card.parentNode) card.parentNode.removeChild(card);
        card = null;
        if (run && run.end) run = null;
    }

    // ── The line ──

    // The pages whose form does not work, named once each in the run's
    // order and joined for the last line; '' when there is none.
    function loose(names) {
        var list = (Array.isArray(names) ? names : []).map(function (n) { return String(n == null ? '' : n).trim(); }).filter(Boolean);
        return list.filter(function (n, i) { return list.indexOf(n) === i; }).join(', ');
    }

    function text() {
        var total = run.list.length;
        var made = run.made;
        if (!run.end) {
            var c = current();
            var name = c ? host.name(c.page) : '';
            if (run.step === 'kit') {
                var asked = capsOf(run.plan);
                var names = asked ? asked.keys.map(function (key) { return String((asked.names && asked.names[key]) || key); }).join(', ') : '';
                return { title: _sdT('Adding the pages the site needs to work'), line: names ? _sdT('Sign-in, account, search and the like, and what your brief asks for: {var:1}.', names) : _sdT('Sign-in, account, search and the like.') };
            }
            if (run.step === 'check') return { title: _sdT('Checking the pages before they are ready'), line: _sdT('Links, forms and headings, as Publish checks them.') };
            var doing = { draw: _sdT('Drawing the sketch of {var:1}', name), build: _sdT('Building {var:1} as a draft', name), banner: _sdT('Drawing a banner for {var:1} on the Artifact Canvas', name), photos: _sdT('Finding free photos for {var:1}', name), write: _sdT('Writing the texts of {var:1}', name) }[run.step] || '';
            return { title: _sdT('Making your site: page {var:1} of {var:2}', [Math.min(run.i + 1, total), total]), line: doing };
        }
        // A page whose form could not be made a Custom Form is named: its
        // form is drawn but saves and sends nothing.
        var pages = loose(run.loose);
        var forms = pages ? ' ' + _sdT('The form on {var:1} saves and sends nothing yet: put a Custom Form widget in its place.', pages) : '';
        // A page whose picture bands got no free photo keeps the samples.
        var samples = samplesLine(run.samples);
        if (samples) forms += ' ' + samples;
        // What became of the home page's banner, once it was asked for.
        if (run.banner) forms += ' ' + bannerLine(run.banner);
        if (run.end.tone === 'teal') {
            var also = [counted(run.kit), capsCounted(run.caps)].filter(Boolean).join(' ');
            var missed = capsMissed(run.plan, run.caps || capsMade(run.plan, []));
            if (missed) forms += ' ' + missed;
            var checked = reviewLine(run.left, run.loose);
            if (checked) forms += ' ' + checked;
            var unread = unreadLine(run.left);
            if (unread) forms += ' ' + unread;
            if (run.unchecked) forms += ' ' + _sdT('The pages were not checked: run the Publish check before you publish.');
            if (run.later.length) forms += ' ' + _sdT('Legal pages left for later: {var:1}.', run.later.join(', '));
            return { title: made === 1 ? _sdT('Your site is made: 1 page, as a draft.') : _sdT('Your site is made: {var:1} pages, as drafts.', made), line: (also ? also + ' ' : '') + _sdT('Save keeps them; Publish puts them on the site.') + forms };
        }
        // Stopped or refused after the last plan page: none waits.
        var all = made >= total || run.i >= total;
        var kept = (all ? (made === 1 ? _sdT('1 page is made.') : _sdT('{var:1} pages are made.', made)) : made === 1 ? _sdT('1 page is made; the others wait as sketches.') : _sdT('{var:1} pages are made; the others wait as sketches.', made)) + forms;
        if (run.end.tone === 'blue') return { title: _sdT('Stopped.'), line: kept };
        return { title: run.end.why, line: kept };
    }

    // The last line's words on the home page's banner.
    function bannerLine(banner) {
        if (banner.drawn) return _sdT('Pinegrap AI drew the banner of the home page on the Artifact Canvas; it is in the Photos folder.');
        return banner.why ? _sdT('The banner of the home page was not drawn on the Artifact Canvas: {var:1}', banner.why) : _sdT('The banner of the home page was not drawn on the Artifact Canvas.');
    }

    function button(cls, label, act) {
        var b = host.el('button', 'btn btn-sm ' + cls, label);
        b.type = 'button';
        b.addEventListener('click', function (event) { event.stopPropagation(); act(); });
        return b;
    }

    function draw() {
        if (!run) return;
        if (!card) {
            card = host.el('div', 'sd-sr');
            card.setAttribute('role', 'status');
            card.setAttribute('aria-live', 'polite');
        }
        // The Assistant tab's run shows its line in the tab (host.where());
        // the New design window's at the foot of the screen.
        var where = (typeof host.where === 'function') ? host.where() : null;
        if (card.parentNode !== (where || document.body)) (where || document.body).appendChild(card);
        var t = text();
        var end = run.end;
        var tone = end ? end.tone : 'blue';
        var icon = end ? { teal: 'bi-check-lg', blue: 'bi-pause-fill', rose: 'bi-x-lg' }[tone] : 'bi-arrow-repeat sd-sketch-spin';
        card.className = 'sd-sr' + (where ? ' sd-sr-in' : '') + (end ? ' sd-sr-end' : '');
        card.innerHTML = '<span class="sd-skb-tile sd-skb-' + tone + '" aria-hidden="true"><span class="bi ' + icon + '"></span></span>'
            + '<div class="sd-sr-text"><div class="sd-sr-title">' + esc(t.title) + '</div>'
            + (t.line ? '<div class="sd-sr-line">' + esc(t.line) + '</div>' : '')
            + (end ? '' : '<div class="sd-sr-bar"><span></span></div>') + '</div>';
        if (!end) {
            card.querySelector('.sd-sr-bar span').style.width = percent(run.i, run.list.length, run.step) + '%';
            card.appendChild(button('btn-outline theme-secondary', _sdT('Stop'), stop));
            return;
        }
        var acts = host.el('div', 'sd-sr-acts');
        if (end.more) acts.appendChild(button('btn-outline theme-secondary', end.tone === 'rose' ? _sdT('Try again') : _sdT('Go on'), resume));
        acts.appendChild(button(end.tone === 'teal' ? 'btn-solid theme-primary' : 'btn-outline theme-secondary', end.tone === 'teal' ? _sdT('Got it') : _sdT('Close'), close));
        card.appendChild(acts);
    }

    // The line moved where the host now says (the core calls it when the
    // view or the right column's tab changed); its words stay.
    function place() {
        if (!run || !card || !card.parentNode || typeof host.where !== 'function') return;
        draw();
    }

    return {
        start: start,
        stop: stop,
        place: place,
        running: function () { return !!(run && !run.end); },
        pure: { words: words, texts: texts, menus: menus, pair: pair, stepOf: stepOf, percent: percent, owners: owners, keepWidgets: keepWidgets, kitDue: kitDue, counted: counted, unreadLine: unreadLine, caps: CAPS, capAt: capAt, listAt: listAt, capsMenu: capsMenu, tabRows: tabRows, beside: beside, apart: apart, capsMade: capsMade, capsCounted: capsCounted, capsMissed: capsMissed, spotBox: spotBox, dropSpots: dropSpots, entryAddress: entryAddress, headerPlace: headerPlace, formPlace: formPlace, photoSpots: photoSpots, photoAsk: photoAsk, photoFill: photoFill, photoStopped: photoStopped, photoWhy: photoWhy, samplesLine: samplesLine, photoFp: photoFp, bannerAsk: bannerAsk, bannerOf: bannerOf, bannerTrim: bannerTrim, bannerMerge: bannerMerge, bannerLine: bannerLine, renames: renames, relink: relink, buttonTarget: buttonTarget, buttonLinks: buttonLinks, left: left, reviewLine: reviewLine }
    };
});
