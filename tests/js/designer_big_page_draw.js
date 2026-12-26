/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the parts of the visual designer that keep a big page from blocking
 * the browser, cut out of assets/js/style_designer.src.js, against small
 * stand-ins of the DOM: the order the canvas's loop areas are read and
 * written in, the parent index held for one draw, and the answers with
 * widgets' records drawn together. Prints one JSON line, read by
 * tests/designer_big_page_draw_test.php.
 *
 *   node tests/js/designer_big_page_draw.js
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
'use strict';

var fs = require('fs');
var path = require('path');

var source = fs.readFileSync(path.resolve(__dirname, '..', '..', 'pinegrap/assets/js/style_designer.src.js'), 'utf8');

// The source of the declaration of `name`, braces matched.
function cut(name) {
    var from = source.indexOf('function ' + name + '(');
    if (from === -1) throw new Error(name + ' is not in the designer');
    var depth = 0;
    for (var i = source.indexOf('{', from); i < source.length; i++) {
        if (source[i] === '{') depth++;
        else if (source[i] === '}' && --depth === 0) return source.slice(from, i + 1);
    }
    throw new Error(name + ' has no end');
}

function cutAll(names) { return names.map(cut).join('\n') + '\n'; }

// ── Loop areas ──────────────────────────────────────────────────────────

var log = [];

// An element: its own styles, its classes, its children. A loop area's
// writes are logged and read back by getComputedStyle().
function El(name, cls, css, kids) {
    var self = this;
    this.name = name;
    this.css = css || {};
    this.classes = (cls || '').split(' ');
    this.children = kids || [];
    this.children.forEach(function (k, i) {
        k.parentElement = self;
        k.nextElementSibling = self.children[i + 1] || null;
    });
    this.firstElementChild = this.children[0] || null;
    this.parentElement = null;
    this.classList = { contains: function (c) { return self.classes.indexOf(c) !== -1; } };
    this.inline = {};
    this.style = {
        getPropertyValue: function (k) { return self.inline[k] || ''; },
        setProperty: function (k, v) { self.inline[k] = v; log.push('write ' + self.name); },
        removeProperty: function (k) { delete self.inline[k]; log.push('write ' + self.name); }
    };
}
El.prototype.closest = function (sel) {
    for (var e = this; e; e = e.parentElement) if (e.classes.indexOf(sel.slice(1)) !== -1) return e;
    return null;
};
Object.defineProperty(El.prototype, 'ownerDocument', { get: function () { return doc; } });

var win = { getComputedStyle: function (el) {
    log.push('read ' + el.name);
    var get = function (k, d) { return el.inline[k] || el.css[k] || d; };
    return {
        display: get('display', 'block'), flexDirection: get('flex-direction', 'row'), flexWrap: get('flex-wrap', 'nowrap'),
        justifyContent: get('justify-content', 'normal'), alignItems: get('align-items', 'normal'), alignContent: get('align-content', 'normal'),
        rowGap: get('row-gap', 'normal'), columnGap: get('column-gap', 'normal'), justifyItems: get('justify-items', 'normal')
    };
} };
var doc = { defaultView: win, body: null };

// The log with repeats of one line folded.
function folded() { return log.filter(function (l, i) { return l !== log[i - 1]; }); }

var loops = (function () {
    var src = /var _SD_FX_LOOP_PROPS = \[[\s\S]*?\];/.exec(source)[0] + '\n' +
        cutAll(['_sdLayoutParent', '_sdFxLoopAreas', '_sdFxLoopArea', '_sdFxLoopWrite', '_sdFxLoopHasSiblings']);
    var pass = new Function('_sdFxGhostImageSizes', src + 'return _sdFxLoopAreas;')(function (la) { log.push('pictures ' + la.name); });

    // Two lists side by side in rows of their own; the first holds a list
    // whose wrapper draws no box, so its layout parent is the outer list.
    var see = { display: 'contents' };
    var inner = new El('inner', 'sd-loop-area');
    var outer = new El('outer', 'sd-loop-area', {}, [new El('innerWrap', 'sd-wrap', see, [inner])]);
    var other = new El('other', 'sd-loop-area');
    var flex = { display: 'flex', 'flex-wrap': 'wrap', 'column-gap': '12px' };
    doc.body = new El('body', '', {}, [
        new El('rowA', '', flex, [new El('outerWrap', 'sd-wrap', see, [outer])]),
        new El('rowB', '', { display: 'grid', 'row-gap': '5px' }, [new El('otherWrap', 'sd-wrap', see, [other])])
    ]);
    var areas = [outer, inner, other];

    pass(areas, win);
    var out = { first: folded(), outer: outer.inline, inner: inner.inline, other: other.inline };
    log = [];
    pass(areas, win);
    out.again = folded().filter(function (l) { return l.indexOf('write') === 0; });
    return out;
})();

// ── The parent index of a draw ──────────────────────────────────────────

var index = (function () {
    var api = new Function('var dragData = null, _parentIndex = null, walked = 0;\n' +
        cutAll(['_dragIndexDrop', '_parentIndexFor', '_parentIndexHeld', 'findParent']) +
        'return { find: findParent, held: _parentIndexHeld, drop: _dragIndexDrop, open: function () { return _parentIndex !== null; } };')();
    var reads = 0;
    function node(id, kids) {
        var n = { _id: id };
        Object.defineProperty(n, 'children', { get: function () { reads++; return kids; } });
        n.kids = kids;
        return n;
    }
    var nodes = [], tree = (function make(depth) {
        var kids = [];
        if (depth < 5) for (var i = 0; i < 4; i++) kids.push(make(depth + 1));
        var n = node('n' + nodes.length, kids);
        nodes.push(n);
        return n;
    })(0);
    var stranger = node('stranger', []);
    var all = nodes.concat([stranger]);
    var ask = function () { return all.map(function (n) { var p = api.find(n, tree); return p ? p._id : null; }); };

    var walked = ask(), walkReads = reads;
    reads = 0;
    var openInside, afterInner;
    var held = api.held(function () {
        var r = ask();
        api.held(function () { api.find(nodes[0], tree); });
        openInside = api.open();
        return r;
    });
    var out = { nodes: nodes.length, same: JSON.stringify(walked) === JSON.stringify(held), openInside: openInside, openAfter: api.open(),
        walkReads: walkReads, heldReads: reads, root: held[nodes.length - 1], stranger: held[nodes.length] };
    try { api.held(function () { api.find(nodes[0], tree); throw new Error('draw'); }); } catch (e) { out.threw = e.message; }
    out.openAfterThrow = api.open();

    // Dropped in the middle of a draw, the tree itself answers again.
    api.held(function () {
        api.find(nodes[0], tree);
        api.drop();
        var late = node('late', []);
        tree.kids.push(late);
        var p = api.find(late, tree);
        out.afterDrop = p === tree;
    });
    return out;
})();

// ── Widgets' records drawn together ─────────────────────────────────────

var ghosts = (function () {
    var draws = 0, timers = {}, seq = 0;
    var api = new Function('renderCanvas', 'setTimeout', 'clearTimeout',
        'var _SD_GHOST_WAIT = 1000, _sdGhostDrawTimer = 0, _sdGhostCache = {};\n' + cutAll(['_sdGhostsDraw', '_sdGhostsDrawNow']) +
        'return { cache: _sdGhostCache, draw: _sdGhostsDraw };')(
        function () { draws++; }, function (fn, ms) { timers[++seq] = { fn: fn, ms: ms }; return seq; }, function (id) { delete timers[id]; });
    var waiting = function () { return Object.keys(timers).length; };
    var answer = function (sid, got) { api.cache[sid].pending = null; api.draw(got); return [draws, waiting()]; };
    var ask = function () { [].slice.call(arguments).forEach(function (sid) { api.cache[sid] = { pending: 'k' }; }); };
    var out = {};
    ask(1);
    out.single = answer(1, true);
    draws = 0; ask(1, 2, 3);
    out.three = [answer(1, true), answer(2, true), answer(3, true)];
    draws = 0; ask(1, 2);
    answer(1, true);
    var id = Object.keys(timers)[0];
    out.wait = timers[id].ms;
    timers[id].fn();
    out.slow = [draws, waiting()];
    out.slowLast = answer(2, true);
    draws = 0; ask(1, 2);
    answer(1, true);
    out.failedLast = answer(2, false);
    draws = 0; ask(1);
    out.failedAlone = answer(1, false);
    return out;
})();

console.log(JSON.stringify({ loops: loops, index: index, ghosts: ghosts }));
