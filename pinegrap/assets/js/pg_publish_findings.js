/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Publish check's findings: what the designer's existing checks say
 * about a page, read into one shape the Publish sheet lists in five groups
 * (Links, Accessibility, Search engines, Weight, Content). Pure: no DOM, no
 * request; the checks run where they always ran and hand their answers in.
 *
 * The sources read():
 *   audit     validateTree()'s issues: { rule, label, node, nodeLabel, seo }
 *   seo       designer/seo_check's answer: checks (the meta checks), findings,
 *             a11y (the rendered draft's rows, null without one), concepts
 *             (the audit rule registry, to keep one concept once)
 *   links     PgProtoHotspots.canvasMarks() of the page:
 *             { nodeId, sharedId, source, index, mark, label, href, why }
 *   page      { title }: the page's title field, read where the SEO check was
 *             not asked for (a page not saved yet), so an empty one is the
 *             same finding before the first save as after it
 *   unreached whether no link of the design leads to the page
 *   leftovers values a place keeps for a component field closed since:
 *             { node, shared, field, label }
 * A source left out (undefined or null) was not asked for; `false`, or an
 * SEO answer whose status is not success, is a check that failed to run: it
 * says so in its group and blocks nothing.
 *
 * A finding:
 *   { id, source, code, group, level: 'block'|'look'|'failed', text, node,
 *     shared, where, count, detail, seo, concept }
 * `id` is stable for the same finding on the same element (source, code,
 * node, the nth link of a text), so a choice made about it can be kept.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
var PgPublishFindings = (function () {
    'use strict';

    var GROUPS = ['links', 'a11y', 'seo', 'weight', 'content'];

    // What blocks a page, by source and code: a link to a page that is gone,
    // a form sent nowhere, a page without a title (its title field, its
    // <title> tag, or the accessibility side of the same), a value left
    // behind by a component field closed since. Short and fixed.
    var BLOCKING = [
        'links:link_broken', 'audit:form_no_action', 'seo:title_present', 'seo:title_tag_missing',
        'a11y:a11y_page_title', 'component:field_leftover'
    ];

    // The group of an audit rule that is not about accessibility.
    var AUDIT_GROUP = {
        link_blank_noopener: 'links',
        form_no_action: 'links',
        h1_missing: 'seo',
        h1_multiple: 'seo',
        heading_starts_at_h2: 'seo',
        img_alt_filename: 'seo',
        presentational_tag: 'seo',
        cf_field_unnamed: 'content',
        mail_block: 'content'
    };

    // The Page Settings pane and field that put a finding of the page right,
    // by code: pane => field => codes. The screen's tabs and fields
    // (includes/designer_screen.php); another code opens the Page pane.
    var SETTINGS_FIELDS = {
        seo: {
            pg_page_title: ['title_present', 'title_length', 'title_unique', 'title_distinct', 'title_tag_missing',
                'title_tag_multiple', 'a11y_page_title', 'h1_equals_title'],
            pg_page_meta_description: ['desc_present', 'desc_length', 'desc_unique', 'meta_description_tag_missing'],
            pg_page_noindex: ['indexable', 'noindex_but_in_sitemap'],
            pg_page_canonical_url: ['canonical_missing', 'canonical_multiple'],
            pg_page_custom_jsonld: ['jsonld_missing', 'jsonld_invalid', 'jsonld_missing_type']
        },
        page: {
            pg_search_keywords: ['keywords'],
            'sd-page-name': ['slug']
        }
    };

    // code => { pane, field }
    var SETTINGS = {};

    Object.keys(SETTINGS_FIELDS).forEach(function (pane) {
        Object.keys(SETTINGS_FIELDS[pane]).forEach(function (field) {
            SETTINGS_FIELDS[pane][field].forEach(function (code) {
                SETTINGS[code] = { pane: pane, field: field };
            });
        });
    });

    // The English sentences of the codes no check words itself; the sheet
    // hands its translated texts (`texts`, code => sentence) in their place.
    var TEXT = {
        title_present: 'The browser title is empty',
        link_broken: 'The link leads to a page that is gone',
        link_empty: 'The link has no target',
        page_unreached: 'No link of the design leads to this page',
        field_leftover: 'A value is kept for a component field that is closed',
        audit_failed: 'The page check did not run',
        link_failed: 'The links could not be checked',
        seo_failed: 'The search engine check did not run',
        a11y_failed: 'The accessibility check did not run',
        component_failed: 'The component fields could not be checked'
    };

    function str(v) {
        return (v === null || v === undefined) ? '' : String(v);
    }

    function text(code, texts, fallback) {
        if (texts && typeof texts[code] === 'string' && texts[code] !== '') {
            return texts[code];
        }

        return str(fallback) !== '' ? str(fallback) : (TEXT[code] || code);
    }

    function blocks(source, code) {
        return BLOCKING.indexOf(source + ':' + code) !== -1;
    }

    // One finding; `f` names what differs from the defaults.
    function make(source, code, group, f) {
        var node = str(f.node);
        var index = parseInt(f.index, 10) || 0;

        return {
            id: source + ':' + code + ':' + node + ':' + index,
            source: source,
            code: code,
            group: group,
            level: f.level || (blocks(source, code) ? 'block' : 'look'),
            text: str(f.text),
            node: node,
            shared: parseInt(f.shared, 10) || 0,
            where: str(f.where),
            count: Math.max(1, parseInt(f.count, 10) || 1),
            detail: str(f.detail),
            seo: str(f.seo),
            concept: str(f.concept)
        };
    }

    function list(v) {
        return Array.isArray(v) ? v : [];
    }

    function isObject(v) {
        return !!v && typeof v === 'object' && !Array.isArray(v);
    }

    function failed(source, code, group, detail, texts) {
        return make(source, code, group, { level: 'failed', text: text(code, texts), detail: detail });
    }

    // validateTree()'s issues.
    function fromAudit(issues) {
        return list(issues).filter(isObject).filter(function (i) { return str(i.rule) !== ''; }).map(function (i) {
            var rule = str(i.rule);

            return make('audit', rule, AUDIT_GROUP[rule] || 'a11y', {
                text: i.label,
                node: (i.node && i.node._id !== undefined) ? i.node._id : '',
                where: i.nodeLabel,
                seo: i.seo
            });
        });
    }

    // The page's empty title field, the same finding whether the server's
    // check or the page itself says so. Worded here: the server's label
    // does not say which title.
    function emptyTitle(texts) {
        return make('seo', 'title_present', 'seo', { text: text('title_present', texts), concept: 'page_title' });
    }

    // Empty as the server trims it (PHP's trim()).
    function isEmptyTitle(v) {
        return /^[ \t\n\r\0\x0B]*$/.test(str(v));
    }

    // The SEO check's answer: a meta check that failed, and every finding.
    // A warned meta check (few keywords, a long title) is the score's
    // business, not something to look at before publishing.
    function fromSeo(answer, texts) {
        if (!isObject(answer)) {
            return [];
        }

        var out = list(answer.checks).filter(function (c) { return isObject(c) && c.status === 'fail'; }).map(function (c) {
            return (c.code === 'title_present') ? emptyTitle(texts) : make('seo', str(c.code), 'seo', { text: c.label });
        });

        list(answer.findings).filter(isObject).forEach(function (f) {
            out.push(make('seo', str(f.code), 'seo', { text: f.label, count: f.occurrences, detail: f.detail }));
        });

        return out;
    }

    // The rendered draft's accessibility rows, each on its first node.
    function fromA11y(rows) {
        return list(rows).filter(isObject).map(function (r) {
            return make('a11y', str(r.code), 'a11y', {
                text: r.label,
                node: list(r.nodes).length ? r.nodes[0] : '',
                count: r.occurrences,
                detail: r.detail,
                concept: r.concept
            });
        });
    }

    // The canvas link marks of the page and whether a link leads to it.
    function fromLinks(marks, opts, texts) {
        var out = list(marks).filter(isObject).map(function (m) {
            var code = (m.mark === 'broken') ? 'link_broken' : 'link_empty';

            return make('links', code, 'links', {
                text: text(code, texts),
                node: m.nodeId,
                shared: m.sharedId,
                index: m.index,
                where: m.label,
                detail: m.href
            });
        });

        if (opts && opts.unreached) {
            out.push(make('links', 'page_unreached', 'links', { text: text('page_unreached', texts) }));
        }

        return out;
    }

    // Values a place keeps for a component field closed since.
    function fromLeftovers(rows, texts) {
        return list(rows).filter(isObject).map(function (r) {
            return make('component', 'field_leftover', 'content', {
                text: text('field_leftover', texts),
                node: r.node,
                shared: r.shared,
                where: r.label,
                detail: r.field
            });
        });
    }

    // concept => editor rules, from the registry rows; code => concept.
    function conceptMaps(concepts) {
        var editor = {};
        var byCode = {};

        list(concepts).filter(isObject).forEach(function (c) {
            var name = str(c.concept);

            if (name === '') {
                return;
            }

            editor[name] = list(c.editor).map(str);

            if (str(c.seo) !== '') {
                byCode['seo:' + c.seo] = name;
            }

            if (str(c.a11y) !== '') {
                byCode['a11y:' + c.a11y] = name;
            }
        });

        return { editor: editor, byCode: byCode };
    }

    // The same concept found by more than one check is kept once: the
    // canvas audit names the element, then the draft's accessibility row,
    // then the SEO finding. Kept, it blocks when any of its copies does.
    function merge(found, concepts) {
        var maps = conceptMaps(concepts);
        var rules = {};
        var seoByAudit = {};
        var kept = {};
        var out = [];

        found.forEach(function (f) {
            if (f.source === 'audit') {
                rules[f.code] = true;

                if (f.seo !== '') {
                    seoByAudit[f.seo] = true;
                }
            }
        });

        found.forEach(function (f) {
            if (f.source !== 'seo' && f.source !== 'a11y') {
                out.push(f);
                return;
            }

            var concept = f.concept || maps.byCode[f.source + ':' + f.code] || '';

            if (f.source === 'seo' && seoByAudit[f.code]) {
                return;
            }

            if (concept !== '' && (maps.editor[concept] || []).some(function (r) { return rules[r]; })) {
                return;
            }

            if (concept === '') {
                out.push(f);
                return;
            }

            if (kept[concept]) {
                if (f.level === 'block') {
                    kept[concept].level = 'block';
                }

                return;
            }

            f.concept = concept;
            kept[concept] = f;
            out.push(f);
        });

        return out;
    }

    // Blocking first, then the groups' order, each group in the order found.
    function sort(found) {
        return found.map(function (f, i) { return { f: f, i: i }; }).sort(function (a, b) {
            var ab = (a.f.level === 'block') ? 0 : 1;
            var bb = (b.f.level === 'block') ? 0 : 1;

            if (ab !== bb) {
                return ab - bb;
            }

            var ag = GROUPS.indexOf(a.f.group);
            var bg = GROUPS.indexOf(b.f.group);

            return (ag !== bg) ? ag - bg : a.i - b.i;
        }).map(function (x) { return x.f; });
    }

    // Every source's findings for one page; see the file's head.
    function read(sources, texts) {
        var s = isObject(sources) ? sources : {};
        var found = [];
        var seo = s.seo;

        // The audit runs first and wins a merged concept, then the draft's
        // accessibility rows, then the SEO findings. An empty title field
        // comes before both: it is the cause of a missing <title>, and its
        // id stays the same at every publish.
        if (s.audit === false) {
            found.push(failed('audit', 'audit_failed', 'a11y', '', texts));
        } else {
            found = found.concat(fromAudit(s.audit));
        }

        if (seo === false || (isObject(seo) && seo.status !== 'success')) {
            var why = isObject(seo) ? str(seo.message) : '';

            found.push(failed('a11y', 'a11y_failed', 'a11y', why, texts));
            found.push(failed('seo', 'seo_failed', 'seo', why, texts));
        } else if (isObject(seo)) {
            var seoFound = fromSeo(seo, texts);
            var isTitle = function (f) { return f.code === 'title_present'; };

            found = found.concat(seoFound.filter(isTitle), fromA11y(seo.a11y), seoFound.filter(function (f) { return !isTitle(f); }));
        } else if (isObject(s.page) && isEmptyTitle(s.page.title)) {
            found.push(emptyTitle(texts));
        }

        if (s.links === false) {
            found.push(failed('links', 'link_failed', 'links', '', texts));
        } else {
            found = found.concat(fromLinks(s.links, { unreached: !!s.unreached }, texts));
        }

        if (s.leftovers === false) {
            found.push(failed('component', 'component_failed', 'content', '', texts));
        } else {
            found = found.concat(fromLeftovers(s.leftovers, texts));
        }

        // The weight measure gives its findings already in this shape
        // (includes/fn/publish_weight.php).
        if (s.weight === false) {
            found.push(failed('weight', 'weight_failed', 'weight', '', texts));
        } else {
            found = found.concat(list(s.weight).filter(isObject).map(function (f) {
                var w = make('weight', str(f.code), 'weight', f);

                // The measure's own id names the nth script or picture.
                if (str(f.id) !== '') {
                    w.id = str(f.id);
                }

                return w;
            }));
        }

        return sort(merge(found, isObject(seo) ? seo.concepts : null));
    }

    // A page's result: state 'block' (n blocking), 'look' (n to look at),
    // 'unread' (nothing found, but a check gave no answer) or 'ready'. The
    // failed checks are counted apart, as `unread` or, for the weight of a
    // draft that did not render, as `unrendered`.
    function summary(found) {
        var out = { state: 'ready', block: 0, look: 0, failed: 0, unread: 0, unrendered: 0, groups: {} };

        GROUPS.forEach(function (g) { out.groups[g] = 0; });
        list(found).filter(isObject).forEach(function (f) {
            if (f.level === 'block' || f.level === 'look' || f.level === 'failed') {
                out[f.level]++;
            }

            if (f.level === 'failed') {
                out[f.code === 'weight_failed' ? 'unrendered' : 'unread']++;
            }

            if (Object.prototype.hasOwnProperty.call(out.groups, f.group)) {
                out.groups[f.group]++;
            }
        });
        out.state = out.block ? 'block' : (out.look ? 'look' : (out.failed ? 'unread' : 'ready'));

        return out;
    }

    // What one press can put right without a choice: an empty heading (it
    // goes), a picture without width and height whose pixel size the
    // measure knows (`sizes`: node => [width, height]), a left-over value of
    // a closed component field (it goes).
    var FIXABLE = { 'audit:heading_empty': true, 'weight:img_no_size': true, 'component:field_leftover': true };

    // A finding's one button: 'fix', 'show', or '' for a check that failed.
    function action(f, sizes) {
        if (!isObject(f) || f.level === 'failed') {
            return '';
        }

        var key = str(f.source) + ':' + str(f.code);

        if (!FIXABLE[key] || (key === 'weight:img_no_size' && !(isObject(sizes) && Array.isArray(sizes[str(f.node)])))) {
            return 'show';
        }

        return 'fix';
    }

    // Where "Show me" leads for a finding of the page: the Page Settings
    // pane and its field ('' for none).
    function settingsPlace(code) {
        var to = Object.prototype.hasOwnProperty.call(SETTINGS, str(code)) ? SETTINGS[str(code)] : null;

        return to ? { pane: to.pane, field: to.field } : { pane: 'page', field: '' };
    }

    // Only a finding to look at may be ignored on a page; a blocking one
    // goes on the site only with "Publish anyway".
    function canIgnore(f) {
        return isObject(f) && f.level === 'look';
    }

    var IGNORED = '_pcIgnored';
    var REASON_MAX = 500;

    // The findings ignored on a page: id => reason, kept on the page tree's
    // root, so the page's draft carries them (the root draws nothing).
    function ignored(tree) {
        var map = (isObject(tree) && isObject(tree.props) && isObject(tree.props[IGNORED])) ? tree.props[IGNORED] : {};
        var out = {};

        Object.keys(map).forEach(function (id) {
            if (str(map[id]).trim() !== '') {
                out[id] = str(map[id]);
            }
        });

        return out;
    }

    // Ignores a finding on the tree with its reason (trimmed, at most 500
    // characters), or stops ignoring it when the reason is empty. False when
    // nothing was written.
    function ignore(tree, id, reason) {
        if (!isObject(tree) || str(id) === '') {
            return false;
        }

        var why = str(reason).trim().slice(0, REASON_MAX);
        var map = ignored(tree);

        if (why === '') {
            if (!Object.prototype.hasOwnProperty.call(map, id)) {
                return false;
            }
            delete map[id];
        } else {
            map[id] = why;
        }

        if (!isObject(tree.props)) {
            tree.props = {};
        }

        if (Object.keys(map).length) {
            tree.props[IGNORED] = map;
        } else {
            delete tree.props[IGNORED];
        }

        return why !== '';
    }

    // A page's findings split into the ones counted (`shown`), the ignored
    // ones with their `reason` (never a blocking one) and the `fixed` ones.
    function split(found, ignoredMap, fixedMap) {
        var out = { shown: [], ignored: [], fixed: [] };
        var ig = isObject(ignoredMap) ? ignoredMap : {};
        var fx = isObject(fixedMap) ? fixedMap : {};

        list(found).filter(isObject).forEach(function (f) {
            if (Object.prototype.hasOwnProperty.call(fx, f.id)) {
                out.fixed.push(f);
            } else if (canIgnore(f) && Object.prototype.hasOwnProperty.call(ig, f.id)) {
                var copy = {};
                Object.keys(f).forEach(function (k) { copy[k] = f[k]; });
                copy.reason = str(ig[f.id]);
                out.ignored.push(copy);
            } else {
                out.shown.push(f);
            }
        });

        return out;
    }

    // The findings "Show me" walks through over the canvas: the counted
    // ones that name an element, in their order. The pressed finding stays
    // in its place when it names none (a finding of the page itself).
    function walkList(shown, pressedId) {
        return list(shown).filter(function (f) {
            return isObject(f) && f.level !== 'failed' && (str(f.node) !== '' || (pressedId !== undefined && f.id === pressedId));
        });
    }

    // One step of the walk: { index, total, finding } after moving `dir`
    // (-1, 0 or 1) from the finding `id`, kept at the ends; null for an
    // empty list. A finding no longer listed (put right since) leaves its
    // place to the next one: forward lands on `was`, its old index, back
    // on the one before it.
    function walkAt(walk, id, dir, was) {
        var all = list(walk);
        if (!all.length) {
            return null;
        }

        var d = dir > 0 ? 1 : (dir < 0 ? -1 : 0);
        var at = -1;
        all.forEach(function (f, i) { if (at < 0 && isObject(f) && f.id === id) at = i; });
        var i;
        if (at >= 0) {
            i = at + d;
        } else {
            var old = Math.max(0, parseInt(was, 10) || 0);
            i = d < 0 ? old - 1 : old;
        }
        i = Math.max(0, Math.min(all.length - 1, i));

        return { index: i, total: all.length, finding: all[i] };
    }

    var HEADING_CUT = 60;

    // A heading's words as a reader sees them: tags dropped, the common
    // entities read, the spaces folded.
    function plainText(v) {
        return str(v).replace(/<[^>]*>/g, ' ')
            .replace(/&nbsp;/g, ' ').replace(/&lt;/g, '<').replace(/&gt;/g, '>')
            .replace(/&quot;/g, '"').replace(/&#0?39;/g, "'").replace(/&amp;/g, '&')
            .replace(/\s+/g, ' ').trim();
    }

    // The words under a node: its own text and its children's, in order.
    function nodeText(n, depth) {
        if (!isObject(n) || depth > 50 || n.type === 'shared_ref') {
            return '';
        }

        var own = (n.type === 'content' && isObject(n.props)) ? plainText(n.props.text) : '';
        var kids = list(n.children).map(function (c) { return nodeText(c, depth + 1); }).filter(function (t) { return t !== ''; });

        return [own].concat(kids).filter(function (t) { return t !== ''; }).join(' ');
    }

    // The heading level of a node (1-6), 0 for none: a heading item
    // (`content`, contentType heading) or a semantic h1-h6.
    function headingLevel(n) {
        if (!isObject(n) || !isObject(n.props)) {
            return 0;
        }

        var tag = '';

        if (n.type === 'content' && n.props.contentType === 'heading') {
            tag = str(n.props.tag).toLowerCase();
        } else if (n.type === 'semantic') {
            tag = str(n.props.tag).toLowerCase();
        }

        return /^h[1-6]$/.test(tag) ? parseInt(tag.charAt(1), 10) : 0;
    }

    // The headings a missing H1 offers, in the page's order: { node, text,
    // level }, at most `max` (3), the text cut at 60 characters. A heading
    // with no words is left out, and a shared component is not walked: its
    // tree is every page's.
    function headings(tree, max) {
        var limit = (typeof max === 'number' && max > 0) ? max : 3;
        var out = [];

        (function walk(n, depth) {
            if (!isObject(n) || out.length >= limit || depth > 200 || n.type === 'shared_ref') {
                return;
            }

            var level = headingLevel(n);

            if (level) {
                var words = nodeText(n, 0);

                if (words !== '' && n._id !== undefined && n._id !== null && str(n._id) !== '') {
                    out.push({
                        node: str(n._id),
                        text: words.length > HEADING_CUT ? words.slice(0, HEADING_CUT).trim() + '…' : words,
                        level: level
                    });
                }

                return;
            }

            list(n.children).forEach(function (c) { walk(c, depth + 1); });
        })(tree, 0);

        return out;
    }

    return {
        groups: function () { return GROUPS.slice(); },
        headings: headings,
        headingLevel: headingLevel,
        action: action,
        settings: function () { return JSON.parse(JSON.stringify(SETTINGS)); },
        settingsPlace: settingsPlace,
        canIgnore: canIgnore,
        ignored: ignored,
        ignore: ignore,
        split: split,
        walkList: walkList,
        walkAt: walkAt,
        blocking: function () { return BLOCKING.slice(); },
        isBlocking: function (f) { return !!f && blocks(str(f.source), str(f.code)); },
        fromAudit: fromAudit,
        fromSeo: fromSeo,
        fromA11y: fromA11y,
        fromLinks: fromLinks,
        fromLeftovers: fromLeftovers,
        read: read,
        summary: summary
    };
}());
