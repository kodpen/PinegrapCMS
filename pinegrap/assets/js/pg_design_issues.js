/**
 * Pinegrap - Enterprise Website Platform
 *
 * The "Check for issues" window's shape: every page's Publish check
 * findings (PgPublishFindings, read by the publishcheck part) gathered into
 * the window's groups over the whole design. Pure: no DOM, no request; the
 * checks run where they always ran and nothing is checked twice or
 * reworded here.
 *
 * The window's groups and what they read:
 *   html     Accessibility and HTML: the canvas audit and the rendered
 *            draft's accessibility rows (the Publish check's Accessibility)
 *   links    Links: broken and empty links, the links' audit rules
 *   seo      Search engines: the SEO score's failed checks and findings
 *   publish  Before publishing: the Publish check's Weight and Content
 *   classes  Classes: a class an element carries that no stylesheet of the
 *            design defines (classFindings(), this window's own check)
 *   inline   Inline styles: an element's written `style` that can move
 *            into its own custom style class (inlineFindings())
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
var PgDesignIssues = (function () {
    'use strict';

    var GROUPS = ['html', 'links', 'seo', 'publish', 'classes', 'inline'];

    // The Publish check's group => the window's group; any other goes to
    // "Before publishing". Classes and Inline styles are this window's own.
    var FROM = { a11y: 'html', links: 'links', seo: 'seo', weight: 'publish', content: 'publish', classes: 'classes', inline: 'inline' };

    // Classes the browser or the site's scripts set at run time, and the
    // families the site, the icon sheet and the editor own: never listed as
    // defined nowhere (the clean-up finder's list, design_cleanup.php).
    var STATES = { active: 1, show: 1, showing: 1, hiding: 1, fade: 1, collapse: 1, collapsing: 1, collapsed: 1,
        disabled: 1, bi: 1, 'was-validated': 1, 'is-valid': 1, 'is-invalid': 1 };   /* @pg-site-output */
    var FAMILIES = /^(pg-|bi-|software_|sd-)/;

    // Within a group: blocking first.
    var LEVEL = { block: 0, look: 1 };

    function groups() {
        return GROUPS.slice();
    }

    function groupOf(f) {
        var g = f && f.group;
        return Object.prototype.hasOwnProperty.call(FROM, g) ? FROM[g] : 'publish';
    }

    function blank(fill) {
        var o = {};
        GROUPS.forEach(function (g) { o[g] = fill(); });
        return o;
    }

    // pages: [{ key, name, found }] in the design's order; found is the
    // page's shown findings, or null when its check could not run. Gives
    //   rows       [{ group, key, page, level, finding }]: by group, blocking
    //              first, then the pages' order and the page's own order
    //   counts     group => findings (a failed check is not counted)
    //   total, blocking
    //   failed     group => names of the pages where a check of it failed
    //   unchecked  names of the pages that could not be checked
    //   checked    how many pages were checked
    function gather(pages) {
        var rows = [];
        var counts = blank(function () { return 0; });
        var failed = blank(function () { return []; });
        var unchecked = [];
        var checked = 0;
        var blocking = 0;
        (pages || []).forEach(function (p, pi) {
            if (!p) return;
            var name = String(p.name || '');
            if (!Array.isArray(p.found)) { unchecked.push(name); return; }
            checked++;
            p.found.forEach(function (f, fi) {
                if (!f) return;
                var g = groupOf(f);
                if (f.level === 'failed') {
                    if (failed[g].indexOf(name) < 0) failed[g].push(name);
                    return;
                }
                var level = f.level === 'block' ? 'block' : 'look';
                counts[g]++;
                if (level === 'block') blocking++;
                rows.push({ group: g, key: p.key, page: name, level: level, finding: f, _p: pi, _f: fi });
            });
        });
        rows.sort(function (a, b) {
            return (GROUPS.indexOf(a.group) - GROUPS.indexOf(b.group)) || (LEVEL[a.level] - LEVEL[b.level])
                || (a._p - b._p) || (a._f - b._f);
        });
        rows.forEach(function (r) { delete r._p; delete r._f; });
        return { rows: rows, counts: counts, total: rows.length, blocking: blocking, failed: failed, unchecked: unchecked, checked: checked };
    }

    function has(sum, g) {
        return !!(sum && sum.counts && (sum.counts[g] > 0 || (sum.failed[g] && sum.failed[g].length)));
    }

    // The group to show: `want` when it has something, else the first with
    // findings, else the first where a check failed, else the first.
    function pick(sum, want) {
        if (want && GROUPS.indexOf(want) >= 0 && has(sum, want)) return want;
        var withRows = GROUPS.filter(function (g) { return sum && sum.counts && sum.counts[g] > 0; });
        if (withRows.length) return withRows[0];
        var withFailed = GROUPS.filter(function (g) { return has(sum, g); });
        return withFailed.length ? withFailed[0] : GROUPS[0];
    }

    function inGroup(sum, g) {
        return ((sum && sum.rows) || []).filter(function (r) { return r.group === g; });
    }

    // ── The window's own checks ──────────────────────────────────────────

    function walk(n, fn) {
        if (!n || typeof n !== 'object') return;
        fn(n);
        // A shared component's placement draws a tree that is not the page's.
        if (n.type === 'shared_ref') return;
        (n.children || []).forEach(function (c) { walk(c, fn); });
    }

    // A code point past Unicode, a surrogate or zero reads as U+FFFD, as
    // CSS reads it.
    function unescapeCss(s) {
        return s.replace(/\\([0-9a-fA-F]{1,6})\s?|\\([\s\S])/g, function (m, hex, ch) {
            if (!hex) return ch;
            var cp = parseInt(hex, 16);
            return String.fromCodePoint(cp === 0 || cp > 0x10FFFF || (cp >= 0xD800 && cp <= 0xDFFF) ? 0xFFFD : cp);
        });
    }

    // The classes the selectors name: { class: true }. A dot inside an
    // attribute's string counts too, so a class is read as defined rather
    // than listed wrongly. A first letter escaped as a number takes its
    // number whole with the space that ends it: the browser writes a class
    // starting with a digit as ".\32 col".
    function definedClasses(selectors) {
        var out = {};
        var re = /\.(-?(?:[_a-zA-Z\u00a0-\uffff]|\\[0-9a-fA-F]{1,6}\s?|\\[\s\S])(?:[\w\u00a0-\uffff-]|\\[0-9a-fA-F]{1,6}\s?|\\[\s\S])*)/g;
        (selectors || []).forEach(function (sel) {
            if (typeof sel !== 'string' || sel.charAt(0) === '@') return;
            var m;
            re.lastIndex = 0;
            while ((m = re.exec(sel)) !== null) out[unescapeCss(m[1])] = true;
        });
        return out;
    }

    function skipped(cls) {
        return !cls || Object.prototype.hasOwnProperty.call(STATES, cls) || FAMILIES.test(cls) || /[{}<>$%]/.test(cls);
    }

    function bound(props, key) {
        return !!(props._bindings && typeof props._bindings === 'object' && props._bindings[key]);
    }

    // Each class an element of the tree carries that `defined` lacks: one
    // finding per element and class, in the tree's order.
    function classFindings(tree, defined) {
        var out = [];
        defined = defined || {};
        walk(tree, function (n) {
            var p = n.props;
            if (!p || n.type === 'shared_ref' || typeof p.cssClass !== 'string' || bound(p, 'cssClass') || bound(p, 'class')) return;
            var seen = {};
            p.cssClass.split(/\s+/).forEach(function (cls) {
                if (skipped(cls) || seen[cls] || Object.prototype.hasOwnProperty.call(defined, cls)) return;
                seen[cls] = true;
                out.push({ id: 'class:' + n._id + ':' + cls, group: 'classes', level: 'look', code: 'class_undefined', node: String(n._id), cls: cls });
            });
        });
        return out;
    }

    // The style an element's own attributes write ('' for none).
    function styleOf(n) {
        var attrs = n && n.props && n.props._attrs;
        if (!Array.isArray(attrs)) return '';
        for (var i = 0; i < attrs.length; i++) {
            if (attrs[i] && String(attrs[i].name || '').toLowerCase() === 'style') return String(attrs[i].value || '');
        }
        return '';
    }

    // Each element whose written style can move into its own class: never
    // one built from a token or code, a bound style or a placement.
    function inlineFindings(tree) {
        var out = [];
        walk(tree, function (n) {
            if (!n.props || n.type === 'shared_ref' || bound(n.props, 'style')) return;
            var style = styleOf(n).trim();
            if (!style || /[{}<>]/.test(style)) return;
            out.push({ id: 'inline:' + n._id, group: 'inline', level: 'look', code: 'inline_style', node: String(n._id), style: style });
        });
        return out;
    }

    // The class's declarations with the inline ones after them, one a line,
    // so they keep winning as they did inline.
    function movedBody(body, decls) {
        var lines = String(body || '').split('\n').map(function (l) { return l.trim(); }).filter(Boolean);
        var added = (decls || []).filter(function (d) { return d && String(d.name || '').trim(); }).map(function (d) {
            return String(d.name).trim() + ': ' + String(d.value || '').trim() + ';';
        });
        if (!added.length) return String(body || '');
        if (lines.length && !/[;{}]$/.test(lines[lines.length - 1]) && !/\*\/$/.test(lines[lines.length - 1])) lines[lines.length - 1] += ';';
        return lines.concat(added).join('\n');
    }

    // "Move into a class": `decls` written into the element's own custom
    // style class `cls` ('' for none) that `users` elements carry, `next`
    // a free class. A class another element shares is split into `next`
    // first (window.PgCustomStyle.split), so only the moved element gets
    // the declarations and the others keep their look. Gives { text, cls }
    // (the class the element carries after it) or null.
    function moveInto(text, cls, users, next, decls) {
        var CS = typeof window !== 'undefined' ? window.PgCustomStyle : null;
        if (!CS || !decls || !decls.length) return null;
        text = String(text || '');
        if (!cls || users > 1) {
            if (!next) return null;
            if (cls) text = CS.split(text, cls, next);
            cls = next;
        }
        var body = movedBody(CS.body(text, cls), decls);
        if (CS.warnings(body).indexOf('brace') !== -1) return null;
        return { text: CS.write(text, cls, body), cls: cls };
    }

    function withoutClass(cssClass, cls) {
        return String(cssClass || '').split(/\s+/).filter(function (c) { return c && c !== cls; }).join(' ');
    }

    return { groups: groups, groupOf: groupOf, gather: gather, pick: pick, inGroup: inGroup,
        definedClasses: definedClasses, classFindings: classFindings, styleOf: styleOf, inlineFindings: inlineFindings,
        movedBody: movedBody, moveInto: moveInto, withoutClass: withoutClass };
})();
