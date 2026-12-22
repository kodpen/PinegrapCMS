/**
 * Pinegrap - Enterprise Website Platform
 *
 * The widget switch of the visual designer's Options panel
 * (window.PGWidgetSwitch): which system widget's layout an element lies in,
 * which placement of the widget the open page shows, and how long the part
 * is remembered while the widget's own options are shown. Pure: it reads the
 * trees it is handed and touches no element and no editor state.
 *
 * - widgetOf(): the shared component whose layout holds the element, when
 *   that component is a system widget. The layout's root is not a part. The
 *   element is looked for as the object it is: a page and a widget may hold
 *   the same id.
 * - placement(): the shared_ref that shows a component on the page: one on
 *   the page's own tree first, else the first one inside a component placed
 *   on the page (a widget in the header). With a path, the placement that
 *   path names comes before both.
 * - nearest(): of elements drawn from one node, one per copy of its widget,
 *   the one in the copy meant.
 *
 * A path says which copy: the placements around an element, the outermost
 * first, each { id, sid }. Copies of a widget draw one layout, so only the
 * placements around them tell their elements apart.
 *
 * - keep(): the memory of a part: { sid, page, part, place, tab, top }, ids
 *   and not objects, as an Undo step puts new objects in their place.
 * - holds(): whether that memory still counts: the widget's placement is the
 *   one element selected, on the same page, and both it and the part exist.
 * - section(): the id of the section a kind of widget opens on; '' opens the
 *   panel at its top.
 *
 * Nothing runs at load but the definition of window.PGWidgetSwitch. It is a
 * source of the designer's bundle, before the core (pg_js_bundles()).
 * tests/designer_widget_switch_test.php runs it in Node.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    // The section a widget's side opens on, by the widget's kind.
    var SECTIONS = {
        comments: 'sd-cmt-settings',
        custom_form: 'sd-sw-cf-source'
    };

    function kids(node) {
        return (node && Array.isArray(node.children)) ? node.children : [];
    }

    // Whether `node` lies below `root` (the root itself does not).
    function below(node, root) {
        return kids(root).some(function (c) { return c === node || below(node, c); });
    }

    function sidOf(ref) {
        return (ref && ref.type === 'shared_ref' && ref.props) ? (parseInt(ref.props.sharedId, 10) || 0) : 0;
    }

    // `shared`: component id => { tree, system_region_config }. 0 for an
    // element of the page itself, of an ordinary component, or none.
    function widgetOf(node, shared) {
        if (!node) return 0;
        var keys = Object.keys(shared || {});
        for (var i = 0; i < keys.length; i++) {
            var c = shared[keys[i]];
            if (c && c.tree && below(node, c.tree)) return c.system_region_config ? (parseInt(keys[i], 10) || 0) : 0;
        }
        return 0;
    }

    // Trees of components only other pages show are not walked. Null when
    // the page does not show `sid`. `path` (or null): the copy meant.
    function placement(page, sid, shared, path) {
        var direct = null, nested = null, meant = null, seen = {};
        var at = -1;
        (path || []).forEach(function (p, i) { if (p.sid === sid) at = i; });
        (function walk(n, inShared) {
            if (!n || meant || (direct && at < 0)) return;
            if (n.type === 'shared_ref') {
                var s = sidOf(n);
                if (s === sid) {
                    if (at >= 0 && n._id === path[at].id && inShared === (at > 0)) { meant = n; return; }
                    if (inShared) nested = nested || n;
                    else direct = direct || n;
                    return;
                }
                var c = (shared || {})[s];
                if (s && !seen[s] && c && c.tree) {
                    seen[s] = true;
                    walk(c.tree, true);
                }
                return;
            }
            kids(n).forEach(function (k) { walk(k, inShared); });
        })(page, false);
        return meant || direct || nested;
    }

    // The index of the path that shares the most placements with `path`,
    // from the outermost on; the first one on a tie and without a path, -1
    // when there is none.
    function nearest(paths, path) {
        var best = -1, most = -1;
        (paths || []).forEach(function (p, i) {
            var k = 0;
            while (path && k < p.length && k < path.length && p[k].id === path[k].id && p[k].sid === path[k].sid) k++;
            if (k > most) { most = k; best = i; }
        });
        return best;
    }

    // `at`: { tab, top }, where the part's panel was left; a part whose
    // panel was not on screen starts at the top of Content.
    function keep(sid, page, part, place, at) {
        if (!sid || !part || !place) return null;
        return { sid: sid, page: page, part: part._id, place: place._id, tab: (at && at.tab) || 'content', top: (at && at.top) || 0 };
    }

    // `now`: { page, selected, several, place, part }: the open page's key,
    // the selected element, whether several are selected, and the elements
    // the kept ids name now (null once deleted).
    function holds(memo, now) {
        return !!(memo && now && now.selected && !now.several && now.place && now.part &&
            now.page === memo.page && now.selected._id === memo.place && sidOf(now.selected) === memo.sid);
    }

    function section(kind) {
        return Object.prototype.hasOwnProperty.call(SECTIONS, kind) ? SECTIONS[kind] : '';
    }

    window.PGWidgetSwitch = {
        widgetOf: widgetOf,
        placement: placement,
        nearest: nearest,
        keep: keep,
        holds: holds,
        section: section
    };
})();
