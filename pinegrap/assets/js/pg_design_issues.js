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

    // ── Would a rule of the canvas beat the element's own class? ─────────
    // An inline declaration beat every rule without !important; moved into
    // `.pgs-xxxxxx` (one class) it loses to a stronger rule on the same
    // property (`.btn:hover`, `.navbar-nav .nav-link.active`). Only the
    // declarations no rule would beat move, so the look never changes and
    // no !important or stronger selector is written.

    // A selector list split at its top-level commas (not inside brackets,
    // parentheses or strings).
    function complexSelectors(list) {
        var s = String(list || ''), out = [], depth = 0, quote = '', from = 0;
        for (var i = 0; i < s.length; i++) {
            var ch = s.charAt(i);
            if (quote) {
                if (ch === '\\') i++;
                else if (ch === quote) quote = '';
            } else if (ch === '\\') {
                i++;
            } else if (ch === '"' || ch === "'") {
                quote = ch;
            } else if (ch === '(' || ch === '[') {
                depth++;
            } else if ((ch === ')' || ch === ']') && depth > 0) {
                depth--;
            } else if (ch === ',' && depth === 0) {
                out.push(s.slice(from, i).trim());
                from = i + 1;
            }
        }
        out.push(s.slice(from).trim());
        return out.filter(Boolean);
    }

    // Escapes and strings out of the way, so a dot, a colon or a bracket in
    // them is not read as selector syntax.
    function plain(sel) {
        return String(sel || '').replace(/\\[0-9a-fA-F]{1,6}\s?|\\[\s\S]/g, 'x')
            .replace(/"(?:[^"\\]|\\.)*"|'(?:[^'\\]|\\.)*'/g, '""');
    }

    var IDENT = '[\\w\\u00a0-\\uffff-]+';

    // A complex selector's specificity as [ids, classes, types], or null
    // when it cannot be read for certain: :is(), :not(), :has(), :where()
    // and other selector arguments, nesting (`&`), `:nth-child(… of …)`.
    function specificity(sel) {
        var s = plain(sel).trim();
        if (!s || s.indexOf('&') >= 0) return null;
        var a = 0, b = 0, c = 0, unsure = false;
        s = s.replace(/\[[^\[\]]*\]/g, function () { b++; return ''; });
        if (/[\[\]]/.test(s)) return null;
        s = s.replace(/(::?)([\w-]+)\(([^()]*)\)/g, function (m, colons, name, arg) {
            name = name.toLowerCase();
            if (colons === '::') { c++; return ''; }
            if (/^nth-(last-)?(child|of-type)$/.test(name)) {
                if (/\sof\s/i.test(' ' + arg + ' ')) unsure = true;
                b++;
                return '';
            }
            if (name === 'lang' || name === 'dir') { b++; return ''; }
            unsure = true;
            return '';
        });
        if (unsure || /[()]/.test(s)) return null;
        s = s.replace(new RegExp('::' + IDENT, 'g'), function () { c++; return ''; });
        s = s.replace(/:(before|after|first-line|first-letter)(?![\w-])/gi, function () { c++; return ''; });
        s = s.replace(new RegExp(':' + IDENT, 'g'), function () { b++; return ''; });
        s = s.replace(new RegExp('#' + IDENT, 'g'), function () { a++; return ''; });
        s = s.replace(new RegExp('\\.' + IDENT, 'g'), function () { b++; return ''; });
        s = s.replace(/(?:[\w-]*|\*)\|/g, '');                           // a namespace prefix
        s.replace(new RegExp(IDENT, 'g'), function () { c++; return ''; });
        return [a, b, c];
    }

    // A rule for a pseudo-element styles another box, not the element.
    function pseudoElement(sel) {
        return /::|:(before|after|first-line|first-letter)(?![\w-])/i.test(plain(sel));
    }

    // The states the element can be in, taken as true: the selector with
    // each written as `:is(*)`, which every element matches.
    var STATES_RE = /:(hover|focus-visible|focus-within|focus|active|visited|any-link|link|target-within|target|disabled|enabled|checked|indeterminate|default|placeholder-shown|-webkit-autofill|autofill|user-valid|user-invalid|valid|invalid|in-range|out-of-range|required|optional|read-only|read-write|popover-open|open|modal|fullscreen|playing|paused|current)(?![\w-(])/gi;

    function stateFree(sel) {
        return String(sel || '').replace(STATES_RE, ':is(*)');
    }

    // An unsure selector read wide for the match: every selector argument
    // taken as true, so a state inside :is() or :not() never hides it.
    function loose(sel) {
        var s = stateFree(sel), prev;
        do {
            prev = s;
            s = s.replace(/:[\w-]+\([^()]*\)/g, '\u0001');
        } while (s !== prev);
        return s.replace(/\u0001/g, ':is(*)').replace(/&/g, '*');
    }

    // Shorthands whose longhands do not carry their name's words in order.
    var SHORT = {
        inset: ['top', 'right', 'bottom', 'left'], gap: ['row-gap', 'column-gap'], 'grid-gap': ['row-gap', 'column-gap'],
        'place-items': ['align-items', 'justify-items'], 'place-content': ['align-content', 'justify-content'],
        'place-self': ['align-self', 'justify-self'], columns: ['column-width', 'column-count'],
        'flex-flow': ['flex-direction', 'flex-wrap'], font: ['line-height'],
        'grid-area': ['grid-row-start', 'grid-row-end', 'grid-column-start', 'grid-column-end']
    };

    function bare(p) {
        return String(p || '').trim().toLowerCase().replace(/^-(webkit|moz|ms|o)-/, '');
    }

    // Whether `a` sets `b`: the same property, or a shorthand whose words
    // `b` carries in order from the same first word (`border-color` sets
    // `border-top-color`, `margin` sets `margin-left`).
    function covers(a, b) {
        if (a === b || a === 'all') return true;
        if (SHORT[a] && SHORT[a].indexOf(b) >= 0) return true;
        var x = a.split('-'), y = b.split('-');
        if (x[0] !== y[0] || x.length >= y.length) return false;
        for (var i = 0, j = 0; j < y.length && i < x.length; j++) if (x[i] === y[j]) i++;
        return i === x.length;
    }

    // Whether two declarations' properties touch: one sets the other. A
    // custom property only meets itself.
    function overlaps(a, b) {
        a = String(a || '').trim();
        b = String(b || '').trim();
        if (a.indexOf('--') === 0 || b.indexOf('--') === 0) return a === b;
        a = bare(a);
        b = bare(b);
        return covers(a, b) || covers(b, a);
    }

    // The canvas's rules made ready for one element's class: `rules` are
    // { selector, props, us, late, media } (us: the rule's place in User
    // Styles, -1 elsewhere; late: in a sheet after User Styles; media:
    // inside an at-rule). The class's own base rule is dropped (the moved
    // declarations go to its end); a rule counts as later than it when it
    // stands after it in User Styles or in a later sheet. A class without a
    // base rule gets one before its first rule in an at-rule, else at the
    // end (PgCustomStyle.write()). Null stays null.
    function cascadeAfter(rules, cls) {
        if (!rules) return null;
        var own = cls ? '.' + cls : '';
        var at = Infinity;
        var mention = cls ? new RegExp('\\.' + cls.replace(/[^\w-]/g, '') + '(?![\\w-])') : null;
        rules.forEach(function (r) {
            if (!own || !(r.us >= 0)) return;
            if (!r.media && String(r.selector).trim() === own) at = Math.min(at, r.us);
        });
        if (at === Infinity && mention) {
            rules.forEach(function (r) {
                if (r.us >= 0 && r.media && mention.test(String(r.selector))) at = Math.min(at, r.us - 0.5);
            });
        }
        return rules.filter(function (r) {
            return !(own && r.us >= 0 && !r.media && String(r.selector).trim() === own);
        }).map(function (r) {
            return { selector: r.selector, props: r.props, after: !!r.late || (r.us >= 0 && r.us > at) };
        });
    }

    var ONE_CLASS = [0, 1, 0];

    function compare(x, y) {
        return (x[0] - y[0]) || (x[1] - y[1]) || (x[2] - y[2]);
    }

    function important(v) {
        return /!\s*important\s*$/i.test(String(v || ''));
    }

    // Whether `rule` would set `d` over the element's own class. `matches`
    // tells whether the element matches a selector (one that throws counts
    // as a match).
    function beats(rule, d, matches) {
        var imp = important(d.value);
        var sets = (rule.props || []).some(function (p) {
            return p && !!p.important === imp && overlaps(p.name, d.name);
        });
        if (!sets) return false;
        return complexSelectors(rule.selector).some(function (sel) {
            if (pseudoElement(sel)) return false;
            var spec = specificity(sel);
            var hit;
            try { hit = !!matches(spec ? stateFree(sel) : loose(sel)); } catch (e) { hit = true; }
            if (!hit) return false;
            if (!spec) return true;
            var cmp = compare(spec, ONE_CLASS);
            return cmp > 0 || (cmp === 0 && !!rule.after);
        });
    }

    // The inline declarations split into those that can move into the
    // element's own class without changing its look and those that stay
    // in its style: { move, stay }, each in the declarations' order.
    // `rules`: cascadeAfter()'s; null (a sheet that cannot be read): all
    // stay.
    function staying(decls, rules, matches) {
        var out = { move: [], stay: [] };
        (decls || []).forEach(function (d) {
            if (!d || !String(d.name || '').trim()) return;
            var keep = !rules || rules.some(function (r) { return r && beats(r, d, matches); });
            (keep ? out.stay : out.move).push(d);
        });
        return out;
    }

    // Declarations written back as a style attribute's value.
    function styleText(decls) {
        return (decls || []).map(function (d) {
            return String(d.name).trim() + ': ' + String(d.value || '').trim();
        }).join('; ');
    }

    return { groups: groups, groupOf: groupOf, gather: gather, pick: pick, inGroup: inGroup,
        definedClasses: definedClasses, classFindings: classFindings, styleOf: styleOf, inlineFindings: inlineFindings,
        movedBody: movedBody, moveInto: moveInto, withoutClass: withoutClass,
        complexSelectors: complexSelectors, specificity: specificity, overlaps: overlaps,
        cascadeAfter: cascadeAfter, staying: staying, styleText: styleText };
})();
