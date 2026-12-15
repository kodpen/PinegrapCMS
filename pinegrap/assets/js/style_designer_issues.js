/**
 * Pinegrap - Enterprise Website Platform
 *
 * Visual Page Editor - the "Check for issues" window part: what the
 * design's existing checks find on every page, in one window. On the left
 * the groups with their counts (Accessibility and HTML, Links, Search
 * engines, Before publishing), on the right the chosen group's findings
 * as rows: a severity mark, the sentence, the page and the element's
 * name, "Show" (the window closes, the page opens and the element is
 * selected). Each page is checked by the Publish check (the publishcheck
 * part: the canvas audit, the links' map read, the server's render for
 * search engines, accessibility and weight, the starters' samples), whose
 * answer is kept per page until the page changes; nothing is run twice or
 * reworded. "Check again" forgets the kept answers. Opened from the
 * Studio's top bar beside Publish and from the command list; the core runs
 * this file the first time the window is asked for (_sdPartLoad(),
 * pg_designer_parts()). The groups and their order: PgDesignIssues
 * (pg_design_issues.js).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */
StyleDesigner.definePart('issues', function (K) {
    'use strict';

    var _sdT = K._sdT;
    var esc = K.esc;
    var I = window.PgDesignIssues;

    var ICONS = { html: 'bi-universal-access', links: 'bi-link-45deg', seo: 'bi-search', publish: 'bi-rocket-takeoff' };

    // el: the dialog; run: the number of the check under way (an older
    // answer arriving after "Check again" is dropped); sum: the gathered
    // findings, null while checking; group: the group shown.
    var state = { el: null, run: 0, sum: null, group: '', waiting: 0 };

    function _isName(g) {
        return { html: _sdT('Accessibility and HTML'), links: _sdT('Links'), seo: _sdT('Search engines'), publish: _sdT('Before publishing') }[g] || g;
    }

    function _isPages() {
        K._pgTabsPersistActive();
        return (K.pages || []).filter(function (p) { return p && K._pgTreeOf(p); }).map(function (p) {
            return { key: p.key, name: p.page_name || _sdT('New Page') };
        });
    }

    // Every page checked, then the findings gathered. A page whose check
    // could not run is named apart.
    function _isCheck() {
        var run = ++state.run;
        var pages = _isPages();
        var got = {};
        state.sum = null;
        state.waiting = pages.length;
        _isDraw();
        if (!pages.length) { state.sum = I.gather([]); _isDraw(); return; }
        var settle = function () {
            if (run !== state.run || !state.el) return;
            var sum = null;
            Promise.all(pages.map(function (p) {
                return got[p.key] === 'failed' ? null : K._sdPartCall('publishcheck', 'state', [p.key]);
            })).then(function (states) {
                sum = I.gather(pages.map(function (p, i) {
                    var st = states[i];
                    return { key: p.key, name: p.name, found: (st && st.sum && st.sum.state !== 'failed') ? st.shown : null };
                }));
                // Each row's words: the Publish check's own sentence, the
                // element's names and the how-to line.
                return Promise.all(sum.rows.map(function (r) {
                    return K._sdPartCall('publishcheck', 'words', [r.key, r.finding]).then(null, function () { return null; });
                }));
            }).then(function (words) {
                if (run !== state.run || !state.el) return;
                sum.rows.forEach(function (r, i) { r.words = words[i] || { text: String(r.finding.text || ''), path: [], how: '' }; });
                state.sum = sum;
                state.group = I.pick(sum, state.group);
                _isDraw();
            }, _isFailed);
        };
        K._sdPartCall('publishcheck', 'check', [pages.map(function (p) { return p.key; }), function (key, sum) {
            if (run !== state.run) return;
            if (Object.prototype.hasOwnProperty.call(got, key)) return;
            got[key] = (sum && sum.state === 'failed') ? 'failed' : 'done';
            state.waiting--;
            if (state.waiting <= 0) settle();
            else _isDraw();
        }]).catch(_isFailed);
    }

    function _isFailed() {
        if (!state.el) return;
        state.sum = false;
        _isDraw();
    }

    function _isState(icon, head, text, spin) {
        return '<div class="sd-is-state">' +
            (spin ? '<span class="spinner-border sd-is-state-icon" role="status" aria-hidden="true"></span>'
                  : '<span class="bi ' + icon + ' sd-is-state-icon" aria-hidden="true"></span>') +
            '<p class="sd-is-state-head">' + esc(head) + '</p>' +
            (text ? '<p class="sd-is-muted">' + esc(text) + '</p>' : '') + '</div>';
    }

    function _isNav(sum) {
        return '<nav class="sd-is-nav" aria-label="' + esc(_sdT('Groups')) + '">' + I.groups().map(function (g) {
            var n = sum.counts[g] || 0;
            var on = g === state.group;
            return '<button type="button" class="sd-is-group' + (on ? ' is-on' : '') + '" data-is-group="' + g + '" aria-pressed="' + (on ? 'true' : 'false') + '">' +
                '<span class="bi ' + ICONS[g] + '" aria-hidden="true"></span>' +
                '<span class="sd-is-group-name">' + esc(_isName(g)) + '</span>' +
                '<span class="sd-is-count' + (n ? '' : ' is-none') + '">' + n + '</span></button>';
        }).join('') + '</nav>';
    }

    // One finding: the severity mark, the sentence, the page and the
    // element's names, how to put it right, "Show".
    function _isRow(r, i) {
        var w = r.words;
        var block = r.level === 'block';
        var where = r.page + (w.path.length ? ' › ' + w.path.join(' › ') : (r.finding.node ? '' : ' · ' + _sdT('Page settings')));
        return '<li class="sd-is-row' + (block ? ' is-block' : '') + '">' +
            '<span class="sd-is-mark" title="' + esc(block ? _sdT('Blocks publishing') : _sdT('To look at')) + '">' +
                '<span class="bi ' + (block ? 'bi-x-octagon-fill' : 'bi-exclamation-triangle-fill') + '" aria-hidden="true"></span>' +
                '<span class="visually-hidden">' + esc(block ? _sdT('Blocks publishing') : _sdT('To look at')) + '</span></span>' +
            '<div class="sd-is-main"><p class="sd-is-text">' + esc(w.text) + '</p>' +
                '<p class="sd-is-where">' + esc(where) + '</p>' +
                (w.how ? '<p class="sd-is-how">' + esc(w.how) + '</p>' : '') + '</div>' +
            '<button type="button" class="btn btn-sm btn-outline theme-secondary sd-is-show" data-is-show="' + i + '">' + esc(_sdT('Show')) + '</button></li>';
    }

    function _isDraw() {
        var d = state.el;
        if (!d) return;
        var body = '';
        var sub = '';
        var close = '<button type="button" class="btn btn-sm btn-outline theme-secondary" data-bs-dismiss="dialog">' + esc(_sdT('Close')) + '</button>';
        var again = '<button type="button" class="btn btn-sm btn-outline theme-secondary" data-is="again"' + (state.sum === null ? ' disabled' : '') + '>' +
            '<span class="bi bi-arrow-clockwise me-1" aria-hidden="true"></span>' + esc(_sdT('Check again')) + '</button>';
        state.rows = [];
        if (state.sum === null) {
            body = _isState('', state.waiting > 1 ? _sdT('Checking {var} pages…', String(state.waiting)) : _sdT('Checking the design…'),
                _sdT('Each page is checked as the Publish check does it.'), true);
        } else if (state.sum === false) {
            body = _isState('bi-exclamation-triangle', _sdT('The check could not run'), _sdT('Check the connection and try again.'));
        } else {
            var sum = state.sum;
            sub = sum.total ? _sdT('{var:1} found on {var:2} pages', [String(sum.total), String(sum.checked)]) : '';
            var notes = '';
            if (sum.unchecked.length) {
                notes += '<p class="sd-is-note"><span class="bi bi-info-circle" aria-hidden="true"></span>' +
                    esc(_sdT('Could not be checked: {var}.', sum.unchecked.join(', '))) + '</p>';
            }
            if (!sum.total && !notes && !I.groups().some(function (g) { return sum.failed[g].length; })) {
                body = _isState('bi-check2-circle', _sdT('Nothing was found'), _sdT('No check found an issue on the pages of this design.'));
            } else {
                var rows = I.inGroup(sum, state.group);
                state.rows = rows;
                var list = '';
                if (sum.failed[state.group].length) {
                    list += '<p class="sd-is-note"><span class="bi bi-info-circle" aria-hidden="true"></span>' +
                        esc(_sdT('This check could not run on: {var}.', sum.failed[state.group].join(', '))) + '</p>';
                }
                list += rows.length ? '<ul class="sd-is-rows">' + rows.map(_isRow).join('') + '</ul>'
                    : _isState('bi-check2-circle', _sdT('Nothing was found in this group'), '');
                body = notes + '<div class="sd-is-split">' + _isNav(sum) +
                    '<section class="sd-is-list" aria-label="' + esc(_isName(state.group)) + '">' + list + '</section></div>';
            }
        }
        d.querySelector('.sd-is-sub').textContent = sub;
        d.querySelector('.sd-is-body').innerHTML = body;
        d.querySelector('.sd-is-foot').innerHTML = '<span class="me-auto"></span>' + again + close;
    }

    function _isClick(e) {
        var t = e.target.closest ? e.target.closest('[data-is-group],[data-is-show],[data-is]') : null;
        if (!t || !state.el || !state.el.contains(t)) return;
        if (t.hasAttribute('data-is-group')) {
            state.group = t.getAttribute('data-is-group');
            _isDraw();
            var on = state.el.querySelector('[data-is-group="' + state.group + '"]');
            if (on) on.focus();
            return;
        }
        if (t.hasAttribute('data-is-show')) {
            var r = (state.rows || [])[parseInt(t.getAttribute('data-is-show'), 10)];
            if (!r) return;
            Promise.resolve(pgUI.dialog.hide(state.el)).then(function () {
                K._sdPartCall('publishcheck', 'go', [r.key, r.finding]).catch(K._sdPartFailed);
            });
            return;
        }
        if (t.getAttribute('data-is') === 'again') {
            K._sdPartCall('publishcheck', 'forget', [_isPages().map(function (p) { return p.key; })]).then(_isCheck, _isFailed);
        }
    }

    function _isBuild() {
        var d = document.createElement('dialog');
        d.className = 'dialog dialog-lg pg-dialog-centered sd-chrome-dialog sd-is-dialog';
        d.setAttribute('data-bs-theme', 'dark');
        d.tabIndex = -1;
        d.setAttribute('aria-labelledby', 'sd-is-title');
        d.innerHTML =
            '<div class="dialog-header py-3">' +
                '<h6 class="dialog-title mb-0" id="sd-is-title"><span class="bi bi-clipboard-check me-3" aria-hidden="true"></span>' + esc(_sdT('Check for issues')) + '<span class="sd-is-sub"></span></h6>' +
                '<button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="' + esc(_sdT('Close')) + '"></button>' +
            '</div>' +
            '<div class="dialog-body sd-is-body" aria-live="polite"></div>' +
            '<div class="dialog-footer sd-is-foot"></div>';
        document.body.appendChild(d);
        d.addEventListener('click', _isClick);
        return d;
    }

    // Opens the window and checks every page of the design.
    function open() {
        if (state.el || !window.pgUI || !I) return;
        state.el = _isBuild();
        state.group = '';
        pgUI.dialog.on(state.el, 'hidden', function () {
            if (state.el) state.el.remove();
            state.el = null;
            state.sum = null;
            state.rows = [];
            state.run++;
        });
        pgUI.dialog.show(state.el);
        _isCheck();
    }

    return { open: open };
});
