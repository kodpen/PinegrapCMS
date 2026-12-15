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
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
var PgDesignIssues = (function () {
    'use strict';

    var GROUPS = ['html', 'links', 'seo', 'publish'];

    // The Publish check's group => the window's group; any other goes to
    // "Before publishing".
    var FROM = { a11y: 'html', links: 'links', seo: 'seo', weight: 'publish', content: 'publish' };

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

    return { groups: groups, groupOf: groupOf, gather: gather, pick: pick, inGroup: inGroup };
})();
