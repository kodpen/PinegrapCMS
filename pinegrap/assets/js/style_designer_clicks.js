/**
 * Pinegrap - Enterprise Website Platform
 *
 * Visual Page Editor - the clicks part: the "Clicks" layer over the canvas.
 * Each link and button of the page on the canvas is named by the same four
 * parts the visitors' script names a click by (assets/js/pg_clicks.src.js:
 * the part of the page, link or button, the address and the label, folded
 * as pg_page_clicks_fold_url() and pg_page_clicks_fold_label() fold them)
 * and matched to the elements counted for the page over the period:
 * a badge with its share of the page's views, lines at the tenths of the
 * page's height with the share of views reaching each, a device choice and
 * the last 30 or 7 days. On a page that shows records (an article, a
 * product) the person picks one and the figures are that record's alone.
 * The elements counted for the page that the canvas does not hold are
 * listed beside it, never dropped. Where visitors got stuck (rage clicks,
 * dead clicks, forms left; includes/fn/page_trouble.php) is listed too, and
 * marked on the pictures, headings, links and buttons of the canvas. While the site's "Clicks and scrolling"
 * switch is off the layer says what would be kept and what never is, and
 * offers whoever may change Features the button that turns it on (the
 * Visitors section's form post, visitors_clicks_switch.php, which saves
 * through pg_page_clicks_switch_save()). The figures count every variant
 * of an experiment together. Nothing is kept about a visitor.
 *
 * Not needed to open a page: the editor runs this file the first time the
 * layer is asked for (_sdPartLoad(), pg_designer_parts()). It reaches the
 * editor only through the kit (_sdPartKit()) and the host handed to open()
 * (the element beside the canvas the panel is drawn in).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */
StyleDesigner.definePart('clicks', function (K) {
    'use strict';

    var _sdT = K._sdT;
    var esc = K.esc;

    var LABEL = 60;
    var URL_MOST = 255;
    var DEVICES = ['', 'desktop', 'mobile', 'tablet'];

    // The twins of the visitors' script's maps (pg_clicks.src.js).
    var MESSAGING_SCHEMES = {
        mailto: 'mailto:', tel: 'tel:', sms: 'sms:', smsto: 'sms:', mms: 'sms:',
        callto: 'tel:', facetime: 'facetime:', 'facetime-audio': 'facetime:',
        whatsapp: 'whatsapp:', tg: 'telegram:', viber: 'viber:', skype: 'skype:',
        sgnl: 'signal:', 'fb-messenger': 'messenger:', line: 'line:', msteams: 'teams:'
    };

    var MESSAGING_HOSTS = {
        'wa.me': 'whatsapp:', 'api.whatsapp.com': 'whatsapp:', 'web.whatsapp.com': 'whatsapp:',
        'chat.whatsapp.com': 'whatsapp:', 'whatsapp.com': 'whatsapp:', 'www.whatsapp.com': 'whatsapp:',
        't.me': 'telegram:', 'telegram.me': 'telegram:', 'm.me': 'messenger:',
        'signal.me': 'signal:', 'line.me': 'line:', 'invite.viber.com': 'viber:'
    };

    var LANDMARKS = { header: 'header', nav: 'nav', main: 'main', footer: 'footer', aside: 'aside' };
    var ROLES = { banner: 'header', navigation: 'nav', main: 'main', contentinfo: 'footer', complementary: 'aside' };

    // What the visitors' script counts as a link or a button.
    var CLICKABLE = 'a[href], button, [role="button"], [role="link"], input[type="submit"], input[type="button"], input[type="image"]';

    function has(object, key) {
        return Object.prototype.hasOwnProperty.call(object, key);
    }

    // A text cut to a number of characters (code points, as mb_substr()).
    function cut(text, length) {
        return Array.from ? Array.from(text).slice(0, length).join('') : text.slice(0, length);
    }

    // A path part that looks like a code (pg_page_clicks_code_like()),
    // judged as the word it encodes; one that does not decode as it stands.
    function codeLike(part) {
        var text = part;

        if (part.indexOf('%') >= 0) {
            try {
                text = decodeURIComponent(part);
            } catch (e) {
                text = part;
            }
        }

        var length = Array.from ? Array.from(text).length : text.length;

        return (length > 16) && (text.indexOf('-') < 0) && /[A-Za-z]/.test(text) && /[0-9]/.test(text);
    }

    // The twin of pg_page_clicks_fold_url() and the script's foldUrl().
    function foldUrl(url, siteHost) {
        if (typeof url !== 'string') {
            return '';
        }

        url = url.replace(/[\x00-\x20\x7F]+/g, '');

        var scheme = /^([a-z][a-z0-9+.\-]*):/i.exec(url);

        if (scheme) {
            var kind = scheme[1].toLowerCase();

            if (has(MESSAGING_SCHEMES, kind)) {
                return MESSAGING_SCHEMES[kind];
            }

            if ((kind !== 'http') && (kind !== 'https')) {
                return '';
            }
        } else if ((url.slice(0, 2) !== '//') && (url.charAt(0) !== '/')) {
            return '';
        }

        url = url.replace(/[?#][\s\S]*$/, '');

        var host = '';
        var path = url;
        var full = /^(?:[a-z][a-z0-9+.\-]*:)?\/\/([^\/]*)([\s\S]*)$/i.exec(url);

        if (full) {
            host = full[1].replace(/^[^@]*@|:\d+$/g, '').toLowerCase();
            path = full[2];

            if (host === '') {
                return '';
            }

            if (has(MESSAGING_HOSTS, host)) {
                return MESSAGING_HOSTS[host];
            }

            if (host === String(siteHost || '').toLowerCase()) {
                host = '';
            }
        }

        path = path.split('/').map(function (part) {
            return codeLike(part) ? '*' : part;
        }).join('/');

        return cut((host === '') ? ((path === '') ? '/' : path) : '//' + host + path, URL_MOST);
    }

    // The twin of pg_page_clicks_fold_label() and the script's foldLabel().
    function foldLabel(label) {
        if (typeof label !== 'string') {
            return '';
        }

        label = label.replace(/[\x00-\x08\x0E-\x1F\x7F]+/g, '').replace(/\s+/g, ' ').trim();

        if (/[^\s@]+@[^\s@]+\.[^\s@]+/.test(label) || /[0-9]{7,}/.test(label)) {
            return '';
        }

        return cut(label, LABEL).trim();
    }

    function tagOf(el) {
        return (el && el.tagName) ? String(el.tagName).toLowerCase() : '';
    }

    function attr(el, key) {
        return (el && el.getAttribute) ? (el.getAttribute(key) || '') : '';
    }

    // Whether an element sits in the panel bar or the cookie notice, which
    // the script leaves out.
    function leftOut(el) {
        for (var node = el; node && node.tagName; node = node.parentElement) {
            var id = attr(node, 'id');

            if ((id === 'software_toolbar') || (id === 'pg-cc')) {
                return true;
            }
        }

        return false;
    }

    // The part of the page an element sits in, by its nearest landmark.
    function areaOf(el) {
        for (var node = el; node && node.tagName; node = node.parentElement) {
            var role = attr(node, 'role').toLowerCase();

            if (has(ROLES, role)) {
                return ROLES[role];
            }

            var tag = tagOf(node);

            if (has(LANDMARKS, tag)) {
                return LANDMARKS[tag];
            }
        }

        return 'page';
    }

    // The visible text, else aria-label, else a picture's alt; a submit
    // input's own value.
    function labelOf(el) {
        var tag = tagOf(el);
        var text = '';

        if (tag === 'input') {
            text = (attr(el, 'type').toLowerCase() === 'image') ? attr(el, 'alt') : attr(el, 'value');
        } else {
            text = String(((el.innerText !== undefined) ? el.innerText : el.textContent) || '');
        }

        if (text.replace(/\s+/g, '') === '') {
            text = attr(el, 'aria-label');
        }

        if ((text.replace(/\s+/g, '') === '') && el.querySelector) {
            var picture = el.querySelector('img[alt]');
            text = picture ? attr(picture, 'alt') : '';
        }

        return text;
    }

    // A link's address as the live page's browser resolves it: against the
    // page's own address, since the canvas is not served from it.
    function addressOf(el, base) {
        return resolve(attr(el, 'href'), base);
    }

    function resolve(raw, base) {
        try {
            return base ? String(new URL(raw, base).href) : raw;
        } catch (e) {
            return raw;
        }
    }

    // The four parts of a link or button of the canvas, as the visitors'
    // script names it when clicked (its name()), or null.
    function nameOf(el, siteHost, base) {
        if (!el || leftOut(el)) {
            return null;
        }

        var role = ((tagOf(el) === 'a') || (attr(el, 'role').toLowerCase() === 'link')) ? 'link' : 'button';
        var url = (role === 'link') ? foldUrl(addressOf(el, base), siteHost) : '';
        var label = foldLabel(labelOf(el));

        if ((url === '') && (label === '')) {
            return null;
        }

        return [areaOf(el), role, url, label];
    }

    function keyOf(parts) {
        return parts.join('\n');
    }

    // Pictures and headings, which the script counts a dead click on.
    var STILL = 'img, h1, h2, h3, h4, h5, h6';

    // The canvas elements visitors got stuck at, each with its row: a link
    // or button by its name, a picture by its address and alt, a heading by
    // its words, as the script's still() names them. A text and a form's
    // field are in the list alone.
    function stuckAt(nodes, rows, siteHost, base) {
        var out = [];

        (nodes || []).forEach(function (el) {
            var tag = tagOf(el);
            var parts = null;

            if (leftOut(el)) {
                return;
            }

            if (tag === 'img') {
                parts = [areaOf(el), 'image', foldUrl(resolve(attr(el, 'src'), base), siteHost), foldLabel(attr(el, 'alt'))];
            } else if (/^h[1-6]$/.test(tag)) {
                parts = [areaOf(el), 'title', '', foldLabel(labelOf(el))];
            } else {
                parts = nameOf(el, siteHost, base);
            }

            if (!parts || (!parts[2] && !parts[3])) {
                return;
            }

            (rows || []).forEach(function (entry) {
                if (keyOf(parts) === keyOf([String(entry.area), String(entry.role), String(entry.url), String(entry.label)])) {
                    out.push({ el: el, row: entry });
                }
            });
        });

        return out;
    }

    // The canvas' links and buttons paired with the counted elements by
    // their four parts (the server keeps them by binary comparison, so the
    // match is exact): found lists each canvas element with its row (a row
    // can badge several), missing the rows no canvas element holds, in the
    // report's order (most clicked first).
    function match(nodes, elements, siteHost, base) {
        var rows = {};
        var used = {};
        var found = [];

        (elements || []).forEach(function (entry) {
            rows[keyOf([String(entry.area), String(entry.role), String(entry.url), String(entry.label)])] = entry;
        });

        (nodes || []).forEach(function (el) {
            var parts = nameOf(el, siteHost, base);
            var key = parts ? keyOf(parts) : '';

            if (parts && has(rows, key)) {
                used[key] = true;
                found.push({ el: el, row: rows[key] });
            }
        });

        var missing = (elements || []).filter(function (entry) {
            return !has(used, keyOf([String(entry.area), String(entry.role), String(entry.url), String(entry.label)]));
        });

        return { found: found, missing: missing };
    }

    // A share (0-1) as a percent with one decimal, as the Visitors section.
    function pct(share) {
        if ((share === null) || (share === undefined) || isNaN(share)) {
            return '–';
        }

        var value = Math.round(Number(share) * 1000) / 10;

        return _sdT('{var:1}%', (value % 1 === 0) ? String(value) : value.toFixed(1));
    }

    // The lines at the tenths of a page's height: where each sits (px from
    // the top) and the share of views that reached it. Tenths without a
    // share are left out; tenth 0 (every view) has no line.
    function lines(reach, height) {
        var out = [];

        (reach || []).forEach(function (r) {
            var tenth = parseInt(r && r.tenth, 10);

            if (!(tenth >= 1 && tenth <= 10) || (r.share === null) || (r.share === undefined)) {
                return;
            }

            out.push({ tenth: tenth, top: Math.max(0, Math.round(height * tenth / 10) - 1), share: r.share, text: pct(r.share) });
        });

        return out;
    }

    // A device the choice may hold; anything else is all devices.
    function deviceOf(value) {
        return (DEVICES.indexOf(String(value || '')) > 0) ? String(value) : '';
    }

    // What the designer's read of the figures is asked for one page: over
    // the last 30 days unless 7 are asked, for one device or all, for one
    // record ("form.55") or all; null for a page not saved.
    function ask(pageId, device, days, record) {
        if (!(pageId > 0)) {
            return null;
        }

        var asked = { page_id: pageId };
        var d = deviceOf(device);

        if (d) {
            asked.device = d;
        }

        if (days === 7) {
            asked.days = 7;
        }

        if (record) {
            asked.record = String(record);
        }

        return asked;
    }

    var AREAS = null;

    function areaName(area) {
        if (!AREAS) {
            AREAS = { header: _sdT('Header'), nav: _sdT('Navigation'), main: _sdT('Main content'), footer: _sdT('Footer'), aside: _sdT('Side column'), page: _sdT('Page') };
        }

        return has(AREAS, area) ? AREAS[area] : _sdT('Page');
    }

    // The layer while the switch is off: what would be kept, what never
    // is, and the button for whoever may change Features (others are told
    // who can). HTML.
    function empty(may) {
        return '<div class="sd-clicks-off">'
            + '<p class="small mb-3">' + esc(_sdT('When it is on, the site counts which links and buttons visitors click on each page, how far down they scroll and where they get stuck (rage clicks, dead clicks and forms left unsent), per page, day and device.')) + '</p>'
            + '<p class="small mb-5">' + esc(_sdT('No cookie, no identifier and nothing about a visitor is kept; signed-in members and visitors who refused statistics are never counted.')) + '</p>'
            + (may
                ? '<button type="button" class="btn btn-sm btn-solid theme-primary" data-sd-clicks-on><i class="bi bi-toggle-on me-1" aria-hidden="true"></i>' + esc(_sdT('Turn on')) + '</button>'
                : '<p class="small sd-clicks-quiet mb-0">' + esc(_sdT('A manager can turn it on in Site Settings, Features.')) + '</p>')
            + '</div>';
    }

    // The counted elements the canvas does not hold, beside it: the label
    // (else the address) as text, the part and kind as a quiet line, the
    // share. HTML; visitors' words only through esc().
    function list(missing, other) {
        var html = '';

        if (missing && missing.length) {
            html += '<h6 class="small fw-semibold mt-5 mb-1">' + esc(_sdT('Counted, not on this canvas')) + '</h6>'
                + '<p class="small sd-clicks-quiet mb-1">' + esc(_sdT('Visitors clicked these on the page. No part of the canvas has the same address and words now.')) + '</p>'
                + '<ul class="list-unstyled small mb-0 sd-clicks-missing">';

            missing.forEach(function (entry) {
                var first = String(entry.label || '') || String(entry.url || '') || ((entry.role === 'button') ? _sdT('Button') : _sdT('Link'));
                var second = areaName(String(entry.area)) + ' · ' + ((entry.role === 'button') ? _sdT('Button') : _sdT('Link'))
                    + ((entry.label && entry.url) ? ' · ' + String(entry.url) : '');

                html += '<li class="d-flex justify-content-between gap-3 py-1 border-bottom">'
                    + '<span class="text-break"><span class="d-block">' + esc(first) + '</span>'
                    + '<span class="d-block sd-clicks-quiet">' + esc(second) + '</span></span>'
                    + '<span class="text-nowrap">' + esc(pct(entry.share)) + '</span></li>';
            });

            html += '</ul>';
        }

        if (other > 0) {
            html += '<p class="small sd-clicks-quiet mt-3 mb-0">' + esc(_sdT('Other elements: {var:1} clicks', String(other))) + '</p>';
        }

        return html;
    }

    function kindName(kind) {
        return (kind === 'rage') ? _sdT('Rage click') : ((kind === 'left') ? _sdT('Form left') : _sdT('Dead click'));
    }

    function roleName(role) {
        var names = { link: _sdT('Link'), button: _sdT('Button'), image: _sdT('Picture'), title: _sdT('Heading'), field: _sdT('Field') };

        return has(names, role) ? names[role] : _sdT('Text');
    }

    // Where visitors got stuck, beside the canvas: the element, with what
    // happened, the part and what it is as a quiet line, its share of the
    // views. A row that would be marked on the canvas and is not among the
    // placed ones says so; a text and a field are never marked. HTML;
    // visitors' words only through esc().
    function stuckList(rows, placed) {
        if (!rows || !rows.length) {
            return '';
        }

        return '<h6 class="small fw-semibold mt-5 mb-1">' + esc(_sdT('Where visitors get stuck')) + '</h6>'
            + '<ul class="list-unstyled small mb-0 sd-clicks-missing">'
            + rows.map(function (entry) {
                var role = roleName(String(entry.role));
                var first = String(entry.label || '') || String(entry.url || '') || role;
                var second = [kindName(entry.kind), areaName(String(entry.area)), role, String(entry.url || '')].filter(function (part) {
                    return part && (part !== first);
                }).join(' · ');

                if (placed && (['link', 'button', 'image', 'title'].indexOf(String(entry.role)) >= 0) && (placed.indexOf(entry) < 0)) {
                    second += ' · ' + _sdT('not on the canvas now');
                }

                return '<li class="d-flex justify-content-between gap-3 py-1 border-bottom">'
                    + '<span class="text-break"><span class="d-block">' + esc(first) + '</span>'
                    + '<span class="d-block sd-clicks-quiet">' + esc(second) + '</span></span>'
                    + '<span class="text-nowrap">' + esc(pct(entry.share)) + '</span></li>';
            }).join('') + '</ul>';
    }

    // ── The layer on the canvas ─────────────────────────────────────────

    // The editor's own settings for the layer (sdDesign.clicks, handed by
    // the designer screen): visitors (may open Visitors), features (may
    // change Features), on, ready, turnOn.
    function settings() {
        var d = K.design;

        return (d && d.clicks && typeof d.clicks === 'object') ? d.clicks : {};
    }

    function activePage() {
        var pages = K.pages || [];

        for (var i = 0; i < pages.length; i++) {
            if (pages[i] && pages[i].key === K.activeKey) {
                return pages[i];
            }
        }

        return null;
    }

    function siteHost() {
        return String((window.location && window.location.host) || '').replace(/:\d+$/, '');
    }

    // The page's own address, which links on it are resolved against.
    function pageBase(page) {
        var origin = (window.location && window.location.origin) ? window.location.origin : '';
        var path = (window.OUTPUT_PATH || '/') + ((page && page.page_name) ? encodeURI(String(page.page_name)) : '');

        return origin ? origin + path : '';
    }

    var H = null;
    // page is the tab the record belongs to: another tab starts at all of
    // its records. offered: the page has counted records. lost: the asked
    // record could not be shown.
    var state = { device: '', days: 30, report: null, seq: 0, page: null, record: '', name: '', offered: false, lost: false, since: '' };
    // The record choice's list, asked when it opens and as the person types.
    var menu = { open: false, q: '', rows: null, more: false, failed: false, at: 0, seq: 0, soon: 0 };
    // True while the panel is drawn again: focus leaves the old markup then,
    // which is not the person leaving the list.
    var drawing = false;

    function clearCanvas() {
        var doc = K.canvasDoc;
        var old = doc && doc.getElementById ? doc.getElementById('sd-clicks-layer') : null;

        if (old && old.parentNode) {
            old.parentNode.removeChild(old);
        }
    }

    // Badges and tenth lines in one layer over the canvas' page, which
    // takes no pointer, so the canvas is edited as before.
    function drawCanvas() {
        clearCanvas();

        var doc = K.canvasDoc;
        var page = state.report;

        if (!doc || !doc.body || !page) {
            return { found: [], missing: page ? page.elements || [] : [], stuck: [] };
        }

        var nodes = Array.prototype.slice.call(doc.querySelectorAll(CLICKABLE));
        var paired = match(nodes, page.elements, siteHost(), pageBase(activePage()));
        var view = doc.defaultView || window;
        var x = view.pageXOffset || 0;
        var y = view.pageYOffset || 0;
        var height = Math.max(doc.documentElement.scrollHeight || 0, doc.body.scrollHeight || 0);
        var layer = doc.createElement('div');

        layer.id = 'sd-clicks-layer';
        layer.setAttribute('aria-hidden', 'true');
        layer.style.cssText = 'position:absolute;left:0;top:0;width:100%;height:0;z-index:2147483000;pointer-events:none;';

        paired.found.forEach(function (pair) {
            var rect = pair.el.getBoundingClientRect();
            var badge = doc.createElement('span');

            badge.className = 'sd-clicks-badge';
            badge.textContent = pct(pair.row.share);
            badge.title = String(pair.row.label || pair.row.url || '');
            badge.style.cssText = 'position:absolute;left:' + Math.round(rect.left + x) + 'px;top:' + Math.max(0, Math.round(rect.top + y) - 10) + 'px;';
            layer.appendChild(badge);
        });

        // A mark at the element's foot; a clicked one's share is at its head.
        var stands = {};

        paired.stuck = [];

        stuckAt(nodes.concat(Array.prototype.slice.call(doc.querySelectorAll(STILL))), page.trouble, siteHost(), pageBase(activePage())).forEach(function (pair) {
            var rect = pair.el.getBoundingClientRect();
            var badge = doc.createElement('span');
            var spot = Math.round(rect.left + x) + ':' + Math.round(rect.bottom + y);

            stands[spot] = (stands[spot] || 0) + 1;
            paired.stuck.push(pair.row);
            badge.className = 'sd-clicks-badge sd-clicks-stuck';
            badge.textContent = kindName(pair.row.kind) + ' ' + pct(pair.row.share);
            badge.style.cssText = 'position:absolute;left:' + Math.max(0, Math.round(rect.left + x)) + 'px;top:' + Math.max(0, Math.round(rect.bottom + y) - 10 + (stands[spot] - 1) * 20) + 'px;background:#a61e4d;';
            layer.appendChild(badge);
        });

        lines(page.reach, height).forEach(function (line) {
            var mark = doc.createElement('div');

            mark.className = 'sd-clicks-line';
            mark.textContent = _sdT('{var:1} reach here', line.text);
            mark.style.cssText = 'position:absolute;left:0;right:0;top:' + line.top + 'px;';
            layer.appendChild(mark);
        });

        doc.body.appendChild(layer);

        return paired;
    }

    // Draws the panel again with the focus, and the caret of the search,
    // where they stood.
    function drawPanel(html) {
        if (!H || !H.panel) {
            return;
        }

        var had = H.panel.contains ? document.activeElement : null;
        var key = (had && H.panel.contains(had)) ? attr(had, 'data-sd-clicks-key') : '';
        var caret = (key === 'find') ? [had.selectionStart, had.selectionEnd] : null;

        drawing = true;
        H.panel.innerHTML = html;
        drawing = false;

        if (key) {
            focusOn(key, caret);
        }
    }

    function focusOn(key, caret) {
        var el = (H && H.panel && H.panel.querySelector) ? H.panel.querySelector('[data-sd-clicks-key="' + key + '"]') : null;

        if (!el) {
            return;
        }

        el.focus({ preventScroll: key !== 'find' });

        if (caret && el.setSelectionRange) {
            el.setSelectionRange(caret[0], caret[1]);
        }
    }

    // ── One record of the page ──────────────────────────────────────────

    // The rows of the choice: all records, then those found.
    function choices() {
        return [{ key: '', name: _sdT('All records'), detail: '' }].concat(menu.rows || []);
    }

    function optionsHtml() {
        var rows = choices();
        var html = rows.map(function (row, i) {
            var on = (row.key === state.record);
            var quiet = [row.detail, (row.views > 0) ? _sdT('{var:1} views', String(row.views)) : ''].filter(Boolean).join(' · ');

            return '<li id="sd-clicks-opt-' + i + '" role="option" class="sd-clicks-opt' + ((i === menu.at) ? ' sd-clicks-act' : '') + '" aria-selected="' + (on ? 'true' : 'false') + '" data-sd-clicks-pick="' + i + '">'
                + '<span class="sd-clicks-opt-text"><span class="sd-clicks-opt-name">' + esc(row.name) + '</span>'
                + (quiet ? '<span class="sd-clicks-quiet">' + esc(quiet) + '</span>' : '') + '</span>'
                + (on ? '<span class="bi bi-check2" aria-hidden="true"></span>' : '') + '</li>';
        }).join('');

        return html;
    }

    // What the list has to say under its rows.
    function menuNote() {
        if (menu.failed) {
            return _sdT('The records could not be read. Try again in a moment.');
        }

        if (!menu.rows) {
            return menu.q ? _sdT('Searching…') : _sdT('Loading...');
        }

        if (!menu.rows.length) {
            return menu.q ? _sdT('No record matches “{var:1}”.', menu.q) : _sdT('No record was counted in the last 30 days.');
        }

        return _sdT('Most viewed in the last 30 days.') + (menu.more ? ' ' + _sdT('Type to find the others.') : '');
    }

    function recordChoice() {
        if (!state.offered && !state.record && !state.lost) {
            return '';
        }

        var name = state.record ? (state.name || _sdT('Loading...')) : _sdT('All records');
        var html = '<div class="sd-clicks-row"><span class="sd-clicks-label" id="sd-clicks-rec-label">' + esc(_sdT('Record')) + '</span>'
            + '<div class="sd-clicks-rec"><button type="button" class="form-control form-control-sm sd-clicks-trigger" data-sd-clicks-open data-sd-clicks-key="trigger" id="sd-clicks-rec-btn"'
            + ' aria-haspopup="dialog" aria-expanded="' + (menu.open ? 'true' : 'false') + '" aria-labelledby="sd-clicks-rec-label sd-clicks-rec-name" title="' + esc(name) + '"><span id="sd-clicks-rec-name">' + esc(name) + '</span></button>';

        if (menu.open) {
            html += '<div class="sd-clicks-menu" role="dialog" aria-labelledby="sd-clicks-rec-label"><div class="sd-clicks-find"><span class="bi bi-search" aria-hidden="true"></span>'
                + '<input type="text" role="combobox" data-sd-clicks-find data-sd-clicks-key="find" value="' + esc(menu.q) + '" placeholder="' + esc(_sdT('Search by name')) + '" aria-label="' + esc(_sdT('Search by name')) + '"'
                + ' aria-autocomplete="list" aria-expanded="true" aria-controls="sd-clicks-opts" aria-activedescendant="sd-clicks-opt-' + menu.at + '" autocomplete="off" spellcheck="false" maxlength="60"></div>'
                + '<ul class="sd-clicks-opts" id="sd-clicks-opts" role="listbox" aria-labelledby="sd-clicks-rec-label">' + optionsHtml() + '</ul>'
                + '<p class="sd-clicks-note" role="status">' + esc(menuNote()) + '</p></div>';
        }

        return html + '</div></div>';
    }

    // The rows alone, so what is being typed stays as it stands.
    function drawOptions() {
        var panel = H && H.panel;
        var box = (menu.open && panel && panel.querySelector) ? panel.querySelector('#sd-clicks-opts') : null;

        if (!box) {
            return;
        }

        box.innerHTML = optionsHtml();
        panel.querySelector('.sd-clicks-note').textContent = menuNote();
        panel.querySelector('[data-sd-clicks-find]').setAttribute('aria-activedescendant', 'sd-clicks-opt-' + menu.at);

        var act = box.querySelector('.sd-clicks-act');

        if (act && act.scrollIntoView) {
            act.scrollIntoView({ block: 'nearest' });
        }
    }

    function openMenu() {
        menu.open = true;
        menu.q = '';
        menu.at = 0;
        refresh();
        focusOn('find');
        find();
    }

    function closeMenu(back) {
        if (!menu.open) {
            return;
        }

        menu.open = false;
        menu.seq++;
        clearTimeout(menu.soon);
        refresh();

        if (back) {
            focusOn('trigger');
        }
    }

    // Asks the page's counted records, all or those the words find; an
    // answer to an earlier ask is dropped.
    function find() {
        var page = activePage();
        var asked = { page_id: page ? parseInt(page.page_id, 10) : 0 };
        var seq = ++menu.seq;

        if (menu.q) {
            asked.q = menu.q;
        }

        menu.rows = null;
        menu.failed = false;
        menu.more = false;
        menu.at = 0;
        drawOptions();

        return K._pgApiPost('page_clicks_records', asked).then(function (body) {
            if (!body || body.status !== 'success') {
                throw new Error('refused');
            }

            return body;
        }).then(function (body) {
            if (seq !== menu.seq) {
                return;
            }

            menu.rows = Array.isArray(body.rows) ? body.rows : [];
            menu.more = !!body.more;
            // Enter takes the first one found; unsearched, the choice standing.
            menu.at = (menu.q && menu.rows.length) ? 1 : Math.max(0, choices().findIndex(function (row) {
                return row.key === state.record;
            }));
            drawOptions();
        }, function () {
            if (seq === menu.seq) {
                menu.failed = true;
                drawOptions();
            }
        });
    }

    function pick(at) {
        var row = choices()[at];

        if (!row) {
            return;
        }

        var same = (row.key === state.record) && !state.lost;

        closeMenu(true);

        if (!same) {
            state.record = row.key;
            state.name = row.key ? row.name : '';
            state.lost = false;
            load();
        }
    }

    // The last 30 days or the last 7.
    function daysChoice() {
        var names = { 30: _sdT('30 days'), 7: _sdT('7 days') };

        return '<div class="sd-state-grp" role="group" aria-label="' + esc(_sdT('Period')) + '">' + [30, 7].map(function (days) {
            var on = (days === state.days);

            return '<button type="button" class="sd-state-seg' + (on ? ' sd-seg-on' : '') + '" data-sd-clicks-days="' + days + '" data-sd-clicks-key="days-' + days + '" aria-pressed="' + (on ? 'true' : 'false') + '">' + esc(names[days]) + '</button>';
        }).join('') + '</div>';
    }

    // The words over the figures: the period, and what became of the record
    // the layer was asked for.
    function headText() {
        var text = (state.days === 7)
            ? _sdT('Last 7 days. Every variant of an experiment on this page is counted together.')
            : _sdT('Last 30 days. Every variant of an experiment on this page is counted together.');

        return '<p class="small sd-clicks-quiet mb-3">' + esc(text) + '</p>'
            + (state.lost ? '<p class="small mb-3" role="status">' + esc(_sdT('This record could not be shown. These are the clicks of all records.')) + '</p>' : '');
    }

    // A record nobody clicked on yet: it says so, and since when they count.
    function unclicked() {
        return '<p class="small mb-0">' + esc(_sdT('No clicks were counted on this record in this period.')) + '</p>'
            + (state.since ? '<p class="small sd-clicks-quiet mt-1 mb-0">' + esc(_sdT('Records are counted on this page since {var:1}.', state.since)) + '</p>' : '');
    }

    function deviceChoice() {
        var names = { '': _sdT('All devices'), desktop: _sdT('Desktop'), mobile: _sdT('Mobile'), tablet: _sdT('Tablet') };

        return '<select class="form-control form-control-sm" data-sd-clicks-device data-sd-clicks-key="device" aria-label="' + esc(_sdT('Device')) + '">'
            + DEVICES.map(function (d) {
                return '<option value="' + esc(d) + '"' + ((d === state.device) ? ' selected' : '') + '>' + esc(names[d]) + '</option>';
            }).join('') + '</select>';
    }

    // Draws the panel and the canvas from the figures in hand.
    function refresh() {
        if (!H) {
            return;
        }

        var s = settings();

        if (!s.on) {
            clearCanvas();
            drawPanel(empty(!!s.features));
            return;
        }

        if (s.ready === false) {
            clearCanvas();
            drawPanel('<p class="small mb-0">' + esc(_sdT('The database has not been upgraded yet.')) + '</p>');
            return;
        }

        var page = state.report;
        var head = recordChoice() + '<div class="sd-clicks-row">' + deviceChoice() + daysChoice() + '</div>' + headText();

        if (!page) {
            clearCanvas();
            drawPanel(head + '<p class="small mb-0">' + esc(_sdT('Loading...')) + '</p>');
            return;
        }

        if (!(page.views > 0)) {
            clearCanvas();
            drawPanel(head + (state.record ? unclicked() : '<p class="small mb-0">' + esc(_sdT('No page views were counted on this page in this period.')) + '</p>'));
            return;
        }

        var paired = drawCanvas();

        drawPanel(head + '<p class="small mb-0">' + esc(_sdT('{var:1} views', String(page.views))) + '</p>'
            + ((state.record && !(page.elements || []).length && !(page.other > 0)) ? unclicked() : '')
            + stuckList(page.trouble, paired.stuck) + list(paired.missing, page.other));
    }

    // The layer on a page's record, or on all of them.
    function turnTo(key, record) {
        menu.open = false;
        menu.seq++;
        state.page = key;
        state.record = record;
        state.name = '';
        state.offered = false;
        state.lost = false;
        state.since = '';
    }

    // Asks the report for the active page, device, period and record; an
    // answer to an earlier ask is dropped.
    function load() {
        var s = settings();
        var page = activePage();
        var seq = ++state.seq;

        if (K.activeKey !== state.page) {
            turnTo(K.activeKey, '');
        }

        var asked = ask(page ? parseInt(page.page_id, 10) : 0, state.device, state.days, state.record);

        state.report = null;

        if (!s.on || (s.ready === false)) {
            refresh();
            return Promise.resolve(null);
        }

        if (!asked) {
            clearCanvas();
            drawPanel('<p class="small mb-0">' + esc(_sdT('Save the page first to see its clicks.')) + '</p>');
            return Promise.resolve(null);
        }

        refresh();

        // The editor's own read (sub-action page_clicks of the designer's
        // panel endpoint): the page's figures as GET /reports/page-clicks
        // gives them, under the session and the Visitors right.
        return K._pgApiPost('page_clicks', asked)
            .then(function (body) {
                if (seq !== state.seq || !H) {
                    return null;
                }

                if (!body || body.status !== 'success') {
                    throw new Error('refused');
                }

                // The read says whether the switch is on: a "Turn on" post
                // the switch did not take looks like the switch's own answer.
                if (body.on === false) {
                    s.on = false;
                    refresh();

                    return null;
                }

                state.report = body.page ? body.page : { views: 0, reach: [], elements: [], other: 0, trouble: [] };
                state.offered = !!body.records;
                state.since = String(body.since || '');

                if (body.record) {
                    state.name = String(body.record.name || '');
                } else {
                    state.lost = state.lost || !!body.record_missing;
                    state.record = '';
                    state.name = '';
                }

                refresh();

                return state.report;
            })
            .catch(function () {
                if (seq === state.seq && H) {
                    menu.open = false;
                    drawPanel('<p class="small mb-0">' + esc(_sdT('The figures could not be loaded. Check the connection and try again.')) + '</p>');
                }

                return null;
            });
    }

    // The empty state's button: the Visitors section's form post, which
    // checks the Features right and the token and saves through the one
    // saver. Its answer is a redirect, not followed; so is the sign-in
    // page's when the session ran out, and a refused token answers 200 with
    // an error page. Whether the switch took is read from the figures' read
    // that follows (load()).
    function turnOn(button) {
        var s = settings();
        var body = new FormData();

        body.append('token', K._pgToken());
        body.append('back', '');

        if (button) {
            button.disabled = true;
        }

        return fetch(s.turnOn, { method: 'POST', body: body, credentials: 'same-origin', redirect: 'manual' })
            .then(function (r) {
                if (!(r.ok || r.type === 'opaqueredirect')) {
                    throw new Error('refused');
                }

                s.on = true;

                return load();
            })
            .then(function (report) {
                if (!report || !s.on) {
                    throw new Error('not on');
                }

                return report;
            })
            .catch(function () {
                s.on = false;

                if (H) {
                    refresh();
                }

                if (button) {
                    button.disabled = false;
                }

                K.sdToast(esc(_sdT('Counting could not be turned on. Try again.')), 'error');
            });
    }

    function onPanelClick(e) {
        var at = function (name) {
            return (e.target && e.target.closest) ? e.target.closest('[' + name + ']') : null;
        };
        var button = at('data-sd-clicks-on');

        if (button) {
            if (settings().features) {
                turnOn(button);
            }

            return;
        }

        if (at('data-sd-clicks-open')) {
            if (menu.open) {
                closeMenu(true);
            } else {
                openMenu();
            }
        } else if (at('data-sd-clicks-pick')) {
            pick(parseInt(attr(at('data-sd-clicks-pick'), 'data-sd-clicks-pick'), 10));
        } else if (at('data-sd-clicks-days')) {
            var days = (attr(at('data-sd-clicks-days'), 'data-sd-clicks-days') === '7') ? 7 : 30;

            if (days !== state.days) {
                state.days = days;
                load();
            }
        }
    }

    // A press on a row or the list's bar leaves the focus in the search.
    function onPanelDown(e) {
        if (e.target && e.target.closest && e.target.closest('.sd-clicks-menu, [data-sd-clicks-open]') && menu.open && !e.target.closest('[data-sd-clicks-find]')) {
            e.preventDefault();
        }
    }

    function onPanelInput(e) {
        if (!e.target || !e.target.hasAttribute || !e.target.hasAttribute('data-sd-clicks-find')) {
            return;
        }

        var q = String(e.target.value || '').trim();

        if (q === menu.q) {
            return;
        }

        menu.q = q;
        menu.seq++;
        menu.rows = null;
        menu.failed = false;
        menu.at = 0;
        drawOptions();
        clearTimeout(menu.soon);
        menu.soon = setTimeout(find, 250);
    }

    // The search's keys: Up and Down over the rows, Enter picks, Escape
    // closes the list alone.
    function onPanelKey(e) {
        if (!menu.open) {
            if ((e.key === 'ArrowDown') && e.target && e.target.hasAttribute && e.target.hasAttribute('data-sd-clicks-open')) {
                e.preventDefault();
                e.stopPropagation();
                openMenu();
            }

            return;
        }

        if (e.isComposing) {
            return;
        }

        var count = choices().length;

        if (e.key === 'Escape') {
            closeMenu(true);
        } else if ((e.key === 'ArrowDown') || (e.key === 'ArrowUp')) {
            menu.at = (menu.at + ((e.key === 'ArrowDown') ? 1 : count - 1)) % count;
            drawOptions();
        } else if ((e.key === 'Enter') && e.target.hasAttribute('data-sd-clicks-find')) {
            // Not while an answer is awaited: the row standing is not it.
            if (!menu.q || menu.rows) {
                pick(menu.at);
            }
        } else {
            return;
        }

        e.preventDefault();
        e.stopPropagation();
    }

    function onPanelOut(e) {
        var to = e.relatedTarget;

        if (!drawing && menu.open && !(to && to.closest && to.closest('.sd-clicks-rec'))) {
            closeMenu(false);
        }
    }

    var LISTENERS = { click: onPanelClick, change: onPanelChange, mousedown: onPanelDown, input: onPanelInput, keydown: onPanelKey, focusout: onPanelOut };

    function onPanelChange(e) {
        if (e.target && e.target.hasAttribute && e.target.hasAttribute('data-sd-clicks-device')) {
            state.device = deviceOf(e.target.value);
            load();
        }
    }

    // Opens the layer: host.panel is the element beside the canvas the
    // panel is drawn in; host.record ("form.55") the record it opens on.
    // Refused for whoever may not open Visitors.
    function open(host) {
        if (!settings().visitors || !host || !host.panel) {
            return false;
        }

        close();
        H = host;
        Object.keys(LISTENERS).forEach(function (type) {
            H.panel.addEventListener(type, LISTENERS[type]);
        });

        if (host.record) {
            turnTo(K.activeKey, String(host.record));
        }

        load();

        return true;
    }

    function close() {
        clearCanvas();

        if (H && H.panel) {
            Object.keys(LISTENERS).forEach(function (type) {
                H.panel.removeEventListener(type, LISTENERS[type]);
            });
            H.panel.innerHTML = '';
        }

        H = null;
        state.seq++;
        menu.open = false;
        menu.seq++;
        clearTimeout(menu.soon);
    }

    return {
        open: open,
        close: close,
        refresh: refresh,
        reload: load,
        foldUrl: foldUrl,
        foldLabel: foldLabel,
        name: nameOf,
        match: match,
        stuckAt: stuckAt,
        stuckList: stuckList,
        lines: lines,
        ask: ask,
        deviceOf: deviceOf,
        empty: empty,
        list: list,
        pct: pct
    };
});
