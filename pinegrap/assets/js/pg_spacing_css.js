/**
 * Pinegrap - Enterprise Website Platform
 *
 * The spacing box of the visual designer's Style › Spacing section in a
 * design without Bootstrap (window.PGSpacingCss): margin and padding kept
 * as CSS, both ways. Where a Bootstrap design writes a class (PGSpacingBox),
 * this writes `margin-top` … `padding-left` as declarations of the
 * element's custom style class (`pgs-` and six characters,
 * assets/js/pg_custom_style.js): the base rule for XS and one
 * `@media (min-width: …)` rule a larger size, through PGSizeStyle as the
 * Width and Height rows are. Pure: it reads and returns text.
 *
 * - kind 'm' (margin) or 'p' (padding); side 't', 'e', 'b', 's' as the box
 *   draws them (top, right, bottom, left); size 'xs' to 'xxl'.
 * - read(): a side's value as the browser applies the rules: the side
 *   declarations and the `margin` / `padding` shorthands of one to four
 *   values, the later one winning in a rule, a larger size over a smaller.
 * - write(): one or more sides set or cleared at one size. A side of a
 *   shorthand writes the four sides in its place, so only that side
 *   changes; `all` (Alt) writes the shorthand in place of every side.
 * - moveInline(): the sides an element's style attribute holds (an inline
 *   value beats every rule) moved into the base rule, after what it holds.
 * - styleRead(), styleWrite(): the same on the style attribute, where a
 *   custom style is off (a system widget, a shared component): one value
 *   for every size.
 * - value(): any CSS length, `auto` on margins, a var(--…) or a calc(); a
 *   bare number is px; a value with `;`, `{` or `}` is refused.
 * - readEl(), change(): a side of one element (the style attribute over
 *   the class's rules) and one change over the selected elements, as the
 *   Spacing box and the canvas bands write it.
 * - step(), px(), stepValue(): a drag or an arrow key on Bootstrap's scale
 *   (0, 0.25rem, 0.5rem, 1rem, 1.5rem, 3rem), so both kinds of design space
 *   alike, the pixels a value shows, and a canvas band's step as a length.
 *
 * window.PGSpacingCss in a browser; module.exports under Node. Plain ES5.
 * A source of the designer part 'spacing' (style_designer_spacing.min.js,
 * after PGSizeStyle); after editing run `php tools/build_js.php`.
 * tests/designer_spacing_css_test.php runs it in Node.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function (root) {
    'use strict';

    var SIZES = ['xs', 'sm', 'md', 'lg', 'xl', 'xxl'];
    // Clockwise from the top, as the box draws them and a shorthand lists them.
    var SIDES = ['t', 'e', 'b', 's'];
    var NAMES = { t: 'top', e: 'right', b: 'bottom', s: 'left' };
    var KINDS = { m: 'margin', p: 'padding' };
    // Bootstrap 5.3's spacer scale, so a drag spaces alike in both kinds of
    // design; its pixels at a 16 px root.
    var SCALE = ['0', '0.25rem', '0.5rem', '1rem', '1.5rem', '3rem'];
    var SCALE_PX = [0, 4, 8, 16, 24, 48];
    var ROOT_PX = 16;
    var CLASS_RE = /^pgs-[a-z0-9]{6}$/;
    var NUM = '[-+]?(?:\\d+\\.?\\d*|\\.\\d+)';
    var UNITS = 'px|%|r?em|ch|ex|vw|vh|vmin|vmax|[sdl]v[hw]|cq[whib]|cm|mm|in|pt|pc';
    var LEN_RE = new RegExp('^' + NUM + '(?:' + UNITS + ')?$', 'i');
    var BARE_RE = new RegExp('^' + NUM + '$');

    function U() { return root.PgUserStyles; }
    function Z() { return root.PGSizeStyle; }

    function prop(kind, side) {
        return KINDS[kind] + '-' + NAMES[side];
    }

    // The side a declaration of `kind` sets ('all' for the shorthand), or ''.
    function sideOf(kind, name) {
        var n = String(name || '').trim().toLowerCase();
        if (n === KINDS[kind]) return 'all';
        for (var i = 0; i < SIDES.length; i++) if (n === prop(kind, SIDES[i])) return SIDES[i];
        return '';
    }

    // A value's parts split at the white space outside parentheses.
    function words(v) {
        var out = [], buf = '', depth = 0;
        String(v || '').split('').forEach(function (c) {
            if (c === '(') depth++;
            else if (c === ')') depth--;
            if (/\s/.test(c) && depth <= 0) { if (buf) out.push(buf); buf = ''; return; }
            buf += c;
        });
        if (buf) out.push(buf);
        return out;
    }

    // A shorthand's four sides (top, right, bottom, left), or null. A
    // trailing `!important` belongs to the whole declaration, not to its
    // last value: each side keeps it.
    function four(v) {
        var imp = /\s*!\s*important\s*$/i;
        var str = String(v || '');
        var flag = imp.test(str) ? ' !important' : '';
        var w = words(str.replace(imp, ''));
        if (!w.length || w.length > 4) return null;
        var t = w[0], e = w.length > 1 ? w[1] : t, b = w.length > 2 ? w[2] : t, s = w.length > 3 ? w[3] : e;
        return { t: t + flag, e: e + flag, b: b + flag, s: s + flag };
    }

    // A function value with its parentheses balanced.
    function fn(s) {
        var f = /^(calc|min|max|clamp|var)\((.*)\)$/i.exec(s);
        if (!f || !f[2].trim()) return false;
        var depth = 0;
        for (var i = 0; i < f[2].length; i++) {
            if (f[2].charAt(i) === '(') depth++;
            else if (f[2].charAt(i) === ')' && --depth < 0) return false;
        }
        return depth === 0 && (f[1].toLowerCase() !== 'var' || /^\s*--[\w-]+\s*(,.*)?$/.test(f[2]));
    }

    // A typed value as written: '' for none, null when refused.
    function value(text, kind) {
        var v = String(text == null ? '' : text).trim();
        if (v === '') return '';
        if (/[;{}]/.test(v)) return null;
        var low = v.toLowerCase();
        if (low === 'auto' || low === 'oto' || low === 'otomatik') return kind === 'm' ? 'auto' : null;
        if (BARE_RE.test(v)) {
            if (kind === 'p' && parseFloat(v) < 0) return null;
            return parseFloat(v) === 0 ? '0' : v + 'px';
        }
        if (LEN_RE.test(v)) return kind === 'p' && v.charAt(0) === '-' ? null : v;
        return fn(v) ? v : null;
    }

    // Each side's value in `decls` ([{ name, value }] in order), null unset.
    function effective(decls, kind) {
        var out = { t: null, e: null, b: null, s: null };
        decls.forEach(function (d) {
            var side = sideOf(kind, d.name);
            if (side === 'all') {
                var f = four(d.value);
                if (f) SIDES.forEach(function (s) { out[s] = f[s]; });
            } else if (side) {
                out[side] = d.value;
            }
        });
        return out;
    }

    // The declarations of `kind` after a change: the shorthand alone for
    // `all`, else the sides that hold a value. With no side given (a move)
    // a lone shorthand stays as it is.
    function next(decls, kind, sides, val, all) {
        if (all) return val ? [{ name: KINDS[kind], value: val }] : [];
        if (!sides.length && decls.length === 1 && sideOf(kind, decls[0].name) === 'all') return decls.slice();
        var eff = effective(decls, kind);
        sides.forEach(function (s) { eff[s] = val || null; });
        return SIDES.filter(function (s) { return eff[s] !== null && eff[s] !== ''; })
            .map(function (s) { return { name: prop(kind, s), value: eff[s] }; });
    }

    // The rule of `cls` alone at `size`, or null.
    function ruleAt(text, cls, size) {
        var found = null;
        U().parse(String(text || '')).forEach(function (r) {
            if (r.selector.trim() === '.' + cls && Z().sizeOf(r.media) === size) found = r;
        });
        return found;
    }

    function declsOf(rule, kind) {
        return rule ? rule.decls.filter(function (d) { return !!sideOf(kind, d.name); }) : [];
    }

    // The rule at `size` with `list` as its declarations of `kind`: each
    // set where it stands (added at the end when new), every other one of
    // that kind removed; the rule and its @media go when left empty.
    function apply(text, cls, kind, size, list) {
        var keep = {};
        list.forEach(function (d) {
            keep[d.name] = true;
            text = Z().write(text, cls, d.name, size, d.value);
        });
        for (var guard = 0; guard < 64; guard++) {
            var gone = declsOf(ruleAt(text, cls, size), kind).filter(function (d) { return !keep[d.name.toLowerCase()]; })[0];
            if (!gone) break;
            text = Z().write(text, cls, gone.name, size, '');
        }
        return text;
    }

    function ready(cls) {
        return !!(U() && Z() && CLASS_RE.test(cls || ''));
    }

    // Each side of `kind` at `size`: { t: { value, here, size }, … }.
    function read(text, cls, kind, size) {
        var out = {};
        var upto = SIZES.indexOf(size);
        if (upto === -1) upto = 0;
        var at = SIZES.map(function (s, i) {
            return ready(cls) && i <= upto ? effective(declsOf(ruleAt(text, cls, s), kind), kind) : null;
        });
        SIDES.forEach(function (side) {
            var r = { value: '', here: false, size: '' };
            for (var i = 0; i <= upto; i++) {
                if (at[i] && at[i][side] !== null) r = { value: at[i][side], here: i === upto, size: SIZES[i] };
            }
            out[side] = r;
        });
        return out;
    }

    // The sizes whose rule holds a margin or padding, smallest first.
    function held(text, cls) {
        if (!ready(cls)) return [];
        return SIZES.filter(function (s) {
            var r = ruleAt(text, cls, s);
            return declsOf(r, 'm').length > 0 || declsOf(r, 'p').length > 0;
        });
    }

    // The text with `val` ('' clears) on `sides` of `kind` at `size`; `all`
    // writes the shorthand in place of every side. A refused value, or an
    // element without a custom style class, leaves the text as it was.
    function write(text, cls, kind, size, sides, val, all) {
        text = String(text || '');
        var v = value(val, kind);
        if (v === null || !ready(cls) || SIZES.indexOf(size) === -1 || !KINDS[kind]) return text;
        var decls = declsOf(ruleAt(text, cls, size), kind).map(function (d) { return { name: d.name.toLowerCase(), value: d.value }; });
        return apply(text, cls, kind, size, next(decls, kind, sides, v, all));
    }

    // ── The style attribute

    // [{ name, value }] of a style attribute's text, in order.
    function pairs(style) {
        var out = [], buf = '', depth = 0, q = '';
        var push = function () {
            var at = buf.indexOf(':');
            if (at > 0) out.push({ name: buf.slice(0, at).trim().toLowerCase(), value: buf.slice(at + 1).trim() });
            buf = '';
        };
        String(style || '').split('').forEach(function (c) {
            if (q) { if (c === q) q = ''; buf += c; return; }
            if (c === '"' || c === "'") q = c;
            else if (c === '(') depth++;
            else if (c === ')') depth--;
            if (c === ';' && depth <= 0) { push(); return; }
            buf += c;
        });
        push();
        return out;
    }

    function join(list) {
        return list.map(function (d) { return d.name + ': ' + d.value; }).join('; ');
    }

    function isSpace(name) {
        return !!(sideOf('m', name) || sideOf('p', name));
    }

    // Whether the style attribute holds a margin or padding.
    function inline(style) {
        return pairs(style).some(function (d) { return isSpace(d.name); });
    }

    // Each side of `kind` the attribute holds, for every size.
    function styleRead(style, kind) {
        var eff = effective(pairs(style), kind);
        var out = {};
        SIDES.forEach(function (s) {
            out[s] = eff[s] !== null ? { value: eff[s], here: true, size: 'xs' } : { value: '', here: false, size: '' };
        });
        return out;
    }

    // The attribute with the change written: its other declarations stay in
    // place, those of `kind` follow them.
    function styleWrite(style, kind, sides, val, all) {
        var v = value(val, kind);
        var list = pairs(style);
        if (v === null || !KINDS[kind]) return join(list);
        var own = list.filter(function (d) { return sideOf(kind, d.name); });
        var rest = list.filter(function (d) { return !sideOf(kind, d.name); });
        return join(rest.concat(next(own, kind, sides, v, all)));
    }

    // The margin and padding of the style attribute moved into the base
    // rule, after the rule's own: { text, style }.
    function moveInline(text, cls, style) {
        text = String(text || '');
        var list = pairs(style);
        if (!ready(cls) || !list.some(function (d) { return isSpace(d.name); })) return { text: text, style: String(style || '') };
        ['m', 'p'].forEach(function (kind) {
            var mine = list.filter(function (d) { return sideOf(kind, d.name); });
            if (!mine.length) return;
            var had = declsOf(ruleAt(text, cls, 'xs'), kind).map(function (d) { return { name: d.name.toLowerCase(), value: d.value }; });
            text = apply(text, cls, kind, 'xs', next(had.concat(mine), kind, [], '', false));
        });
        return { text: text, style: join(list.filter(function (d) { return !isSpace(d.name); })) };
    }

    // ── One element, and a change over the selection

    // Each side of `kind` on one element at `size`: from the style
    // attribute where a custom style is `off`, else from the class's rules,
    // a side the attribute holds over them (it beats every rule).
    function readEl(text, cls, style, kind, size, off) {
        var inl = styleRead(style, kind);
        if (off) return inl;
        var r = read(text, cls, kind, size);
        SIDES.forEach(function (s) { if (inl[s].value) r[s] = { value: inl[s].value, here: true, size: size }; });
        return r;
    }

    // `val` ('' clears) on `o.sides` of `o.kind` at `o.size` over `els`
    // ([{ cls, cssClass, style }], cls '' without a custom style class) as
    // one change: a class made at the first value (`o.newClass(text)`), a
    // side the style attribute holds moved into the base rule first; where
    // a custom style is `o.off`, or an element without a class is cleared,
    // the style attribute. { text, changes }: each element's
    // { cssClass, style } or null.
    function change(text, els, o) {
        text = String(text || '');
        var val = o.val;
        var changes = (els || []).map(function (n) {
            if (!n) return null;
            var style = String(n.style || ''), cls = n.cls || '';
            if (o.off || (!cls && !val)) {
                var ns = styleWrite(style, o.kind, o.sides, val, o.all);
                return ns === style ? null : { style: ns };
            }
            if (value(val, o.kind) === null) return null;
            var ch = {};
            if (!cls) {
                cls = o.newClass ? o.newClass(text) : '';
                if (!cls) return null;
                ch.cssClass = String(n.cssClass || '').split(/\s+/).filter(Boolean).concat([cls]).join(' ');
            }
            if (inline(style)) {
                var mv = moveInline(text, cls, style);
                text = mv.text;
                ch.style = mv.style;
            }
            text = write(text, cls, o.kind, o.size, o.sides, val, o.all);
            return ch.cssClass != null || ch.style != null ? ch : null;
        });
        return { text: text, changes: changes };
    }

    // ── Steps

    // A value's pixels at a 16 px root, or null (a %, a var(), auto).
    function pxOf(v) {
        var m = /^([-+]?(?:\d+\.?\d*|\.\d+))(px|rem)?$/i.exec(String(v || '').trim());
        if (!m) return null;
        var n = parseFloat(m[1]);
        if (!m[2] && n !== 0) return null;
        return m[2] && m[2].toLowerCase() === 'rem' ? n * ROOT_PX : n;
    }

    function px(v) {
        var n = pxOf(v);
        return n === null ? '' : (Math.round(n * 100) / 100) + 'px';
    }

    // The value `delta` steps from `from`: from the nearest step of a typed
    // length, auto above 3rem on margins; none and a length the scale
    // cannot place start below 0. A length past the scale's end stays
    // when there is no step that way.
    function step(from, delta, kind) {
        var scale = kind === 'm' ? SCALE.concat(['auto']) : SCALE;
        var last = scale.length - 1;
        var f = String(from == null ? '' : from).trim();
        // No step of travel (a drag back where it began) keeps the value
        // as typed, off the scale or not.
        if (!delta) return f;
        var i;
        if (f === 'auto' && kind === 'm') i = last;
        else {
            var n = pxOf(f);
            if (n === null) i = delta > 0 ? -1 : 0;
            else {
                // Past the scale's end there is no step that way: above
                // 3rem on padding (margins have auto there), below 0.
                if (delta > 0 && kind !== 'm' && n > SCALE_PX[SCALE_PX.length - 1]) return f;
                if (delta < 0 && n < 0) return f;
                i = SCALE_PX.indexOf(n);
                if (i === -1) {
                    // Between two steps: the first move reaches the nearer
                    // one in its direction.
                    var j = 0;
                    while (j < SCALE_PX.length && SCALE_PX[j] < n) j++;
                    i = delta > 0 ? j - 1 : j;
                }
            }
        }
        return scale[Math.max(0, Math.min(last, i + delta))];
    }

    // A canvas band's step ('0' to '5', 'auto') as the length it writes;
    // null for anything else.
    function stepValue(s) {
        if (s === 'auto') return 'auto';
        var i = /^[0-5]$/.test(String(s)) ? parseInt(s, 10) : -1;
        return i < 0 ? null : SCALE[i];
    }

    var api = {
        SIZES: SIZES, SIDES: SIDES, KINDS: KINDS, SCALE: SCALE,
        prop: prop, value: value, read: read, held: held, write: write,
        inline: inline, styleRead: styleRead, styleWrite: styleWrite, moveInline: moveInline,
        readEl: readEl, change: change,
        step: step, px: px, stepValue: stepValue
    };

    root.PGSpacingCss = api;

    if (typeof module === 'object' && module && module.exports) {
        module.exports = api;
    }
})(typeof window !== 'undefined' ? window : this);
