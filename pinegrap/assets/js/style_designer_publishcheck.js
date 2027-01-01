/**
 * Pinegrap - Enterprise Website Platform
 *
 * Visual Page Editor - the Publish check part: what is wrong with a page,
 * checked when the Publish sheet opens for its ticked pages. Each page's
 * existing checks run where they always ran (the canvas audit, the links'
 * map read, the server's render for search engines and accessibility, the
 * starters' sample content) and are read into one list of findings
 * (PgPublishFindings, PgPublishContent), kept per page until its tree or
 * settings change; only a few pages are checked at once (PgPublishQueue).
 * The sheet (pg_designer_publish.js) shows each page's
 * result; an open row lists the findings in five groups, and a press on a
 * finding's path closes the sheet and selects the element, with a card
 * over the canvas that walks through the page's findings and leads back. A finding has one button: "Fix" (one
 * undo step of the page, with "Undo" in its place) or "Show me"; one to
 * look at may be ignored on its page with a reason, kept on the page tree's
 * root so the page's draft carries it. The Weight group reads the measure
 * seo_check takes on the same render. Not needed to open a page: the core runs
 * this file the first time the sheet checks a page (_sdPartLoad(),
 * pg_designer_parts()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */
StyleDesigner.definePart('publishcheck', function (K) {
    'use strict';

    var _sdT = K._sdT;
    var F = window.PgPublishFindings;
    var C = window.PgPublishContent;

    // The groups' heads, in the sheet's order.
    var GROUP_ICON = { links: 'bi-link-45deg', a11y: 'bi-universal-access', seo: 'bi-search', weight: 'bi-speedometer2', content: 'bi-card-text' };
    // The groups read from the server's render of a saved page.
    var RENDERED = { a11y: true, seo: true, weight: true };
    // The weight's four measures in the order of their bars.
    var MEASURES = ['markup', 'styles', 'scripts', 'images'];
    // Weight findings drawn as a bar or a list, not as a card.
    var NO_CARD = { weight_markup: true, weight_styles: true, weight_scripts: true, weight_images: true, weight_total: true, css_unused: true };

    // key => { sig, found, sum, saved, weight, fixed: id => { text, undo } }
    var kept = {};
    // key => { askers, running, old, runs }: the pages waiting or checked.
    var jobs = {};
    // Each check renders the page on the server: more at once and a shared
    // server answers 503, then refuses the address for minutes.
    var AT_ONCE = 4;
    var RUNS = 3;
    var WAIT_MS = 90000;
    var queue = window.PgPublishQueue.make(AT_ONCE);
    var asking = null;   // { key, id, text } while an Ignore reason is typed
    var samples = null;  // the starters' sample values, built once
    var line = null;     // the card over the canvas after a press on a path
    var seg = {};        // key => the group chosen in the suggestions view ('' for All)
    var chosen = {};     // key => the heading a missing H1 makes the H1

    function _pcGroupName(g) {
        return { links: _sdT('Links'), a11y: _sdT('Accessibility'), seo: _sdT('Search engines'), weight: _sdT('Weight'), content: _sdT('Content') }[g] || g;
    }

    // The sentences of the codes no check words itself.
    function _pcTexts() {
        return {
            title_present: _sdT('The browser title is empty.'),
            link_broken: _sdT('The link leads to a page that is gone.'),
            link_empty: _sdT('The link has no target.'),
            page_unreached: _sdT('No link of the design leads to this page.'),
            field_leftover: _sdT('A value is kept for a component field that is closed.'),
            audit_failed: _sdT('The page check did not run.'),
            link_failed: _sdT('The links could not be checked.'),
            seo_failed: _sdT('The search engine check did not run.'),
            a11y_failed: _sdT('The accessibility check did not run.'),
            component_failed: _sdT('The component fields could not be checked.'),
            sample_text: _sdT('A starter\'s sample words are still on the page.'),
            sample_image: _sdT('A starter\'s sample picture is still on the page.'),
            link_self: _sdT('The link opens the page it is on.'),
            forms_share: _sdT('The page has more than one form widget. They share one list of submissions, one notification address and one confirmation message.'),
            weight_failed: _sdT('The page weight could not be measured.')
        };
    }

    // One line of how to put a finding right, by its code, naming the
    // control by its label; a code without one shows none.
    function _pcHow(code) {
        var alt = _sdT('Select the picture and write what it shows in "Alt text".');
        var level = _sdT('Select the heading and choose its level in "Tag".');
        var title = _sdT('Write it in Page Settings, "Search Engines", under "Page Title".');
        var named = _sdT('Select it and give it words a visitor can read.');
        return {
            h1_missing: _sdT('Search engines read the page\'s subject from its H1. Which heading is the main one?'),
            h1_multiple: _sdT('Keep one H1: select the others and choose a lower level in "Tag".'),
            heading_starts_at_h2: _sdT('Make the page\'s first heading its H1 in "Tag".'),
            heading_skip: level,
            heading_order: level,
            heading_empty: _sdT('Write the heading\'s words or remove it.'),
            img_alt: alt,
            img_alt_filename: alt,
            img_alt_is_filename: alt,
            empty_btn: named,
            link_name: named,
            button_name: named,
            link_generic: _sdT('Say in the link\'s words where it leads, not "click here".'),
            input_no_label: _sdT('Select the field and give it a label.'),
            form_label: _sdT('Select the field and give it a label.'),
            form_no_submit: _sdT('Add a button that sends the form.'),
            dup_id: _sdT('Select the element and give it an id no other element has.'),
            title_present: _sdT('Visitors see the site\'s title until it is filled in.') + ' ' + title,
            title_tag_missing: title,
            a11y_page_title: title,
            desc_present: _sdT('Write a short summary of the page in Page Settings, "Search Engines", under "Meta Description".'),
            link_broken: _sdT('Select the link and choose a page that is on the site.'),
            link_empty: _sdT('Select the link and choose where it leads, or remove it.'),
            link_self: _sdT('Point the link at another page, or remove it.'),
            forms_share: _sdT('Each form asks only for its own fields. For a list, an address or a message of its own, put the second form on another page.'),
            page_unreached: _sdT('Add a link to this page from a menu or another page.'),
            sample_text: _sdT('Select it and write your own words.'),
            sample_image: _sdT('Select the picture and choose one of your own.'),
            img_no_size: _sdT('Give the picture its width and height, so the page does not jump while it loads.'),
            contrast: _sdT('Choose a colour that stands out more from the ground behind the text.')
        }[code] || '';
    }

    // A finding's tile icon: its own where the code names a thing, else its
    // group's.
    var CODE_ICON = {
        h1_missing: 'bi-type-h1', h1_multiple: 'bi-type-h1', heading_starts_at_h2: 'bi-type-h1', heading_skip: 'bi-type-h2',
        heading_order: 'bi-type-h2', heading_empty: 'bi-type', img_alt: 'bi-image', img_alt_filename: 'bi-image',
        img_alt_is_filename: 'bi-image', img_no_size: 'bi-image', sample_image: 'bi-image', sample_text: 'bi-fonts',
        input_no_label: 'bi-input-cursor-text', form_label: 'bi-input-cursor-text', form_no_action: 'bi-ui-checks',
        form_no_submit: 'bi-ui-checks', forms_share: 'bi-ui-checks', title_present: 'bi-window', title_tag_missing: 'bi-window', a11y_page_title: 'bi-window',
        link_broken: 'bi-link-45deg', link_empty: 'bi-link-45deg', link_self: 'bi-link-45deg', contrast: 'bi-circle-half'
    };

    function _pcTileIcon(f) {
        return CODE_ICON[f.code] || GROUP_ICON[f.group] || 'bi-exclamation-triangle';
    }

    // The headings a missing H1 offers, from the page's own tree.
    function _pcHeadings(key) {
        var p = K._pgPageByKey(key);
        return p ? F.headings(K._pgTreeOf(p), 3) : [];
    }

    // What a page's check depends on: its tree and the settings the
    // search engine check reads. The same signature keeps the findings.
    function _pcSig(p, t) {
        // An Ignore writes on the tree's root but changes nothing checked.
        return JSON.stringify([t, p.page_id || 0, p.page_name || '', p.page_title || '', p.page_meta_description || '',
            p.page_search_keywords || '', p.page_search ? 1 : 0, p.page_sitemap ? 1 : 0, p.page_noindex ? 1 : 0],
        function (k, v) { return k === '_pcIgnored' ? undefined : v; });
    }

    // The sample values of what the palette builds: the components' default
    // props and every ready-made block's tree.
    function _pcSamples() {
        if (samples) return samples;
        var starters = [];
        var comps = K.COMPONENTS || {};
        Object.keys(comps).forEach(function (k) {
            if (comps[k] && comps[k].defaultProps) starters.push(comps[k].defaultProps);
        });
        (K._sdBlockFamilies() || []).forEach(function (fam) {
            (fam.items || []).forEach(function (it) {
                var ct = it && it.extra && it.extra.componentType;
                if (!ct) return;
                try {
                    var built = fam.build(ct);
                    if (built) starters.push(built);
                } catch (e) { /* a block that cannot be built gives no samples */ }
            });
        });
        samples = C.samples(starters);
        return samples;
    }

    // The page's links as the Prototype view marks them, from one map read:
    // { list: canvasMarks() rows, spots: the page's marked hotspots }, or
    // false when the read failed.
    function _pcLinks(p) {
        var H = window.PGProtoHotspots;
        if (!H || typeof H.canvasMarks !== 'function') return Promise.resolve(false);
        var tabs = K._sdProtoTabs();
        var designed = H.design(tabs.filter(function (t) { return t.key === p.key; }), K.sharedCache);
        var request = H.canvasRequest(designed);
        var done = function (read) {
            var marked = H.mark(designed, read, tabs);
            var page = (marked.pages || [])[0];
            var got = {};
            got.list = H.canvasMarks(marked, true);
            got.spots = page ? (page.hotspots || []) : [];
            return got;
        };
        if (!request.hrefs.length && !request.page_ids.length) return Promise.resolve(done({}));
        return K._pgApiPost('prototype_map', request).then(function (read) {
            return (read && read.status === 'success') ? done(read) : false;
        }, function () { return false; });
    }

    // The search engine and accessibility check on the server's render of
    // a saved page; null for a page not saved yet (not asked).
    function _pcSeo(p, t) {
        if (!(p.page_id > 0)) return Promise.resolve(null);
        var body = K._sdSeoCheckBody(p, t);
        body.weight = 1;
        return K._pgApiPost('seo_check', body).then(function (res) {
            return res || false;
        }, function () { return false; });
    }

    // The components a page places are loaded when its tab is opened: those of
    // a page not opened yet are asked for here, or a form in them is missed.
    function _pcLoaded(t) {
        var ids = {};
        K.collectSharedIds(t, ids);
        ids = Object.keys(ids).map(Number).filter(function (id) { return id > 0 && !K.sharedCache[id]; });
        return new Promise(function (resolve) { K.prefetchShared(ids, resolve); });
    }

    // The page's own form widgets, each by the node of the page that brings it.
    function _pcForms(p, t) {
        return K._cfWidgetsOn(t, p).filter(function (w) { return w.owns; }).map(function (w) {
            return { node: w.ref, name: (K.sharedCache[w.sid] || {}).name || '' };
        });
    }

    function _pcRun(p, t) {
        var audit;
        try { audit = K.validateTree(t); } catch (e) { audit = false; }
        return Promise.all([_pcInTime(_pcLinks(p)), _pcInTime(_pcSeo(p, t)), _pcInTime(_pcLoaded(t))]).then(function (got) {
            var links = got[0];
            var seo = got[1];
            var texts = _pcTexts();
            // The weight: null when not measured (a page not saved yet, an
            // older server), false when the draft did not render.
            var weight = (seo && seo.status === 'success' && seo.weight !== undefined) ? seo.weight : null;
            var found = C.regroup(F.read({ audit: audit, seo: seo, links: links ? links.list : false,
                weight: weight ? weight.findings : weight, page: { title: p.page_title } }, texts));
            try {
                found = found.concat(C.read(t, { samples: _pcSamples(), links: links ? links.spots : [], page: { id: p.page_id || 0, tab: p.key }, forms: _pcForms(p, t) }, texts));
            } catch (e) { /* the content check adds nothing when it cannot run */ }
            return { found: found, weight: weight || null };
        });
    }

    // A request's answer, or false when it did not come in time: a
    // connection left open must not hold a place of the queue.
    function _pcInTime(asked) {
        return new Promise(function (resolve) {
            var timer = setTimeout(function () { resolve(false); }, WAIT_MS);
            asked.then(function (got) { clearTimeout(timer); resolve(got); });
        });
    }

    // Checks the pages, AT_ONCE of them at a time; done(key, summary) for
    // each, the kept answer at once when the page did not change since. A
    // kept answer with a check that got none is asked again. A page being
    // checked already is not asked twice: the new asker joins it. `opts`:
    // - state(key, 'wait' | 'run'): 'run' when a page's turn comes, 'wait'
    //   when it goes back to the queue;
    // - wanted(key): false at its turn and the page is not checked, done()
    //   is not called (the sheet was closed, the page unticked);
    // - kept: a kept answer is taken as it is; fresh: none is.
    function check(keys, done, opts) {
        opts = opts || {};
        K._pgTabsPersistActive();
        (keys || []).forEach(function (key) {
            var p = K._pgPageByKey(key);
            if (!p) { done(key, { state: 'failed' }); return; }
            var k = opts.fresh ? null : kept[key];
            if (k && k.sig === _pcSig(p, K._pgTreeOf(p) || K.createDefaultTree())) {
                var sum = state(key).sum;
                if (opts.kept || !F.summary(k.found).unread) {
                    Promise.resolve().then(function () { done(key, sum); });
                    return;
                }
            }
            var asker = { done: done, wanted: opts.wanted, state: opts.state };
            if (jobs[key]) {
                jobs[key].askers.push(asker);
                if (jobs[key].running) _pcTell(jobs[key], key, 'run');
                return;
            }
            var job = jobs[key] = { askers: [asker], running: false, old: false, runs: 0 };
            queue.add(function () {
                return Promise.resolve().then(function () { return _pcTurn(key, job); }).catch(function () { _pcEnd(key, job, null); });
            }, function () {
                return job.askers.some(function (a) { return !a.wanted || a.wanted(key); });
            }, function () { delete jobs[key]; });
        });
    }

    function _pcTell(job, key, what) {
        job.askers.forEach(function (a) { if (a.state) a.state(key, what); });
    }

    // A page's turn: read as it is now. When the answer is there and the
    // page is another one by then (or was forgotten), the answer is dropped
    // and the page goes back to the queue, RUNS times at most.
    function _pcTurn(key, job) {
        K._pgTabsPersistActive();
        var p = K._pgPageByKey(key);
        if (!p) { _pcEnd(key, job, null); return null; }
        var t = K._pgTreeOf(p) || K.createDefaultTree();
        var sig = _pcSig(p, t);
        job.running = true;
        job.old = false;
        job.runs++;
        _pcTell(job, key, 'run');
        return _pcRun(p, t).then(function (got) {
            var now = K._pgPageByKey(key);
            if (!now) { _pcEnd(key, job, null); return null; }
            if (job.old || _pcSig(now, K._pgTreeOf(now) || K.createDefaultTree()) !== sig) {
                if (job.runs >= RUNS) { _pcEnd(key, job, null); return null; }
                job.running = false;
                _pcTell(job, key, 'wait');
                return window.PgPublishQueue.AGAIN;
            }
            _pcEnd(key, job, { sig: sig, found: got.found, weight: got.weight, fixed: {}, saved: now.page_id > 0 });
            return null;
        });
    }

    // The answer kept (null: the page was not checked) and handed to every
    // asker; one that fails takes nothing from the others.
    function _pcEnd(key, job, answer) {
        if (jobs[key] !== job) return;
        delete jobs[key];
        if (answer) kept[key] = answer; else delete kept[key];
        var sum = state(key).sum;
        job.askers.forEach(function (a) { Promise.resolve().then(function () { a.done(key, sum); }); });
    }

    // A checked page's findings split into the counted, the ignored (with
    // their reasons, read from the page's tree) and the fixed ones, and the
    // summary of the counted ones.
    function state(key) {
        var k = kept[key];
        var p = K._pgPageByKey(key);
        if (!k || !p) return { shown: [], ignored: [], fixed: [], sum: { state: 'failed' } };
        var s = F.split(k.found, F.ignored(K._pgTreeOf(p)), k.fixed);
        s.sum = F.summary(s.shown);
        s.sum.blocks = s.shown.filter(function (f) { return f.level === 'block'; }).map(function (f) { return f.id; });
        return s;
    }

    function _pcFind(key, id) {
        var k = kept[key];
        var hit = null;
        (k ? k.found : []).forEach(function (f) { if (f.id === id) hit = f; });
        return hit;
    }

    // The node and its parent in a tree, by id.
    function _pcNode(t, id) {
        var got = null;
        (function walk(n, up) {
            if (!n || got) return;
            if (String(n._id) === String(id)) { got = { node: n, parent: up }; return; }
            (n.children || []).forEach(function (c) { walk(c, n); });
        })(t, null);
        return got;
    }

    // What "Fix" does to a finding: { run(tree), undo(tree), text }, or null
    // when it needs a choice (then the finding has "Show me"). Never inside
    // a shared component: its tree belongs to every page that places it.
    function _pcFixer(key, f) {
        var k = kept[key];
        var p = K._pgPageByKey(key);
        if (!k || !p || f.shared) return null;
        // A missing H1: the heading chosen of the first three is made the
        // H1 (`choose`: the card asks which first). No heading: "Show me".
        if (f.source === 'audit' && f.code === 'h1_missing') {
            var hs = _pcHeadings(key);
            if (!hs.length) return null;
            var h = hs.filter(function (x) { return x.node === chosen[key]; })[0] || hs[0];
            var was = null;
            return {
                choose: hs,
                pick: h.node,
                text: _sdT('Fixed: “{var}” is the H1 now.', h.text),
                run: function (t) {
                    var here = _pcNode(t, h.node);
                    if (!here || !here.node.props) return;
                    was = here.node.props.tag;
                    here.node.props.tag = 'h1';
                },
                undo: function (t) {
                    var here = _pcNode(t, h.node);
                    if (here && here.node.props && was) here.node.props.tag = was;
                }
            };
        }
        if (F.action(f, k.weight && k.weight.sizes) !== 'fix') return null;
        var at = _pcNode(K._pgTreeOf(p), f.node);
        if (!at) return null;
        if (f.source === 'audit' && f.code === 'heading_empty' && at.parent) {
            var parentId = at.parent._id;
            var copy = JSON.stringify(at.node);
            var index = at.parent.children.indexOf(at.node);
            return {
                text: _sdT('Fixed: the empty heading was removed.'),
                run: function (t) {
                    var here = _pcNode(t, f.node);
                    if (here && here.parent) here.parent.children.splice(here.parent.children.indexOf(here.node), 1);
                },
                undo: function (t) {
                    var up = _pcNode(t, parentId);
                    if (up && !_pcNode(t, f.node)) up.node.children.splice(Math.min(index, up.node.children.length), 0, JSON.parse(copy));
                }
            };
        }
        if (f.source === 'weight' && f.code === 'img_no_size') {
            var pr = at.node.props || {};
            var size = k.weight.sizes[String(f.node)];
            // Only an image element whose width and height are both empty:
            // a size the person typed (a unit, a percentage) is a choice.
            if (at.node.type !== 'component' || pr.componentType !== 'image' || String(pr.width || '') !== '' || String(pr.height || '') !== '') return null;
            return {
                text: _sdT('Fixed: the picture got its own width and height.'),
                run: function (t) {
                    var here = _pcNode(t, f.node);
                    if (!here) return;
                    here.node.props = here.node.props || {};
                    here.node.props.width = String(size[0]);
                    here.node.props.height = String(size[1]);
                },
                undo: function (t) {
                    var here = _pcNode(t, f.node);
                    if (!here) return;
                    here.node.props.width = '';
                    here.node.props.height = '';
                }
            };
        }
        return null;
    }

    // After a change made inside the sheet: the kept answer follows the
    // tree (no new check) and the sheet redraws the row.
    function _pcChanged(key, focus) {
        var k = kept[key];
        var p = K._pgPageByKey(key);
        if (k && p) k.sig = _pcSig(p, K._pgTreeOf(p));
        if (window.PgDesignerPublish && typeof window.PgDesignerPublish.update === 'function') {
            window.PgDesignerPublish.update(key, state(key).sum, focus || '');
        }
    }

    // "Fix": one undo step of the page; the card turns into its result line.
    function fix(key, id) {
        var f = _pcFind(key, id);
        var fx = f ? _pcFixer(key, f) : null;
        if (!fx || kept[key].fixed[id]) return false;
        if (!K._sdPageEdit(key, fx.run)) return false;
        kept[key].fixed[id] = { text: fx.text, undo: fx.undo };
        _pcChanged(key, '[data-pc-undo="' + _pcAttr(id) + '"]');
        return true;
    }

    // "Undo" on a result line: the fix taken back, as another undo step.
    function undo(key, id) {
        var k = kept[key];
        var done = k && k.fixed[id];
        if (!done || !K._sdPageEdit(key, done.undo)) return false;
        delete k.fixed[id];
        _pcChanged(key, '[data-pc-act="' + _pcAttr(id) + '"]');
        return true;
    }

    // "Ignore": the reason kept on the page tree's root (an edit of the
    // page, saved by Publish or by saving the page as a draft).
    function ignore(key, id, reason) {
        var f = _pcFind(key, id);
        var wrote = false;
        if (!f || !F.canIgnore(f) || String(reason || '').trim() === '') return false;
        if (!K._sdPageEdit(key, function (t) { wrote = F.ignore(t, id, reason); })) return false;
        if (wrote) _pcChanged(key);
        return wrote;
    }

    // "Stop ignoring".
    function unignore(key, id) {
        var p = K._pgPageByKey(key);
        if (!p || !Object.prototype.hasOwnProperty.call(F.ignored(K._pgTreeOf(p)), id)) return false;
        if (!K._sdPageEdit(key, function (t) { F.ignore(t, id, ''); })) return false;
        _pcChanged(key);
        return true;
    }

    function _pcAttr(v) {
        return String(v).replace(/["\\]/g, '\\$&');
    }

    // The names from the page's top down to the element: "Main › Hero ›
    // Button". A finding of the page itself has none.
    function _pcPath(f) {
        if (!f.node) return [];
        var p = K._pgPageByKey(f.page);
        var cached = f.shared ? K.sharedCache[f.shared] : null;
        var root = f.shared ? (cached && cached.tree) : (p && K._pgTreeOf(p));
        var chain = null;
        (function walk(n, up) {
            if (!n || chain) return;
            var here = up.concat([n]);
            if (String(n._id) === String(f.node)) { chain = here; return; }
            (n.children || []).forEach(function (c) { walk(c, here); });
        })(root, []);
        if (!chain) return [];
        var names = chain.filter(function (n) { return n.type !== 'root'; }).map(function (n) { return K.getNodeLabel(n); });
        if (f.shared && cached && cached.name) names.unshift(String(cached.name));
        return names;
    }

    function _pcEl(tag, cls, txt) {
        var n = document.createElement(tag);
        if (cls) n.className = cls;
        if (txt !== undefined && txt !== null) n.textContent = txt;
        return n;
    }

    function _pcIcon(cls) {
        var n = _pcEl('span', 'bi ' + cls);
        n.setAttribute('aria-hidden', 'true');
        return n;
    }

    function _pcButton(label, attr, id, fn) {
        var b = _pcEl('button', 'sd-publish-btn-line', label);
        b.type = 'button';
        if (attr) b.setAttribute(attr, id);
        b.addEventListener('click', function (e) { e.preventDefault(); fn(); });
        return b;
    }

    // The element's path from the page's top as a link, or "Page settings".
    function _pcPathEl(key, f) {
        var names = _pcPath({ page: key, node: f.node, shared: f.shared });
        var path = _pcEl('p', 'sd-pc-path');
        if (names.length) {
            var go = _pcEl('button', 'sd-pc-link', names.join(' › '));
            go.type = 'button';
            go.addEventListener('click', function (e) {
                e.preventDefault();
                _pcSelect(key, f, false);
            });
            path.appendChild(go);
        } else {
            path.appendChild(document.createTextNode(f.node ? (f.where || '') : _sdT('Page settings')));
        }
        return path;
    }

    function _pcLineButton(label, attr, id, fn, cls) {
        var b = _pcEl('button', cls || 'sd-publish-btn-line', label);
        b.type = 'button';
        if (attr) b.setAttribute(attr, id);
        b.addEventListener('click', function (e) { e.preventDefault(); fn(); });
        return b;
    }

    // The headings a missing H1 offers, the chosen one marked: one radio
    // each with the text and its level.
    function _pcPick(key, list, pick) {
        var box = _pcEl('div', 'sd-pc-pick');
        box.setAttribute('role', 'radiogroup');
        box.setAttribute('aria-label', _sdT('Which heading is the main one?'));
        var name = 'sd-pc-h1-' + String(key).replace(/[^A-Za-z0-9_-]/g, '_');
        list.forEach(function (h) {
            var row = _pcEl('label', 'sd-pc-opt' + (h.node === pick ? ' is-on' : ''));
            var r = _pcEl('input', 'radio');
            r.type = 'radio';
            r.name = name;
            r.value = h.node;
            r.checked = h.node === pick;
            r.setAttribute('data-pc-h1', h.node);
            r.addEventListener('change', function () {
                if (!r.checked) return;
                choose(key, h.node);
                box.querySelectorAll('.sd-pc-opt').forEach(function (o) { o.classList.toggle('is-on', o.contains(r)); });
            });
            row.appendChild(r);
            row.appendChild(_pcEl('span', 'sd-pc-opt-text', h.text));
            row.appendChild(_pcEl('kbd', '', 'H' + h.level));
            box.appendChild(row);
        });
        return box;
    }

    // One finding: a tile with its icon (amber to look at, red blocking,
    // blue where a choice is asked), its sentence, one line of how to put it
    // right, the element's path, then its buttons: "Fix", "Make it the H1"
    // or "Show me", and "Ignore on this page" for one to look at. While its
    // reason is asked, the field sits inside the card.
    function _pcCard(key, f, redraw) {
        var block = f.level === 'block';
        var fx = _pcFixer(key, f);
        var choose = !!(fx && fx.choose);
        var card = _pcEl('div', 'sd-pc-finding' + (block ? ' is-block' : (choose ? ' is-choice' : '')));
        var tile = _pcEl('span', 'sd-pc-tile');
        tile.setAttribute('aria-hidden', 'true');
        tile.appendChild(_pcIcon(_pcTileIcon(f)));
        card.appendChild(tile);
        var body = _pcEl('div', 'sd-pc-body');
        var sentence = _pcSentence(f);
        body.appendChild(_pcEl('p', 'sd-pc-text', sentence));
        var how = _pcHow(f.code);
        if (how) body.appendChild(_pcEl('p', 'sd-pc-how', how));
        if (f.detail && f.source !== 'audit') body.appendChild(_pcEl('p', 'sd-pc-detail', f.detail));
        if (f.node) body.appendChild(_pcPathEl(key, f));
        if (choose) body.appendChild(_pcPick(key, fx.choose, fx.pick));
        var mine = asking && asking.key === key && asking.id === f.id;
        if (mine) body.appendChild(_pcAsk(key, f, redraw));
        var acts = _pcEl('div', 'sd-pc-acts');
        var act = choose ? _pcLineButton(_sdT('Make it the H1'), 'data-pc-act', f.id, function () { fix(key, f.id); }, 'sd-pc-pri')
            : (fx ? _pcLineButton(_sdT('Fix'), 'data-pc-act', f.id, function () { fix(key, f.id); })
                : _pcLineButton(_sdT('Show me'), 'data-pc-act', f.id, function () { _pcSelect(key, f, true); }));
        act.classList.add('sd-pc-act');
        acts.appendChild(act);
        if (F.canIgnore(f) && !mine) {
            var ig = _pcLineButton(_sdT('Ignore on this page'), 'data-pc-ignore', f.id, function () {
                asking = { key: key, id: f.id, text: '' };
                redraw('[data-pc-reason]');
            }, 'sd-publish-btn-ghost sd-pc-ignore');
            acts.appendChild(ig);
        }
        body.appendChild(acts);
        card.appendChild(body);
        return card;
    }

    // The reason asked inside a card: required, 500 characters with a
    // counter; Escape closes only the field, Enter ignores.
    function _pcAsk(key, f, redraw) {
        var wrap = _pcEl('div', 'sd-pc-ask');
        var fid = 'sd-pc-reason-' + String(f.id).replace(/[^A-Za-z0-9_-]/g, '_');
        var lab = _pcEl('label', 'sd-pc-ask-label', _sdT('Why is it ignored on this page? The reason is kept with the page.'));
        lab.setAttribute('for', fid);
        var input = _pcEl('input', 'form-control form-control-sm');
        input.type = 'text';
        input.id = fid;
        input.maxLength = 500;
        input.required = true;
        input.value = asking.text || '';
        input.setAttribute('data-pc-reason', f.id);
        var count = _pcEl('small', 'sd-pc-ask-count', input.value.length + ' / 500');
        var row = _pcEl('div', 'sd-pc-ask-row');
        var go = _pcButton(_sdT('Ignore'), '', '', function () {
            // Closed before the redraw the Ignore makes; kept when it failed.
            var was = asking;
            asking = null;
            if (!ignore(key, f.id, input.value)) asking = was;
        });
        var cancel = _pcButton(_sdT('Cancel'), '', '', function () {
            asking = null;
            redraw('[data-pc-ignore="' + _pcAttr(f.id) + '"]');
        });
        go.disabled = input.value.trim() === '';
        input.addEventListener('input', function () {
            asking.text = input.value;
            count.textContent = input.value.length + ' / 500';
            go.disabled = input.value.trim() === '';
        });
        input.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); cancel.click(); }
            if (e.key === 'Enter') { e.preventDefault(); if (!go.disabled) go.click(); }
        });
        row.appendChild(count);
        row.appendChild(go);
        row.appendChild(cancel);
        wrap.appendChild(lab);
        wrap.appendChild(input);
        wrap.appendChild(row);
        return wrap;
    }

    // A fixed finding's result line in its card's place, with "Undo".
    function _pcFixedEl(key, f) {
        var line = _pcEl('div', 'sd-pc-finding sd-pc-fixed');
        line.setAttribute('role', 'status');
        var tile = _pcEl('span', 'sd-pc-tile');
        tile.setAttribute('aria-hidden', 'true');
        tile.appendChild(_pcIcon('bi-check-lg'));
        line.appendChild(tile);
        line.appendChild(_pcEl('span', 'sd-pc-fixed-text', kept[key].fixed[f.id].text));
        line.appendChild(_pcLineButton(_sdT('Undo'), 'data-pc-undo', f.id, function () { undo(key, f.id); }, 'sd-pc-link sd-pc-undo'));
        return line;
    }

    // The ignored findings of a group under a fold, dimmed, each with its
    // reason and "Stop ignoring".
    function _pcIgnoredEl(key, list) {
        var fold = _pcEl('details', 'sd-pc-ignored');
        fold.appendChild(_pcEl('summary', '', _sdT('Ignored on this page ({var})', String(list.length))));
        list.forEach(function (f) {
            var card = _pcEl('div', 'sd-pc-finding is-ignored');
            var tile = _pcEl('span', 'sd-pc-tile');
            tile.setAttribute('aria-hidden', 'true');
            tile.appendChild(_pcIcon('bi-eye-slash'));
            card.appendChild(tile);
            var body = _pcEl('div', 'sd-pc-body');
            body.appendChild(_pcEl('p', 'sd-pc-text', f.text));
            var path = _pcPathEl(key, f, f.text);
            if (path.textContent) body.appendChild(path);
            body.appendChild(_pcEl('p', 'sd-pc-detail', _sdT('Ignored: “{var}”', f.reason)));
            card.appendChild(body);
            var acts = _pcEl('div', 'sd-pc-acts');
            acts.appendChild(_pcLineButton(_sdT('Stop ignoring'), 'data-pc-stop', f.id, function () { unignore(key, f.id); }, 'sd-publish-btn-ghost'));
            body.appendChild(acts);
            fold.appendChild(card);
        });
        return fold;
    }

    function _pcKb(n) {
        n = Math.max(0, Number(n) || 0);
        if (n >= 1024 * 1024) return (Math.round(n / 1024 / 1024 * 10) / 10) + ' MB';
        return Math.round(n / 1024) + ' KB';
    }

    // The weight's four measures as bars against the budget: the mark at
    // two thirds is the budget; green under it, amber up to twice, red above
    // (pg_publish_weight_grade()).
    function _pcBars(w) {
        var names = { markup: _sdT('Markup'), styles: _sdT('Styles'), scripts: _sdT('Scripts'), images: _sdT('Pictures of the first screen') };
        var card = _pcEl('div', 'sd-pc-bars');
        MEASURES.forEach(function (m) {
            var bytes = (w.bytes && w.bytes[m]) || 0;
            var budget = (w.budget && w.budget[m]) || 1;
            var grade = (w.grades && w.grades.measures && w.grades.measures[m]) || 'green';
            var of = _sdT('{var:1} of {var:2}', [_pcKb(bytes), _pcKb(budget)]);
            var row = _pcEl('div', 'sd-pc-bar-row');
            row.setAttribute('aria-label', names[m] + ': ' + of + (grade === 'green' ? '' : ', ' + _sdT('over the budget')));
            row.setAttribute('role', 'img');
            row.appendChild(_pcEl('span', 'sd-pc-bar-name', names[m]));
            var bar = _pcEl('span', 'sd-pc-bar is-' + grade);
            var fill = _pcEl('span', 'sd-pc-bar-fill');
            fill.style.width = Math.min(100, Math.round(bytes / budget * 100 / 1.5)) + '%';
            bar.appendChild(fill);
            row.appendChild(bar);
            row.appendChild(_pcEl('span', 'sd-pc-bar-of', of));
            card.appendChild(row);
        });
        card.appendChild(_pcEl('p', 'sd-pc-bar-note', _sdT('The mark is the budget: green under it, amber up to twice the budget, red above.')));
        return card;
    }

    // The rules of the design's own stylesheet no page uses: one fold, the
    // same on every page's row, listed only.
    function _pcUnusedEl(w) {
        var rules = (w && w.unused) || [];
        if (!rules.length) return null;
        var fold = _pcEl('details', 'sd-pc-unused');
        fold.appendChild(_pcEl('summary', '', _sdT('Rules no page of the design uses') + ' · ' + _sdT('{var} rules', String(rules.length))));
        rules.forEach(function (r) {
            var line = _pcEl('div', 'sd-pc-unused-rule');
            line.appendChild(_pcEl('code', '', r.selector));
            if (r.media) line.appendChild(_pcEl('small', '', r.media));
            fold.appendChild(line);
        });
        var end = _pcEl('div', 'sd-pc-unused-end');
        end.appendChild(_pcEl('p', 'sd-pc-bar-note', _sdT('Listed for you to look at; nothing is removed by itself.')));
        // "Clean up" opens its window over the sheet with the rules open;
        // closing it gives the sheet back.
        if (K._sdPartUrls('cleanup')) {
            var clean = _pcEl('button', 'pg-button pg-button-quiet pg-button-sm');
            clean.type = 'button';
            clean.innerHTML = '<span class="bi bi-stars me-1" aria-hidden="true"></span>' + K.esc(_sdT('Clean up'));
            clean.addEventListener('click', function () { K._sdCleanupOpen('publishcheck'); });
            end.appendChild(clean);
        }
        fold.appendChild(end);
        return fold;
    }

    // The findings of a checked page, the Publish sheet's second view: a
    // segmented row, "All" and the five groups with their counts (a group
    // that found nothing dimmed, not to be chosen), then the chosen group's
    // findings, or every group's under "All". A check that did not run says
    // so with "Try again"; the render's groups of a page not saved yet say
    // the rest runs once it is saved. A fixed finding is its result line;
    // ignored ones sit under a fold at the end of their group. `opts.all`
    // lists every group whatever is chosen (the pick view's first blocking
    // finding).
    function findings(key, retry, opts) {
        var k = kept[key];
        if (!k) return null;
        var box = _pcEl('div', 'sd-pc-groups');
        var st = state(key);
        var redraw = function (focus) { window.PgDesignerPublish.update(key, state(key).sum, focus || ''); };
        var parts = {};
        F.groups().forEach(function (g) {
            var inG = function (f) { return f.group === g; };
            var mine = st.shown.filter(inG);
            var shown = mine.filter(function (f) { return f.level !== 'failed'; });
            var w = (g === 'weight') ? k.weight : null;
            var fixed = st.fixed.filter(inG);
            var ign = st.ignored.filter(inG);
            // The weight comes with the search engine check's answer.
            var failed = mine.length !== shown.length || (g === 'weight' && st.shown.some(function (f) { return f.code === 'seo_failed'; }));
            parts[g] = { shown: shown, failed: failed, w: w, fixed: fixed, ign: ign,
                unsaved: !k.saved && !!RENDERED[g] };
            parts[g].has = !!(shown.length || parts[g].failed || fixed.length || ign.length || (w && w.bytes));
        });
        var pick = (opts && opts.all) ? '' : (seg[key] || '');
        if (pick && !(parts[pick] && parts[pick].has)) pick = '';
        // The segmented row.
        var segs = _pcEl('div', 'sd-pc-segs');
        segs.setAttribute('role', 'group');
        segs.setAttribute('aria-label', _sdT('Groups'));
        var segBtn = function (g, label, n, off) {
            var b = _pcEl('button', 'sd-pc-seg' + (pick === g ? ' is-on' : ''), label);
            b.type = 'button';
            b.setAttribute('data-pc-seg', g || 'all');
            b.setAttribute('aria-pressed', pick === g ? 'true' : 'false');
            if (n) b.appendChild(_pcEl('em', '', String(n)));
            b.disabled = !!off;
            b.addEventListener('click', function (e) {
                e.preventDefault();
                seg[key] = g;
                redraw('[data-pc-seg="' + (g || 'all') + '"]');
            });
            return b;
        };
        var total = 0;
        F.groups().forEach(function (g) { total += parts[g].shown.length; });
        segs.appendChild(segBtn('', _sdT('All'), total, false));
        F.groups().forEach(function (g) { segs.appendChild(segBtn(g, _pcGroupName(g), parts[g].shown.length, !parts[g].has)); });
        box.appendChild(segs);
        F.groups().forEach(function (g) {
            var pt = parts[g];
            if ((pick && pick !== g) || (!pick && !pt.has && !pt.unsaved)) return;
            var grp = _pcEl('div', 'sd-pc-group');
            grp.setAttribute('data-pc-group', g);
            if (pt.failed) {
                var note = _pcEl('div', 'sd-pc-note');
                note.appendChild(_pcIcon(GROUP_ICON[g]));
                note.appendChild(_pcEl('b', '', _pcGroupName(g)));
                note.appendChild(_pcEl('span', '', _sdT('This check could not run. It blocks nothing.')));
                note.appendChild(_pcLineButton(_sdT('Try again'), '', '', function () {
                    delete kept[key];
                    retry();
                }));
                grp.appendChild(note);
            } else if (pt.unsaved) {
                var wait = _pcEl('div', 'sd-pc-note');
                wait.appendChild(_pcIcon(GROUP_ICON[g]));
                wait.appendChild(_pcEl('b', '', _pcGroupName(g)));
                wait.appendChild(_pcEl('span', '', _sdT('The rest of this check runs once the page is saved.')));
                grp.appendChild(wait);
            }
            if (pt.w && pt.w.bytes) {
                var bars = _pcBars(pt.w);
                bars.insertBefore(_pcEl('p', 'sd-pc-total', _sdT('{var} in all', _pcKb(pt.w.bytes.total))), bars.firstChild);
                grp.appendChild(bars);
            }
            // A fixed finding's line stays where its card was.
            var done = {};
            pt.fixed.forEach(function (f) { done[f.id] = true; });
            k.found.forEach(function (f) {
                if (done[f.id]) grp.appendChild(_pcFixedEl(key, f));
                else if (pt.shown.indexOf(f) !== -1 && !(f.source === 'weight' && NO_CARD[f.code])) grp.appendChild(_pcCard(key, f, redraw));
            });
            var unused = pt.w ? _pcUnusedEl(pt.w) : null;
            if (unused) grp.appendChild(unused);
            if (pt.ign.length) grp.appendChild(_pcIgnoredEl(key, pt.ign));
            box.appendChild(grp);
        });
        return box;
    }

    // A finding's sentence as its card shows it, with its count.
    function _pcSentence(f) {
        return f.text + ((f.count > 1) ? ' (' + f.count + ')' : '');
    }

    // A press on a path or "Show me": the sheet closes, the element is
    // selected with its options (a finding of the page opens the page's
    // settings), and a card over the canvas walks through the page's
    // findings that name an element, with "Back to Publish".
    function _pcSelect(key, f, show) {
        window.PgDesignerPublish.close().then(function () {
            var list = F.walkList(state(key).shown, f.node ? undefined : f.id);
            if (!list.some(function (x) { return x.id === f.id; })) list = [f];
            var at = F.walkAt(list, f.id, 0, 0);
            _pcGo(key, at.finding, show);
            _pcWalk(key, list, at);
            if (!show || at.finding.node) return;
            // Page Settings closed: on to the card's way back.
            var settings = document.getElementById('styleSettingsModal');
            if (!settings || !window.pgUI) return;
            pgUI.dialog.on(settings, 'hidden', function () {
                var to = line && line.el.querySelector('.sd-pc-walk-back');
                if (to) to.focus();
            }, { once: true });
        });
    }

    // The element of a finding selected, or the page's settings opened on
    // the field of one of the page; a toast when the element is gone.
    function _pcGo(key, f, show) {
        if (!f.node) {
            if (show) {
                if (key !== K.activeKey) K._pgTabsSwitch(key);
                var to = F.settingsPlace(f.code);
                K._pgTabsOpenPageSettings(to.pane, to.field);
            }
            return;
        }
        if (!K._sdSelectFound(key, f.node, f.shared)) {
            K.sdToast(K.esc(_sdT('The element is no longer on the page.')), 'warning', 3000);
        }
    }

    // The card goes: its markup and its listeners.
    function _pcWalkOff() {
        if (!line) return;
        var l = line;
        line = null;
        if (l.el.parentNode) l.el.parentNode.removeChild(l.el);
        l.docs.forEach(function (d) { d.removeEventListener('keydown', l.key, true); });
        if (l.ro) l.ro.disconnect();
    }

    function _pcIconButton(icon, label, cls) {
        var b = _pcEl('button', 'sd-publish-x ' + cls);
        b.type = 'button';
        b.title = label;
        b.setAttribute('aria-label', label);
        b.appendChild(_pcIcon(icon));
        return b;
    }

    // The card at the canvas's bottom right: "Publish check", its place in
    // the list, a close button, the finding's sentence and how-to line,
    // previous and next, "Back to Publish". It goes with Escape, its close
    // button or "Back to Publish".
    function _pcWalk(key, list, at) {
        _pcWalkOff();
        var host = document.querySelector('.sd-canvas-wrapper') || document.body;
        var el = _pcEl('div', 'sd-pc-walk' + (host === document.body ? ' is-loose' : ''));
        el.setAttribute('role', 'region');
        el.setAttribute('aria-label', _sdT('Publish check'));
        var hd = _pcEl('div', 'sd-pc-walk-hd');
        hd.appendChild(_pcIcon('bi-rocket-takeoff'));
        hd.appendChild(_pcEl('span', 'sd-pc-walk-title', _sdT('Publish check')));
        var place = _pcEl('em', 'sd-pc-walk-at');
        place.setAttribute('aria-live', 'polite');
        hd.appendChild(place);
        var x = _pcIconButton('bi-x-lg', _sdT('Close'), 'sd-pc-walk-x');
        hd.appendChild(x);
        el.appendChild(hd);
        var text = _pcEl('p', 'sd-pc-walk-text');
        var how = _pcEl('p', 'sd-pc-walk-how');
        el.appendChild(text);
        el.appendChild(how);
        var ft = _pcEl('div', 'sd-pc-walk-ft');
        var prev = _pcIconButton('bi-chevron-left', _sdT('Previous'), 'sd-pc-walk-step');
        var next = _pcIconButton('bi-chevron-right', _sdT('Next'), 'sd-pc-walk-step');
        var back = _pcEl('button', 'sd-publish-btn-line sd-pc-walk-back');
        back.type = 'button';
        back.appendChild(_pcIcon('bi-arrow-left'));
        back.appendChild(document.createTextNode(_sdT('Back to Publish')));
        ft.appendChild(prev);
        ft.appendChild(next);
        ft.appendChild(back);
        el.appendChild(ft);

        var l = { el: el, docs: [document], list: list, at: at, busy: false };
        if (K.canvasDoc && K.canvasDoc !== document) l.docs.push(K.canvasDoc);
        var draw = function () {
            var f = l.at.finding;
            place.textContent = (l.at.index + 1) + ' / ' + l.at.total;
            text.textContent = _pcSentence(f);
            how.textContent = _pcHow(f.code);
            how.hidden = !how.textContent;
            prev.disabled = l.busy || l.at.index <= 0;
            next.disabled = l.busy || l.at.index >= l.at.total - 1;
        };
        // A step reads the page's findings again (a change made in Options
        // since is checked once), so one put right leaves the list.
        var step = function (dir) {
            if (l.busy) return;
            l.busy = true;
            draw();
            var was = l.at;
            check([key], function () {
                if (line !== l) return;
                var pressed = was.finding.node ? undefined : was.finding.id;
                var fresh = F.walkList(state(key).shown, pressed);
                var to = F.walkAt(fresh, was.finding.id, dir, was.index);
                l.busy = false;
                if (!to) { _pcWalkOff(); return; }
                l.list = fresh;
                l.at = to;
                draw();
                _pcGo(key, to.finding, false);
                var keep = dir < 0 ? (prev.disabled ? next : prev) : (next.disabled ? prev : next);
                (keep.disabled ? back : keep).focus();
            }, { kept: true });
        };
        prev.addEventListener('click', function (e) { e.preventDefault(); step(-1); });
        next.addEventListener('click', function (e) { e.preventDefault(); step(1); });
        x.addEventListener('click', function (e) { e.preventDefault(); _pcWalkOff(); });
        back.addEventListener('click', function (e) {
            e.preventDefault();
            _pcWalkOff();
            K._pgPublishSheet({ reopen: key });
        });
        // An Escape in a window over the card (Page Settings) is that
        // window's: the card stays as the way back.
        l.key = function (e) {
            if (e.key === 'Escape' && !(e.target && e.target.closest && e.target.closest('dialog[open]'))) _pcWalkOff();
        };
        line = l;
        draw();
        host.appendChild(el);
        // The bottom panel docks inside the canvas's wrapper: the card keeps
        // above it, following its height while the card is up.
        var canvas = document.getElementById('sd-canvas');
        if (canvas && host !== document.body) {
            var fit = function () {
                var under = host.getBoundingClientRect().bottom - canvas.getBoundingClientRect().bottom;
                el.style.setProperty('--sd-pc-under', Math.max(0, Math.round(under)) + 'px');
            };
            fit();
            if (typeof ResizeObserver === 'function') {
                l.ro = new ResizeObserver(fit);
                l.ro.observe(canvas);
                l.ro.observe(host);
            }
        }
        // Listened for from the next turn: the key that pressed "Show me"
        // is not the card's Escape.
        setTimeout(function () {
            if (line !== l) return;
            l.docs.forEach(function (d) { d.addEventListener('keydown', l.key, true); });
        }, 0);
    }

    // The heading a missing H1's "Make it the H1" makes the H1 (the
    // chooser's radios set it).
    function choose(key, nodeId) {
        chosen[key] = String(nodeId);
    }

    // What the "Check for issues" window shows of a finding: the sheet's
    // own sentence, the element's names from the page's top and the line
    // of how to put it right.
    function words(key, f) {
        return { text: _pcSentence(f), path: _pcPath({ page: key, node: f.node, shared: f.shared }), how: _pcHow(f.code) };
    }

    // "Show" in that window: the element selected, or the page's settings
    // opened for a finding of the page.
    function go(key, f) {
        _pcWalkOff();
        _pcGo(key, f, true);
    }

    // "Check again": the kept answers forgotten, so the next check runs.
    function forget(keys) {
        (keys || []).forEach(function (k) {
            delete kept[k];
            if (jobs[k]) jobs[k].old = true;
        });
    }

    return { check: check, findings: findings, state: state, fix: fix, undo: undo, ignore: ignore, unignore: unignore, choose: choose, away: _pcWalkOff,
        words: words, go: go, forget: forget };
});
