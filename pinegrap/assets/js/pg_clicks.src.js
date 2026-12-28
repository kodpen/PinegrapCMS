/**
 * Pinegrap - Enterprise Website Platform
 *
 * Clicks and scroll depth of a public page (served as pg_clicks.min.js,
 * printed by pg_page_clicks_beacon_tag() in includes/fn/page_clicks.php
 * while the "Clicks and scrolling" switch is on).
 *
 * A click on a link, a button or a submit control is named by four parts:
 * the part of the page (its nearest landmark: header, nav, main, footer,
 * aside, else page), link or button, the address and the label (the
 * visible text, else aria-label, else a picture's alt). Address and label
 * are folded here as the server folds them again (pg_page_clicks_fold_url(),
 * pg_page_clicks_fold_label()): no query string or fragment, a contact or
 * messaging link only by its kind, a code-like path part as "*", a label
 * holding an e-mail address or a long number left empty. Each element
 * counts once a page view; nothing typed is read, no position is kept, and
 * the panel bar and the cookie notice are left out.
 *
 * Beside them, where a visitor got stuck (includes/fn/page_trouble.php): a
 * rage click (three clicks on one element within a second), a dead click (on
 * something that is no link, button or field and that changed nothing within
 * a second) and a form left after a field was filled, by the field's label;
 * of what was typed only whether it is empty is asked, and it never leaves
 * the page. A heading's or a text's words are taken only where the page
 * allows it (data-w, pg_page_trouble_words()). They travel as the part "ct".
 * A form left is known only as the page goes, so when the clicks were sent
 * before that (a look at another tab) it goes in a request of its own.
 *
 * The deepest tenth of the page's height the bottom of the window reached
 * (0 to 10) is kept as the visitor scrolls, measured from the page's load
 * on (before it the pictures have no height yet) and when it is sent. One request a page view, when
 * the page is hidden or left: the page id, its day signature, the width
 * class and the figures. With the speed beacon on the page they travel in
 * its request (pg_vitals.src.js asks window.pgClicks.take()). Nothing is
 * sent when the visitor refused statistics in the cookie notice
 * (software.statistics_not_refused(), frontend.src.js). No cookie, no
 * identifier, nothing written on the device.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function (root) {
    'use strict';

    // Elements one request names; the server takes no more.
    var MOST = 20;
    var LABEL = 60;
    var URL_MOST = 255;
    // Bytes of the JSON part the server reads (pg_page_clicks_parse());
    // a longer one is dropped whole.
    var BYTES = 8192;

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

    function has(object, key) {
        return Object.prototype.hasOwnProperty.call(object, key);
    }

    // A text cut to a number of characters (code points, as mb_substr()).
    function cut(text, length) {
        return Array.from ? Array.from(text).slice(0, length).join('') : text.slice(0, length);
    }

    // A text's length in UTF-8 bytes, as the server's strlen() counts it.
    function bytes(text) {
        try {
            return encodeURIComponent(text).replace(/%[0-9A-F]{2}/gi, 'x').length;
        } catch (e) {
            // A lone surrogate: at most three bytes a unit.
            return text.length * 3;
        }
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

    // The twin of pg_page_clicks_fold_url().
    function foldUrl(url, siteHost) {
        if (typeof url !== 'string') {
            return '';
        }

        url = url.replace(/[\x00-\x20\x7F]+/g, '');

        var scheme = /^([a-z][a-z0-9+.\-]*):/i.exec(url);

        if (scheme) {
            var name = scheme[1].toLowerCase();

            if (has(MESSAGING_SCHEMES, name)) {
                return MESSAGING_SCHEMES[name];
            }

            if ((name !== 'http') && (name !== 'https')) {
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

    // The twin of pg_page_clicks_fold_label().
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

    function attr(el, name) {
        return (el && el.getAttribute) ? (el.getAttribute(name) || '') : '';
    }

    // The clickable element a click landed in, or null: a link, a button, a
    // submit or button input, or an element with the role of either.
    function targetOf(el) {
        for (var node = el; node && node.tagName; node = node.parentElement) {
            var tag = tagOf(node);
            var role = attr(node, 'role').toLowerCase();
            var type = attr(node, 'type').toLowerCase();

            if ((tag === 'a' && node.getAttribute && (node.getAttribute('href') !== null)) || (tag === 'button') || (role === 'button') || (role === 'link')
                || ((tag === 'input') && ((type === 'submit') || (type === 'button') || (type === 'image')))) {
                return node;
            }
        }

        return null;
    }

    // Whether an element sits in the panel bar or the cookie notice.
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

    // What the element says: its visible text, else aria-label, else a
    // picture's alt. A submit input's own value is its text; a field's
    // typed value is never read.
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

    // The four parts of a clicked element, or null when it is no link or
    // button, sits in the panel bar or the notice, or has neither address
    // nor label left after the fold.
    function name(el, siteHost) {
        var target = targetOf(el);

        if (!target || leftOut(target)) {
            return null;
        }

        var role = ((tagOf(target) === 'a') || (attr(target, 'role').toLowerCase() === 'link')) ? 'link' : 'button';
        var url = (role === 'link') ? foldUrl(String(target.href || attr(target, 'href')), siteHost) : '';
        var label = foldLabel(labelOf(target));

        if ((url === '') && (label === '')) {
            return null;
        }

        return [areaOf(target), role, url, label];
    }

    // The deepest tenth of a page's height the bottom of the window reached.
    function tenth(scrolled, windowHeight, pageHeight) {
        if (!(pageHeight > 0) || (scrolled + windowHeight >= pageHeight)) {
            return 10;
        }

        return Math.max(0, Math.min(10, Math.floor((scrolled + windowHeight) / pageHeight * 10)));
    }

    // Whether a text looks like a link: a pointer or an underline.
    function linkish(el) {
        var style = root.getComputedStyle ? root.getComputedStyle(el) : {};

        return (style.cursor === 'pointer') || /underline/.test(style.textDecorationLine);
    }

    // A heading's or a text's words; '' when they hold a value of the page's
    // address: a search page's heading says what the visitor typed. A number
    // of a page or a list (up to three digits) is not taken for typed.
    function wordsOf(el) {
        var words = labelOf(el);
        var text = words.replace(/\s+/g, ' ').toLowerCase();
        var typed = String((root.location && root.location.search) || '').slice(1).split('&').some(function (pair) {
            var value = pair.slice(pair.indexOf('=') + 1).replace(/\+/g, ' ');

            try {
                value = decodeURIComponent(value);
            } catch (e) {
                // Compared as it stands.
            }

            value = value.replace(/\s+/g, ' ').trim().toLowerCase();

            return (value !== '') && !/^\d{1,3}$/.test(value) && (text.indexOf(value) >= 0);
        });

        return typed ? '' : foldLabel(words);
    }

    // Something that is no link or button, by the same four parts: a picture
    // (its address and alt), a heading, or a text that stands in the element
    // itself. Its words only where the page allows them, and a plain text's
    // only when it looks like a link; without them both count by their page
    // part. Null for an empty place.
    function still(el, siteHost, words) {
        if (leftOut(el)) {
            return null;
        }

        if (tagOf(el) === 'img') {
            var parts = [areaOf(el), 'image', foldUrl(String(el.src || ''), siteHost), foldLabel(attr(el, 'alt'))];

            return (parts[2] || parts[3]) ? parts : null;
        }

        var heading = el.closest('h1,h2,h3,h4,h5,h6');

        if (heading) {
            return [areaOf(el), 'title', '', words ? wordsOf(heading) : ''];
        }

        for (var i = 0, nodes = el.childNodes || []; i < nodes.length; i++) {
            if ((nodes[i].nodeType === 3) && /\S/.test(nodes[i].nodeValue)) {
                return [areaOf(el), 'text', '', (words && linkish(el)) ? wordsOf(el) : ''];
            }
        }

        return null;
    }

    // The question a radio button or one of several check boxes answers. The
    // label of such a box is the answer itself, so it is never read: the
    // legend of a fieldset that holds this question alone, the name of its
    // group, else the field's name. '' for a check box that stands alone.
    function question(el) {
        var own = attr(el, 'name');
        var boxes = Array.prototype.filter.call((el.form && el.form.elements) || [], function (one) {
            return attr(one, 'name') === own;
        });

        if ((el.type !== 'radio') && ((el.type !== 'checkbox') || (boxes.length < 2))) {
            return '';
        }

        var set = el.closest('fieldset');
        var alone = set && Array.prototype.every.call(set.querySelectorAll('input:not([type="hidden"]),select,textarea'), function (one) {
            return attr(one, 'name') === own;
        });
        var legend = alone ? set.querySelector('legend') : null;
        var group = el.closest('[role="radiogroup"],[role="group"]');
        var title = group && root.document.getElementById(attr(group, 'aria-labelledby'));

        return foldLabel(legend ? labelOf(legend) : '') || foldLabel(attr(group, 'aria-label'))
            || foldLabel(title ? labelOf(title) : '') || foldLabel(own.replace(/\[\]$/, '')) || '?';
    }

    // A form's field by its form's address and its own label, else what it
    // is called on the page. A label that holds a list or a text area is
    // passed over: its text would hold their content.
    function fieldName(el, siteHost) {
        var asked = question(el);
        var label = !asked && el.labels && el.labels[0];
        var text = (label && !label.querySelector('select,textarea')) ? labelOf(label) : '';

        text = asked || foldLabel(text) || foldLabel(attr(el, 'aria-label')) || foldLabel(attr(el, 'placeholder')) || foldLabel(attr(el, 'name'));

        return text ? [areaOf(el), 'field', foldUrl(String(attr(el.form, 'action') && el.form.action || ''), siteHost), text] : null;
    }

    var api = { foldUrl: foldUrl, foldLabel: foldLabel, name: name, still: still, fieldName: fieldName, tenth: tenth, take: function () { return null; } };

    root.pgClicks = api;

    var doc = root.document;
    var script = doc && doc.currentScript;

    if (!script || !root.navigator || !root.navigator.sendBeacon || !root.FormData || !doc.addEventListener) {
        return;
    }

    var endpoint = script.getAttribute('data-u') || '';
    var page = script.getAttribute('data-p') || '';
    var signature = script.getAttribute('data-s') || '';
    var words = !!script.getAttribute('data-w');

    if (!endpoint || !page || !signature) {
        return;
    }

    var host = String((root.location && root.location.host) || '').replace(/:\d+$/, '');
    var elements = [];
    var seen = {};
    var deepest = 0;
    var sent = false;
    var leaving = false;
    // The script runs deferred, before the pictures have loaded: the page is
    // shorter then and the window's bottom seems further down it than it
    // is. Until the load only the measure taken when the figures are sent
    // counts.
    var loaded = (doc.readyState === 'complete');

    function measure(now) {
        if (!loaded && !now) {
            return;
        }

        var html = doc.documentElement;
        var height = Math.max(html.scrollHeight || 0, (doc.body && doc.body.scrollHeight) || 0);
        var reached = tenth(root.pageYOffset || html.scrollTop || 0, root.innerHeight || html.clientHeight || 0, height);

        if (reached > deepest) {
            deepest = reached;
        }
    }

    // ── Where the visitor got stuck ──

    // Milliseconds: three clicks within it are a rage click, and a click
    // that changed nothing within it was dead.
    var MOMENT = 1000;
    // What does something of its own when clicked, or says that it does.
    var WORKS = 'a[href],area,button,input,select,textarea,option,label,summary,audio,video,canvas,iframe,object,embed,'
        + '[onclick],[contenteditable],[tabindex="0"],[draggable="true"],[data-bs-toggle],[data-bs-target],'
        + '[role="button"],[role="link"],[role="tab"],[role^="menuitem"],[role="option"],[role="switch"],[role="checkbox"],[role="radio"],[role="slider"],[role="treeitem"],'
        + '.leaflet-container,.gm-style';
    // Clicked often in a moment for its own sake: a field and the plus and
    // minus beside it, a player, a drawing, the arrows of a slider, a
    // sideways row, a picture viewer or a calendar.
    var OFTEN = 'input:not([type="submit"]):not([type="button"]):not([type="image"]),select,textarea,label,summary,audio,video,canvas,[contenteditable],[data-bs-slide],[data-slide],[data-pg-scroll],[data-pg-qty-action],[data-vc-arrow],.pgl-overlay,.flex-direction-nav,.slick-arrow,.swiper-button-next,.swiper-button-prev,[role="slider"],.pg-qty-stepper,.leaflet-container,.gm-style';
    var stuck = { r: [], x: [], f: [] };
    var known = {};
    var run = { el: null, at: [] };
    var watching = false;
    // When the page last scrolled or a field was last left: a click at that
    // moment ends the scroll or leaves the field.
    var moved = 0;
    var forms = [];
    var names = new WeakMap();
    var formsSent = false;

    function note(list, parts) {
        var key = parts ? list + parts.join('\n') : '';

        if (parts && !has(known, key) && (stuck.r.length + stuck.x.length + stuck.f.length < MOST)) {
            known[key] = true;
            stuck[list].push(parts);
        }
    }

    // Whether an element holds the page or most of it: half of its area.
    function wraps(node) {
        var html = doc.documentElement;

        return node.offsetWidth * node.offsetHeight * 2 >= html.scrollWidth * html.scrollHeight;
    }

    // Whether the page's own script listens for a click here: a handler set
    // on the element or a part it is in, or with jQuery, also one handed
    // down from the document. One set on the whole page (a wrapper that closes
    // the menu) says nothing of the element. One added with
    // addEventListener() is not to be seen; what it changes is.
    function handled(el) {
        // The site's own copy of jQuery and the software's, each with its own
        // handlers.
        return [root.jQuery, root.software_$].some(function (jq) {
            return handledBy(jq, el);
        });
    }

    function handledBy(jq, el) {
        for (var node = el; node; node = node.parentNode) {
            var outer = (node === doc) || (node === doc.body) || (node === doc.documentElement) || wraps(node);
            var kept = (jq && jq._data) ? jq._data(node, 'events') : null;
            var list = (kept && kept.click) || [];

            if (node.onclick && !outer) {
                return true;
            }

            for (var i = 0; i < list.length; i++) {
                if (list[i].selector ? jq(el).closest(list[i].selector).length : !outer) {
                    return true;
                }
            }
        }

        return false;
    }

    // The link or button under an empty layer that took the click. An open
    // window and the page's head stand over the page on purpose.
    function under(el, event) {
        var stack = (doc.elementsFromPoint && !el.closest('dialog,[role="dialog"],[aria-modal]') && !/header|nav/.test(areaOf(el)))
            ? doc.elementsFromPoint(event.clientX, event.clientY) : [];

        for (var i = 0; i < stack.length; i++) {
            if (targetOf(stack[i])) {
                return name(stack[i], host);
            }
        }

        return null;
    }

    // With a mouse the second click in a row selects a word and the third the
    // paragraph. `picked` is what such a click selected ('' after a first
    // click or a drag); `stood`, whether something was selected before the
    // first; `press`, where the button went down.
    var picked = '';
    var stood = false;
    var press = [0, 0];

    function selected() {
        return root.getSelection ? String(root.getSelection()) : '';
    }

    // Selected by dragging or from the keyboard, not by clicks in a row.
    function chosen() {
        var text = selected();

        return (text !== '') && (text !== picked);
    }

    function rage(el, target, event, now) {
        var one = target || el;

        run.at = ((run.el === one) ? run.at : []).filter(function (at) {
            return now - at <= MOMENT;
        }).concat(now);
        run.el = one;

        // Three clicks on a plain text may be a person who copies it.
        if ((run.at.length >= 3) && !el.closest(OFTEN) && (target || !selected()
            || (!stood && !chosen() && (linkish(el) || linkish(el.closest('h1,h2,h3,h4,h5,h6') || el))))) {
            note('r', target ? name(el, host) : (still(el, host, words) || under(el, event)));
        }
    }

    function dead(el, event, now) {
        // A click that selected a text or let one go did something; a tap
        // lets go only after it.
        if (picked || (stood && (event.pointerType !== 'touch')) || watching || !root.MutationObserver || (now - moved < 300) || el.closest(WORKS) || handled(el)) {
            return;
        }

        // An element of the page's own making can draw where nothing shows.
        for (var node = el; node; node = node.parentElement) {
            if (tagOf(node).indexOf('-') > 0) {
                return;
            }
        }

        var parts = still(el, host, words) || under(el, event);

        if (!parts) {
            return;
        }

        var answered = false;
        // A value written again as it was is no change: a menu's script may
        // write its closed state at every click.
        var observer = new root.MutationObserver(function (records) {
            answered = answered || records.some(function (record) {
                return (record.type !== 'attributes') || (record.oldValue !== record.target.getAttribute(record.attributeName));
            });
        });

        watching = true;
        observer.observe(doc.documentElement, { subtree: true, childList: true, attributes: true, attributeOldValue: true, characterData: true });

        root.setTimeout(function () {
            watching = false;
            observer.disconnect();

            if (!sent && !answered && !event.defaultPrevented && (moved < now) && !chosen()) {
                note('x', parts);
            }
        }, MOMENT);
    }

    function forget(form) {
        forms = forms.filter(function (entry) {
            return entry.form !== form;
        });
    }

    doc.addEventListener('focusout', function () {
        moved = Date.now();
    }, true);

    // The last field a person filled of each form that is sent (a search or
    // a filter is a form that asks, method get).
    doc.addEventListener('input', function (event) {
        var el = event.target;
        var form = el && el.form;

        // A field the browser filled is not the one the visitor is in. A box,
        // a slider or a file is only ever set by hand, and Safari gives it no
        // focus.
        if (!form || (event.isTrusted === false) || ((doc.activeElement !== el) && !/^(checkbox|radio|range|file)$/.test(el.type)) || (String(form.method).toLowerCase() !== 'post') || leftOut(el)) {
            return;
        }

        var filled = /^(checkbox|radio)$/.test(el.type) ? el.checked : (el.value !== '');
        var last = forms.filter(function (entry) {
            return entry.form === form;
        })[0];

        // Named at the first thing typed, before the page's own scripts hear
        // of it: a label can show what was typed or the file picked.
        if (!names.has(el)) {
            names.set(el, fieldName(el, host));
        }

        if (filled) {
            forget(form);
            forms.push({ form: form, el: el });
        } else if (last && (last.el === el)) {
            forget(form);
        }
    }, true);

    ['submit', 'reset'].forEach(function (type) {
        doc.addEventListener(type, function (event) {
            var form = event.target;
            var last = forms.filter(function (entry) {
                return entry.form === form;
            })[0];

            forget(form);

            // A form whose script checks it was not sent when that script held
            // it back over a field that is still wrong.
            if (last && (type === 'submit')) {
                root.setTimeout(function () {
                    if (event.defaultPrevented && form.querySelector('input:invalid,select:invalid,textarea:invalid')) {
                        forget(form);
                        forms.push(last);
                    }
                }, 0);
            }
        }, true);
    });

    // A form a script sends gives no submit event.
    var proto = root.HTMLFormElement && root.HTMLFormElement.prototype;
    var submit = proto && proto.submit;

    if (submit) {
        proto.submit = function () {
            forget(this);

            return submit.apply(this, arguments);
        };
    }

    // The part "ct", '' when there is nothing to say. The forms left only as
    // the page goes; the last ones named go when it would pass the server's
    // limit.
    function troubles(leaving) {
        if (leaving && !formsSent) {
            formsSent = true;
            forms.slice(0, 5).forEach(function (entry) {
                note('f', names.get(entry.el));
            });
        }

        var part = '';

        ['x', 'r', 'f'].forEach(function (cutFrom) {
            do {
                var out = { d: device() };

                ['r', 'x', 'f'].forEach(function (list) {
                    if (stuck[list].length) {
                        out[list] = stuck[list];
                    }
                });

                part = (stuck.r.length + stuck.x.length + stuck.f.length) ? JSON.stringify(out) : '';
            } while ((bytes(part) > BYTES) && stuck[cutFrom].pop());
        });

        stuck = { r: [], x: [], f: [] };

        return part;
    }

    doc.addEventListener('mousedown', function (event) {
        if (event.detail < 2) {
            stood = selected() !== '';
        }

        press = [event.clientX, event.clientY];
    }, true);

    doc.addEventListener('click', function (event) {
        var el = event.target;

        picked = ((event.detail > 1) && (Math.abs(event.clientX - press[0]) + Math.abs(event.clientY - press[1]) < 6)) ? selected() : '';

        if (!sent && el && el.closest && (event.isTrusted !== false) && !leftOut(el)) {
            var at = Date.now();
            var target = targetOf(el);

            // A key held on a button clicks it again and again (detail 0).
            if (event.detail !== 0) {
                rage(el, target, event, at);
            }

            if (!target) {
                dead(el, event, at);
            }
        }

        if (sent || (elements.length >= MOST)) {
            return;
        }

        var parts = name(event.target, host);

        if (!parts) {
            return;
        }

        var key = parts.join('\n');

        if (!has(seen, key)) {
            seen[key] = true;
            elements.push(parts);
        }
    }, true);

    var waiting = false;

    root.addEventListener('scroll', function () {
        moved = Date.now();

        if (waiting) {
            return;
        }

        waiting = true;
        root.setTimeout(function () {
            waiting = false;
            measure();
        }, 200);
    }, { passive: true, capture: true });

    // The width class the server keeps the figures under (as the speed
    // beacon's).
    function device() {
        var width = root.innerWidth || doc.documentElement.clientWidth || 0;

        if (width < 768) {
            return 'mobile';
        }

        return (width < 1024) ? 'tablet' : 'desktop';
    }

    function allowed() {
        var software = root.software;

        return !!software && (typeof software.statistics_not_refused === 'function') && !!software.statistics_not_refused();
    }

    // The fields of this page view's request, once; null when they were
    // taken already or the visitor refused statistics.
    api.take = function () {
        if (sent) {
            return null;
        }

        sent = true;

        if (!allowed()) {
            return null;
        }

        measure(true);

        // The last elements named go when the part would pass the server's
        // limit, so the view and its depth are still counted.
        var list = elements.slice();
        var part = JSON.stringify({ d: device(), t: deepest, e: list });

        while (list.length && (bytes(part) > BYTES)) {
            list.pop();
            part = JSON.stringify({ d: device(), t: deepest, e: list });
        }

        var fields = { cp: page, cs: signature, c: part };
        var trouble = troubles(leaving);

        if (trouble) {
            fields.ct = trouble;
        }

        return fields;
    };

    function send() {
        // With the speed beacon on the page, its request carries these.
        if (root.pgVitalsSends) {
            return;
        }

        var fields = api.take();

        if (fields) {
            post(fields);
        }
    }

    function post(fields) {
        try {
            var data = new root.FormData();

            for (var key in fields) {
                if (has(fields, key)) {
                    data.append(key, fields[key]);
                }
            }

            root.navigator.sendBeacon(endpoint, data);
        } catch (e) {
            // A lost count is no error for the visitor.
        }
    }

    if (loaded) {
        measure();
    } else {
        root.addEventListener('load', function () {
            loaded = true;
            measure();
        });
    }

    doc.addEventListener('visibilitychange', function () {
        if (doc.visibilityState === 'hidden') {
            send();
        }
    });

    // Before the speed beacon's own, which asks take() for the fields.
    root.addEventListener('pagehide', function () {
        leaving = true;
        send();

        if (sent && !formsSent && forms.length && allowed()) {
            var trouble = troubles(true);

            if (trouble) {
                post({ cp: page, cs: signature, ct: trouble });
            }
        }
    }, true);

    // Back from the back-forward cache: this page view was counted.
    root.addEventListener('pageshow', function (event) {
        if (event.persisted) {
            sent = true;
        }
    });
})(window);
