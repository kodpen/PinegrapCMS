/**
 * Pinegrap - Enterprise Website Platform
 *
 * The cookie notice of a visitor page (markup: pg_consent_markup() in
 * includes/fn/consent.php). Shows the notice until the visitor answers every
 * optional category the page has, keeps the answer in the pg_consent cookie,
 * starts the scripts and players held for an allowed category, deletes the
 * cookies of a refused one (also those set before any answer) and, when a
 * category is turned off again, reloads so nothing of it keeps running.
 *
 * Cookie value: "1" followed by ".<letter><0|1>" per answered category, the
 * same format pg_consent_parse() reads on the server. Answers for categories
 * this page does not show are carried over untouched.
 *
 * No optional category is switched on for the visitor: a switch shows on
 * only for what the stored answer allows. Google Consent Mode v2: the page's
 * <head> already set the default from the stored answer
 * (pg_consent_mode_script()); every answer given here, and the stored one on
 * each page, is sent as an update before a held script starts, so a Google
 * tag the answer releases reads it from its first command.
 *
 * Each answer the visitor gives (Save, Accept all, Reject all, or closing
 * before answering) is posted to consent_answer.php, which records the
 * categories that changed in the consent log. The stored answer the page
 * reads again on every view is not posted.
 *
 * After an answer the notice folds into the cookie button in the corner,
 * which reopens it. Withdrawing consent has to stay as easy as giving it, so
 * the button is hidden only when the page itself links to the settings: any
 * element with data-pg-cc-open, or a link to #cookie-settings (a footer
 * "Cookie settings" link, say), opens the notice instead.
 *
 * Plain ES5 and no jQuery: the notice must work on every page whatever the
 * design loads.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    var root = document.getElementById('pg-cc');

    if (!root || root.getAttribute('data-ready')) {
        return;
    }

    root.setAttribute('data-ready', '1');

    var COOKIE = 'pg_consent';
    var LETTERS = { analytics: 'a', marketing: 'm' };
    var MAX_AGE = 180 * 86400;
    var OPENER = '[data-pg-cc-open], a[href="#cookie-settings"]';

    var path = root.getAttribute('data-path') || '/';
    var categories = (root.getAttribute('data-categories') || '').split(',').filter(function (c) {
        return LETTERS.hasOwnProperty(c);
    });

    var fab = root.querySelector('.pg-cc-fab');
    var card = root.querySelector('.pg-cc-card');
    var x = root.querySelector('.pg-cc-x');
    var views = {
        intro: root.querySelector('[data-pg-cc-view="intro"]'),
        prefs: root.querySelector('[data-pg-cc-view="prefs"]')
    };
    var switches = root.querySelectorAll('.pg-cc-switch');

    // ── The stored answer ───────────────────────────────────────────────

    function raw() {
        var match = document.cookie.match(/(?:^|;\s*)pg_consent=([^;]*)/);

        return match ? match[1] : null;
    }

    function read() {
        var value = raw();

        if (value === null) {
            return null;
        }

        var parts = value.split('.');

        if (parts.shift() !== '1') {
            return null;
        }

        var choices = {};

        parts.forEach(function (part) {
            for (var category in LETTERS) {
                if (LETTERS.hasOwnProperty(category) && part.length === 2 && part.charAt(0) === LETTERS[category]) {
                    if (part.charAt(1) === '1' || part.charAt(1) === '0') {
                        choices[category] = (part.charAt(1) === '1');
                    }
                }
            }
        });

        return choices;
    }

    function write(choices) {
        var value = '1';

        for (var category in LETTERS) {
            if (LETTERS.hasOwnProperty(category) && choices.hasOwnProperty(category)) {
                value += '.' + LETTERS[category] + (choices[category] ? '1' : '0');
            }
        }

        document.cookie = COOKIE + '=' + value + '; Max-Age=' + MAX_AGE + '; Path=' + path + '; SameSite=Lax'
            + (location.protocol === 'https:' ? '; Secure' : '');

        return value;
    }

    // Answered when the cookie exists and covers every category on this page.
    function answered(stored) {
        if (!stored) {
            return false;
        }

        for (var i = 0; i < categories.length; i++) {
            if (!stored.hasOwnProperty(categories[i])) {
                return false;
            }
        }

        return true;
    }

    // ── Google Consent Mode ─────────────────────────────────────────────

    // The answer as a Consent Mode v2 update, mapped like
    // pg_consent_mode_states(): statistics decides analytics storage,
    // marketing the three advertising types. Through the site's own gtag
    // when it has one, otherwise queued on dataLayer the way gtag queues it
    // (an Arguments object, not an array), for a tag that loads later.
    // While staff act as a customer (data-staff) every answer goes out as
    // denied: the one stored in this browser is not the customer's.
    function signal(choices) {
        if (root.getAttribute('data-staff')) {
            choices = {};
        }

        var marketing = choices.marketing ? 'granted' : 'denied';
        var states = {
            ad_storage: marketing,
            ad_user_data: marketing,
            ad_personalization: marketing,
            analytics_storage: choices.analytics ? 'granted' : 'denied'
        };

        if (typeof window.gtag === 'function') {
            window.gtag('consent', 'update', states);
            return;
        }

        var layer = window.dataLayer = window.dataLayer || [];

        (function () {
            layer.push(arguments);
        })('consent', 'update', states);
    }

    // ── Recording ───────────────────────────────────────────────────────

    // The answer and the value before it go to the server, which writes a
    // consent log row for each category that changed. A beacon outlives the
    // reload a withdrawal triggers; it is sent as a form post, so it needs
    // no preflight. Nothing is posted when the value did not change.
    // Offline a browser takes a beacon and drops it: the value before is
    // kept instead, and the change goes out from send_unsent().
    function report(before, after) {
        var url = root.getAttribute('data-log');
        var first = unsent();

        if (first !== null) {
            before = first;
            unsent('');
        }

        if (!url || (before || '') === after) {
            return;
        }

        if (navigator.onLine === false && unsent(before || NONE)) {
            return;
        }

        if (before === NONE) {
            before = '';
        }

        var body = 'before=' + encodeURIComponent(before || '') + '&answer=' + encodeURIComponent(after);
        var type = 'application/x-www-form-urlencoded';

        try {
            if (navigator.sendBeacon && navigator.sendBeacon(url, new Blob([body], { type: type }))) {
                return;
            }
        } catch (e) {
            // Fall through to a plain request.
        }

        var request = new XMLHttpRequest();

        request.open('POST', url, true);
        request.setRequestHeader('Content-Type', type);
        request.send(body);
    }

    // The value before an answer given offline: read without an argument
    // (null for none), written with one, removed with ''. Answers whether it
    // was written; a browser without the storage answers null or false.
    var UNSENT = 'pg_consent_unsent';
    var NONE = 'none';

    function unsent(value) {
        try {
            if (value === undefined) {
                return window.localStorage.getItem(UNSENT);
            }

            if (value === '') {
                window.localStorage.removeItem(UNSENT);
            } else {
                window.localStorage.setItem(UNSENT, value);
            }

            return true;
        } catch (e) {
            return (value === undefined) ? null : false;
        }
    }

    // Once the line is back, on this page or a later one.
    function send_unsent() {
        if (navigator.onLine === false || unsent() === null) {
            return;
        }

        var now = raw();

        if (now === null) {
            unsent('');
        } else {
            report(null, now);
        }
    }

    window.addEventListener('online', send_unsent);
    send_unsent();

    // ── Held scripts and players ────────────────────────────────────────

    // A held player (pg_consent_hold_player()) gets its address back on the
    // same element, so its place and any reference a script holds to it stay.
    // Its own document goes first: a frame with both shows that one, and
    // must not ask for the address in between.
    function play(choices) {
        Array.prototype.forEach.call(document.querySelectorAll('iframe[data-pg-consent]'), function (node) {
            var category = (node.getAttribute('data-pg-consent') || '').toLowerCase();

            if (!LETTERS.hasOwnProperty(category) || !choices[category]) {
                return;
            }

            if (node.hasAttribute('data-pg-player')) {
                load(node, false);
                return;
            }

            restore(node);
        });
    }

    function restore(node) {
        ['srcdoc', 'src'].forEach(function (name) {
            var value = node.getAttribute('data-pg-' + name);

            if (value !== null) {
                node.removeAttribute('data-pg-' + name);
                node.setAttribute(name, value);
            }
        });
    }

    // ── Players held by themselves ──────────────────────────────────────

    // A player of a known service (pg_consent_hold_players()) shows a box of
    // ours in its frame. It leaves the page for the moment its address comes
    // back, so the browser opens it as a new frame: changed in place, the
    // box would stay behind the video in the visitor's history, and Back
    // would close the video instead of leaving the page. Played by its
    // button, the video starts without a second press.
    function load(node, pressed) {
        var parent = node.parentNode;
        var next = node.nextSibling;
        var limits = node.getAttribute('data-pg-sandbox');

        if (!parent || !node.hasAttribute('data-pg-src')) {
            return;
        }

        if (pressed) {
            var address = node.getAttribute('data-pg-src').split('#');
            var allow = node.getAttribute('allow') || '';

            address[0] = address[0].replace(/([?&])autoplay=[^&]*&?/g, '$1').replace(/[?&]$/, '');
            address[0] += (address[0].indexOf('?') === -1 ? '?' : '&') + 'autoplay=1';
            node.setAttribute('data-pg-src', address.join('#'));

            if (!/(^|[;\s])autoplay\b/.test(allow)) {
                node.setAttribute('allow', allow.replace(/[;\s]*$/, '') + (allow ? '; ' : '') + 'autoplay');
            }
        }

        parent.removeChild(node);
        node.removeAttribute('srcdoc');

        if (limits !== null) {
            node.removeAttribute('data-pg-sandbox');
            node.setAttribute('sandbox', limits);
        }

        restore(node);
        parent.insertBefore(node, next);

        if (pressed) {
            node.focus();
        }
    }

    // The box's button: shown here, as without this script it does nothing.
    // The press plays this one video and keeps no answer. The notice's
    // colours, which a design may set on .pg-cc, hold in the box too.
    function wire(node) {
        var inner = null;

        try {
            inner = node.contentDocument;
        } catch (e) {
            return;
        }

        var button = inner && inner.querySelector('.pg-cc-player button[hidden]');

        if (!button) {
            return;
        }

        var link = inner.querySelector('.pg-cc-player a');
        var style = window.getComputedStyle(root);

        ['bg', 'fg', 'muted', 'line', 'soft', 'accent', 'accent-fg'].forEach(function (name) {
            var value = style.getPropertyValue('--pg-cc-' + name);

            if (value) {
                inner.body.style.setProperty('--pg-cc-' + name, value);
            }
        });

        button.hidden = false;

        if (link) {
            link.hidden = true;
        }

        button.addEventListener('click', function () {
            load(node, true);
        });
    }

    function held(node) {
        return !!node && node.nodeName === 'IFRAME' && node.hasAttribute('data-pg-player') && node.hasAttribute('data-pg-src');
    }

    // A frame's load does not bubble, but it is seen on its way down: the
    // box of a lazy frame, of one in a closed tab or window, and of a list
    // the page adds later opens after this script has run. A part added
    // after the visitor allowed the category plays at once.
    document.addEventListener('load', function (event) {
        var node = event.target;

        if (!held(node)) {
            return;
        }

        if ((read() || {})[node.getAttribute('data-pg-consent')]) {
            load(node, false);
        } else {
            wire(node);
        }
    }, true);

    Array.prototype.forEach.call(document.querySelectorAll('iframe[data-pg-player]'), wire);

    // The categories started last on this page, and the cookie as it was then.
    var running = {};
    var seen = raw();

    // A held script is re-created as a live one in the same place. External
    // scripts keep their relative order (async off unless the original asked
    // for it), the way they would have run had they not been held. Without
    // announce no pg:consent event goes out: the notice still waits for an
    // answer, and the pop-ups open only after one.
    function start(choices, announce) {
        running = choices;
        var held = document.querySelectorAll('script[type="text/plain"][data-pg-consent]');

        Array.prototype.forEach.call(held, function (node) {
            // In any case, as pg_consent_page_services() lists it: a tag
            // written data-pg-consent="Marketing" is asked about, so it
            // must start once the visitor allows marketing. Own keys only:
            // "constructor" is no category.
            var category = (node.getAttribute('data-pg-consent') || '').toLowerCase();

            if (!LETTERS.hasOwnProperty(category) || !choices[category]) {
                return;
            }

            var live = document.createElement('script');

            Array.prototype.forEach.call(node.attributes, function (attribute) {
                var name = attribute.name.toLowerCase();

                if (name !== 'type' && name !== 'src' && name.indexOf('data-pg-') !== 0) {
                    live.setAttribute(attribute.name, attribute.value);
                }
            });

            // A module was held with its type kept aside
            // (pg_consent_hold_marked()); as a classic script its imports
            // would fail.
            var type = node.getAttribute('data-pg-type');

            if (type) {
                live.setAttribute('type', type);
            }

            var src = node.getAttribute('data-pg-src') || node.getAttribute('src');

            if (src) {
                live.async = node.hasAttribute('async');
                live.src = src;
            } else {
                live.text = node.text;
            }

            node.parentNode.replaceChild(live, node);
        });

        play(choices);

        if (announce === false) {
            return;
        }

        var event;

        try {
            event = new CustomEvent('pg:consent', { detail: choices });
        } catch (e) {
            event = document.createEvent('CustomEvent');
            event.initCustomEvent('pg:consent', false, false, choices);
        }

        document.dispatchEvent(event);
    }

    // ── Revoking ────────────────────────────────────────────────────────

    // A cookie may have been set for the host or for any parent domain
    // (Google Analytics uses the registrable one), and at / or the site path.
    function remove(name) {
        var expired = '=; Max-Age=0; Expires=Thu, 01 Jan 1970 00:00:00 GMT';
        var host = location.hostname.split('.');
        var domains = [''];

        for (var i = 0; i < host.length - 1; i++) {
            domains.push('; Domain=.' + host.slice(i).join('.'));
        }

        [path, '/'].forEach(function (p) {
            domains.forEach(function (domain) {
                document.cookie = name + expired + '; Path=' + p + domain;
            });
        });
    }

    function revoke(patterns) {
        var names = document.cookie.split(';').map(function (pair) {
            return pair.split('=')[0].replace(/^\s+|\s+$/g, '');
        });

        patterns.forEach(function (pattern) {
            if (pattern.charAt(pattern.length - 1) === '*') {
                var prefix = pattern.slice(0, -1);

                names.forEach(function (name) {
                    if (name.indexOf(prefix) === 0) {
                        remove(name);
                    }
                });
            } else if (names.indexOf(pattern) !== -1) {
                remove(pattern);
            }
        });
    }

    // ── Deciding ────────────────────────────────────────────────────────

    function decide(choices) {
        var previous = raw();
        var before = read() || {};
        var merged = {};
        var patterns = [];
        var category;

        for (category in before) {
            if (before.hasOwnProperty(category)) {
                merged[category] = before[category];
            }
        }

        categories.forEach(function (c) {
            merged[c] = !!choices[c];
        });

        report(previous, write(merged));
        seen = raw();

        // Before anything starts, and before a reload, so a tag that is
        // already running stops being granted at once.
        signal(merged);

        // Every refused category loses its cookies, also on a first answer:
        // a cookie set while the site did not ask yet is still there and
        // the server would keep reading it. Only what was on and is off now
        // reloads the page, because a script that already ran cannot be
        // stopped in place.
        var reload = false;

        Array.prototype.forEach.call(switches, function (input) {
            category = input.getAttribute('data-pg-cc-category');

            if (merged[category] === false) {
                patterns = patterns.concat((input.getAttribute('data-pg-cc-revoke') || '').split(' ').filter(Boolean));

                if (before[category] === true) {
                    reload = true;
                }
            }
        });

        if (patterns.length) {
            revoke(patterns);
        }

        if (reload) {
            location.reload();
            return;
        }

        start(merged);
        hide();
    }

    // The stored answers for this page's categories, the unanswered ones
    // refused.
    function kept(stored) {
        var choices = {};

        categories.forEach(function (c) {
            choices[c] = stored.hasOwnProperty(c) ? stored[c] : false;
        });

        return choices;
    }

    function all(value) {
        var choices = {};

        categories.forEach(function (c) {
            choices[c] = value;
        });

        return choices;
    }

    // ── Showing ─────────────────────────────────────────────────────────

    function view(name) {
        views.intro.hidden = (name !== 'intro');
        views.prefs.hidden = (name !== 'prefs');
        make_room();
    }

    function sync() {
        var stored = read() || {};

        Array.prototype.forEach.call(switches, function (input) {
            var category = input.getAttribute('data-pg-cc-category');

            // On only where the visitor said yes; an unanswered category is
            // off, never ticked for them.
            input.checked = stored.hasOwnProperty(category) ? stored[category] : false;
        });
    }

    // A page shown in the frame of one of the site's own pop-ups
    // (software.open_dialog()). A frame of another site reads as null.
    function inPopup() {
        try {
            return !!(window.frameElement && window.frameElement.classList.contains('pg-dialog-frame'));
        } catch (e) {
            return false;
        }
    }

    // The corner button is needed only while the page offers no other way
    // back to the settings; in a pop-up the page around it has its own.
    function rest() {
        fab.hidden = inPopup() || !!document.querySelector(OPENER);
    }

    // Closing refuses what is unanswered; once everything is answered it
    // only closes, and its label says so (the markup carries both).
    function label() {
        if (!x) {
            return;
        }

        var text = x.getAttribute(answered(read()) ? 'data-pg-cc-label-answered' : 'data-pg-cc-label-ask');

        if (text) {
            x.setAttribute('aria-label', text);
            x.setAttribute('title', text);
        }
    }

    function show(focus) {
        sync();
        label();
        view('intro');
        card.hidden = false;
        fab.hidden = true;
        front(focus);
        fab.setAttribute('aria-expanded', 'true');
        make_room();

        if (focus) {
            var first = card.querySelector('.pg-cc-btn');

            if (first) {
                first.focus();
            }
        }
    }

    function hide() {
        var had_focus = card.contains(document.activeElement);

        card.hidden = true;
        rest();
        fab.setAttribute('aria-expanded', 'false');
        edge(false);
        front(false);

        if (had_focus) {
            var back = !fab.hidden ? fab : ((opener && document.contains(opener)) ? opener : settings_link());

            // To a pointer the page stays where it is: the link that opens
            // the settings is usually in the footer.
            if (back) {
                back.focus({ preventScroll: !by_keys });
            }
        }
    }

    // The page's own link to the settings that can take the focus; it stands
    // in for the corner button, so an answer given with the keyboard does not
    // send its visitor back to the top of the page.
    function settings_link() {
        var links = document.querySelectorAll(OPENER);

        for (var i = 0; i < links.length; i++) {
            if (links[i].getClientRects().length) {
                return links[i];
            }
        }

        return null;
    }

    // ── Beside the site chat ────────────────────────────────────────────

    // The chat's round button (chat.php) stands in the page's other lower
    // corner, which the open notice reaches on a phone. The button then
    // stands above the notice, and is hidden while there is no room for it
    // there. Its own rules read the two marks set here.
    var chat = document.getElementById('pg-chat-site');
    var lifted = 0;
    var had_room = true;

    function in_chat(node) {
        return !!chat && chat.contains(node);
    }

    function make_room() {
        var button = chat ? chat.querySelector('.pinegrap-chat-bubble') : null;
        var lift = 0;
        var room = true;

        if (button && !card.hidden && !chat.classList.contains('pinegrap-chat-open')) {
            // The notice's box, not the card's: the card slides in.
            var notice = root.getBoundingClientRect();
            var box = button.getBoundingClientRect();
            var rest = { left: box.left - 8, right: box.right + 8, top: box.top + lifted - 8, bottom: box.bottom + lifted + 8 };

            if (covers(notice, rest)) {
                // A kiosk's Exit button goes between the two.
                lift = Math.ceil(box.bottom + lifted - notice.top + 12
                    + (parseFloat(window.getComputedStyle(chat).getPropertyValue('--pinegrap-chat-exit')) || 0));
                room = !root.classList.contains('pg-cc-top') && (rest.top - lift >= 0);
            }
        }

        if (!room) {
            lift = 0;
        }

        if (chat && lift !== lifted) {
            chat.style.setProperty('--pinegrap-chat-lift', lift + 'px');
            lifted = lift;
        }

        // Only when it changes: taking off a class that is not there counts as
        // a change of the attribute too, and the observer below would call
        // this again without an end.
        if (chat && room !== had_room) {
            had_room = room;
            chat.classList[room ? 'remove' : 'add']('pinegrap-chat-no-room');
        }
    }

    // The open chat and the open notice can overlap on a window of middle
    // width: the one the visitor turned to last lies on top.
    function front(on) {
        root.classList[on ? 'add' : 'remove']('pg-cc-front');
    }

    function touched(node) {
        if (in_chat(node)) {
            front(false);
        } else if (root.contains(node)) {
            front(!card.hidden);
        }
    }

    if (chat) {
        // The button is drawn by the chat's script, which runs after this one.
        if (window.MutationObserver) {
            new MutationObserver(make_room).observe(chat, { attributes: true, attributeFilter: ['class'], childList: true });
        }

        // A cookie list opened in the settings, a text size.
        if (window.ResizeObserver) {
            new ResizeObserver(make_room).observe(card);
        }

        window.addEventListener('resize', make_room);
    }

    // ── Out of the way of the keyboard ──────────────────────────────────

    // The open notice lies over the page's lower corner, and Tab goes on in
    // the page below it: the field or link that has the focus was under the
    // notice. It then moves to the top edge, and back once the focus is
    // under it there.
    function covers(at, box) {
        return at.left < box.right && at.right > box.left && at.top < box.bottom && at.bottom > box.top;
    }

    function edge(top) {
        root.classList[top ? 'add' : 'remove']('pg-cc-top');
        make_room();
    }

    function clear_focus() {
        var focused = document.activeElement;

        if (!by_keys || card.hidden || !focused || focused === document.body || root.contains(focused) || in_chat(focused)) {
            return;
        }

        var box = focused.getBoundingClientRect();

        if (!covers(card.getBoundingClientRect(), box)) {
            return;
        }

        var top = root.classList.contains('pg-cc-top');

        edge(!top);

        // No better there (a tall text box, the settings open on a phone).
        if (covers(card.getBoundingClientRect(), box)) {
            edge(top);
        }
    }

    // Whether the visitor's last move was Tab: a press on a field half under
    // the notice must not move the notice under the pointer.
    var by_keys = false;
    var waiting = 0;

    // Once now and once the page has stopped scrolling to the focus.
    function check_focus() {
        window.clearTimeout(waiting);
        waiting = window.setTimeout(clear_focus, 120);
    }

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Tab' || root.contains(event.target)) {
            by_keys = true;
        }
    }, true);
    document.addEventListener('pointerdown', function (event) {
        by_keys = false;
        touched(event.target);
    }, true);
    document.addEventListener('focusin', function (event) {
        touched(event.target);
        clear_focus();
        check_focus();
    });
    window.addEventListener('scroll', check_focus, { passive: true });

    var opener = null;

    document.addEventListener('click', function (event) {
        var link = event.target.closest ? event.target.closest(OPENER) : null;

        if (link) {
            event.preventDefault();
            opener = link;
            show(true);
        }
    });

    root.addEventListener('click', function (event) {
        var target = event.target.closest ? event.target.closest('[data-pg-cc], .pg-cc-fab') : null;

        if (!target) {
            return;
        }

        if (target === fab) {
            show(true);
            return;
        }

        switch (target.getAttribute('data-pg-cc')) {
            case 'settings':
                sync();
                view('prefs');

                // The pressed button is hidden with its view: focus moves
                // into the settings, or it would fall back to the page and
                // Escape would no longer reach the notice.
                var first = views.prefs.querySelector('.pg-cc-switch, .pg-cc-btn');

                if (first) {
                    first.focus();
                }
                break;

            case 'accept':
                decide(all(true));
                break;

            case 'reject':
                decide(all(false));
                break;

            case 'save':
                var choices = {};

                Array.prototype.forEach.call(switches, function (input) {
                    choices[input.getAttribute('data-pg-cc-category')] = input.checked;
                });

                decide(choices);
                break;

            case 'close':
                // Closing before answering refuses what the page asks
                // about for the first time and keeps every answer already
                // given (a page that adds a category to a visitor who
                // answered the others); after an answer it just closes.
                var stored_now = read();

                if (answered(stored_now)) {
                    hide();
                } else {
                    decide(kept(stored_now || {}));
                }
                break;
        }
    });

    root.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape' && event.key !== 'Esc') {
            return;
        }

        if (!views.prefs.hidden) {
            view('intro');
            var settings = card.querySelector('[data-pg-cc="settings"]');

            if (settings) {
                settings.focus();
            }
        } else if (!card.hidden && answered(read())) {
            hide();
        }
    });

    // A link the page adds after this script ran (a footer drawn by a
    // script) still takes the button's place.
    window.addEventListener('load', function () {
        if (card.hidden) {
            rest();
        }
    });

    window.addEventListener('hashchange', function () {
        if (location.hash === '#cookie-settings') {
            show(true);
        }
    });

    var stored = read();
    var ready = answered(stored);

    if (ready) {
        signal(stored);
        start(stored);
    } else if (stored) {
        // The page asks about a category the visitor has not answered yet:
        // what was allowed before keeps working while the question waits.
        signal(stored);
        start(stored, false);
    }

    // Back from the browser's own cache the page goes on as it was left. What
    // was withdrawn since then cannot be stopped in place, so the page loads
    // anew; what was allowed since then starts.
    window.addEventListener('pageshow', function (event) {
        var now = read() || {};
        var category;

        if (!event.persisted || raw() === seen) {
            return;
        }

        for (category in LETTERS) {
            if (LETTERS.hasOwnProperty(category) && running[category] && !now[category]) {
                location.reload();
                return;
            }
        }

        seen = raw();
        signal(now);
        start(now, answered(now));

        if (answered(now) && !card.hidden) {
            hide();
        }
    });

    if (ready && location.hash !== '#cookie-settings') {
        rest();
    } else {
        show(location.hash === '#cookie-settings');
    }
})();
