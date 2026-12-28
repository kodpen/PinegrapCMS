/**
 * Pinegrap - Enterprise Website Platform
 *
 * The change reader of Compare's Look tab (window.PgCompareChanges): two
 * designer trees in, what changed on the page out, each change with its
 * plain-words sentence and its place. Pure: no DOM, no request.
 *
 * - Elements are matched by their `_id`. An element without one is matched
 *   by its place (`#` and its child indexes from the top); a second element
 *   with the same id is matched by its order (`id#2`, `id#3`…).
 * - A change: { kind, code, node, key, text, what, name, side, parent,
 *   section, place, words, count, before, after }. `kind` is added, removed, moved,
 *   words, picture, link, look or other; `side` says on which picture the
 *   place is found ('after' the draft, 'before' the live page, 'both');
 *   `section` is the id of the page section around it, `place` its words
 *   ("Section: Welcome", empty for a section itself), `words` the
 *   element's own short words ("Full"); `count` the
 *   elements an added or removed subtree holds; `before` / `after` the old
 *   and new words, picture or link.
 * - An added or removed subtree is one change at its top. A prop the reader
 *   cannot name is an `other` change, never dropped. Props only the editor
 *   reads (labels, notes, locks) change nothing on the site and are not
 *   compared; an empty value equals a missing one.
 * - A placed component is one node of the page. withParts() adds what
 *   changed inside the ones the caller names, each change with the
 *   component's name as its place and its id as `part`.
 * - Sentences are English fallbacks; the screen hands its translated ones
 *   in as `texts` (code => sentence with {what}, {name}, {where}, {count}).
 *
 * Nothing runs at load but the definition of window.PgCompareChanges.
 * tests/designer_compare_changes_test.php runs it in Node.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    // Most visible first: the order of the list.
    var KINDS = ['added', 'removed', 'picture', 'words', 'moved', 'link', 'look', 'other'];

    var TEXT = {
        added: '{what} added',
        added_named: '{what} added: {name}',
        removed: '{what} removed',
        removed_named: '{what} removed: {name}',
        moved_up: '{what} moved up',
        moved_down: '{what} moved down',
        moved_into: '{what} moved into {where}',
        moved_like: '{what} moved into another {what}',
        moved_top: '{what} moved to the top level of the page',
        words: '{what} text changed',
        words_text: 'Text changed',
        alt: 'Picture description changed',
        picture: 'Picture replaced',
        link: 'Link changed',
        look: '{what} look changed',
        other: '{what} changed',
        other_text: 'Another setting of the text changed',
        other_link: 'Another setting of the link changed',
        look_rows: 'Look changed ({count} elements)',
        other_rows: 'Other changes ({count})',
        place_named: '{what}: {name}',
        kind_element: 'Element',
        kind_section: 'Section',
        kind_header: 'Header',
        kind_footer: 'Footer',
        kind_menu: 'Menu',
        kind_heading: 'Heading',
        kind_text: 'Text',
        kind_picture: 'Picture',
        kind_video: 'Video',
        kind_link: 'Link',
        kind_button: 'Button',
        kind_icon: 'Icon',
        kind_list: 'List',
        kind_list_item: 'List item',
        kind_form: 'Form',
        kind_box: 'Box',
        kind_container: 'Container',
        kind_row: 'Row',
        kind_column: 'Column',
        kind_component: 'Component'
    };

    // Props by what their change is on the page. Words and pictures carry
    // old and new values; a prop in none of these lists is an other change.
    var WORDS = ['text', 'html', 'title', 'tooltipTitle'];
    var PICTURE = ['src', 'srcset', 'poster'];
    var LINK = ['href', 'target', 'rel'];
    var LOOK = ['tag', 'cssClass', 'inlineStyle', '_styles', '_bgGrad', '_fx', 'fontFamily', 'fontSize',
        'align', 'justify', 'gutter', 'fluid', 'xs', 'sm', 'md', 'lg', 'xl', 'xxl', 'offsetXs', 'offsetMd',
        'order', 'variant', 'size', 'outline', 'rounded', 'width', 'aspectRatio', 'textPosition', 'placement'];
    // Read by the editor only: never drawn on the site.
    var EDITOR = ['_label', '_labelDetail', '_labelExpand', 'customName', '_notes', '_notes_at', '_notes_by',
        '_locked', '_expanded', '_editable', 'starterKeep', 'partOf', '_stylesInit', '_libraryUnbound', '_sketch'];

    var CONTENT_KIND = {
        heading: 'heading', paragraph: 'text', text: 'text', string: 'text', link: 'link', button: 'button',
        image: 'picture', video: 'video', icon: 'icon', list: 'list'
    };
    var TAG_KIND = {
        section: 'section', article: 'section', aside: 'section', header: 'header', footer: 'footer',
        nav: 'menu', h1: 'heading', h2: 'heading', h3: 'heading', h4: 'heading', h5: 'heading', h6: 'heading',
        p: 'text', span: 'text', small: 'text', strong: 'text', em: 'text', blockquote: 'text',
        img: 'picture', picture: 'picture', video: 'video', a: 'link', button: 'button', i: 'icon',
        ul: 'list', ol: 'list', li: 'list_item', form: 'form'
    };
    var TYPE_KIND = { container: 'container', row: 'row', col: 'column', component: 'component', shared_ref: 'component' };
    var SECTION_TAGS = ['section', 'article', 'aside', 'header', 'footer', 'nav'];

    function str(v) {
        return (v === null || v === undefined) ? '' : String(v);
    }

    function isObject(v) {
        return !!v && typeof v === 'object' && !Array.isArray(v);
    }

    function props(n) {
        return isObject(n.props) ? n.props : {};
    }

    // A value as comparable text: keys sorted, empty values alike.
    function canon(v) {
        if (v === null || v === undefined || v === '' || v === false) return '';
        if (Array.isArray(v)) {
            return v.length ? '[' + v.map(canon).join(',') + ']' : '';
        }
        if (typeof v === 'object') {
            var keys = Object.keys(v).sort();
            var parts = [];
            for (var i = 0; i < keys.length; i++) {
                var c = canon(v[keys[i]]);
                if (c !== '') parts.push(JSON.stringify(keys[i]) + ':' + c);
            }
            return parts.length ? '{' + parts.join(',') + '}' : '';
        }
        return JSON.stringify(v);
    }

    // Named entities an imported page's text keeps; the editor writes the
    // characters themselves.
    var ENTITIES = {
        nbsp: ' ', lt: '<', gt: '>', quot: '"', apos: "'", lsquo: '\u2018', rsquo: '\u2019', ldquo: '\u201C',
        rdquo: '\u201D', ndash: '\u2013', mdash: '\u2014', hellip: '\u2026', copy: '\u00A9', reg: '\u00AE',
        trade: '\u2122', euro: '\u20AC', laquo: '\u00AB', raquo: '\u00BB', middot: '\u00B7', bull: '\u2022',
        ccedil: '\u00E7', Ccedil: '\u00C7', ouml: '\u00F6', Ouml: '\u00D6', uuml: '\u00FC', Uuml: '\u00DC',
        auml: '\u00E4', Auml: '\u00C4', eacute: '\u00E9', Eacute: '\u00C9', egrave: '\u00E8', aacute: '\u00E1',
        iacute: '\u00ED', oacute: '\u00F3', uacute: '\u00FA', ntilde: '\u00F1', szlig: '\u00DF'
    };

    function entity(m, name) {
        if (name.charAt(0) === '#') {
            var code = (name.charAt(1) === 'x' || name.charAt(1) === 'X') ? parseInt(name.slice(2), 16) : parseInt(name.slice(1), 10);
            return (code > 0 && code <= 0x10FFFF && !(code >= 0xD800 && code <= 0xDFFF)) ? String.fromCodePoint(code) : m;
        }
        return Object.prototype.hasOwnProperty.call(ENTITIES, name) ? ENTITIES[name] : m;
    }

    // Tags that part the words around them; any other tag is inline and
    // joins them ("<b>Hel</b>lo" reads "Hello").
    var BLOCK_TAG = /<\/?(?:br|hr|p|div|li|ul|ol|dl|dt|dd|h[1-6]|table|thead|tbody|tfoot|tr|td|th|caption|blockquote|pre|figure|figcaption|section|article|aside|header|footer|nav|address|main|form|fieldset)\b[^>]*>/gi;

    // Words without markup, entities and runs of spaces. `&amp;` goes last,
    // so "&amp;lt;" reads "&lt;", as a browser shows it.
    function plain(v) {
        return str(v).replace(BLOCK_TAG, ' ').replace(/<[^>]*>/g, '')
            .replace(/&(#\d{1,7}|#[xX][0-9a-fA-F]{1,6}|[a-zA-Z]{2,8});/g, function (m, name) {
                return name === 'amp' ? m : entity(m, name);
            })
            .replace(/&amp;/gi, '&')
            .replace(/\s+/g, ' ').trim();
    }

    // The tree's top nodes: a node, a list of nodes or their JSON text.
    // Null when it is none of these.
    function tops(tree) {
        if (typeof tree === 'string') {
            try {
                tree = JSON.parse(tree);
            } catch (e) {
                return null;
            }
        }
        if (Array.isArray(tree)) return tree.filter(isObject);
        return isObject(tree) ? [tree] : null;
    }

    // Every node by its key, in document order, with its parent key, its
    // index among its siblings and its section.
    function index(list) {
        var map = {};
        var order = [];
        var seen = {};
        var top = [];

        function walk(n, parent, path, i, section) {
            var id = str(n._id);
            var key;
            if (id === '') {
                key = '#' + path;
            } else {
                seen[id] = (seen[id] || 0) + 1;
                key = seen[id] > 1 ? id + '#' + seen[id] : id;
            }
            var p = props(n);
            var own = (n.type === 'semantic' && SECTION_TAGS.indexOf(str(p.tag).toLowerCase()) !== -1) ? key : section;
            var e = { key: key, id: id, node: n, parent: parent, at: i, section: own, kids: [], seq: order.length };
            map[key] = e;
            order.push(e);
            var children = Array.isArray(n.children) ? n.children : [];
            for (var c = 0; c < children.length; c++) {
                if (!isObject(children[c])) continue;
                var kid = walk(children[c], key, path === '' ? String(c) : path + '.' + c, c, own);
                e.kids.push(kid.key);
            }
            return e;
        }

        for (var t = 0; t < list.length; t++) {
            var topEntry = walk(list[t], '', list.length > 1 ? String(t) : '', t, '');
            top.push(topEntry.key);
        }
        // An element outside any section belongs to its block under the top.
        for (var o = 0; o < order.length; o++) {
            if (order[o].section !== '') continue;
            var up = order[o];
            while (up.parent !== '' && map[up.parent].parent !== '') up = map[up.parent];
            order[o].section = up.key;
        }
        return { map: map, order: order, top: top };
    }

    function kindOf(n) {
        var p = props(n);
        if (n.type === 'content' && CONTENT_KIND[p.contentType]) return CONTENT_KIND[p.contentType];
        if (n.type === 'semantic') return TAG_KIND[str(p.tag).toLowerCase()] || 'box';
        return TYPE_KIND[n.type] || 'element';
    }

    function fill(texts, code, vars) {
        var t = (texts && typeof texts[code] === 'string' && texts[code] !== '') ? texts[code] : (TEXT[code] || code);
        return t.replace(/\{(\w+)\}/g, function (m, k) {
            return Object.prototype.hasOwnProperty.call(vars, k) ? str(vars[k]) : m;
        });
    }

    function what(n, texts) {
        return fill(texts, 'kind_' + kindOf(n), {});
    }

    // An element's own name; '' without one, or when it only says again
    // what the element is ("Section").
    function nameOf(n, texts) {
        var label = str(props(n)._label).trim();
        return label.toLowerCase() === what(n, texts).toLowerCase() ? '' : label;
    }

    // The words naming a section as a place: "Section: Welcome", "Header".
    function placeOf(n, texts) {
        var label = nameOf(n, texts);
        return label ? fill(texts, 'place_named', { what: what(n, texts), name: label }) : what(n, texts);
    }

    // An element's own short words: its label, else its text, cut.
    function wordsOf(n) {
        var p = props(n);
        var w = plain(p._label || p.text || p.html || p.title || p.alt || '');
        return w.length > 40 ? w.slice(0, 39) + '\u2026' : w;
    }

    function size(e, map) {
        var c = 1;
        for (var i = 0; i < e.kids.length; i++) c += size(map[e.kids[i]], map);
        return c;
    }

    // The keys that kept their order: the longest run of siblings whose old
    // places rise. A sibling outside it was moved; one only pushed along by
    // a move stays in it.
    function keptOrder(keys, oldAt) {
        var n = keys.length;
        var len = [];
        var prev = [];
        var best = -1;
        for (var i = 0; i < n; i++) {
            len[i] = 1;
            prev[i] = -1;
            for (var j = 0; j < i; j++) {
                if (oldAt[keys[j]] < oldAt[keys[i]] && len[j] + 1 > len[i]) {
                    len[i] = len[j] + 1;
                    prev[i] = j;
                }
            }
            if (best === -1 || len[i] > len[best]) best = i;
        }
        var kept = {};
        for (var k = best; k !== -1; k = prev[k]) kept[keys[k]] = true;
        return kept;
    }

    function read(before, after, texts) {
        var b = tops(before);
        var a = tops(after);
        if (a === null || (before !== null && before !== undefined && b === null)) {
            return { state: 'unreadable', changes: [] };
        }
        if (b === null) return { state: 'new', changes: [] };

        var old = index(b);
        var now = index(a);
        var changes = [];

        function add(kind, code, e, side, vars, extra) {
            var n = e.node;
            var tree = (side === 'before' ? old : now);
            var sec = tree.map[e.section];
            var v = { what: what(n, texts), name: nameOf(n, texts) };
            // "Text text changed" and "Link changed", said of a setting that is
            // not the link's address, have sentences of their own.
            if (TEXT[code + '_' + kindOf(n)]) code += '_' + kindOf(n);
            for (var k in vars) v[k] = vars[k];
            var c = {
                kind: kind, code: code, node: e.id !== '' ? e.id : e.key, key: e.key,
                text: fill(texts, code, v), what: v.what, name: v.name, side: side,
                parent: e.parent === '' ? '' : (side === 'before' ? old : now).map[e.parent].id || e.parent,
                section: sec.id || e.section,
                place: (e.section === e.key) ? '' : placeOf(sec.node, texts), words: wordsOf(n),
                count: 1, before: '', after: '', seq: e.seq
            };
            for (var x in extra) c[x] = extra[x];
            changes.push(c);
        }

        // Added and removed: one change at the top of each subtree.
        now.order.forEach(function (e) {
            if (old.map[e.key] || (e.parent !== '' && !old.map[e.parent])) return;
            add('added', nameOf(e.node, texts) ? 'added_named' : 'added', e, 'after', {}, { count: size(e, now.map) });
        });
        old.order.forEach(function (e) {
            if (now.map[e.key] || (e.parent !== '' && !now.map[e.parent])) return;
            add('removed', nameOf(e.node, texts) ? 'removed_named' : 'removed', e, 'before', {}, { count: size(e, old.map), seq: -1 });
        });

        // Moved: to another parent, or out of the kept order of its siblings.
        now.order.forEach(function (e) {
            var o = old.map[e.key];
            if (!o) return;
            if (o.parent !== e.parent) {
                // Into the tree's top node (the root) or among a list's top
                // nodes: the page's top level, which has no words of its own.
                var to = now.map[e.parent];
                if (!to || (to.parent === '' && to.node.type === 'root')) {
                    add('moved', 'moved_top', e, 'both', {}, {});
                    return;
                }
                var where = placeOf(to.node, texts);
                add('moved', where === what(e.node, texts) ? 'moved_like' : 'moved_into', e, 'both', { where: where }, {});
            }
        });
        // Siblings that kept their parent: the ones out of the kept order.
        // A list's top nodes are siblings under no parent ('').
        function reordered(kids, oldKids, parentKey) {
            var keys = kids.filter(function (k) { return old.map[k] && old.map[k].parent === parentKey; });
            if (keys.length < 2) return;
            var oldAt = {};
            var oldKeys = oldKids.filter(function (k) { return keys.indexOf(k) !== -1; });
            oldKeys.forEach(function (k, i) { oldAt[k] = i; });
            var kept = keptOrder(keys, oldAt);
            keys.forEach(function (k, i) {
                if (kept[k]) return;
                add('moved', i < oldAt[k] ? 'moved_up' : 'moved_down', now.map[k], 'both', {}, {});
            });
        }
        reordered(now.top, old.top, '');
        now.order.forEach(function (e) {
            var po = old.map[e.key];
            if (!po || e.kids.length < 2) return;
            reordered(e.kids, po.kids, po.key);
        });

        // Prop changes of every element on both sides.
        now.order.forEach(function (e) {
            var o = old.map[e.key];
            if (!o) return;
            var pa = props(o.node);
            var pb = props(e.node);
            var keys = {};
            Object.keys(pa).concat(Object.keys(pb)).forEach(function (k) { keys[k] = true; });
            var found = {};
            if (o.node.type !== e.node.type) found.other = true;
            Object.keys(keys).forEach(function (k) {
                if (EDITOR.indexOf(k) !== -1 || canon(pa[k]) === canon(pb[k])) return;
                if (WORDS.indexOf(k) !== -1) {
                    if (plain(pa[k]) === plain(pb[k])) {
                        found.look = true;
                    } else if (!found.words) {
                        found.words = { before: plain(pa[k]), after: plain(pb[k]) };
                    }
                } else if (k === 'alt') {
                    found.alt = { before: str(pa[k]), after: str(pb[k]) };
                } else if (PICTURE.indexOf(k) !== -1) {
                    if (!found.picture || k === 'src') found.picture = { before: str(pa[k]), after: str(pb[k]) };
                } else if (LINK.indexOf(k) !== -1) {
                    if (!found.link || k === 'href') found.link = { before: str(pa[k]), after: str(pb[k]) };
                } else if (LOOK.indexOf(k) !== -1) {
                    found.look = true;
                } else {
                    found.other = true;
                }
            });
            if (found.picture) add('picture', 'picture', e, 'both', {}, found.picture);
            if (found.words) add('words', 'words', e, 'both', {}, found.words);
            if (found.alt) add('words', 'alt', e, 'both', {}, found.alt);
            if (found.link) add('link', 'link', e, 'both', {}, found.link);
            if (found.look) add('look', 'look', e, 'both', {}, {});
            if (found.other) add('other', 'other', e, 'both', {}, {});
        });

        changes.sort(function (x, y) {
            return (KINDS.indexOf(x.kind) - KINDS.indexOf(y.kind)) || (x.seq - y.seq);
        });
        changes.forEach(function (c) { delete c.seq; });

        return { state: changes.length ? 'changed' : 'same', changes: changes };
    }

    // The page's reading with the changes inside its placed components after
    // its own. `parts`: { id, name, before, after }, both trees of each; one
    // whose stored tree is not known is one change of the component. A page
    // that is new or could not be read stays so.
    function withParts(page, parts, texts) {
        if (page.state !== 'same' && page.state !== 'changed') return page;
        var changes = page.changes.slice();
        (Array.isArray(parts) ? parts : []).forEach(function (part) {
            var r = read(part.before, part.after, texts);
            var name = str(part.name);
            if (r.state === 'changed') {
                r.changes.forEach(function (c) {
                    c.part = part.id;
                    c.place = name;
                    changes.push(c);
                });
            } else if (r.state !== 'same') {
                var what = fill(texts, 'kind_component', {});
                changes.push({
                    kind: 'other', code: 'other', node: '', key: '', text: fill(texts, 'other', { what: what }), what: what,
                    name: name, side: 'both', parent: '', section: '', place: name, words: '', count: 1, before: '', after: '', part: part.id
                });
            }
        });
        return { state: changes.length ? 'changed' : 'same', changes: changes };
    }

    // The list's rows: look and other changes of more than one element are
    // one row each, with their count and the elements they hold; the page's
    // and each placed component's are counted apart.
    function rows(changes, texts) {
        var list = Array.isArray(changes) ? changes : [];
        var counts = {};
        var groupOf = function (c) { return c.kind + '|' + str(c.part); };
        list.forEach(function (c) { counts[groupOf(c)] = (counts[groupOf(c)] || 0) + 1; });
        var out = [];
        var grouped = {};
        list.forEach(function (c) {
            var g = groupOf(c);
            if ((c.kind === 'look' || c.kind === 'other') && counts[g] > 1) {
                if (!grouped[g]) {
                    grouped[g] = {
                        kind: c.kind, code: c.kind + '_rows',
                        text: fill(texts, c.kind + '_rows', { count: counts[g] }),
                        place: c.place, nodes: [], changes: []
                    };
                    out.push(grouped[g]);
                }
                if (grouped[g].place !== c.place) grouped[g].place = '';
                grouped[g].nodes.push(c.node);
                grouped[g].changes.push(c);
                return;
            }
            out.push({ kind: c.kind, code: c.code, text: c.text, place: c.place, nodes: [c.node], changes: [c] });
        });
        return out;
    }

    window.PgCompareChanges = {
        read: read,
        withParts: withParts,
        rows: rows,
        kinds: function () { return KINDS.slice(); },
        texts: function () {
            var t = {};
            for (var k in TEXT) t[k] = TEXT[k];
            return t;
        }
    };
})();
