/**
 * Pinegrap - Enterprise Website Platform
 *
 * Visual Page Editor - the Data widget's designed rows (show 'rows'): what
 * "Show as" does to the widget's layout (the designed table starter on a
 * layout without a main loop, the chart's part on one without it) and the
 * head row and loop row following another table while the person has not
 * changed them. The starter itself (_sdDataViewRowsTree()) stays in the
 * core: _buildStarterTree() builds it at once. Not needed to open a page:
 * the core runs this file the first time a Data widget's "Show as" or table
 * changes (_sdPartLoad()).
 *
 * Memory: docs/memory/designer/data-view-widget-rows-editor.md
 *
 * @author      Erdal Güral
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */
StyleDesigner.definePart('dataviewrows', function (K) {
    'use strict';

    var _sdT = K._sdT;
    var _sdListIsSourced = K._sdListIsSourced;
    var _sdDataViewRowsTree = K._sdDataViewRowsTree;
    var _sdDataViewSampleText = K._sdDataViewSampleText;
    var _sdDataViewStarterColumns = K._sdDataViewStarterColumns;
    var createNode = K.createNode;

    // The two rows of a designed table the starter writes: the first head
    // row (a tr in a thead) and the widget's main loop (the first loop area
    // without a list source). Either is null when the layout has none.
    function _sdDataViewRowsParts(layout) {
        var out = { head: null, loop: null };
        (function walk(n, parent) {
            if (!n || (out.head && out.loop)) return;
            if (_sdListIsSourced(n)) return;
            if (!out.loop && n.type === 'loop_area') out.loop = n;
            if (!out.head && n.type === 'semantic' && n.props && n.props.tag === 'tr' && parent && parent.props && parent.props.tag === 'thead') out.head = n;
            (n.children || []).forEach(function (c) { walk(c, n); });
        })(layout, null);
        return out;
    }

    // What a person may change in the starter's rows, as text: each node's
    // kind, tag, classes, words, bindings and attributes. Ids and the
    // editor's own keys are left out. A date column's sample is the day the
    // starter was written (_sdDataViewSampleText()), so any Y-m-d date
    // reads alike: a starter saved on an earlier day still follows.
    function _sdDataViewRowsSig(parts) {
        var one = function (n) {
            if (!n) return null;
            var p = n.props || {};
            var text = /^[0-9]{4}-[0-9]{2}-[0-9]{2}$/.test(String(p.text || '')) ? '0000-00-00' : (p.text || '');
            return [n.type, p.tag || '', p.cssClass || '', text, JSON.stringify(p._bindings || {}), JSON.stringify(p._attrs || []),
                (n.children || []).map(one)];
        };
        return JSON.stringify([one(parts.head), parts.loop ? (parts.loop.children || []).map(one) : null]);
    }

    // A designed table's head row and loop row follow another table: when
    // they are as the starter wrote them for `prevCols` (null: the sample
    // columns), they are written again from `nextCols`. A row the person
    // changed is kept. Returns whether the rows were written. Pure; changes
    // `layout` in place.
    function _sdDataViewRowsFill(layout, prevCols, nextCols) {
        var parts = _sdDataViewRowsParts(layout);
        if (!parts.head || !parts.loop || !Array.isArray(nextCols) || !nextCols.length) return false;
        var was = _sdDataViewRowsParts(_sdDataViewRowsTree(prevCols));
        if (_sdDataViewRowsSig(parts) !== _sdDataViewRowsSig(was)) return false;
        var next = _sdDataViewRowsParts(_sdDataViewRowsTree(nextCols));
        parts.head.children = next.head.children;
        parts.loop.children = next.loop.children;
        return true;
    }

    // A Data cards or Data list starter's column parts follow another
    // table: in the main loop, the block whose children are just the parts
    // _sdLgDataColumnNodes() wrote for `prevCols` (null: the sample
    // columns), each with the sample, name and binding the starter gave it,
    // is written again from `nextCols`, the first as its lead part, the
    // others as its second. A table row is the table starter's
    // (_sdDataViewRowsFill()); a part whose words or binding the person
    // changed keeps them all, while changed classes carry over. Returns whether the parts were written. Pure; changes `layout` in
    // place.
    function _sdDataViewColumnsFill(layout, prevCols, nextCols) {
        var loop = _sdDataViewRowsParts(layout).loop;
        if (!loop || !Array.isArray(nextCols) || !nextCols.length) return false;
        var was = _sdDataViewRowsParts(_sdDataViewRowsTree(prevCols)).loop;
        var cells = (was && was.children && was.children[0] && was.children[0].children) || [];
        if (!cells.length) return false;
        var day = function (t) { t = String(t || ''); return /^[0-9]{4}-[0-9]{2}-[0-9]{2}$/.test(t) ? '0000-00-00' : t; };
        var same = function (n, cell) {
            var p = (n && n.props) || {}, c = cell.props || {};
            return n.type === 'semantic' && !(n.children || []).length && day(p.text) === day(c.text)
                && String(p.customName || '') === String(c.customName || '') && JSON.stringify(p._bindings || {}) === JSON.stringify(c._bindings || {})
                && !(p._attrs || []).length;
        };
        var holder = null;
        (function walk(n) {
            if (holder || !n || _sdListIsSourced(n)) return;
            var kids = n.children || [];
            var tag = String((n.props && n.props.tag) || '').toLowerCase();
            if (n !== loop && tag !== 'tr' && kids.length === cells.length && kids.every(function (k, i) { return same(k, cells[i]); })) { holder = n; return; }
            kids.forEach(walk);
        })(loop);
        if (!holder) return false;
        var spec = function (n) { return n ? { tag: n.props.tag, cssClass: n.props.cssClass || '' } : null; };
        var lead = spec(holder.children[0]), rest = spec(holder.children[1]) || { tag: 'p', cssClass: '' };
        holder.children = nextCols.slice(0, 12).map(function (c, i) {
            var s = (i === 0) ? lead : rest, id = String(c.id == null ? '' : c.id), type = String(c.type || '');
            var p = { tag: s.tag, cssClass: s.cssClass, text: _sdDataViewSampleText(type), customName: String(c.name || '') };
            if (/^[0-9]+$/.test(id)) p._bindings = { text: '__data_col_' + id };
            return createNode('semantic', p, []);
        });
        return true;
    }

    // Whether a layout holds the part a chart or a ready table is drawn in.
    function _sdDataViewHasPlace(layout) {
        return (function has(n) {
            if (!n) return false;
            if (n.props && n.props._bindings && n.props._bindings.section === 'data_view') return true;
            return (n.children || []).some(has);
        })(layout);
    }

    // Whether a layout is that part alone, empty: a chart chosen for it is a
    // new one, drawn as elements; a layout with more is the person's own and
    // its chart is opened from the part's panel.
    function _sdDataViewPlaceAlone(layout) {
        var kids = (layout && layout.children) || [];
        return kids.length === 1 && !(kids[0].children || []).length && _sdDataViewHasPlace(kids[0]);
    }

    // "Show as" changed: the layout follows when it cannot draw the new
    // choice. Designed rows need a main loop (the designed table starter
    // from the chosen columns, so a ready table's first look stays); a
    // chart needs its elements (a ready table's empty part takes them too),
    // a ready table its part; Only JSON draws no layout.
    // One undo step brings the layout and the choice back.
    function switchShow(sid, show) {
        var cached = sid ? K._sharedCache[sid] : null;
        if (!cached || ['chart', 'rows', 'table', 'json'].indexOf(show) === -1) return;
        if (!K._collab.mayEdit) { K._sdReadOnlyNudge(); return; }
        var cfg = {};
        try { cfg = JSON.parse(cached.system_region_config || '{}') || {}; } catch (e) { cfg = {}; }
        if ((cfg.show || 'chart') === show) return;
        var tree0 = cached.tree || K.createNode('root', {}, []);
        var next = null;
        if (show === 'rows' && !_sdDataViewRowsParts(tree0).loop) {
            next = _sdDataViewRowsTree(_sdDataViewStarterColumns(cfg, K._sdDataViewTableOf(cfg.table)));
        } else if (show === 'chart' && !K._sdDataViewHasChart(tree0) && (!_sdDataViewHasPlace(tree0) || _sdDataViewPlaceAlone(tree0))) {
            next = K._sdDataViewChartTree(cfg);
        } else if (show === 'table' && !_sdDataViewHasPlace(tree0)) {
            next = K._sdDataViewPlaceTree();
        }
        if (next) {
            K._sdDataViewTreeStep(sid, next, { show: cfg.show }, { show: show });
            K.sdToast(_sdT('The layout was replaced for this choice. Undo (Ctrl+Z) brings the previous one back.'), 'success');
        }
        K._sdDataViewWrite(sid, function (c) { c.show = show; });
    }

    // Another table chosen for designed rows: the head row and the loop
    // row the starter wrote follow its columns (_sdDataViewRowsFill()), or
    // a gallery starter's column parts (_sdDataViewColumnsFill()); a
    // row the person changed is kept. One undo step brings the layout and
    // the table back.
    function follow(sid, prevCfg, nextCfg) {
        var cached = sid ? K._sharedCache[sid] : null;
        if (!cached || !cached.tree || !nextCfg || nextCfg.show !== 'rows') return;
        prevCfg = prevCfg || {};
        var nextCols = _sdDataViewStarterColumns(nextCfg, K._sdDataViewTableOf(nextCfg.table));
        if (!nextCols) return;
        var prevCols = prevCfg.table ? _sdDataViewStarterColumns(prevCfg, K._sdDataViewTableOf(prevCfg.table)) : null;
        var copy = JSON.parse(JSON.stringify(cached.tree));
        if (!_sdDataViewRowsFill(copy, prevCols, nextCols) && !_sdDataViewColumnsFill(copy, prevCols, nextCols)) return;
        var before = {}, after = {};
        ['table', 'label', 'values', 'columns', 'where'].forEach(function (k) {
            before[k] = (prevCfg[k] === undefined) ? undefined : JSON.parse(JSON.stringify(prevCfg[k]));
            after[k] = (nextCfg[k] === undefined) ? undefined : JSON.parse(JSON.stringify(nextCfg[k]));
        });
        K._sdDataViewTreeStep(sid, copy, before, after);
        K.render();
    }

    // "Add to the row": a part bound to `col` (its id, name and type)
    // appended to the widget's main loop row. A table row gets a cell (a
    // number to the end, as the starter writes it) and the head row its
    // heading; any other row a part beside its last column part, written
    // as that one is, else a paragraph inside the row's innermost one
    // block, or in the loop itself. Returns whether a part was added. Pure; changes
    // `layout` in place.
    /* @pg-site-output */
    function _sdDataViewAddPart(layout, col) {
        var parts = _sdDataViewRowsParts(layout);
        if (!parts.loop || !col || !/^[0-9]+$/.test(String(col.id))) return false;
        var id = String(col.id), name = String(col.name || ''), type = String(col.type || '');
        var node = function (tag, props) {
            var p = { tag: tag };
            Object.keys(props).forEach(function (k) { p[k] = props[k]; });
            return createNode('semantic', p, []);
        };
        var kids = parts.loop.children || (parts.loop.children = []);
        var row = (kids.length === 1 && kids[0].type === 'semantic') ? kids[0] : null;
        var rowTag = row ? String((row.props && row.props.tag) || '').toLowerCase() : '';
        if (rowTag === 'tr') {
            var end = (['number', 'money', 'formula'].indexOf(type) !== -1) ? 'text-end' : '';
            (row.children || (row.children = [])).push(node('td', { cssClass: end, text: _sdDataViewSampleText(type), customName: name, _bindings: { text: '__data_col_' + id } }));
            if (parts.head) {
                (parts.head.children || (parts.head.children = [])).push(node('th', { cssClass: end, text: name, customName: _sdT('Column heading'),
                    _attrs: [{ name: 'scope', value: 'col' }], _bindings: { text: '__data_head_' + id } }));
            }
            return true;
        }
        // Beside the row's last part bound to a column, as it is written: a
        // card's or a list item's columns sit inside it (the Data cards and
        // Data list starters), not in its outer block.
        var last = null, lastIn = null;
        (function walk(n) {
            if (!n || _sdListIsSourced(n)) return;
            (n.children || []).forEach(function (c) {
                var b = c && c.props && c.props._bindings;
                if (b && /^__data_col_[0-9]+$/.test(String(b.text || ''))) { last = c; lastIn = n; }
                walk(c);
            });
        })(parts.loop);
        var text = _sdDataViewSampleText(type), bind = { text: '__data_col_' + id };
        if (last && lastIn) {
            var lastTag = String((last.props && last.props.tag) || '').toLowerCase();
            var copy = node(/^(h[1-6]|p|div|span|strong|small|em)$/.test(lastTag) ? lastTag : 'p', { cssClass: String((last.props && last.props.cssClass) || ''), text: text, customName: name, _bindings: bind });
            lastIn.children.splice(lastIn.children.indexOf(last) + 1, 0, copy);
            return true;
        }
        // Else inside the row's one block, down through the blocks that
        // only wrap one more (a column around a card around its body).
        var blocks = ['div', 'article', 'section', 'li', 'figure', 'aside'];
        var isBlock = function (n) { return !!n && n.type === 'semantic' && blocks.indexOf(String((n.props && n.props.tag) || '').toLowerCase()) !== -1; };
        var into = isBlock(row) ? row : parts.loop;
        while (into !== parts.loop && into.children && into.children.length === 1 && isBlock(into.children[0])) into = into.children[0];
        (into.children || (into.children = [])).push(node('p', { cssClass: '', text: text, customName: name, _bindings: bind }));
        return true;
    }

    // "Add to the row" for column `colId` of the widget's table, as one
    // undo step.
    function addColumn(sid, colId) {
        var cached = sid ? K._sharedCache[sid] : null;
        if (!cached || !cached.tree) return;
        if (!K._collab.mayEdit) { K._sdReadOnlyNudge(); return; }
        var cfg = {};
        try { cfg = JSON.parse(cached.system_region_config || '{}') || {}; } catch (e) { cfg = {}; }
        var table = K._sdDataViewTableOf(cfg.table), col = null;
        ((table && table.columns) || []).forEach(function (c) { if (String(c.id) === String(colId)) col = c; });
        if (!col) return;
        var copy = JSON.parse(JSON.stringify(cached.tree));
        if (!_sdDataViewAddPart(copy, col)) {
            K.sdToast(_sdT('This layout has no repeated row to add to.'), 'warning');
            return;
        }
        K._sdDataViewTreeStep(sid, copy, null, null);
        K.render();
        K.renderProperties();
    }

    return { switchShow: switchShow, follow: follow, addColumn: addColumn };
});
