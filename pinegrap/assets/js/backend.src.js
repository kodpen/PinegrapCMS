// Translation shim, defined up front so every top level helper in this file
// can call it regardless of where in the file it sits. It reads the map the
// panel header emits (output.php) and falls back to the English key when the
// map is absent or lacks the entry, so a missing key never renders "undefined".
window.pgLang = function (key) {
    var v = (typeof translate !== 'undefined' && translate) ? translate[key] : undefined;
    return (v !== undefined && v !== null) ? String(v) : key;
};

// A figure with its currency sign where the panel's language writes it, the
// twin of pg_money_placed(). pattern: pg_money_sign_pattern(), "-¤1", "-1 ¤".
window.pgMoneyPlaced = function (pattern, figure, symbol, suffix, negative) {
    pattern = (symbol && pattern) || '-¤1';
    // A symbol's own blank ("CHF ") only where it stands right before the figure.
    symbol = (pattern === '-¤1') ? symbol : symbol.trim();
    return pattern.replace(/[-¤1]/g, function (part) {
        return (part === '1') ? figure : ((part === '-') ? (negative ? '-' : '') : (symbol || ''));
    }) + (suffix || '');
};

// The page's form token. Every request sent through it that is refused for a
// stale token shares one renewal (api.php's session_token) and is sent once
// more (assets/js/pg_token_retry.js). The renewal and the panel's requests
// name the person the page was drawn for (page_person): with somebody else
// signed in meanwhile api.php refuses them, so nothing one person wrote is
// sent as the other. The renewed token goes into the
// software_token global, which the panel's requests read as they leave;
// workspace.js holds a copy of its own.
window.pgPanelToken = window.PGTokenRetry.keeper(function () {
    return window.fetch(pg_api_url(), {
        method: 'POST',
        credentials: 'same-origin',
        cache: 'no-store',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'session_token', page_person: window.software_user || 0 })
    }).then(function (response) {
        return response.json();
    });
});

window.pgPanelToken.hold(function (token) {
    window.software_token = token;
});

// One api.php action over jQuery, through pgPanelToken: body is the request
// without its token. The promise answers as $.ajax's does: done with the
// server's answer, a refusal included, fail with the jqXHR. url: a screen's
// own endpoint that answers as api.php does; api.php without it.
function pg_token_ajax(body, url) {
    var told = $.Deferred();

    window.pgPanelToken.ask(function () {
        return new Promise(function (resolve, reject) {
            $.ajax({
                contentType: 'application/json',
                url: url || pg_api_url(),
                type: 'POST',
                dataType: 'json',
                data: JSON.stringify($.extend({}, body, { token: software_token, page_person: window.software_user || 0 }))
            }).done(function (response) {
                resolve(response);
            }).fail(function (xhr) {
                reject(xhr);
            });
        });
    }).then(function (response) {
        told.resolve(response);
    }, function (xhr) {
        told.reject(xhr);
    });

    return told.promise();
}

// The same over fetch(), for the panel's other scripts: resolves to the
// server's answer, a refusal included, and rejects when none came or it was
// not JSON. body goes without its token; one in it is replaced.
window.pgTokenFetch = function (body) {
    return window.pgPanelToken.ask(function () {
        return window.fetch(pg_api_url(), {
            method: 'POST',
            credentials: 'same-origin',
            cache: 'no-store',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(Object.assign({}, body, { token: window.software_token, page_person: window.software_user || 0 }))
        }).then(function (response) {
            return response.json();
        });
    });
};

// Panel script errors and unhandled promise rejections go to
// js_error_report.php, which counts them per signature for Site Log
// (includes/fn/js_errors.php). At most ten a browser session (the server
// holds the same cap), the same fault once a page and three times a session,
// so one that comes back on every page leaves places for another. "Script
// error." with no file is a script of another origin the browser tells
// nothing about, a browser extension's error is not the panel's, and the two
// "ResizeObserver loop" sentences are the browser's word that it put a resize
// off to the next frame: none of them is sent.
(function () {
    var limit = 10, storageKey = 'pg_js_error_sends', memoryCount = 0, seen = {};
    var sameLimit = 3, sameKey = 'pg_js_error_same', memorySame = {};
    var browserNotice = /^ResizeObserver loop (completed with undelivered notifications|limit exceeded)\.?$/;

    function sentCount() {
        try {
            return parseInt(window.sessionStorage.getItem(storageKey), 10) || 0;
        } catch (e) {
            return memoryCount;
        }
    }

    function countSend(n) {
        memoryCount = n;

        try {
            window.sessionStorage.setItem(storageKey, String(n));
        } catch (e) {}
    }

    // How often each fault was sent in this browser session.
    function sentSame() {
        try {
            return JSON.parse(window.sessionStorage.getItem(sameKey)) || {};
        } catch (e) {
            return memorySame;
        }
    }

    function countSame(same) {
        memorySame = same;

        try {
            window.sessionStorage.setItem(sameKey, JSON.stringify(same));
        } catch (e) {}
    }

    // A text's length in UTF-8 bytes, as the collector counts the body.
    function jsonBytes(text) {
        try {
            return unescape(encodeURIComponent(text)).length;
        } catch (e) {
            return text.length * 3;
        }
    }

    function send(kind, message, file, line, column, stack) {
        if (typeof software_backend_user === 'undefined' || !software_backend_user
            || typeof software_token === 'undefined' || !software_token || !window.fetch
            || typeof path === 'undefined' || typeof software_directory === 'undefined') {
            return;
        }

        message = String(message || '').slice(0, 500);
        file = String(file || '').slice(0, 300);

        if (!message || browserNotice.test(message) || (/^(Uncaught )?Script error\.?$/i.test(message) && !file)
            || /^(chrome|moz|safari|safari-web)-extension:/i.test(file)) {
            return;
        }

        var signature = kind + '|' + message + '|' + file + '|' + line;
        var count = sentCount();
        var same = sentSame(), fault = kind + '|' + message + '|' + file.split('?')[0];

        if (seen[signature] || count >= limit || (same[fault] || 0) >= sameLimit) {
            return;
        }

        seen[signature] = true;
        countSend(count + 1);
        same[fault] = (same[fault] || 0) + 1;
        countSame(same);

        try {
            var report = {
                token: software_token,
                kind: kind,
                message: message,
                file: file,
                line: parseInt(line, 10) || 0,
                column: parseInt(column, 10) || 0,
                stack: String(stack || '').slice(0, 800),
                screen: String(window.location.pathname || '').slice(0, 200)
            };
            var body = JSON.stringify(report);

            // The collector refuses a body over 4,096 bytes (413). A message
            // of letters outside ASCII, which Chrome repeats at the top of the
            // stack, can pass it: the stack keeps its frames alone (the first
            // is all the collector reads), then goes, then the message is cut.
            if (jsonBytes(body) > 4000) {
                report.stack = report.stack.split('\n').filter(function (frame) {
                    return /^\s*at |@/.test(frame);
                }).slice(0, 3).join('\n');
                body = JSON.stringify(report);
            }

            if (jsonBytes(body) > 4000) {
                report.stack = '';
                body = JSON.stringify(report);
            }

            if (jsonBytes(body) > 4000) {
                report.message = report.message.slice(0, 120);
                body = JSON.stringify(report);
            }

            window.fetch(path + software_directory + '/js_error_report.php', {
                method: 'POST',
                credentials: 'same-origin',
                keepalive: true,
                headers: { 'Content-Type': 'application/json' },
                body: body
            }).catch(function () {});
        } catch (e) {}
    }

    window.addEventListener('error', function (event) {
        send('error', event.message, event.filename, event.lineno, event.colno, event.error && event.error.stack);
    });

    window.addEventListener('unhandledrejection', function (event) {
        var reason = event.reason, message;

        try {
            message = (reason && reason.message) ? ((reason.name ? reason.name + ': ' : '') + reason.message) : String(reason);
        } catch (e) {
            message = 'Unhandled rejection';
        }

        send('rejection', message, '', 0, 0, reason && reason.stack);
    });
})();

// Takes down the notifications the panel showed on this device (sw.js). Done
// by the worker, since the page that asks is about to leave. Without a worker
// nothing was shown.
function pg_notifications_put_away() {
    try {
        var worker = navigator.serviceWorker && navigator.serviceWorker.controller;

        if (worker) {
            worker.postMessage({ pg: 'person-left' });
        }
    } catch (e) {}
}

// The first panel page of another person on this device: the one before may
// have left without "Logout" (a session that ran out, a sign-out on the site).
(function () {
    var key = 'pg.panel.person:' + ((typeof path !== 'undefined') ? path : '') + ((typeof software_directory !== 'undefined') ? software_directory : '');
    var person = String(window.software_user || 0);

    if (person === '0') {
        return;
    }

    try {
        var before = window.localStorage.getItem(key);

        if (before && (before !== person)) {
            pg_notifications_put_away();
        }

        if (before !== person) {
            window.localStorage.setItem(key, person);
        }
    } catch (e) {}
})();

// "Logout" takes the notifications shown on this device, and what the task
// drawer kept of unsent notes, along
// (PREFIX in workspace_task_drafts.js): pressed on any panel screen, also
// where the Workspace's own script is not loaded.
document.addEventListener('click', function (event) {
    var link = (event.target && event.target.closest) ? event.target.closest('a[href*="/logout.php"]') : null;

    if (!link) {
        return;
    }

    pg_notifications_put_away();

    try {
        Object.keys(window.sessionStorage).forEach(function (key) {
            if (key.indexOf('pgws.draft.') === 0) {
                window.sessionStorage.removeItem(key);
            }
        });
    } catch (e) {}
}, true);

// The licence key field: four groups of four of 0-9 and A-Z without I, L, O
// and U, typed in any case and shown in upper case; the dashes are added by
// the mask and dropped again when Site Settings saves the key.
window.pgLicenseKeyMask = function () {
    return {
        mask: 'KKKK-KKKK-KKKK-KKKK',
        definitions: {
            K: { validator: '[0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]', casing: 'upper' }
        },
        placeholder: '****-****-****-****',
        showMaskOnHover: false,
        showMaskOnFocus: false
    };
};

// Folds text for the panel's live filters: lowercase, the marks of every
// alphabet off (with the dot that toLowerCase() leaves on a capital İ, i +
// U+0307), so "ist" finds "İstanbul", "cerez" finds "Çerez", "reznik" finds
// "Řezník", "coeur" finds "Cœur" and "αννα" finds "Άννα". String() first: a stray number must not stop a filter.
window.pgFoldTR = function (s) {
    s = String(s).toLowerCase();
    // The marks off (NFD), then composed again so that a Korean syllable,
    // which NFD takes apart, is one letter as before.
    s = s.normalize ? s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').normalize('NFC') : s;

    // Letters that carry their mark in themselves: ı, ł, đ, ø, œ, æ, ß.
    return s.replace(/\u0131/g, 'i').replace(/\u0142/g, 'l').replace(/\u0111/g, 'd').replace(/\u00f8/g, 'o')
        .replace(/\u0153/g, 'oe').replace(/\u00e6/g, 'ae').replace(/\u00df/g, 'ss');
};

// The line a search box shows when a request fails (assets/js/
// pg_search_window.js): the reason the
// server answered with (an ended session says how to sign in again), else
// the fallback. An answer that is no object (an HTML page, null) has none.
window.pgPanelSearchFailText = function (resp, fallback) {
    var message = (resp && (typeof resp === 'object') && (typeof resp.message === 'string')) ? resp.message : '';

    return (message !== '') ? message : fallback;
};

// The letter of a panel Ctrl (Cmd) shortcut in lower case, or '' for a key
// that is none. Windows reports AltGr as Ctrl+Alt, and AltGr types a
// character on many keyboards (Turkish Q: AltGr+Q is "@", AltGr+E is "€"),
// so Ctrl+Alt and an AltGraph key are typing, never a shortcut. Read from
// the key code, so Shift, Caps Lock or a non-Latin layout give the same
// letter. Takes a DOM event or a jQuery one.
window.pgCtrlShortcut = function (event) {
    var native = (event && event.originalEvent) || event;

    if (!event || !(event.ctrlKey || event.metaKey) || event.altKey) {
        return '';
    }

    if (native && (typeof native.getModifierState === 'function') && native.getModifierState('AltGraph')) {
        return '';
    }

    return String.fromCharCode(event.which || event.keyCode || 0).toLowerCase();
};

// Whether a Ctrl key (not Cmd) edits the text the focus is in: on a Mac
// Ctrl+D deletes the next character, Ctrl+E goes to the line's end in every
// text field, and the panel's shortcuts there are Cmd's. `mac` says the
// keyboard is a Mac's (pgIsMacKeyboard()).
window.pgCtrlKeyEdits = function (event, mac) {
    var target = event && event.target;

    if (!mac || !event || !event.ctrlKey || event.metaKey || !target || (target.nodeType !== 1)) {
        return false;
    }

    if (target.isContentEditable) {
        return true;
    }

    var tag = String(target.tagName || '').toLowerCase();

    if (tag === 'textarea') {
        return true;
    }

    return (tag === 'input') && /^(text|search|email|url|tel|password|number|)$/.test(String(target.type || '').toLowerCase());
};

window.pgIsMacKeyboard = function () {
    var nav = window.navigator || {};

    return /Mac|iPhone|iPad|iPod/.test(String((nav.userAgentData && nav.userAgentData.platform) || nav.platform || ''));
};

// Whether a Site Settings card drawer opens again on the pane read back after
// a save made from it. Not after a button that takes the record away (named
// ..._delete, ..._remove, ..._archive): its drawer has nothing left to show.
// Not from a drawer that adds a record (id ending in -0, -add, -new): once
// stored, the record has a drawer of its own and the add form comes back
// empty. `button` is the named submit button
// that started the save ({name, value}), null for the dialog's Save.
window.pgSettingsKeepDrawer = function (drawer, button) {
    drawer = String(drawer || '');

    if (!drawer || /-(0|add|new)$/.test(drawer)) {
        return false;
    }

    return !(button && /_(delete|remove|archive)$/.test(String(button.name || '')));
};

// Whether a link pressed in the Site Settings dialog takes the page away:
// another screen or another site does, a fragment of the page the dialog
// stands on (`here`, its address) does not, nor does an address the browser
// hands to something else (mailto:, tel:, javascript:). Pure.
window.pgSettingsLinkLeaves = function (href, here) {
    href = String(href || '').trim();

    if (!href || (href.charAt(0) === '#')) {
        return false;
    }

    var to;

    try {
        to = new URL(href, here);
    } catch (error) {
        return false;
    }

    if ((to.protocol !== 'http:') && (to.protocol !== 'https:')) {
        return false;
    }

    return !to.hash || (to.href.split('#')[0] !== String(here).split('#')[0]);
};

// A lead from a Site Settings pane to a service's page of Connections: an
// address of connections.php carrying from=<category>/<card>[/<drawer>]
// (pg_connections_lead_url()). Answers the card it names and, for a lead that
// sits in a card's drawer and does not name one yet, the address with that
// drawer added to from=, so the way back names the drawer to open again;
// null for any other address. Pure.
window.pgSettingsLead = function (href, drawer) {
    href = String(href || '');

    var asked = /^[^?#]*connections\.php\?[^#]*[?&]from=([^&#]*)/.exec(href);
    var from = '';

    if (!asked) {
        return null;
    }

    try {
        from = decodeURIComponent(asked[1]);
    } catch (error) {
        return null;
    }

    var parts = /^([a-z_]{1,40})\/(pgset-[a-z0-9\-]{1,60})(?:\/([a-z0-9_\-]{1,60}))?$/.exec(from);

    if (!parts) {
        return null;
    }

    var inside = parts[3] || '';

    drawer = String(drawer || '');

    if (!inside && /^[a-z0-9_\-]{1,60}$/.test(drawer)) {
        inside = drawer;
        href = href.replace(/([?&]from=)[^&#]*/, '$1' + encodeURIComponent(from + '/' + drawer));
    }

    return { pane: parts[1], card: parts[2], drawer: inside, href: href };
};

// Whether a pane's field stays out of what the browser keeps while a lead is
// followed: a password, a key, a secret or a token, a hidden or file field,
// one-time codes, a field without a name. Pure.
window.pgSettingsKeptSecret = function (name, type, complete) {
    name = String(name || '');

    if (!name || /^(password|hidden|file)$/.test(String(type || '')) || /password|one-time-code/.test(String(complete || ''))) {
        return true;
    }

    return /(^|[_\-\[])(pass|passwd|password|secret|token|key|apikey)([_\-\]]|$)/i.test(name);
};

// Whether the pane being painted puts back what a lead kept: the same
// category, kept within the last hour. Pure.
window.pgSettingsKeptDue = function (record, pane, now) {
    if (!record || (typeof record !== 'object') || (record.pane !== pane)) {
        return false;
    }

    var age = Number(now) - Number(record.at);

    return (age >= 0) && (age < 3600000);
};

// What a Site Settings pane posts when the settings moved on while it stood
// open: a field changed on it as it stands, any other as the pane would be
// drawn now, so a save puts back nothing another tab, another person or the
// software itself changed meanwhile. Pure.
//
// drawn: {fields, names} of the pane as it arrived; held: the form's fields
// once its own scripts had run (a mask spells a figure its own way); now: the
// form's fields at the save; fresh: {fields, names} of the pane read again.
// Fields are [{name, value}] as serializeArray() gives them; names holds every
// control, a box that is off and posts nothing too.
window.pgSettingsKeepOthers = function (drawn, held, now, fresh) {

    var table = function (fields) {
        var of = Object.create(null);

        fields.forEach(function (field) {
            (of[field.name] = of[field.name] || []).push(String(field.value));
        });

        return of;
    };
    var was = table(drawn.fields);
    var before = table(held);
    var mine = table(now);
    var stored = table(fresh.fields);
    var same = function (a, b, name) {
        return JSON.stringify(a[name] || []) === JSON.stringify(b[name] || []);
    };

    // Drawn by another release: the save refuses it, and says so.
    if (!same(was, stored, 'pg_settings_release')) {
        return now;
    }

    // The columns of a record's rows (name[7][from][], name[7][to][]) only
    // mean something together, and the mark of what a field was (name_was)
    // belongs to its field. An add form (name[new][…]) is one record: sent
    // again after a lost answer it has to be the form that was sent.
    var group = function (name) {
        var rows = /^([^\[]+\[new\])\[/.exec(name) || /^([^\[]+\[[^\]]*\]).*\[\]$/.exec(name);

        return rows ? rows[1] : name.replace(/_was$/, '');
    };
    var changed = Object.create(null);
    var touched = [];

    Object.keys(Object.assign({}, before, mine)).forEach(function (name) {
        if (!same(before, mine, name)) {
            changed[group(name)] = true;
            touched.push(name);
        }
    });

    // The mark of a record (name_was[7]) or of one field of it
    // (name_was[7][role]) stays while anything it speaks of was changed here:
    // its check then sees what somebody else changed meanwhile.
    var marks = function (name) {
        var mark = /^([^\[]+)_was(\[.+)$/.exec(name);

        return !!mark && touched.some(function (field) {
            return field.indexOf(mark[1] + mark[2]) === 0;
        });
    };

    var taken = Object.create(null);

    fresh.names.forEach(function (name) {
        if (!changed[group(name)] && !marks(name) && !same(was, stored, name)) {
            taken[name] = true;
        }
    });

    var posted = [];
    var put = function (name) {
        (stored[name] || []).forEach(function (value) {
            posted.push({ name: name, value: value });
        });
        taken[name] = false;
    };

    now.forEach(function (field) {
        if (taken[field.name] === undefined) {
            posted.push(field);
        } else if (taken[field.name]) {
            put(field.name);
        }
    });

    Object.keys(taken).forEach(function (name) {
        if (taken[name]) {
            put(name);
        }
    });

    return posted;
};

// Which folded row of a settings pane (includes/settings/fold.php) opens: the
// first key asked that is a row of the pane, '' for none. The asks come in
// their order of weight: the row holding what was asked for (a card, a field
// the save marked, a drawer opened again), then the row open before a save.
window.pgSettingsFoldPick = function (keys, asks) {
    keys = keys || [];
    asks = asks || [];

    for (var i = 0; i < asks.length; i++) {
        if (asks[i] && (keys.indexOf(String(asks[i])) !== -1)) {
            return String(asks[i]);
        }
    }

    return '';
};

// The open row of each list of folded rows inside scope, in reading order. A
// category with tabs (E-mail) holds a list a tab, each with a row of its own
// open; a list with none open is left out.
window.pgSettingsFoldOpenKeys = function (scope) {
    var lists = scope ? scope.querySelectorAll('.pg-set-fold') : [];
    var keys = [];

    for (var i = 0; i < lists.length; i++) {
        var open = lists[i].querySelector(':scope > .pg-set-fold-item.is-open');

        if (open) {
            keys.push(String(open.getAttribute('data-pg-fold') || ''));
        }
    }

    return keys;
};

// The tabs of a settings category (E-mail's Sending and Mailboxes): a tab
// shows its panel and hides the others, every panel's fields still post. The
// tab is kept in the address: #settings/<category>/<panel id> in the dialog,
// #<panel id> on the category's page, where the form posts back to it too.
// pgSettingsTabReveal() shows the panel an element sits in, for every way
// into a card that is not a click on its tab (a deep link, a search hit).
(function () {
    function panelOf(tab) {
        return document.getElementById(tab.getAttribute('aria-controls') || '');
    }

    function remember(list, panel) {

        if (!panel || !window.history || !history.replaceState) {
            return;
        }

        if (list.closest('#pg_settings_modal')) {

            // Only while the dialog holds the address (locate()).
            if (String(window.location.hash || '').indexOf('#settings/') === 0) {
                history.replaceState(history.state, '', location.pathname + location.search + '#settings/' + list.getAttribute('data-pg-set-pane') + '/' + panel.id);
            }

            return;
        }

        history.replaceState(history.state, '', location.pathname + location.search + '#' + panel.id);

        var form = list.closest('form');

        if (form) {
            form.setAttribute('action', String(form.getAttribute('action') || '').split('#')[0] + '#' + panel.id);
        }
    }

    function show(tab) {
        var list = tab.closest('[role="tablist"]');

        if (!list) {
            return;
        }

        list.querySelectorAll('[role="tab"]').forEach(function (other) {
            var on = (other === tab);
            var panel = panelOf(other);

            other.setAttribute('aria-selected', on ? 'true' : 'false');
            other.tabIndex = on ? 0 : -1;

            if (panel) {
                panel.hidden = !on;
            }
        });

        remember(list, panelOf(tab));
    }

    window.pgSettingsTabReveal = function (el) {
        var panel = (el && el.closest) ? el.closest('[data-pg-set-tabpanel]') : null;
        var tab = (panel && panel.hidden) ? document.querySelector('[data-pg-set-tab][aria-controls="' + panel.id + '"]') : null;

        if (tab) {
            show(tab);
        }

        return !!panel;
    };

    // A pane or page just drawn: the panel the address names opens.
    window.pgSettingsTabsInit = function (list) {
        var id = String(window.location.hash || '').replace(/^#/, '').split('/').pop();
        var el = (id && /^[a-z0-9_-]+$/i.test(id)) ? document.getElementById(id) : null;

        var scope = (list && list.closest) ? list.closest('#pg_settings_modal_pane, #pg_settings_sections') : null;

        if (el && scope && scope.contains(el)) {
            window.pgSettingsTabReveal(el);
        }
    };

    // The page's notice of the last save ("The Site Settings have been
    // saved.") is about the tab it was made from: a person's change of tab
    // takes it away, so it is never read as the other tab's. The dialog says
    // a save in a toast of its own.
    function choose(tab) {
        if ((tab.getAttribute('aria-selected') !== 'true') && !tab.closest('#pg_settings_modal')) {
            document.querySelectorAll('#content .software_notice').forEach(function (notice) {
                notice.remove();
            });
        }

        show(tab);
    }

    document.addEventListener('click', function (event) {
        var tab = event.target.closest ? event.target.closest('[data-pg-set-tab]') : null;

        if (tab) {
            choose(tab);
        }
    });

    document.addEventListener('keydown', function (event) {
        var tab = event.target.closest ? event.target.closest('[data-pg-set-tab]') : null;
        var step = {ArrowRight: 1, ArrowLeft: -1}[event.key];

        if (!tab || !step) {
            return;
        }

        var tabs = Array.prototype.slice.call(tab.closest('[role="tablist"]').querySelectorAll('[data-pg-set-tab]'));
        var next = tabs[(tabs.indexOf(tab) + step + tabs.length) % tabs.length];

        event.preventDefault();
        choose(next);
        next.focus();
    });
})();

// The shared screen toolbar (.pg-toolbar-rows) is written in a phone's row
// order; from 768 px up its rows are display: contents and each part takes
// its slot's place with `order`. Where reading-flow is unknown (Firefox,
// Safari) Tab and a screen reader would follow the markup across the wide
// bar, so there the parts are moved into the drawn order from 768 px up and
// back into the rows below it. pgToolbarFlow(bar) arranges a bar drawn later.
(function () {
    // pg-toolbar-flow:start
    function isRow(el) {
        return el.classList.contains('pg-toolbar-head') || el.classList.contains('pg-toolbar-tools');
    }

    // The bar's markup as written: each box (the bar, its rows) with its
    // children, kept on the bar the first time it is seen.
    function written(bar) {

        if (!bar.pgToolbarWritten) {
            var boxes = [];
            var walk = function (box) {
                var kids = Array.prototype.slice.call(box.children);
                boxes.push({ box: box, kids: kids });
                kids.forEach(function (kid) {
                    if (isRow(kid)) {
                        walk(kid);
                    }
                });
            };
            walk(bar);
            bar.pgToolbarWritten = boxes;
        }

        return bar.pgToolbarWritten;
    }

    // The parts and loose controls of the rows, in markup order.
    function units(boxes) {
        var list = [];
        var walk = function (box) {
            boxes.some(function (entry) {
                if (entry.box !== box) {
                    return false;
                }
                entry.kids.forEach(function (kid) {
                    if (isRow(kid)) {
                        walk(kid);
                    } else {
                        list.push(kid);
                    }
                });
                return true;
            });
        };
        walk(boxes[0].box);
        return list;
    }

    // The `order` a unit is drawn at: a part is display: contents, so its
    // controls carry the slot's order.
    function keyOf(unit, orderOf) {
        var item = unit.classList.contains('pg-toolbar-part') ? unit.firstElementChild : unit;
        return item ? orderOf(item) : 0;
    }

    function arrange(bar, wide, orderOf) {
        var boxes = written(bar);

        if (wide) {
            // A stable sort, as a flex container breaks ties by markup order.
            units(boxes).map(function (unit, i) {
                return { unit: unit, key: keyOf(unit, orderOf), i: i };
            }).sort(function (a, b) {
                return (a.key - b.key) || (a.i - b.i);
            }).forEach(function (entry) {
                bar.appendChild(entry.unit);
            });
        } else {
            boxes.forEach(function (entry) {
                entry.kids.forEach(function (kid) {
                    entry.box.appendChild(kid);
                });
            });
        }
    }
    // pg-toolbar-flow:end

    if (!window.matchMedia || (window.CSS && CSS.supports && CSS.supports('reading-flow', 'flex-visual'))) {
        return;
    }

    var wide = window.matchMedia('(min-width: 768px)');

    var computedOrder = function (el) {
        return parseInt(window.getComputedStyle(el).order, 10) || 0;
    };

    var flow = function (bar) {
        var focused = document.activeElement;

        arrange(bar, wide.matches, computedOrder);

        // A moved control loses the focus in some browsers.
        if (focused && focused !== document.activeElement && bar.contains(focused)) {
            focused.focus({ preventScroll: true });
        }
    };

    var flowAll = function () {
        document.querySelectorAll('.pg-toolbar-rows').forEach(flow);
    };

    window.pgToolbarFlow = flow;

    if (wide.addEventListener) {
        wide.addEventListener('change', flowAll);
    } else if (wide.addListener) {
        wide.addListener(flowAll);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', flowAll);
    } else {
        flowAll();
    }
})();

// A filter list that sends its form on change (the toolbar's Status, Group
// and Products shown lists). An arrow key on a closed list changes it at
// every step, so the first step reloaded the screen and the choices beyond
// it could not be reached. A change made by a key waits for Enter or for
// leaving the list; Escape puts the first choice back. The list takes the
// focus again once the screen is back. On a Mac the arrow opens the list
// and only a pick changes it, so nothing is held there.
(function () {
    // pg-filter-keys:start
    function filterKeys(doc, mac, sent) {
        var STEPS = ['ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight', 'Home', 'End', 'PageUp', 'PageDown'];
        var keyed = null, held = null, first = '';

        function sends(el) {
            return !!el && el.tagName === 'SELECT' && !el.multiple && /submit/.test(el.getAttribute('onchange') || '');
        }

        function drop() {
            keyed = null;
            held = null;
        }

        function commit(el) {
            var changed = el.value !== first;

            drop();

            if (changed) {
                sent(el);
                el.dispatchEvent(new Event('change', { bubbles: true }));
            }
        }

        if (mac) {
            return;
        }

        doc.addEventListener('keydown', function (event) {
            var el = event.target;

            if (!sends(el) || event.ctrlKey || event.metaKey) {
                return;
            }

            if (event.key === 'Enter' && held === el) {
                event.preventDefault();
                commit(el);
            } else if (event.key === 'Escape' && held === el) {
                el.value = first;
                drop();
            } else if (STEPS.indexOf(event.key) !== -1 && !event.altKey || (event.key.length === 1 && event.key !== ' ')) {
                if (keyed !== el && held !== el) {
                    first = el.value;
                }

                keyed = el;
            } else if (event.key !== 'Tab' && event.key !== 'Shift') {
                // The list opens (Space, F4, Alt+Down): a pick in it goes at once.
                keyed = null;
            }
        }, true);

        doc.addEventListener('pointerdown', function () {
            keyed = null;
        }, true);

        doc.addEventListener('change', function (event) {
            if (keyed && keyed === event.target) {
                held = keyed;
                event.stopImmediatePropagation();
            }
        }, true);

        doc.addEventListener('focusout', function (event) {
            if (held && held === event.target) {
                commit(held);
            } else if (keyed === event.target) {
                keyed = null;
            }
        }, true);
    }
    // pg-filter-keys:end

    var STORE = 'pg.filter.focus';

    filterKeys(document, /^Mac/.test(navigator.platform || ''), function (el) {
        try {
            if (el.id) {
                window.sessionStorage.setItem(STORE, JSON.stringify([location.pathname, el.id]));
            }
        } catch (e) {
            // Storage closed: the focus starts at the page's top.
        }
    });

    $(function () {
        var kept = null, el;

        try {
            kept = JSON.parse(window.sessionStorage.getItem(STORE) || 'null');
            window.sessionStorage.removeItem(STORE);
        } catch (e) {
            // Storage closed: nothing was kept.
        }

        el = (kept && kept[0] === location.pathname) ? document.getElementById(kept[1]) : null;

        if (el && (!document.activeElement || document.activeElement === document.body)) {
            el.focus();
        }
    });
})();

// The height of the sticky save bar, for the window's bottom scroll padding
// (backend.src.css): the bar has one row or, with three buttons on a phone,
// three, and the control Tab brings in has to stop above it.
$(function () {
    var nav = document.querySelector('nav.buttons.navigation.position-sticky, .position-sticky > nav.buttons.navigation');
    var bar = nav ? nav.closest('.position-sticky') : null;

    if (!bar || typeof window.ResizeObserver !== 'function') {
        return;
    }

    new window.ResizeObserver(function () {
        var height = bar.offsetHeight + (parseFloat(window.getComputedStyle(bar).bottom) || 0);

        document.documentElement.style.setProperty('--pg-save-bar-h', Math.ceil(height) + 'px');
    }).observe(bar);
});

// The folded rows of a settings pane: a click on a row's head opens it and
// folds the others, as one row is open at a time; a second click folds it.
// pgSettingsFoldReveal() opens the row an element sits in, for every way
// into a card that is not a click on its head.
(function () {
    function setOpen(item, on) {
        var head = item.querySelector(':scope > .pg-set-fold-head');
        var body = item.querySelector(':scope > .pg-set-fold-body');

        item.classList.toggle('is-open', on);

        if (head) {
            head.setAttribute('aria-expanded', on ? 'true' : 'false');
        }

        if (body) {
            body.hidden = !on;
        }
    }

    window.pgSettingsFoldOpen = function (item) {
        var list = item ? item.parentNode : null;

        if (!list) {
            return;
        }

        // A pane in groups (pg_settings_fold_groups()) holds a list a group;
        // one row is open over all of them.
        var group = list.parentNode;
        var groups = (group && group.classList && group.classList.contains('pg-set-fold-group')) ? group.parentNode : null;
        var lists = groups ? groups.querySelectorAll(':scope > .pg-set-fold-group > .pg-set-fold') : [list];

        Array.prototype.forEach.call(lists, function (one) {
            Array.prototype.forEach.call(one.children, function (other) {
                if (other.classList.contains('pg-set-fold-item')) {
                    setOpen(other, other === item);
                }
            });
        });
    };

    window.pgSettingsFoldReveal = function (el) {
        var item = (el && el.closest) ? el.closest('.pg-set-fold-item') : null;

        // A card in a tab that is not shown: its tab first.
        window.pgSettingsTabReveal(el);

        if (!item) {
            return false;
        }

        if (!item.classList.contains('is-open')) {
            window.pgSettingsFoldOpen(item);
        }

        // A field folded under its name inside the row (SEO's code fields).
        for (var fold = el.closest('details:not([open])'); fold && item.contains(fold); fold = fold.parentElement ? fold.parentElement.closest('details:not([open])') : null) {
            fold.open = true;
        }

        return true;
    };

    // Opens the shut <details> el sits in, up to and inside holder (a card's
    // drawer); none when el is in no holder.
    window.pgSettingsUnfold = function (el, holder) {
        if (!el || !holder || !el.closest) {
            return;
        }

        for (var fold = el.closest('details:not([open])'); fold && holder.contains(fold); fold = fold.parentElement ? fold.parentElement.closest('details:not([open])') : null) {
            fold.open = true;
        }
    };

    // The key of the open row inside scope, '' for none.
    window.pgSettingsFoldKey = function (scope) {
        var open = scope ? scope.querySelector('.pg-set-fold-item.is-open') : null;

        return open ? String(open.getAttribute('data-pg-fold') || '') : '';
    };

    // Opens the row of key inside scope, as pgSettingsFoldPick() chose it.
    window.pgSettingsFoldOpenKey = function (scope, key) {
        var items = scope ? scope.querySelectorAll('.pg-set-fold-item') : [];

        for (var i = 0; i < items.length; i++) {
            if (key && (items[i].getAttribute('data-pg-fold') === key)) {
                window.pgSettingsFoldOpen(items[i]);
                return;
            }
        }
    };

    // The nearest box that may scroll: the dialog's pane, or none on a
    // screen of its own (the page scrolls). Whether it overflows is not
    // asked: a pane that no longer does must not hand the shift to the page
    // behind the dialog.
    function scroller(el) {
        for (var node = el.parentElement; node && (node !== document.body); node = node.parentElement) {
            if (/(auto|scroll)/.test(window.getComputedStyle(node).overflowY)) {
                return node;
            }
        }

        return null;
    }

    document.addEventListener('click', function (event) {
        var head = event.target.closest ? event.target.closest('.pg-set-fold-head') : null;
        var item = head ? head.parentNode : null;

        if (!item || !item.classList.contains('pg-set-fold-item')) {
            return;
        }

        // Opening a row folds the open one; when that one stood above, its
        // body leaves and the clicked head would be carried up out of view.
        // The head stays where it was clicked.
        var top = head.getBoundingClientRect().top;

        if (item.classList.contains('is-open')) {
            setOpen(item, false);
        } else {
            window.pgSettingsFoldOpen(item);
        }

        var shift = head.getBoundingClientRect().top - top;

        if (Math.abs(shift) >= 1) {
            var box = scroller(head);

            if (box) {
                box.scrollTop += shift;
            } else {
                window.scrollBy(0, shift);
            }
        }
    });
})();

// The Features pane's Modules board (includes/fn/features_modules.php): a
// row's Settings opens and scrolls to the part its module's settings sit in;
// a switch turned says its row's other line and counts the board again.
(function () {
    // The nearest box that scrolls: the dialog's pane, or none on a screen
    // of its own. Scrolled by arithmetic, as scrollIntoView() would also
    // scroll the page behind the dialog.
    function scroller(el) {
        for (var node = el.parentElement; node && (node !== document.body); node = node.parentElement) {
            if (/(auto|scroll)/.test(window.getComputedStyle(node).overflowY) && (node.scrollHeight > node.clientHeight)) {
                return node;
            }
        }

        return null;
    }

    document.addEventListener('click', function (event) {
        var button = event.target.closest ? event.target.closest('[data-pg-set-goto]') : null;
        var target = button ? document.getElementById(button.getAttribute('data-pg-set-goto')) : null;

        if (!target) {
            return;
        }

        event.preventDefault();
        window.pgSettingsFoldReveal(target);

        var box = scroller(target);

        if (box) {
            box.scrollTop += target.getBoundingClientRect().top - box.getBoundingClientRect().top - 8;
        } else {
            target.scrollIntoView({ block: 'start', behavior: 'instant' });
        }
    });

    document.addEventListener('change', function (event) {
        var input = event.target;

        if (!input.matches || !input.matches('.pg-set-switch-row > .pg-switch')) {
            return;
        }

        var line = document.getElementById(input.getAttribute('aria-describedby') || '');
        var text = line ? line.getAttribute(input.checked ? 'data-pg-on' : 'data-pg-off') : null;

        if (text) {
            line.textContent = text;
        }

        var board = input.closest('[data-pg-modules]');
        var count = board ? board.querySelector('[data-pg-modules-count]') : null;

        if (count) {
            var on = board.querySelectorAll('[data-pg-module-on], .pg-set-switch-row > .pg-switch:checked').length;

            count.textContent = String(count.getAttribute('data-pg-template') || '').replace('{on}', String(on));
        }
    });
})();

// Says a short answer to a screen reader without moving focus. A live region
// is only heard when its words change after it is in the document, so the two
// regions (polite and assertive) are made empty once the page has loaded and
// the words are written a moment later; a region inserted together with its
// words, like a panel redrawn with its report, is read by nobody. The region
// is emptied first, so the same sentence twice in a row is heard twice.
(function () {
    var timers = {};

    function region(assertive) {
        var id = assertive ? 'pg_live_assertive' : 'pg_live_polite';
        var el = document.getElementById(id);

        if (!el && document.body) {
            el = document.createElement('div');
            el.id = id;
            el.className = 'visually-hidden';
            el.setAttribute('role', assertive ? 'alert' : 'status');
            el.setAttribute('aria-live', assertive ? 'assertive' : 'polite');
            el.setAttribute('aria-atomic', 'true');
            document.body.appendChild(el);
        }

        return el;
    }

    window.pgAnnounce = function (text, assertive) {
        var el = region(!!assertive);

        if (!el) {
            return;
        }

        el.textContent = '';
        window.clearTimeout(timers[el.id]);
        timers[el.id] = window.setTimeout(function () {
            el.textContent = String(text || '');
        }, 150);
    };

    function prepare() {
        region(false);
        region(true);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', prepare);
    } else {
        prepare();
    }
})();

// Panel money boxes use the Inputmask "currency" alias with the separators of
// the panel language (pg_money_mask_attributes()). The numeric alias turns
// whichever of "." and "," is not its decimal point into the decimal point as
// it is typed, so "12.500" on a Turkish panel became 12,50 and "1,234.56" on
// an English one 1.23. A typed thousands separator stays a thousands
// separator: the mask passes over it and groups the digits itself. Defined
// before the binding masks the page's boxes on document ready.
(function () {
    var Inputmask = window.Inputmask;
    var numeric = (Inputmask && Inputmask.prototype && Inputmask.prototype.aliases) ? Inputmask.prototype.aliases.numeric : null;

    if (!numeric || (typeof numeric.mask !== 'function') || (typeof Inputmask.extendAliases !== 'function')) {
        return;
    }

    var numericMask = numeric.mask;
    var numericBeforeMask = numeric.onBeforeMask;

    // "24,90" typed on an English panel, or "24.90" on a Turkish one: a phone
    // offers the one decimal key of its own region, whatever the panel's
    // language is. The mask passes over it as a thousands separator, so the
    // price became 2,490.00. What is typed after such a separator is noted,
    // and once the person leaves the box or sends its form the figure is
    // read as pg_parse_amount() reads it: a single separator is the decimal
    // point unless three digits make it a thousands group.
    var numericPreValidation = numeric.preValidation;

    var bare = function (digits) {
        return digits.replace(/^0+/, '');
    };

    // The digits before the decimal point, '' for the zero of an empty box.
    var whole = function (text, opts) {
        return bare(text.split(opts.radixPoint)[0].replace(/[^0-9]/g, ''));
    };

    // The note as the box stands now: the last digits may have been deleted
    // since. null when the box no longer holds what was typed.
    var kept = function (note, now) {
        var gone = bare(note.before + note.after).length - now.length;

        if ((gone > 0) && (gone <= note.after.length)) {
            note = { before: note.before, after: note.after.slice(0, note.after.length - gone) };
        }

        return (bare(note.before + note.after) === now) ? note : null;
    };

    // Follows one typed character; text is the box before it. The note is
    // { before, after }, the digits on both sides of the separator; null
    // without one; false once a decimal point or a second separator says
    // that the mask reads the figure as it was meant.
    var follow = function (note, character, text, opts) {
        var now = whole(text, opts);

        if (character === opts.radixPoint) {
            return false;
        }

        if ((note === false) && (now !== '')) {
            return false;
        }

        if (character === opts.groupSeparator) {
            return (note && note.after) ? false : { before: now, after: '' };
        }

        note = note ? kept(note, now) : null;

        return (note && /^[0-9]$/.test(character)) ? { before: note.before, after: note.after + character } : null;
    };

    // The figure that was meant, or '' when the box shows it already.
    var meant = function (note, text, opts) {
        var digits = parseInt(opts.digits, 10) || 0;

        note = note ? kept(note, whole(text, opts)) : null;

        if (!note || !note.after || (note.after.length > digits)
            || /[1-9]/.test(text.split(opts.radixPoint)[1] || '')
            || ((note.after.length === 3) && /^[1-9][0-9]{0,2}$/.test(note.before))) {
            return '';
        }

        return (/^\s*-/.test(text) ? '-' : '') + (note.before || '0') + opts.radixPoint + note.after;
    };

    window.pgMoneySeparator = { follow: follow, meant: meant };

    // The decimals a box is left with (pgDecimals, pg_money_box_mask()): 12.5
    // becomes 12.50. '' when the box has them, or holds nothing.
    var filled = function (text, opts) {
        var least = parseInt(opts.pgDecimals, 10) || 0;
        var parts = text.split(opts.radixPoint);

        if ((least === 0) || !/[0-9]/.test(text) || ((parts[1] || '').length >= least)) {
            return '';
        }

        return (parts[0] || '0') + opts.radixPoint + ((parts[1] || '') + '000000').slice(0, least);
    };

    // A pasted figure, written with the box's own marks: read as the server
    // reads it, or 12.345,67 pasted on an English panel would be 12.35. ''
    // when the text holds none.
    var pasted = function (text, opts) {
        var number = window.pgTypedAmount ? window.pgTypedAmount(text, { decimal: opts.radixPoint }) : null;

        return (number === null) ? '' : String(number).replace('.', opts.radixPoint);
    };

    var settle = function (box) {
        var mask = box && box.inputmask;
        var value = (mask && mask.pgSeparator) ? meant(mask.pgSeparator, box.value, mask.opts) : '';

        if (mask && mask.opts.pgDecimals) {
            value = filled(value || box.value, mask.opts) || value;
        }

        if (mask) {
            mask.pgSeparator = null;
        }

        if (value !== '') {
            box.value = value;
            mask.pgSeparator = null;
            box.dispatchEvent(new Event('input', { bubbles: true }));
            box.dispatchEvent(new Event('change', { bubbles: true }));
        }
    };

    // One figure as it is pasted into a rate or a whole-number box, with "."
    // as its decimal point; null when the text is not one figure. A currency
    // sign or code, a percent sign and the unit behind it are passed over;
    // thousands may be grouped by ".", ",", a space or an apostrophe. A mark
    // that stands once is the decimal point, but in a whole-number box
    // "1.000" is a thousand. A whole-number box takes no fraction.
    var figure = function (text, whole) {
        var found = /^([-+]?) ?(?:[A-Z]{2,3}|[A-Za-z]{0,3}[$%\u00a2-\u00a5\u20a0-\u20cf])? ?([-+]?) ?([0-9][0-9.,' ]*|[.,][0-9]+)(?:[^\s0-9.,'()+\-:\/]{1,12})?$/
            .exec(String(text).replace(/\s+/g, ' ').replace(/\u2212/g, '-').replace(/\u2019/g, "'").trim());

        if (!found || (found[1] && found[2])) {
            return null;
        }

        var body = found[3].replace(/[.,' ]+$/, '');
        var at = Math.max(body.lastIndexOf('.'), body.lastIndexOf(','));
        var fraction = '';

        if ((at !== -1) && (body.indexOf(body.charAt(at)) === at) && !(whole && /^[1-9][0-9]{0,2}[.,][0-9]{3}$/.test(body))) {
            fraction = body.slice(at + 1);
            body = body.slice(0, at);
        }

        if (!/^[0-9]*$/.test(fraction)
            || !/^(?:[0-9]*|[0-9]{1,3}([.,' ])(?:[0-9]{2,3}\1)*[0-9]{3})$/.test(body)
            || (whole && /[1-9]/.test(fraction))) {
            return null;
        }

        return (((found[1] || found[2]) === '-') ? '-' : '') + body.replace(/[^0-9]/g, '') + ((fraction && !whole) ? '.' + fraction : '');
    };

    // What a rate or a whole-number box holds after a paste, as a box without
    // a mask does it: the figure takes the place of what is selected, or goes
    // in where the cursor stands. An empty box and a lone zero are replaced.
    // Answers { value, after }, after being how many characters stand behind
    // the cursor; null leaves the box as it was, when the result is no figure
    // or one the box cannot hold.
    var placed = function (text, shown, begin, end, opts, length) {
        var whole = (parseInt(opts.digits, 10) === 0);
        var value = figure(text, whole);

        if (value === null) {
            return null;
        }

        if (/^-?0?$/.test(shown)) {
            begin = 0;
            end = shown.length;
        }

        var after = shown.slice(end).replace(opts.radixPoint, '.');

        value = shown.slice(0, begin).replace(opts.radixPoint, '.') + value + after;

        if (!/^-?[0-9]*(?:\.[0-9]*)?$/.test(value) || !/[0-9]/.test(value) || ((value.charAt(0) === '-') && !opts.allowMinus)) {
            return null;
        }

        // Decimals past the box's length are cut, never whole digits.
        if ((length > 0) && (value.length > length)) {
            if ((value.indexOf('.') === -1) || (value.indexOf('.') > length)) {
                return null;
            }

            value = value.slice(0, length).replace(/\.$/, '');
            after = '';
        }

        if (((opts.min !== null) && (parseFloat(value) < parseFloat(opts.min))) || ((opts.max !== null) && (parseFloat(value) > parseFloat(opts.max)))) {
            return null;
        }

        return { value: value.replace('.', opts.radixPoint), after: after.length };
    };

    window.pgNumberPaste = { figure: figure, placed: placed };

    // The mask types a pasted text into the figure that stands in the box,
    // selected or not. In a money box the pasted figure takes its place; in a
    // rate or a whole-number box it takes the place of what is selected.
    window.addEventListener('paste', function (event) {
        var box = event.target;
        var mask = box && box.inputmask;
        var data = event.clipboardData;

        if (!mask || !data || box.readOnly || box.disabled) {
            return;
        }

        var money = (mask.opts.alias === 'currency');

        if (!money && (((mask.opts.alias !== 'decimal') && (mask.opts.alias !== 'integer')) || (mask.opts.groupSeparator !== ''))) {
            return;
        }

        var text = data.getData('text/plain');
        var value = '';
        var put = null;

        if (money) {
            value = pasted(text, mask.opts);
        } else {
            // The box's own value is '' while it shows only its placeholder.
            put = placed(text, (box.value === '') ? '' : mask._valueGet(true), box.selectionStart, box.selectionEnd, mask.opts, box.maxLength);
            value = put ? put.value : '';
        }

        event.preventDefault();
        event.stopImmediatePropagation();

        if (value !== '') {
            box.value = value;
            mask.pgSeparator = null;

            if (put) {
                var caret = Math.max(0, mask._valueGet(true).length - put.after);
                box.setSelectionRange(caret, caret);
            }

            box.dispatchEvent(new Event('input', { bubbles: true }));
            box.dispatchEvent(new Event('change', { bubbles: true }));
        }
    }, true);

    // Whether a figure is nothing but its zero: 0, 0,00 or -0.
    var loneZero = function (text) {
        return /^-?0(?:[.,]0*)?$/.test(text);
    };

    // A box's figure stands at its right edge, so a click in the empty part
    // puts the cursor before the zero, and 25 typed there became 250. The
    // zero is selected instead, as the Tab key leaves it, and the first digit
    // takes its place. The mask leaves a selection as it finds it.
    window.addEventListener('click', function (event) {
        var box = event.target;
        var mask = box && box.inputmask;

        if (mask && !box.readOnly && !box.disabled && (['currency', 'decimal', 'integer'].indexOf(mask.opts.alias) !== -1)
            && (document.activeElement === box) && loneZero(box.value)) {
            box.setSelectionRange(0, box.value.length);
        }
    }, true);

    // An iPhone leaves the focus in the box when a button is tapped, and
    // Return sends the form from it, so leaving the box is not enough.
    window.addEventListener('focusout', function (event) {
        settle(event.target);
    }, true);
    window.addEventListener('keydown', function (event) {
        if (event.key === 'Enter') {
            settle(event.target);
        }
    }, true);
    ['pointerdown', 'submit'].forEach(function (type) {
        window.addEventListener(type, function (event) {
            if (document.activeElement !== event.target) {
                settle(document.activeElement);
            }
        }, true);
    });

    Inputmask.extendAliases({
        currency: {
            pgDecimals: '',
            preValidation: function (buffer, position, character, selection, opts, maskset, caret, strict) {
                if (!strict && (typeof character === 'string') && (opts.groupSeparator !== '')) {
                    // The buffer runs from the last digit to the first.
                    this.pgSeparator = selection ? null : follow(this.pgSeparator, character, buffer.slice().reverse().join(''), opts);
                }

                return numericPreValidation.apply(this, arguments);
            },
            mask: function (opts) {
                var mask = numericMask.call(this, opts);

                if (opts.substitutes && (opts.groupSeparator !== '') && (opts.groupSeparator !== opts.radixPoint)) {
                    delete opts.substitutes[opts.groupSeparator];
                }

                return mask;
            }
        },
        // Number boxes (rates, days) use the "decimal" alias with "." as the
        // decimal point and no thousands separator. A typed "," becomes "."
        // as it is typed, but the stock alias split a pasted or autofilled
        // value at "." only and dropped the rest, so "8,25" became 825.
        // Without a thousands separator the last "." or "," is the decimal
        // point (as pg_parse_commission_rate() reads it on the server).
        decimal: {
            onBeforeMask: function (value, opts) {
                if ((typeof value === 'string') && (opts.groupSeparator === '') && (opts.radixPoint !== '')) {
                    var last = Math.max(value.lastIndexOf('.'), value.lastIndexOf(','));

                    if (last !== -1) {
                        value = value.slice(0, last).replace(/[.,]/g, '') + opts.radixPoint + value.slice(last + 1);
                    }
                }

                return (typeof numericBeforeMask === 'function') ? numericBeforeMask.call(this, value, opts) : value;
            }
        },
        // The stock alias is a fixed mask (at most four local-part dots and
        // four domain labels, "_" placeholders), so it dropped the dot of a
        // fifth label (ali@mail.cs.hacettepe.edu.tr became ...edutr) and
        // padded a partial value with "@_._". Any run of non-space
        // characters is accepted here; validate_email_address() checks the
        // address on the server.
        email: {
            mask: function (opts) {
                opts.regex = '[^\\s]*';

                return null;
            },
            placeholder: '',
            greedy: false
        }
    });
})();

(() => {
    "use strict";

    // The button pressed on this page: it holds here even where the browser
    // refuses storage or has no room to keep it.
    let chosenTheme = null;

    const getChosenTheme = () => chosenTheme || pgStoredTheme("pinegrap backend color scheme");

    const getPreferredTheme = () => {
        const storedTheme = getChosenTheme();
        if (storedTheme) {
            return storedTheme;
        }
        return window.matchMedia("(prefers-color-scheme: dark)").matches ? "dark" : "light";
    };

    const setTheme = (theme) => {
        const prefersDarkScheme = window.matchMedia("(prefers-color-scheme: dark)").matches;
        const resolvedTheme = theme === "auto" ? (prefersDarkScheme ? "dark" : "light") : theme;

        document.documentElement.setAttribute("data-bs-theme", resolvedTheme);

        // Storage throws where the browser blocks it, the cookie in a
        // sandboxed frame; the scheme then holds for the open page only.
        try {
            localStorage.setItem("pinegrap backend color scheme", theme);
        } catch (e) {}
        try {
            document.cookie = `prefers-color-scheme=${resolvedTheme}`;
        } catch (e) {}

        // Push the resolved theme to every code editor on the page.
        updateCodeEditorTheme(resolvedTheme);
    };

    // The code editors (pg_code_editor_attach() and the screens that build
    // their own keep them in window.pgCodeEditors) follow the scheme.
    const updateCodeEditorTheme = (resolvedTheme) => {
        const editors = window.pgCodeEditors || {};
        Object.keys(editors).forEach(id => {
            const editor = editors[id];
            if (editor && (typeof editor.setTheme === "function") && !(editor.isDestroyed && editor.isDestroyed())) {
                editor.setTheme(resolvedTheme);
            }
        });
    };

    const showActiveTheme = (theme) => {
        document.querySelectorAll("[data-bs-theme-value]").forEach(element => {
            element.classList.remove("active");
        });
        const activeElementId = theme === "auto" ? "theme-auto" : `theme-${theme}`;
        document.getElementById(activeElementId)?.classList.add("active");

        // The switch in the account menu is three buttons for one choice, so
        // each says whether it is the one that is on.
        document.querySelectorAll(".pg-um-themebtn").forEach(button => {
            button.setAttribute("aria-pressed", button.classList.contains("active") ? "true" : "false");
        });
    };

    const onSchemeChange = () => {
        const theme = getChosenTheme();
        if (theme === "auto") {
            setTheme("auto");
        } else if (!theme) {
            // Nothing chosen and nothing could be kept: follow the system.
            const systemTheme = getPreferredTheme();
            setTheme(systemTheme);
            showActiveTheme(systemTheme);
        }
    };

    window.matchMedia("(prefers-color-scheme: dark)").addEventListener("change", onSchemeChange);

    document.addEventListener("DOMContentLoaded", () => {
        const theme = getPreferredTheme();
        setTheme(theme);
        showActiveTheme(theme);

        document.querySelectorAll("[data-bs-theme-value]").forEach(button => {
            button.addEventListener("click", () => {
                const selectedTheme = button.getAttribute("data-bs-theme-value");
                chosenTheme = selectedTheme;
                setTheme(selectedTheme);
                showActiveTheme(selectedTheme);
            });
        });
    });

})();



function setCookie(cname, cvalue, exdays) {
    const d = new Date();
    d.setTime(d.getTime() + (exdays * 24 * 60 * 60 * 1000));
    let expires = "expires=" + d.toUTCString();
    document.cookie = cname + "=" + cvalue + ";" + expires + ";path=/";
}
function getCookie(cname) {
    let name = cname + "=";
    let decodedCookie = decodeURIComponent(document.cookie);
    let ca = decodedCookie.split(';');
    for (let i = 0; i < ca.length; i++) {
        let c = ca[i];
        while (c.charAt(0) == ' ') {
            c = c.substring(1);
        }
        if (c.indexOf(name) == 0) {
            return c.substring(name.length, c.length);
        }
    }
    return "";
}
function lang($string) {
    return window.pgLang($string);
}

// A scheme kept in localStorage; null when there is none or the browser
// refuses storage, where reading window.localStorage itself throws.
function pgStoredTheme(key) {
    try {
        return localStorage.getItem(key);
    } catch (e) {
        return null;
    }
}

function getPreferredTheme() {
    var LocalStorageSoftwarePinegrapTheme = pgStoredTheme('Software_Pinegrap_Theme');
    if (LocalStorageSoftwarePinegrapTheme && LocalStorageSoftwarePinegrapTheme != 'auto') {
        if (LocalStorageSoftwarePinegrapTheme == 'dark') {
            return 'dark';
        } else {
            return 'light';
        }
    } else {
        var OsStorageSoftwarePinegrapTheme = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
        if (OsStorageSoftwarePinegrapTheme == 'dark') {
            return 'dark';
        } else {
            return 'light';
        }
    }
}

function getPreferredThemeColor() {
    // The scheme on <html> first: a button pressed on this page is there even
    // where it could not be kept.
    var LocalStorageSoftwarePinegrapTheme = document.documentElement.getAttribute('data-bs-theme')
        || pgStoredTheme('pinegrap backend color scheme');
    if (LocalStorageSoftwarePinegrapTheme && LocalStorageSoftwarePinegrapTheme != 'auto') {
        if (LocalStorageSoftwarePinegrapTheme == 'dark') {
            return '#fff';
        } else {
            return '#000';
        }
    } else {
        var OsStorageSoftwarePinegrapTheme = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
        if (OsStorageSoftwarePinegrapTheme == 'dark') {
            return '#fff';
        } else {
            return '#000';
        }
    }
}

// Lazy panel pictures start on the animated loading.gif, which loops forever.
// jQuery Lazy leaves that src in place when the real address fails, so a
// missing product, file or contact picture would spin as if still loading.
// onError puts a still, text-free picture mark in its place (the grey of the
// No Image boxes) and keeps the alt the screen drew.
var pgLazyFailedSrc = "data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E"
    + "%3Crect width='64' height='64' fill='%23868e96'/%3E"
    + "%3Cpath d='M18 20h28v24H18z' fill='none' stroke='%23dee2e6' stroke-width='3'/%3E"
    + "%3Cpath d='M18 44l10-12 8 9 5-5 5 8' fill='none' stroke='%23dee2e6' stroke-width='3'/%3E"
    + "%3Cpath d='M14 50L50 14' stroke='%23dee2e6' stroke-width='3'/%3E%3C/svg%3E";

// A plain still square shown instead of the spinning GIF while a picture
// loads, for people who asked their system for less motion: a GIF ignores
// prefers-reduced-motion.
var pgLazyPendingSrc = "data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E"
    + "%3Crect width='64' height='64' fill='%23868e96' fill-opacity='.25'/%3E%3C/svg%3E";

var pgLazyOptions = {
    onError: function (element) {
        $(element).attr('src', pgLazyFailedSrc).addClass('pg-lazy-failed');
    }
};

// The button the panel's Ctrl+S presses in a form: the one named by the
// form's submitshortcut attribute; without it the button marked
// data-pg-save-shortcut (a save button whose name the screen shares with
// Delete or Issue, or that has none), then submit_save, or submit_create
// on a create screen that has no submit_save. A save bar outside the form
// names it in its buttons' form attribute: those are read after the buttons
// inside, and a button that names another form is never taken. Empty when the
// form has none; the shortcut then submits nothing and no button gets its hint.
function pgSaveShortcutButton($form) {
    var names = $form.attr('submitshortcut') ? [$form.attr('submitshortcut')] : ['submit_save', 'submit_create'];
    var $inside = $form.find('button');
    var $buttons = $($inside.get().concat($('button[form]').not($inside).get())).filter(function () {
        return !this.hasAttribute('form') || this.form === $form[0];
    });

    if (!$form.attr('submitshortcut')) {
        var $marked = $buttons.filter('[data-pg-save-shortcut]').first();

        if ($marked.length) {
            return $marked;
        }
    }

    for (var i = 0; i < names.length; i++) {
        var $button = $buttons.filter(function () {
            return this.name === names[i];
        }).first();

        if ($button.length) {
            return $button;
        }
    }

    return $();
}

// Whether the panel's Ctrl+S may press a save in this form: always while no
// modal dialog or drawer is open; while one is, only in a form inside the
// one on top (the one holding the focus, else the last opened) or holding it
// (a drawer whose fields are the page form's). The page
// behind an open dialog is inert: Ctrl+S on a question ("Delete this
// country?") saved the form under it and left the page.
function pgShortcutFormInReach(form, doc) {
    var modals;

    try {
        modals = doc.querySelectorAll('dialog:modal');
    } catch (e) {
        modals = doc.querySelectorAll('dialog[open]');
    }

    if (!modals.length) {
        return true;
    }

    var active = doc.activeElement;
    var top = null;

    for (var i = 0; i < modals.length; i++) {
        if (active && modals[i].contains(active)) {
            top = modals[i];
        }
    }

    top = top || modals[modals.length - 1];

    return !!form && (top.contains(form) || form.contains(top));
}

// Swaps the loading.gif of pictures that have not loaded yet for the still
// square when reduced motion is asked for.
function pgLazyStill($images) {
    if (!window.matchMedia || !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        return;
    }

    $images.each(function () {
        if (/loading\.gif(\?|$)/.test(this.getAttribute('src') || '')) {
            this.setAttribute('src', pgLazyPendingSrc);
        }
    });
}

$(document).ready(function () {


    //update backdrop height.
    update_menu_backdrop_height();

    //init lazy if there is img with lazy class.
    if ($("img.lazy").length > 0) {
        pgLazyStill($("img.lazy"));
        $("img.lazy:not(.delayed)").Lazy(pgLazyOptions);
    }

    // Get the page designer button so that we can add a click event
    // A binding for '#button_bar .page_designer_button' stood here, meant to
    // make Ctrl+G navigate the parent window. It never matched anything:
    // pg_page_shell() draws no #button_bar, and that button has only ever
    // existed in the shell. The shortcut works through the handler further
    // down this file, and through the one in frontend.src.js on the front end.

    // F1 opens the documentation of what is on screen, in a new tab. While the
    // settings dialog is open that is the category in it, not the screen
    // underneath. The help controls are plain links; this only follows one,
    // so a private-labelled site, which prints none, gets nothing here either.
    // The dialog is a Bootstrap 6 <dialog>: open means [open] and not .hiding,
    // it never gets the Bootstrap 5 .show class.
    $(document).on('keydown', function (e) {
        if ((e.key !== 'F1') || e.ctrlKey || e.metaKey || e.altKey || e.shiftKey) {
            return;
        }

        var link = $('#pg_settings_modal[open]:not(.hiding) #pg_settings_modal_help:not(.d-none)').get(0)
            || document.getElementById('help_button')
            || $('#help_link a').get(0);

        if (!link || !link.href) {
            return;
        }

        e.preventDefault();
        window.open(link.href, '_blank', 'noopener');
    });
    $('.software_warning.alert-dismissible,.software_notice.alert-dismissible,.software_error.alert-dismissible').each(function () {
        $(this).addClass('fade');
        $(this).find('button.btn-close').attr('style', '');
    });


    // Orders > Export for Paraşüt Selected. edit_orders.php marks the orders
    // exported, then streams a zip. The form is sent with fetch so the page
    // waits for that zip however long the export takes: a reload or a new
    // navigation before the answer would cancel the download while the
    // orders stay marked. The reload after saving shows the marks and the
    // notice; any answer other than a zip leaves the page as it is. The
    // Confirm button carries the translated wait and error texts.
    function pgParasutOrderExport(form, $button) {
        // The hidden input named "action" shadows form.action.
        var url = form.getAttribute('action');
        var $overlay = $('<div class="pg-parasut-export-wait" role="status" style="z-index: 999;background: color-mix(in srgb, var(--pg-bg-body) 70%, var(--pg-wash-base, transparent));color: var(--pg-fg-body);position: fixed;inset: 0;display: flex;align-items: center;justify-content: center;gap: 1rem;backdrop-filter: blur(4px);font-size: 1.5rem;"></div>');
        $overlay.append('<span class="spinner-border" aria-hidden="true"></span>', $('<span></span>').text($button.attr('data-wait-text') || lang('Please Wait')));
        $('body').prepend($overlay).css('overflow', 'hidden');

        var fail = function () {
            $overlay.remove();
            $('body').css('overflow', '');
            if (typeof window.pgToast === 'function') {
                window.pgToast({ message: $button.attr('data-error-text') || lang('An error occurred.'), variant: 'danger' });
            }
        };

        // A refused export (no complete order selected, a wrong tax rate)
        // answers with a redirect to the list, whose liveform message says
        // why. Followed here, that page would be drawn unseen and use up the
        // message, so the redirect is not followed: the list reloads and
        // prints it.
        fetch(url, { method: 'POST', body: new FormData(form), credentials: 'same-origin', redirect: 'manual' }).then(function (response) {
            if (response.type === 'opaqueredirect') {
                $overlay.remove();
                $('body').css('overflow', '');
                window.location.reload();
                return;
            }
            var type = response.headers.get('Content-Type') || '';
            if (!response.ok || type.indexOf('application/zip') === -1) {
                fail();
                return;
            }
            // The name is sent unquoted: filename=parasut_<date>.zip
            var disposition = response.headers.get('Content-Disposition') || '';
            var match = /filename="?([^";]+)"?/i.exec(disposition);
            var name = match ? match[1].trim() : 'parasut.zip';
            return response.blob().then(function (blob) {
                var href = URL.createObjectURL(blob);
                var link = document.createElement('a');
                link.href = href;
                link.download = name;
                document.body.appendChild(link);
                link.click();
                link.remove();
                // Revoking at once can cut the save short in some browsers.
                window.setTimeout(function () {
                    URL.revokeObjectURL(href);
                    window.location.reload();
                }, 500);
            });
        }).catch(fail);
    }

    // Buttons are never relabelled or held while a request runs. A label
    // swapped to "Saving" and a button kept disabled for a fixed time made
    // screens that save over Ajax wait long after the answer had come back.
    // Double submits are stopped on the form instead (see below), and a
    // screen that sends its own request disables its button for exactly as
    // long as that request runs.
    $('a:not(.no-submit),button[type=submit]:not(.no-submit),button[type=button]:not(.no-submit)').on('click', function (event) {
        var el = $(this);
        var confirm_content = el.attr("data-confirm-content");
        var confirm_action = el.attr("data-confirm-action");
        var value = el.attr("value");
        var result;
        var autoconfirm = false;
        var confirmation = false;
        switch (value) {
            case 'Remove Card Data for Selected':
                document.form.action.value = 'remove_card_data';
                result = true;
                break;
            case 'Export Orders For Parasut':
                document.form.action.value = 'export_orders_for_parasut';
                autoconfirm = true;
                confirmation = true;
                result = true;
                break;
            case 'Delete Selected':
                document.form.action.value = 'delete';
                result = true;
                break;
            case 'Cancel Selected':
                document.form.action.value = 'cancel';
                result = true;
                break;
            case 'Mark Shipped Selected':
                document.form.action.value = 'mark_shipped';
                result = true;
                break;
            case 'Merge Selected':
                document.form.action.value = 'merge';
                result = true;
                break;
            case 'Opt-In Selected':
                document.form.action.value = 'optin';
                result = true;
                break;
            case 'Opt-Out Selected':
                document.form.action.value = 'optout';
                result = true;
                break;
        }
        // A list's bulk action (Delete Selected and the others above) posts
        // document.form itself, so its question can wait for the panel's
        // own dialog: the click is stopped here and the form goes out once
        // the answer is yes. A refusal takes the bulk action back, or a
        // later Ctrl+S or Return would still post it with the selected rows.
        if (result == true && autoconfirm == false && confirm_content && !confirm_action && typeof window.pgConfirm === 'function') {
            // data-confirm-ask: the server words the question for the chosen
            // rows (message, and check for its switch). Without an answer
            // the button's own question is asked and the server's default
            // holds.
            var ask = el.attr('data-confirm-ask');
            if (ask && !el.data('pgAsked')) {
                if (el.data('pgAsking')) {
                    return false;
                }
                el.data('pgAsking', true);
                var asked = new FormData(document.form);
                asked.append(ask, '1');
                fetch(document.form.getAttribute('action') || window.location.href, { method: 'POST', body: asked, credentials: 'same-origin' }).then(function (response) {
                    return response.ok ? response.json() : null;
                }).catch(function () {
                    return null;
                }).then(function (answer) {
                    el.removeData('pgAsking').data('pgAsked', { answer: answer }).trigger('click').removeData('pgAsked');
                });
                return false;
            }
            var answer = (ask && el.data('pgAsked').answer) || {};
            var check = answer.check || null;
            var checkName = el.attr('data-confirm-check-name') || '';
            // Further switches the server's answer brings, each with a name
            // of its own.
            var checks = answer.checks || [];
            window.pgConfirm({
                title: $.trim(el.text()) || lang('Confirm'),
                message: answer.message || confirm_content,
                check: check,
                checks: checks,
                link: el.attr('data-confirm-link-href') ? { href: el.attr('data-confirm-link-href'), text: el.attr('data-confirm-link-text') || '' } : null,
                confirmText: $.trim(el.text()) || lang('OK'),
                cancels: el.is('[data-confirm-cancels]'),
                variant: value == 'Delete Selected' ? 'danger' : 'primary',
                refused: answer.refused === true
            }).then(function (ok) {
                if (ok) {
                    if (checkName !== '') {
                        pgConfirmCheckField(document.form, checkName + '_shown', check !== null);
                        pgConfirmCheckField(document.form, checkName, check !== null && check.checked === true);
                    }
                    checks.forEach(function (extra) {
                        pgConfirmCheckField(document.form, extra.name, extra.checked === true);
                    });
                    document.form.submit();
                } else {
                    document.form.action.value = '';
                }
            });
            return false;
        }
        // A single record's button (Delete on Edit User) asks in the panel's
        // dialog too: the click is stopped, and a yes sends it again, which
        // lands here already answered (pgConfirmClick()). The browser's box
        // stays for a page without the dialog and for a bulk action that
        // goes on to data-confirm-action.
        if (autoconfirm == false && confirm_content) {
            if (window.pgConfirmAnswered && window.pgConfirmAnswered(this)) {
                confirmation = true;
            } else if (result != true && typeof window.pgConfirm === 'function') {
                window.pgConfirmClick(this, event);
                return false;
            } else if (confirm(confirm_content) == true) {
                confirmation = true;
            }
        }
        if (confirm_content || autoconfirm == true) {
            if (confirmation == true) {
                // The Paraşüt export answers with a zip; it is fetched and
                // saved, then the page reloads to show the marks and notice.
                if (value == 'Export Orders For Parasut') {
                    // The dialog's fields go out as FormData, never through a
                    // form submit, so the browser checks them only here.
                    var taxRate = document.getElementById('tax_rate_for_parasut');
                    if (taxRate && !taxRate.reportValidity()) {
                        return false;
                    }
                    pgUI.dialog.hide('#xlsl_setup_modal');
                    pgParasutOrderExport(document.form, el);
                    return true;
                }

                //if form need to be send also send it.
                if (result == true) {
                    document.form.submit();
                }
                if (confirm_action && confirm_action == 'history-back') {
                    history.go(-1);
                }
                return true;
            } else {
                // Refused: the bulk action written above is taken back, or a
                // later Ctrl+S or Return would still post it with the
                // selected rows.
                if (result == true) {
                    document.form.action.value = '';
                }
                return false;
            }
        }
    });

    // A double click, or Enter pressed twice, must not send the same form or
    // open the same link twice: some of them do something (create, delete,
    // duplicate) rather than only show a page. The guard lives on the form
    // or link, not on the button: nothing on screen changes, and the
    // submitting button keeps its name and value in the request (a disabled
    // button would drop them). It only lasts a moment, because a request
    // whose answer is a download leaves the page where it is and has to be
    // repeatable straight away.
    //
    // Another button of the same form is no second press of the first: it asks
    // for something else (one file or several, another backup), so it is sent.
    // The browser then waits for its answer alone, and a line says so in case
    // the first one had not come yet.
    //
    // Installed once per window: a second copy would find the form just
    // marked by the first and cancel the submit.
    if (!window.pgSubmitGuard) {
        window.pgSubmitGuard = true;

        var pg_sent = new WeakMap();

        // '' for a first press, 'again' for the same one, 'other' for another
        // button. A send whose button is not known counts as the same.
        var pg_just_sent = function (el, button) {
            var now = Date.now();
            var last = pg_sent.get(el);
            var recent = !!last && ((now - last.time) < 3000);

            if (recent && (!button || !last.button || (last.button === button))) {
                return 'again';
            }

            pg_sent.set(el, { time: now, button: button || null });

            return recent ? 'other' : '';
        };

        // An answer that opens in another tab or frame leaves this page as
        // it is; sending again from here is a new request.
        var pg_opens_here = function (target) {
            return !target || (target.toLowerCase() === '_self');
        };

        // Both listeners are on window, so they run after every handler on
        // the element and on document: a screen that sends the form over
        // Ajax, or handles the link itself, has cancelled the event by then
        // and is left alone.
        window.addEventListener('submit', function (e) {
            var form = e.target;

            if (e.defaultPrevented || !form || (form.nodeName !== 'FORM')) {
                return;
            }

            if (!pg_opens_here((e.submitter && e.submitter.getAttribute('formtarget')) || form.getAttribute('target'))) {
                return;
            }

            var press = pg_just_sent(form, e.submitter);

            if (press === 'again') {
                e.preventDefault();
            } else if (press === 'other') {
                // Said once the listeners behind this one are done: the form
                // keeper holds a second send of typed work.
                window.setTimeout(function () {
                    if (!e.defaultPrevented && window.pgToast) {
                        window.pgToast({ message: lang('This button is answered now. If the answer to the button you pressed just before has not come, press that button again.') });
                    }
                }, 0);
            }
        });

        window.addEventListener('click', function (e) {
            if (e.defaultPrevented || (e.button !== 0) || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) {
                return;
            }

            var link = (e.target && e.target.closest) ? e.target.closest('a[href]') : null;

            if (!link || link.hasAttribute('download') || !pg_opens_here(link.getAttribute('target'))) {
                return;
            }

            var href = link.getAttribute('href');

            if (!href || (href.charAt(0) === '#') || /^\s*javascript:/i.test(href)) {
                return;
            }

            if (pg_just_sent(link) === 'again') {
                e.preventDefault();
            }
        });

        // A send another script stopped after this guard counted it
        // (pg_form_keeper.js): the next press is a first one.
        window.pgSubmitGuardForget = function (el) {
            pg_sent.delete(el);
        };

        // Back to this page from the history: everything on it can be sent
        // again.
        window.addEventListener('pageshow', function (e) {
            if (e.persisted) {
                pg_sent = new WeakMap();
            }
        });
    }



    // Add keyboard shortcuts.
    $(window).bind('keydown', function (event) {
        if (event.ctrlKey || event.metaKey) {
            switch (window.pgCtrlShortcut(event)) {
                // Add keyboard shortcut (Ctrl+D) for fullscreen toggle
                // for when focus is on the toolbar.
                case 'd':
                    // Ctrl+D in a Mac's text field deletes forward.
                    if (window.pgCtrlKeyEdits(event, window.pgIsMacKeyboard())) {
                        break;
                    }

                    event.preventDefault();
                    var fullscreen_toggle = $(parent.document).find('#software_fullscreen_toggle');

                    if (fullscreen_toggle.length) {

                        event.preventDefault();
                        fullscreen_toggle.click();
                    } else {
                        // The button in the bar: the drawer on a phone, the
                        // next of the three menu states on a wide screen.
                        event.preventDefault();
                        $('#menu_mode_toggle').trigger('click');
                    }
                    break;

                // Add keyboard shortcut (Ctrl+E) for edit mode,
                // for when focus is on the toolbar.
                case 'e':
                    var grid_toggle = $(parent.document).find('#grid_toggle');

                    // A page built in the Page Design Studio has no edit-mode
                    // toggle but a button that opens the editor, as the site
                    // page's own shortcut knows (frontend.src.js).
                    if (!grid_toggle.length) {
                        grid_toggle = $(parent.document).find('#pg_visual_edit');
                    }

                    if (grid_toggle.length) {
                        event.preventDefault();

                        // Timeout resolves Firefox bug.
                        setTimeout(function () {
                            grid_toggle.click();
                        }, 0);
                    }

                    break;

                // Page designer shortcut (Ctrl+G).
                case 'g':
                    var page_designer_button = $('.page_designer_button');

                    // On a front-end page this handler runs inside the toolbar
                    // iframe, but the button moved out of it: it is on the page
                    // itself now, in the panel behind the SEO ring. Same origin,
                    // so the document above is readable — guarded anyway,
                    // because a screen can be framed by something else.
                    if ((page_designer_button.length == 0) && (window.parent !== window)) {
                        try {
                            page_designer_button = $(window.parent.document).find('.page_designer_button');
                        } catch (e) {
                            page_designer_button = $();
                        }
                    }

                    if (page_designer_button.length) {
                        event.preventDefault();

                        // Timeout is necessary in order to workaround Firefox bug
                        // with Ctrl+G where it would still open find area,
                        // even though we run preventDefault above.
                        setTimeout(function () {
                            page_designer_button.click();
                        }, 0);
                    }

                    break;
                case 'q':
                    if (document.getElementById('notifications') && window.pgUI) {
                        event.preventDefault();
                        // Ctrl+Q opens and closes the bell's drawer, on the
                        // panel and in the site's toolbar. The timeout works
                        // around Firefox, which still opened its find bar
                        // after preventDefault.
                        setTimeout(function () {
                            pgUI.drawer.toggle('#notifications');
                        }, 0);
                    }

                    break;
                case 's':
                    // A dialog or editor that saves on Ctrl+S itself (Site
                    // Settings, a code editor dialog) has already taken the
                    // key. Going on would also submit the screen behind it:
                    // that form was saved, the page reloaded and the dialog
                    // closed before its own answer arrived.
                    if (event.isDefaultPrevented()) {
                        break;
                    }

                    // Forms that only act (delete, bulk actions, pause or
                    // cancel) carry "disable_shortcut" and are never taken.
                    // The shortcut only presses a form's save button (its
                    // submitshortcut attribute, default submit_save), so the
                    // button's own click handlers and confirmation run; a form
                    // without one is never submitted, because a bare submit
                    // skipped them and posted a refused or unconfirmed action.
                    var form = $(document.activeElement).closest('form:not(.disable_shortcut)');
                    if (!form.length) {
                        // No focused form: the first visible safe form that has
                        // a save button. A form inside a closed dialog (the
                        // settings modal on every screen) is not visible.
                        form = $('form:not(.disable_shortcut)').filter(':visible').filter(function () {
                            return pgSaveShortcutButton($(this)).length > 0 && pgShortcutFormInReach(this, document);
                        }).first();
                    }

                    // An open dialog or drawer with no save of its own takes
                    // the key: nothing behind it is saved, and the browser's
                    // Save Page does not open over it.
                    if (form.length && !pgShortcutFormInReach(form[0], document)) {
                        form = $();
                    }

                    if (!form.length && !pgShortcutFormInReach(null, document)) {
                        event.preventDefault();
                    }

                    if (form.length) {
                        event.preventDefault();

                        var button = pgSaveShortcutButton(form);

                        if (button.length) {
                            button[0].click();
                        }
                    }

                    break;

            }
        }
    });



    // The Ctrl+S hint goes only on the button the shortcut presses; a form
    // without its save button gets no hint on any other button.
    $('form:not(.disable_shortcut)').each(function () {
        var button = pgSaveShortcutButton($(this));

        if (button.length) {
            var title = button.prop('title');
            if (title !== '') {
                button.prop('title', title + ' (Ctrl+S | \u2318+S)');
            } else {
                button.prop('title', 'Ctrl+S | \u2318+S');
            }
        }
    });


    // Return in a text field presses the form's first submit button. A save
    // bar lists its buttons ghost, quiet, filled, so it starts with a hidden
    // nameless submit (pg_save_bar_return_button()) whose press goes on to
    // the bar's save: its button marked data-pg-save-shortcut, else its
    // first filled button, else the form's save button. That button's own
    // click handlers and question run as on a click.
    $(document).on('click', 'button[data-pg-return-save]', function (event) {
        event.preventDefault();

        var $bar = $(this).closest('nav');
        var target = $bar.find('[data-pg-save-shortcut]').not(':disabled, .disabled').first();

        if (!target.length) {
            target = $bar.find('.btn-solid.theme-success, .btn-solid.theme-primary')
                .not(':disabled, .disabled, [data-pg-return-save]').first();
        }

        if (!target.length && this.form) {
            target = pgSaveShortcutButton($(this.form));
        }

        if (target.length) {
            target[0].click();
        }
    });


    //classic Tooltips
    var classicTooltips = $('[data-bs-toggle="tooltip"]').each(function () {
        pgUI.tooltip.get(this, { placement: 'auto' });
    });
    classicTooltips.on('click', function () {
        classicTooltips.each(function () {
            pgUI.tooltip.hide(this);
        });
    });
    //classic popover
    // An empty data-bs-title or data-bs-content (a title a script fills in
    // later) reads as null in Bootstrap, whose type check then throws; an
    // empty string given here wins over the attribute. One element that still
    // fails must not stop the rest of this ready block (the main menu below).
    $('[data-bs-toggle="popover"]:not([ data-bs-custom-class="contextmenu"])').each(function () {
        var popoverOptions = {
            placement: 'auto',
            html: true
        };
        if (this.getAttribute('data-bs-title') === '') {
            popoverOptions.title = '';
        }
        if (this.getAttribute('data-bs-content') === '') {
            popoverOptions.content = '';
        }
        try {
            pgUI.popover.get(this, popoverOptions);
        } catch (error) {
            if (window.console) {
                console.error(error);
            }
        }
    });


    /*
     * The main menu (output_header(), includes/fn/output.php).
     *
     *  - lg and up: the sidebar shares the grid with the content, in one of three
     *    states -- expanded (icons and labels), collapsed (the icon rail) or
     *    hidden (no column at all). The button in the bar walks them in that
     *    order, one click at a time: mini, open, hidden, mini again. The state
     *    is kept in the softwaremenustatus cookie, which the server reads to
     *    draw the page in it (pg_menu_state()). A navigator screen (the
     *    Workspace, the File Manager, the Catalog Manager) shows it open or
     *    as the rail only, kept in softwaremenunav (pg_menu_navigator_state()).
     *  - below lg: the sidebar is an off-canvas drawer that slides over the
     *    content, opened and shut by the same button in the bar. The drawer
     *    state is transient and deliberately NOT written to the cookie --
     *    otherwise opening the menu once on a phone would silently rewrite the
     *    desktop preference.
     *
     * The drawer uses its own .drawer-open class instead of .expanded because
     * .expanded is rendered server side from the cookie and would flash the drawer
     * open on every mobile page load.
     */
    var MENU_DRAWER_BREAKPOINT = 1024;
    var MENU_STATES = ['expanded', 'collapsed', 'hidden'];
    // How wide each wide-screen state's grid column is, in order.
    var MENU_STATE_RANK = { hidden: 0, collapsed: 1, expanded: 2 };
    // The panel this tab keeps open (initMenuPanels()). Assigned up here: the
    // init calls below run before the rest of this section is reached.
    var MENU_PANEL_KEY = 'pgMenuPanel';
    // A screen whose own navigation sits in a panel of the menu (the
    // Workspace list, the explorer's tree) shows the menu open on a wide
    // screen, or narrowed to the rail, never hidden. Its choice is kept apart
    // in softwaremenunav, so the other screens keep theirs (the server draws
    // it: pg_menu_navigator_state()). Read up here for the same reason.
    var MENU_NAVIGATOR = document.querySelector('.software-container[data-pg-menu-navigator]') !== null;
    // A screen that needs its whole width (Page Design Studio, output_header()'s
    // menu_drawer) keeps the menu as the phone's drawer at every width, opened
    // by a button of its own instead of the bar's. Read up here too.
    pgSiteBarPhoneDrawer();
    var MENU_DRAWER_ONLY = document.querySelector('.software-container.menu-drawer-only') !== null;
    // Such a screen draws no top bar: its controls stand at the head and the
    // foot of the drawer (pg_menu_drawer_bar()), so a menu or a window one of
    // them opens leaves the drawer open under it.
    var MENU_BAR_IN_DRAWER = document.querySelector('.software-container.pg-bar-in-drawer') !== null;

    // The bar over a site page (toolbar.php) is a frame as wide as the site
    // page's layout viewport. A phone widens that viewport to a page wider
    // than its screen, so the frame passed for a wide screen and showed the
    // menu open from the desktop cookie, the bar laid out as on a desktop.
    // There the device's screen decides: on a phone the menu stays the shut
    // drawer whatever the frame's width.
    function pgSiteBarPhoneDrawer() {
        var container = document.querySelector('.software-container');

        if (!container || !document.body || !document.body.classList.contains('toolbar')) {
            return;
        }

        if (window.screen && (window.screen.width > 0) && (window.screen.width < MENU_DRAWER_BREAKPOINT)) {
            container.classList.add('menu-drawer-only');
        }
    }
    // Every button that opens and shuts the drawer: the bar's, and a screen's
    // own marked data-pg-menu-drawer-toggle.
    var MENU_TOGGLES = '#menu_mode_toggle, [data-pg-menu-drawer-toggle]';
    // The opener the drawer was last opened from, to give the focus back to.
    var menuDrawerOpener = null;
    // Set once initMenuPanels() has run: until then a change of the menu's
    // state opens no panel by itself (autoMenuPanel()).
    var menuPanelsReady = false;
    var menuBackdrop = null;

    initMenuToggle();                 // The button in the bar: mini, open, hidden (open and mini on a navigator screen; the drawer on a phone)
    initMenuDrawer();                 // Scrim, Escape, outside click, header menus
    initResizeCollapseHandler();      // Keeps the two modes in sync across resizes
    initMenuPanels();                 // Rows that open their entries inside the menu
    initMenuDay();                    // The Calendars icon's day moves on at the site's midnight
    initMenuMotion();                 // The icons keep still while the rail widens or narrows

    function isMenuDrawerMode() {
        return MENU_DRAWER_ONLY || (window.innerWidth < MENU_DRAWER_BREAKPOINT);
    }

    function isMenuDrawerOpen() {
        return $('.software-container').hasClass('drawer-open');
    }

    function getMenuBackdrop() {
        if (menuBackdrop && menuBackdrop.parentNode) {
            return menuBackdrop;
        }
        menuBackdrop = document.createElement('div');
        menuBackdrop.className = 'software-menu-backdrop pg-print-none';
        menuBackdrop.setAttribute('aria-hidden', 'true');
        document.body.appendChild(menuBackdrop);
        return menuBackdrop;
    }

    function openMenuDrawer() {
        var backdrop = getMenuBackdrop();
        $('.software-container').addClass('drawer-open');
        paintMenuToggle();
        // Next frame, so the element is in the DOM before the opacity transition
        // runs; not for a drawer shut again in between.
        window.requestAnimationFrame(function () {
            if (isMenuDrawerOpen()) {
                backdrop.classList.add('show');
            }
        });
    }

    function closeMenuDrawer() {
        $('.software-container').removeClass('drawer-open');
        paintMenuToggle();
        if (menuBackdrop) {
            menuBackdrop.classList.remove('show');
        }
    }

    // Opens or shuts the drawer; true when it opened it.
    function toggleMenuDrawer() {
        if (isMenuDrawerOpen()) {
            closeMenuDrawer();
            return false;
        }

        openMenuDrawer();
        return true;
    }

    // The drawer comes before the bar in the page, so the focus left on the
    // button that opened it would Tab on through the bar and never reach a
    // row: it goes into the drawer, to the open panel's way back, else the
    // current row, else the first. The drawer is no longer inert by now
    // (openMenuDrawer() painted it).
    function focusMenuDrawer() {
        var menu = document.getElementById('menu');

        if (!menu || !isMenuDrawerOpen()) {
            return;
        }

        var target = menu.querySelector('.pg-menu-panel.is-open [data-pg-menu-back]')
            || menu.querySelector('.pg-menu-main .list-group-item.active')
            || menu.querySelector('.pg-menu-main .list-group-item');

        if (target) {
            target.focus({ preventScroll: true });
        }
    }

    // The order the button in the bar walks the wide-screen states in.
    var MENU_STATE_NEXT = { collapsed: 'expanded', expanded: 'hidden', hidden: 'collapsed' };

    // The wide-screen state the cookie holds; on a navigator screen open
    // unless it was narrowed there.
    function savedMenuState() {
        if (MENU_NAVIGATOR) {
            return (getCookie('softwaremenunav') === 'collapsed') ? 'collapsed' : 'expanded';
        }

        var state = getCookie('softwaremenustatus');
        return (MENU_STATES.indexOf(state) === -1) ? 'collapsed' : state;
    }

    // The wide-screen state on screen now, read off the container.
    function shownMenuState() {
        var container = $('.software-container');

        if (container.hasClass('menu-hidden')) {
            return 'hidden';
        }

        return container.hasClass('expanded') ? 'expanded' : 'collapsed';
    }

    // The shut drawer only slides off screen, so its links would stay in the
    // tab order and the reading order: inert takes them out until it opens.
    // Wide screens never set it.
    function paintMenuInert() {
        var sidebar = document.querySelector('.software-sidebar');

        if (!sidebar) {
            return;
        }

        if (isMenuDrawerMode() && !isMenuDrawerOpen()) {
            sidebar.setAttribute('inert', '');
        } else {
            sidebar.removeAttribute('inert');
        }
    }

    // Names on the button in the bar what it does here: below lg whether the
    // drawer is open, above it the state the menu is in. The picture follows
    // from the stylesheet.
    function paintMenuToggle() {
        var toggle = document.getElementById('menu_mode_toggle');
        var label;

        paintMenuInert();
        paintMenuDrawerToggles();

        if (!toggle) {
            return;
        }

        if (isMenuDrawerMode()) {
            var open = isMenuDrawerOpen();

            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            label = toggle.getAttribute(open ? 'data-label-hide' : 'data-label-show');
        } else {
            var state = shownMenuState();

            toggle.setAttribute('aria-expanded', (state !== 'hidden') ? 'true' : 'false');
            label = toggle.getAttribute('data-label-view') + ': ' + toggle.getAttribute('data-label-' + state);
        }

        if (label) {
            toggle.setAttribute('aria-label', label);
            toggle.setAttribute('title', label + ' (Ctrl+D)');
        }
    }

    // A screen's own drawer openers only ever open and shut the drawer.
    function paintMenuDrawerToggles() {
        var open = isMenuDrawerOpen();

        $('[data-pg-menu-drawer-toggle]').each(function () {
            var label = this.getAttribute(open ? 'data-label-hide' : 'data-label-show');

            this.setAttribute('aria-expanded', open ? 'true' : 'false');

            if (label) {
                this.setAttribute('aria-label', label);
                this.setAttribute('title', label);
            }
        });
    }

    // The button to give the focus back to when the drawer shuts.
    function menuDrawerToggle() {
        if (menuDrawerOpener && document.body.contains(menuDrawerOpener)) {
            return menuDrawerOpener;
        }

        return document.querySelector(MENU_TOGGLES);
    }

    // Draws a wide-screen state on the container, the menu and the button.
    // The grid column is never animated: animating it lays the whole page
    // out again on every frame. A column that grows waits for the rail's
    // slide to end (.pg-menu-grows, the rail slides over the content); one
    // that shrinks follows at once, under the rail that is still narrowing.
    function paintMenuState(state) {
        $('.software-container').toggleClass('pg-menu-grows', MENU_STATE_RANK[state] > MENU_STATE_RANK[shownMenuState()]);
        $('#menu, .software-container').toggleClass('expanded', state === 'expanded');
        $('.software-container').toggleClass('menu-hidden', (state === 'hidden') && ($('#menu').length > 0));

        paintMenuToggle();
        settleMenuPanel();
    }

    // Chooses a wide-screen state and remembers it, for a year rather than the
    // day the old expand/collapse cookie lasted. A navigator screen keeps its
    // own, open or narrowed.
    function setMenuState(state) {
        if (MENU_NAVIGATOR) {
            if ((state !== 'expanded') && (state !== 'collapsed')) {
                return;
            }

            setCookie('softwaremenunav', state, 365);
            paintMenuState(state);
            return;
        }

        if (MENU_STATES.indexOf(state) === -1) {
            return;
        }

        setCookie('softwaremenustatus', state, 365);
        paintMenuState(state);
    }

    // The state the button in the bar moves a wide screen on to: mini, open,
    // hidden in turn, or on a navigator screen open and narrowed in turn.
    function nextMenuState() {
        var shown = shownMenuState();

        if (MENU_NAVIGATOR) {
            return (shown === 'expanded') ? 'collapsed' : 'expanded';
        }

        return MENU_STATE_NEXT[shown];
    }

    function initMenuToggle() {
        // The button in the bar: the drawer below lg, the next state above.
        $('#menu_mode_toggle').on('click', function (e) {
            e.preventDefault();

            if (isMenuDrawerMode()) {
                menuDrawerOpener = this;

                if (toggleMenuDrawer()) {
                    focusMenuDrawer();
                }

                return;
            }

            setMenuState(nextMenuState());
        });

        // A screen's own opener: the drawer, whatever the width.
        $(document).on('click', '[data-pg-menu-drawer-toggle]', function (e) {
            e.preventDefault();
            menuDrawerOpener = this;

            if (toggleMenuDrawer()) {
                focusMenuDrawer();
            }
        });

        // The close button at the drawer's head: the focus goes back to the
        // opener, as with Escape, not left behind in the inert drawer.
        $(document).on('click', '[data-pg-menu-drawer-close]', function (e) {
            e.preventDefault();
            closeMenuDrawer();

            var toggle = menuDrawerToggle();

            if (toggle) {
                toggle.focus();
            }
        });
    }

    function initMenuDrawer() {
        // Scrim tap closes. Bound on document because the element is created lazily.
        $(document).on('click', '.software-menu-backdrop', function () {
            closeMenuDrawer();
        });

        // Tapping the page behind the drawer closes it too; not a layer
        // that belongs to the menu while it is in use ([data-pg-menu-hold]:
        // the tree's own menu, whose Rename edits a row in the drawer).
        $('.software-content').on('click', function (e) {
            if (e.target && e.target.closest && e.target.closest('[data-pg-menu-hold]')) {
                return;
            }

            // Nor a screen's own opener in the content, whose click toggles
            // the drawer itself.
            if (e.target && e.target.closest && e.target.closest('[data-pg-menu-drawer-toggle]')) {
                return;
            }

            if (isMenuDrawerMode() && isMenuDrawerOpen()) {
                closeMenuDrawer();
            }
        });

        // Following any menu link should not leave the drawer open behind the new page
        // in browsers that restore the DOM from the back-forward cache. A row
        // with a panel opens the panel in the drawer instead (initMenuPanels()).
        $('#menu').on('click', 'a[href]:not([data-pg-menu-panel])', function () {
            if (isMenuDrawerMode()) {
                closeMenuDrawer();
            }
        });

        // A panel open in the drawer goes back first, wherever the focus is;
        // the next Escape closes the drawer.
        $(document).on('keydown', function (e) {
            if ((e.key === 'Escape' || e.key === 'Esc') && isMenuDrawerOpen()) {
                // Escape shuts the window or the menu a tool of the drawer
                // opened, not the drawer under it.
                if (MENU_BAR_IN_DRAWER && document.querySelector('dialog[open], #header .menu.show')) {
                    return;
                }

                if ($('#menu').hasClass('pg-menu-drilled')) {
                    backMenuPanel({ animate: true, focus: true });
                    return;
                }

                // Focus on a row would stay behind, off screen, in the
                // inert drawer: it goes back to the button that opened it.
                var active = document.activeElement;
                var inMenu = !!(active && active.closest && active.closest('.software-sidebar'));

                closeMenuDrawer();

                var toggle = menuDrawerToggle();

                if (inMenu && toggle) {
                    toggle.focus();
                }
            }
        });

        // Focus leaving the open drawer shuts it, as it shuts the widened
        // rail of a wide screen: the sidebar comes before the screen in the
        // page, so Tab past its last row would walk the controls under the
        // scrim. Not for a layer that belongs to the menu ([data-pg-menu-hold])
        // or the bar button, whose own click toggles the drawer. Focus with no
        // relatedTarget (a frame, a blank spot) is read on the next turn.
        function drawerLostFocus(next) {
            if (!isMenuDrawerMode() || !isMenuDrawerOpen() || !next || (next === document.body) || (next.nodeType !== 1)) {
                return;
            }

            if (next.closest('.software-sidebar') || next.closest('[data-pg-menu-hold]') || next.closest(MENU_TOGGLES)) {
                return;
            }

            // A window opened from a tool at the drawer's head (search, Site
            // Settings, the bell) stands over it; the drawer waits under it.
            if (MENU_BAR_IN_DRAWER && next.closest('dialog[open]')) {
                return;
            }

            closeMenuDrawer();
        }

        $('.software-sidebar').on('focusout', function (e) {
            var next = e.relatedTarget;

            if (next) {
                drawerLostFocus(next);
            } else {
                window.setTimeout(function () {
                    drawerLostFocus(document.activeElement);
                }, 0);
            }
        });

        // A menu of the header opens over the screen below it, and the drawer
        // is drawn above the header's layer: left open, it would cover the
        // account sheet on a phone. Opening any of them puts the drawer away.
        // Where the header's controls are in the drawer, their menus open
        // over it and it stays.
        pgUI.menu.on('#header', 'show', function () {
            if (!MENU_BAR_IN_DRAWER && isMenuDrawerOpen()) {
                closeMenuDrawer();
            }
        });
    }

    // Keep the two modes consistent when the viewport crosses the breakpoint.
    function initResizeCollapseHandler() {
        var wasDrawerMode = null;

        function syncMenuMode() {
            var drawerMode = isMenuDrawerMode();
            if (drawerMode === wasDrawerMode) {
                return;
            }
            wasDrawerMode = drawerMode;

            closeMenuDrawer();

            if (drawerMode) {
                // Entering drawer mode: set the wide-screen state aside without
                // touching the cookie, so the desktop preference survives.
                $('#menu, .software-container').removeClass('expanded');
                $('.software-container').removeClass('menu-hidden');
                paintMenuToggle();
            } else {
                // Back to the wide screen: whatever the user last chose there
                // (for this kind of screen).
                paintMenuState(savedMenuState());
            }

            settleMenuPanel();
        }

        $(window).on('load resize orientationchange', syncMenuMode);
        syncMenuMode();
    }

    /*
     * Panels of the main menu (output_menu(), pg_menu_panel()).
     *
     * A row with several entries carries data-pg-menu-panel. A plain click on
     * it shows that panel in place of the rows; the arrow at the panel's head,
     * or Escape, brings the rows back. A click with a modifier key or the
     * middle button is left to the browser, so the row's own screen still
     * opens in a new tab, and the right mouse button gets the browser's own
     * menu: the rows no longer have a menu of their own there.
     *
     * The collapsed rail has no room for a panel, so there the click widens
     * the rail over the content (.pg-menu-peek) for as long as the panel is
     * open; the way back, Escape, a click outside or focus leaving the menu
     * put it back to the rail.
     *
     * While the menu shows its labels the open panel is kept for this tab
     * (sessionStorage), and the next page opens it again when it is about
     * that page -- one of its entries is the page, or its row is the page's
     * row -- so a panel stays open while its entries are followed.
     */
    function storeMenuPanel(id) {
        try {
            if (id) {
                window.sessionStorage.setItem(MENU_PANEL_KEY, id);
            } else {
                window.sessionStorage.removeItem(MENU_PANEL_KEY);
            }
        } catch (e) {
            // Storage refused (private mode, a full quota): the panel is simply not kept.
        }
    }

    function storedMenuPanel() {
        try {
            return window.sessionStorage.getItem(MENU_PANEL_KEY) || '';
        } catch (e) {
            return '';
        }
    }

    // The collapsed rail of a wide screen (hidden counts too): the one state
    // with no room for a panel unless the rail is widened.
    function isMenuRail() {
        return !isMenuDrawerMode() && !$('#menu').hasClass('expanded');
    }

    function isMenuPeek() {
        return $('.software-container').hasClass('pg-menu-peek');
    }

    // aria-expanded on the row and the entries whose panels are open: the
    // open panel, and the panel holding the entry it was opened from.
    function paintMenuPanelRows(menu, panel) {
        var open = [];
        var guard = 0;

        while (panel && (guard++ < 4)) {
            open.push(panel.id);

            var entry = document.getElementById(panel.getAttribute('data-pg-menu-row'));

            panel = (entry && (typeof entry.closest === 'function')) ? entry.closest('.pg-menu-panel') : null;
        }

        Array.prototype.forEach.call(menu.querySelectorAll('[data-pg-menu-panel]'), function (row) {
            row.setAttribute('aria-expanded', (open.indexOf(row.getAttribute('data-pg-menu-panel')) !== -1) ? 'true' : 'false');
        });
    }

    function openMenuPanel(panel, options) {
        var menu = document.getElementById('menu');

        if (!menu || !panel) {
            return;
        }

        options = options || {};

        Array.prototype.forEach.call(menu.querySelectorAll('.pg-menu-panel.is-open'), function (open) {
            if (open !== panel) {
                open.classList.remove('is-open');
            }
        });

        menu.classList.toggle('pg-menu-animate', !!options.animate);
        // Back to a first-level panel it comes in from the left, like the rows.
        menu.classList.toggle('pg-menu-returning', !!options.back);

        // The row it was opened from, which need not be the row it belongs
        // to (the pinned My Notes row opens the Workspace list): the way
        // back puts the focus there. Opened by itself, it has none.
        if (options.opener && options.opener.id) {
            panel.setAttribute('data-pg-menu-opener', options.opener.id);
        } else if (!options.back) {
            panel.removeAttribute('data-pg-menu-opener');
        }

        panel.classList.add('is-open');
        menu.classList.add('pg-menu-drilled');
        paintMenuPanelRows(menu, panel);

        if (isMenuRail()) {
            $('.software-container').addClass('pg-menu-peek');
            storeMenuPanel('');
        } else {
            storeMenuPanel(panel.id);
        }

        var body = menu.querySelector('.menu-body');

        if (body) {
            body.scrollTop = 0;
        }

        if (options.focus) {
            var back = panel.querySelector('[data-pg-menu-back]');

            if (back) {
                back.focus({ preventScroll: true });
            }
        }

        // For a panel a script fills when it is first shown (the Workspace
        // list, workspace_side.js).
        if (typeof window.CustomEvent === 'function') {
            panel.dispatchEvent(new CustomEvent('pg:menu-panel-open', { bubbles: true }));
        }
    }

    // Back one step: from a second-level panel to the panel that holds the
    // entry it was opened from, from a first-level panel to the rows.
    function backMenuPanel(options) {
        var menu = document.getElementById('menu');
        var open = menu ? menu.querySelector('.pg-menu-panel.is-open') : null;
        var entry = open ? document.getElementById(open.getAttribute('data-pg-menu-row')) : null;
        var parent = (entry && (typeof entry.closest === 'function')) ? entry.closest('.pg-menu-panel') : null;

        options = options || {};

        if (!parent) {
            closeMenuPanel(options);
            return;
        }

        openMenuPanel(parent, { animate: options.animate, back: true });

        if (options.focus) {
            entry.focus();
        }
    }

    function closeMenuPanel(options) {
        var menu = document.getElementById('menu');

        if (!menu) {
            return;
        }

        options = options || {};

        var open = menu.querySelector('.pg-menu-panel.is-open');

        menu.classList.toggle('pg-menu-animate', !!options.animate);
        menu.classList.remove('pg-menu-drilled', 'pg-menu-returning');
        paintMenuPanelRows(menu, null);
        $('.software-container').removeClass('pg-menu-peek');
        storeMenuPanel('');

        if (open) {
            open.classList.remove('is-open');

            if (options.focus) {
                var row = document.getElementById(open.getAttribute('data-pg-menu-opener') || open.getAttribute('data-pg-menu-row'));

                if (row) {
                    row.focus();
                }
            }
        }
    }

    // After the menu changed how it shows: the widened rail belongs to the
    // collapsed rail alone, and a rail that is not widened has no room for a
    // panel. A panel the labels now have room for is kept for the tab again.
    function settleMenuPanel() {
        var menu = document.getElementById('menu');

        if (!menu) {
            return;
        }

        if (!isMenuRail() || $('.software-container').hasClass('menu-hidden')) {
            $('.software-container').removeClass('pg-menu-peek');
        }

        if (!menu.classList.contains('pg-menu-drilled')) {
            autoMenuPanel(menu);
            return;
        }

        if (isMenuRail() && !isMenuPeek()) {
            closeMenuPanel({});
        } else if (!isMenuRail()) {
            var open = menu.querySelector('.pg-menu-panel.is-open');

            if (open) {
                storeMenuPanel(open.id);
            }
        }
    }

    // A panel that opens by itself on the screens it is about (the
    // Workspace list on the workspace's own screens, which print
    // data-pg-menu-auto in it): whenever the menu shows its labels and no
    // other panel is open. The rail has no room for it.
    function autoMenuPanel(menu) {
        if (!menuPanelsReady || !menu || isMenuRail() || menu.classList.contains('pg-menu-drilled')) {
            return;
        }

        var marker = menu.querySelector('.pg-menu-panel [data-pg-menu-auto]');
        var panel = marker ? marker.closest('.pg-menu-panel') : null;

        if (panel) {
            openMenuPanel(panel, {});
        }
    }

    // The visible words of an entry: the Calendars entry draws the day of
    // the month as svg text, which is not part of its name.
    function menuEntryLabel(link) {
        var text = '';

        // An entry drawn with counts and controls inside it names itself.
        if (link.hasAttribute('data-pg-menu-label')) {
            return link.getAttribute('data-pg-menu-label').replace(/\s+/g, ' ').trim();
        }

        Array.prototype.forEach.call(link.childNodes, function (node) {
            if (node.nodeType === 3) {
                text += node.nodeValue;
            } else if ((node.nodeType === 1) && (node.tagName.toLowerCase() !== 'svg')) {
                text += node.textContent;
            }
        });

        return text.replace(/\s+/g, ' ').trim();
    }

    // How closely an entry's address is the page's own: -1 for another page;
    // otherwise every parameter of the entry is on the page with the same
    // value, the more of them the closer, and the same set closest of all.
    function menuEntryScore(link, here, params, paramCount) {
        var url;

        try {
            url = new URL(link.getAttribute('href'), here.href);
        } catch (e) {
            return -1;
        }

        if ((url.origin !== here.origin) || (url.pathname !== here.pathname)) {
            return -1;
        }

        var own = 0;
        var matched = true;

        // "reset" asks for the list without its kept filters: no place of its own.
        url.searchParams.forEach(function (value, key) {
            if (key === 'reset') {
                return;
            }

            own++;

            if (params.get(key) !== value) {
                matched = false;
            }
        });

        if (!matched) {
            return -1;
        }

        // A link to a section of the page (#pgset-...) is the page only when
        // the address names that section.
        if (url.hash && (url.hash !== here.hash)) {
            return -1;
        }

        return (own * 2) + ((own === paramCount) ? 1 : 0) + (url.hash ? 1 : 0);
    }

    // Marks in each panel the entry that is the current page and writes its
    // name as the hint of the panel's row. The stylesheet shows the hint on
    // the active row only, so it follows .active when workspace.js moves it
    // between the Workspace row and a pinned My Notes row.
    function markMenuCurrent(menu) {
        var here = window.location;
        var params = new URLSearchParams(here.search);
        var paramCount = 0;

        params.delete('reset');

        // Run again when only the #section changes: the marks of the last run go first.
        Array.prototype.forEach.call(menu.querySelectorAll('.pg-menu-current'), function (link) {
            link.classList.remove('pg-menu-current');
            link.removeAttribute('aria-current');
        });

        Array.prototype.forEach.call(menu.querySelectorAll('.pg-menu-hint'), function (hint) {
            hint.textContent = '';
        });

        params.forEach(function () {
            paramCount++;
        });

        Array.prototype.forEach.call(menu.querySelectorAll('.pg-menu-panel'), function (panel) {
            var best = null;
            var bestScore = -1;

            Array.prototype.forEach.call(panel.querySelectorAll('.pg-menu-panel-body a[href]:not([data-pg-menu-skip])'), function (link) {
                var score = menuEntryScore(link, here, params, paramCount);

                if (score > bestScore) {
                    best = link;
                    bestScore = score;
                }
            });

            if (!best) {
                return;
            }

            best.classList.add('pg-menu-current');
            best.setAttribute('aria-current', 'page');

            var row = document.getElementById(panel.getAttribute('data-pg-menu-row'));

            if (!row) {
                return;
            }

            var hint = row.querySelector('.pg-menu-hint');
            var name = row.querySelector('.list-group-text');
            var label = menuEntryLabel(best);

            if (hint && (label !== '') && (!name || (label.toLocaleLowerCase() !== name.textContent.trim().toLocaleLowerCase()))) {
                hint.textContent = label;
            }
        });
    }

    // The Orders row drawn with the last To ship number asks for the new one
    // (includes/fn/menu_to_ship.php) and puts it on the row and, where the
    // row's panel has one, on the To ship entry under All Orders; the
    // dashboard's line of older orders is of the same count. A request that
    // fails leaves the numbers as they are.
    function askMenuToShip(menu) {
        var row = menu.querySelector('[data-pg-menu-to-ship]');

        if (!row || !pg_background_calls_allowed()) {
            return;
        }

        pg_token_ajax({ action: 'menu_to_ship_count' }).done(function (response) {
            if (!response || (response.status !== 'success')) {
                return;
            }

            var badge = row.querySelector('.pg-menu-badge');

            if (badge) {
                badge.remove();
            }

            row.querySelector('.list-group-text').insertAdjacentHTML('afterend', response.badge);
            pgBindTitlePopovers(row);

            document.querySelectorAll('.pg-older-orders, .pg-dash-older[href*="quick=to_ship"]').forEach(function (line) {
                if (!response.older) {
                    line.remove();
                    return;
                }

                line.setAttribute('href', response.older.url);
                line.firstChild.nodeValue = response.older.text + ' ';
            });

            var panel = document.getElementById(row.getAttribute('data-pg-menu-panel'));
            var first = panel ? panel.querySelector('.pg-menu-panel-body a[href]') : null;

            if ((row.getAttribute('data-pg-menu-to-ship') !== 'entry') || !first) {
                return;
            }

            var entry = panel.querySelector('.pg-menu-to-ship');

            if (entry && (response.entry !== '')) {
                // Kept in place, so an entry that has the focus keeps it.
                var drawn = document.createElement('div');
                drawn.innerHTML = response.entry;
                entry.setAttribute('href', drawn.firstChild.getAttribute('href'));
                entry.innerHTML = drawn.firstChild.innerHTML;
            } else if (entry) {
                entry.remove();
            } else if (response.entry !== '') {
                first.insertAdjacentHTML('afterend', response.entry);

                if (first.hasAttribute('target')) {
                    first.nextElementSibling.setAttribute('target', first.getAttribute('target'));
                }
            }

            pgBindTitlePopovers(panel);
            markMenuCurrent(menu);
        });
    }

    function initMenuPanels() {
        var menu = document.getElementById('menu');
        var sidebar = menu ? menu.closest('.software-sidebar') : null;

        if (!menu || !menu.querySelector('.pg-menu-panel')) {
            return;
        }

        markMenuCurrent(menu);
        askMenuToShip(menu);

        menu.addEventListener('click', function (e) {
            var target = e.target;

            if (!target || (typeof target.closest !== 'function')) {
                return;
            }

            if (target.closest('[data-pg-menu-back]')) {
                e.preventDefault();
                backMenuPanel({ animate: true, focus: true });
                return;
            }

            var row = target.closest('a[data-pg-menu-panel]');

            if (row) {
                if (e.defaultPrevented || (e.button !== 0) || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) {
                    return;
                }

                var panel = document.getElementById(row.getAttribute('data-pg-menu-panel'));

                if (panel) {
                    e.preventDefault();
                    openMenuPanel(panel, { animate: true, focus: true, opener: row });
                }

                return;
            }

            // An entry that leaves this page in place (a new tab, a window of
            // its own, a #section of this very page) puts the widened rail
            // back; one that loads a page here takes the rail with it anyway.
            var entry = target.closest('.pg-menu-panel-body a');

            if (entry && isMenuPeek()) {
                var href = entry.getAttribute('href');
                var samePage = !!(href && entry.href && (entry.href.split('#')[0] === window.location.href.split('#')[0]));

                if (!href || (entry.getAttribute('target') === '_blank') || samePage) {
                    closeMenuPanel({});
                }
            }
        });

        // Escape inside the menu goes back one step, and stops there: a
        // second Escape is the drawer's.
        menu.addEventListener('keydown', function (e) {
            // A search box in a panel clears itself on Escape first.
            if (e.defaultPrevented) {
                return;
            }

            if (((e.key === 'Escape') || (e.key === 'Esc')) && menu.classList.contains('pg-menu-drilled')) {
                e.stopPropagation();
                backMenuPanel({ animate: true, focus: true });
            }
        });

        document.addEventListener('keydown', function (e) {
            if (((e.key === 'Escape') || (e.key === 'Esc')) && isMenuPeek()) {
                closeMenuPanel({});
            }
        });

        // What counts as inside the widened rail: the sidebar, and a layer a
        // panel opened over the page (a list's right-click menu, a tour's
        // bubble), which marks itself data-pg-menu-hold.
        function insideMenu(node) {
            if (!node || (node.nodeType !== 1)) {
                return false;
            }

            return !!((sidebar && sidebar.contains(node)) || (node.closest && node.closest('[data-pg-menu-hold]')));
        }

        document.addEventListener('click', function (e) {
            if (!isMenuPeek() || insideMenu(e.target)) {
                return;
            }

            // A control that redrew itself (a section of a list opened or
            // closed) has left the document by now; the path of the click
            // was taken when it started, and still holds the sidebar.
            var path = (typeof e.composedPath === 'function') ? e.composedPath() : [];

            for (var i = 0; i < path.length; i++) {
                if ((path[i] === sidebar) || ((path[i].nodeType === 1) && path[i].hasAttribute('data-pg-menu-hold'))) {
                    return;
                }
            }

            closeMenuPanel({});
        });

        // Focus leaving the menu puts the widened rail back. Focus that goes
        // into a frame (a rich text editor) has no relatedTarget and its clicks
        // and keys never reach this document, so the frame is looked for on
        // the next turn, when it has become the active element.
        function peekLostFocus() {
            var active = document.activeElement;

            if (isMenuPeek() && active && (active !== document.body) && sidebar && !insideMenu(active)) {
                closeMenuPanel({});
            }
        }

        menu.addEventListener('focusout', function (e) {
            if (!isMenuPeek()) {
                return;
            }

            if (!e.relatedTarget) {
                window.setTimeout(peekLostFocus, 0);
            } else if (sidebar && !insideMenu(e.relatedTarget)) {
                closeMenuPanel({});
            }
        });

        window.addEventListener('blur', function () {
            if (isMenuPeek()) {
                window.setTimeout(peekLostFocus, 0);
            }
        });

        // A #section link of this page (Site Settings) changes no page, so
        // the current entry is found again.
        window.addEventListener('hashchange', function () {
            markMenuCurrent(menu);
        });

        // The way in for a script that draws into a panel (the Workspace
        // list): open, close and the current entry again after the address
        // changed without a page load (history.replaceState()).
        window.pgMenu = {
            // Asked from a click on the page (a button of the screen), it
            // opens once that click is over: the click would otherwise reach
            // the closers above (a click outside the widened rail, a tap on
            // the page behind the drawer) and shut it again at once.
            openPanel: function (id, options) {
                var panel = document.getElementById(id);

                if (!panel || !panel.classList.contains('pg-menu-panel')) {
                    return;
                }

                options = options || {};

                window.setTimeout(function () {
                    if (isMenuDrawerMode() && !isMenuDrawerOpen()) {
                        openMenuDrawer();
                    }

                    openMenuPanel(panel, { animate: !panel.classList.contains('is-open'), focus: !!options.focus });
                }, 0);
            },
            // Done with the panel after an entry was answered on this page:
            // the widened rail and the phone's drawer step aside.
            dismiss: function () {
                if (isMenuPeek()) {
                    closeMenuPanel({});
                }

                if (isMenuDrawerMode() && isMenuDrawerOpen()) {
                    closeMenuDrawer();
                }
            },
            refreshCurrent: function () {
                markMenuCurrent(menu);
            },
            isRail: function () {
                return isMenuRail();
            }
        };

        menuPanelsReady = true;

        // The panel this tab had open, when the page is one it is about;
        // otherwise the panel this screen opens by itself, if any.
        var stored = storedMenuPanel();
        var panel = (stored !== '') ? document.getElementById(stored) : null;
        var row = panel ? document.getElementById(panel.getAttribute('data-pg-menu-row')) : null;

        if (panel && row && panel.classList.contains('pg-menu-panel') && !isMenuRail() && (panel.querySelector('.pg-menu-current') || row.classList.contains('active'))) {
            openMenuPanel(panel, {});
            return;
        }

        if (stored !== '') {
            storeMenuPanel('');
        }

        autoMenuPanel(menu);
    }

    // While the rail changes width (the menu view button, a panel opened from
    // the rail) the menu carries .pg-menu-moving, and the icons' hover moves
    // do not start under a rail that is still moving. The class goes on the
    // menu, not the container: a class change on the container restyles the
    // whole page.
    function initMenuMotion() {
        var sidebar = document.querySelector('.software-container .software-sidebar');
        var menu = sidebar ? sidebar.querySelector('#menu') : null;

        if (!menu) {
            return;
        }

        function isSlide(e) {
            return (e.target === sidebar) && ((e.propertyName === 'width') || (e.propertyName === 'transform'));
        }

        sidebar.addEventListener('transitionrun', function (e) {
            if (isSlide(e)) {
                menu.classList.add('pg-menu-moving');
            }
        });
        ['transitionend', 'transitioncancel'].forEach(function (type) {
            sidebar.addEventListener(type, function (e) {
                if (isSlide(e)) {
                    menu.classList.remove('pg-menu-moving');
                }
            });
        });
    }

    // The Calendars entry's icon shows the day of the month (pg_menu_icon()).
    // The server sets it from the site's time zone with the time of day; from
    // there it is moved on by how long this page has been open, not by the
    // browser's clock, which may be in another zone.
    function initMenuDay() {
        var icon = document.querySelector('#menu svg[data-pg-day]');
        var day = icon ? icon.querySelector('.pg-mi-date') : null;
        var date = icon ? (icon.getAttribute('data-pg-day-date') || '').split('-') : [];
        if (!day || (date.length !== 3)) {
            return;
        }

        var start = parseInt(icon.getAttribute('data-pg-day'), 10) || 0;
        var opened = Date.now();

        function draw() {
            // Whole days since the day the page was drawn. UTC arithmetic,
            // so a daylight-saving switch cannot shift the date.
            var days = Math.floor((start + Math.floor((Date.now() - opened) / 1000)) / 86400);
            var text = String(new Date(Date.UTC(+date[0], +date[1] - 1, +date[2] + days)).getUTCDate());

            if (day.textContent !== text) {
                day.textContent = text;
            }
        }

        window.setInterval(draw, 60000);

        // Timers are throttled in a background tab; catch up on return.
        document.addEventListener('visibilitychange', function () {
            if (!document.hidden) {
                draw();
            }
        });
    }



    /*
    Select All Checker
    An Example:
    <div class="multiselect-checkbox-container">
        <input type="checkbox" id="checker" class="multiselect-checkbox-checker" />
        <label for="checker">Select/Unselect All</label><br/>
        <input type="checkbox" class="multiselect-checkbox" id="checkbox-1"/>
        <label for="checkbox-1">Checkbox 1</label><br/>
        <input type="checkbox" class="multiselect-checkbox" id="checkbox-2"/>
        <label for="checkbox-2">Checkbox 2</label><br/>
        <input type="checkbox" class="multiselect-checkbox" id="checkbox-3"/>
        <label for="checkbox-3">Checkbox 3</label><br/>
        <input type="checkbox" class="multiselect-checkbox" id="checkbox-4"/>
        <label for="checkbox-4">Checkbox 4</label><br/>
    </div>
    */
    if ($(".multiselect-checkbox-container").length > 0) {
        $(".multiselect-checkbox-container").each(function () {
            // create or increase id number and set an id for this container
            if (typeof $i == 'undefined') {
                $i = 0;
            } else {
                $i++;
            }
            $(this).attr('multiselect-id', $i);
            $container_id = $(this).attr('multiselect-id');

            $(this).find('.multiselect-checkbox-checker').multiselectCheckbox({
                checkboxes: ".multiselect-checkbox-container[multiselect-id=" + $container_id + "] .multiselect-checkbox",
                syncEvent: "checkbox",
                checkedClassName: "selected",
                checkedKeyDataAttributeName: "jquery-multi-select-checkbox-checked-key"
            });
        });

        // The plugin sets the "Select All" switch to all or nothing and fires
        // change only for that switch, so the mixed state is read back from
        // the boxes on every change in a list, and once for lists that load
        // half-ticked (a saved event or filter).
        $(document).on('change', '.multiselect-checkbox-container', function () {
            pgSyncCheckboxList(this);
        });

        pgSyncCheckboxLists();
    }


    // The bell's drawer (output.php): one list load per opening, started on
    // show so the list is on its way while the drawer slides in. The head's
    // menu stands; its items and the pill wait for the list's counts.
    pgUI.drawer.on('#notifications', 'show', function () {
        $('#notifications').find('.pg-bell-head-menu .pg-bell-menu-item').prop('disabled', true);
        $('#notifications').find('.pg-bell-new').prop('hidden', true);
        $('#notification_toggle').addClass('show');
        get_notifications();
    });
    // showModal() finds nothing to focus while the slide-in starts from
    // visibility: hidden, so the close button takes the focus once it is in.
    pgUI.drawer.on('#notifications', 'shown', function () {
        var drawer = document.getElementById('notifications');
        if (drawer && !drawer.contains(document.activeElement)) {
            $('#notifications .pg-bell-close').trigger('focus');
        }
    });
    pgUI.drawer.on('#notifications', 'hidden', function () {
        $('#notification_toggle').removeClass('show');
        $('#notifications .pg-bell-scroll').scrollTop(0);
        pgBellFilter = pg_bell_filter_kept();
        pgBellView = pg_bell_view_kept();
        pg_bell_search_show(false, true);
        pg_bell_menu_close($('#notifications .pg-bell-menu-wrap'), false);
    });
    // A row's menu keeps its keys: Escape closes it (not the drawer) and the
    // arrows, Home and End move between its items. Bound on the window's
    // capture phase, so the keys stop before the drawer hears Escape.
    window.addEventListener('keydown', pg_bell_menu_key, true);
    // Then an open search takes Escape, before the drawer.
    window.addEventListener('keydown', pg_bell_search_key, true);
    // The menu closes when the focus leaves it.
    $('#notifications').on('focusout', '.pg-bell-menu-wrap', function (event) {
        if (!event.relatedTarget || !$.contains(this, event.relatedTarget)) {
            pg_bell_menu_close($(this), false);
        }
    });

    pg_chat_doors_init();

    pg_sw_register();

    pg_push_init();

    pg_install_init();

    pg_quick_note_init();

    pg_contact_quick_init();

    pg_account_menu_init();
    pg_licence_campaign_init();

    pg_shortcuts_init();

    check_unread_notifications('onload_check');
    // The bell's count every 20 seconds while the tab is in sight.
    pg_poll_while_visible(function () {
        return check_unread_notifications('scheduled_check');
    }, 20 * 1000);



    // Tooltips and the collapse pairs, drawn over the markup this page arrived
    // with. Both helpers take a scope because the settings modal runs them
    // again over a pane that arrives later; see pgInitInjected().
    pgBindTitlePopovers(document);
    pgSyncCollapseSwitchers(document);
    pgBindRanges(document);
    pgFitTextAreas(document);
    pgFitFigures(document);

    // A picker field's hidden value (data-pg-picker-value) opens and closes
    // its section as a select does.
    $(document).on("change", "select.collapse-if-selected, input.collapse-if-selected", function () {
        var target = $(this).attr("data-bs-target");
        var open = ($(this).val() != '');
        // toggle: false, or a new instance would toggle on creation.
        $(target).each(function () {
            pgUI.collapse.get(this, { toggle: false });
            pgUI.collapse[open ? 'show' : 'hide'](this);
        });
    });
    $(document).on("click change", "input.collapse-switcher", function () {
        var target = $(this).attr("data-bs-target");
        if ($("input[name=" + $(this).attr("name") + "]").length > 1) {
            var multi_switcher_this_id = $(this).attr("id");
            $("input[name=" + $(this).attr("name") + "]").each(function () {
                if ($(this).attr("id") != multi_switcher_this_id) {
                    $($(this).attr("data-bs-target")).toggle(false);
                    pgCollapseSwitcherShow($(this).attr("data-bs-target"), false);
                }
            });
        }
        var returned;
        if ($(target).hasClass('show-reverse')) {
            if (this.checked == true) {
                returned = false;
            } else {
                returned = true;
            }
        } else {
            returned = this.checked;
        }
        $(target).toggle(returned);
        pgCollapseSwitcherShow(target, returned);
    });

    /* The e-document card's "test the connection".
       The settings pane posts itself over AJAX, so the browser never acts on
       a submit button's formaction: the pane's own save swallowed the click
       and the operator was told the settings were saved instead of being
       given an answer. The button is a plain button now and asks the
       endpoint itself -- the provider that is picked and that provider's
       boxes as they stand -- then prints the answer under the button. No new
       tab: a popup is the one part of this a browser is free to refuse, and
       an answer nobody sees is the fault all over again.
       Nothing is saved by it; that is still the pane's Save.
       Paraşüt's Connect button, on its page of Connections, is the same handler with another
       endpoint and another box prefix (data-pg-fields): it posts the
       parasut_* boxes and prints the answer in the result box nearest to
       it, the one in its own block; there the boxes are its form's. */
    $(document).on("click", "button.pg-edoc-test", function (event) {

        event.preventDefault();

        var $button = $(this);
        var action = $button.attr("data-pg-action");
        var prefix = $button.attr("data-pg-fields") || "edoc_";

        if (!action || $button.prop("disabled")) {
            return;
        }

        var $card = $button.closest(".pg-set-card, .connections-app-form");
        var $result = $button.closest(".col-12, .pg-f-md").find(".pg-edoc-test-result").first();
        var token = $("#pg_settings_modal_token").val();
        var data = new FormData();

        if (!$result.length) {
            $result = $card.find(".pg-edoc-test-result").first();
        }

        if (typeof token === "undefined") {
            token = $button.closest("form").find("input[name=token]").val();
        }

        data.append("format", "json");

        $card.find("[name^='" + prefix + "']").each(function () {

            if (this.disabled || (((this.type === "checkbox") || (this.type === "radio")) && !this.checked)) {
                return;
            }

            data.append(this.name, $(this).val());
        });

        $button.prop("disabled", true);
        $result.html('<div class="fg-secondary small"><span class="spinner-border spinner-border-sm me-3" aria-hidden="true"></span><span class="visually-hidden">' + h(pgLang('Please Wait')) + '</span></div>');

        // A refusal of the endpoint (ended session, stale token) comes as
        // JSON with a 401/403 in the card's own shape, so its body is read
        // whatever the status. A redirect means the sign-in page was followed
        // and anything that is not that shape is a failed page: both get the
        // translated failure line, never the raw parse error.
        window.pgPanelToken.ask(function () {
            // The page's token is the one a renewal replaces; the form's own
            // stays as it was drawn.
            data.set("token", window.software_token || token || "");

            return window.fetch(action, { method: "POST", body: data, credentials: "same-origin" })
                .then(function (response) {
                    if (response.redirected) {
                        return Promise.reject(new Error("redirected"));
                    }

                    return response.json().then(function (answer) {
                        if (!answer || !$.isArray(answer.lines)) {
                            return Promise.reject(new Error("shape"));
                        }

                        return answer;
                    });
                });
        })
            .then(function (answer) {

                var $alert = $("<div>").addClass("alert theme-" + (answer.tone || "secondary") + " d-flex align-items-start gap-3 mb-1");

                $alert.append($("<i>").addClass("bi " + (answer.icon || "bi-info-circle") + " fs-lg"));

                var $body = $("<div>");

                $.each(answer.lines || [], function (index, line) {
                    $body.append($("<div>").text(line));
                });

                $alert.append($body);
                $result.empty().append($alert).append($("<div>").addClass("form-text").text(answer.note || ""));

                // What the endpoint saved goes back into the open card (the
                // Paraşüt company number, emptied code and secret boxes), so
                // the pane's own Save writes the same values again instead of
                // the ones the page was drawn with.
                $.each(answer.fill || {}, function (name, value) {
                    $card.find("[name='" + name + "']").val(value);
                });

                if (answer.status && answer.status.text) {
                    var $status = $card.find(".pg-parasut-status").first();
                    var tone = answer.status.tone || "secondary";

                    // The box is coloured by theme-<tone> (Bootstrap 6), not alert-*.
                    $status.removeClass(function (index, classes) {
                        return (classes.match(/(^|\s)theme-\S+/g) || []).join(" ");
                    }).addClass("theme-" + tone);
                    $status.find("i").attr("class", "bi " + (tone === "success" ? "bi-check-circle" : "bi-plug"));
                    $status.find("span").text(answer.status.text);
                }
            })
            .catch(function () {
                $result.empty().append(
                    $("<div>").addClass("alert theme-danger d-flex align-items-start gap-3 mb-1").attr("role", "alert")
                        .append($("<i>").addClass("bi bi-x-circle fs-lg").attr("aria-hidden", "true"))
                        .append($("<div>").text(lang("An error occurred.")))
                );
            })
            .then(function () {
                $button.prop("disabled", false);
            });
    });

    /* The Paraşüt authorization link follows the Client ID box as it is
       typed, so an operator can authorize before the first save; with no
       client id there is nothing to open and the link is disabled. The
       redirect is the out-of-band one the API documentation names. */
    $(document).on("input change", "#parasut_client_id", function () {

        var $link = $(this).closest(".pg-set-card, .connections-app-form").find("a.pg-parasut-authorize").first();
        var base = $link.attr("data-pg-base");
        var clientId = $.trim($(this).val());

        if (!$link.length || !base) {
            return;
        }

        if (clientId === "") {
            $link.addClass("disabled").attr("href", "");
            return;
        }

        $link.removeClass("disabled").attr("href", base + "?client_id=" + encodeURIComponent(clientId)
            + "&redirect_uri=" + encodeURIComponent("urn:ietf:wg:oauth:2.0:oob") + "&response_type=code");
    });

    $('.number-controls .minus').on("click", function () {
        var el = $(this).closest("div").find("input:not(.number-controls-disabled)");
        // we set veriable for min
        var min_val = 0;
        // if there is a min prop we use it for min value
        if (el.prop('min')) {
            min_val = el.prop('min');
        }
        // we set veriable for max
        var max_val = 9999999999999;
        // if there is a max prop we use it for min value
        if (el.prop('max')) {
            max_val = el.prop('max');
        }
        // Set new Value with increase
        var new_val = +el.val() - 1;
        // check if we disable minus button 
        if (min_val >= new_val) {
            $(this).addClass('disabled');
        } else {
            $(this).removeClass('disabled');
        }
        // check if we disable plus button
        if (max_val <= new_val) {
            $(this).closest("div").find(".plus").addClass('disabled');
        } else {
            $(this).closest("div").find(".plus").removeClass('disabled');
        }
        // if new value is bigger than min value use it else we use min value.
        if (new_val <= min_val) {
            el.val(min_val);
        } else {
            el.val(new_val);
        }
    });
    $('.number-controls .plus').on("click", function () {
        var el = $(this).closest("div").find("input:not(.number-controls-disabled)");

        // we set veriable for min
        var min_val = 0;
        // if there is a min prop we use it for min value
        if (el.prop('min')) {
            min_val = el.prop('min');
        }
        // we set veriable for max
        var max_val = 9999999999999;
        // if there is a max prop we use it for min value
        if (el.prop('max')) {
            max_val = el.prop('max');
        }
        // Set new Value with increase
        var new_val = +el.val() + 1;
        // check if we disable plus button 
        if (max_val <= new_val) {
            $(this).addClass('disabled');
        } else {
            $(this).removeClass('disabled');
        }
        // check if we disable minus button 
        if (min_val >= new_val) {
            $(this).closest("div").find(".minus").addClass('disabled');
        } else {
            $(this).closest("div").find(".minus").removeClass('disabled');
        }
        // if new value is smaller than max value use it else we use max value.
        if (max_val <= new_val) {
            el.val(max_val);
        } else {
            el.val(new_val);
        }
    });

    $(".show-password-btn").each(function () {
        $(this).on("click", function () {
            var input = $(this).siblings("input");
            if (input.prop("type") == "password") {
                $(this).addClass('bi-eye-slash').removeClass('bi-eye');
                input.prop("type", "text");
            } else {
                $(this).addClass('bi-eye').removeClass('bi-eye-slash');
                input.prop("type", "password");

            }
        });

    });

    if ($(".input-mask-key-code").length) {
        $(".input-mask-key-code").inputmask(pgLicenseKeyMask());
    };





    // Return in Backup Name is caught on keydown by backups.php itself.
    $("#backup").click(function () {
        if (!$(this).prop("disabled")) {
            software_backup_start();
        }
    });
});


// The address a panel list draws a picture's thumbnail from: its 320 px
// derivative, as WebP for a JPEG or PNG. A GIF (it may move), a vector or an
// address that already asks for a width or format stays as it is. Twin of
// pg_image_panel_thumb_url() (includes/image_engine.php).
window.pgPanelThumbUrl = function (url) {
    url = String(url || '');

    var fragment = '';
    var hash = url.indexOf('#');

    if (hash !== -1) {
        fragment = url.slice(hash);
        url = url.slice(0, hash);
    }

    var question = url.indexOf('?');
    var urlPath = (question === -1) ? url : url.slice(0, question);
    var query = (question === -1) ? '' : url.slice(question + 1);

    if (/(^|&)(w|f)=/i.test(query)) {
        return url + fragment;
    }

    var dot = urlPath.lastIndexOf('.');
    var extension = (dot === -1) ? '' : urlPath.slice(dot + 1).toLowerCase();
    var add = '';

    if (['jpg', 'jpeg', 'jpe', 'png'].indexOf(extension) !== -1) {
        add = 'w=320&f=webp';
    } else if (extension === 'webp') {
        add = 'w=320';
    } else {
        return url + fragment;
    }

    return url + ((question === -1) ? '?' : '&') + add + fragment;
};

// One tile of the product screens' Pictures card, the same markup as
// pg_pb_render_picture_tile() (product_builder.php). It is drawn with the
// panel thumb; product_builder.js gives the cover the picture itself.
// A picture from another site (a stock photo kept as its address) is drawn
// as it is and marked "Address". facts are the file's, from the pick or the
// upload's answer (id, folder, width, height, size, type, optimized, edit),
// printed as data-pg-* attributes for the tile's menu (pg_pics_menu.js).
window.pgPicsTile = function (src, inputName, inputValue, title, facts) {
    var remote = /^https?:\/\//i.test(String(title || ''));
    var thumb = remote ? src : window.pgPanelThumbUrl(src);
    var name = remote ? title : String(title || '').split('/').pop();
    var attributes = ' data-pg-state="' + (remote ? 'address' : 'file') + '"';

    facts = facts || {};

    if (!remote) {
        [['id', 'id'], ['folder', 'folder'], ['width', 'w'], ['height', 'h'], ['size', 'bytes']].forEach(function (pair) {
            var value = parseInt(facts[pair[0]], 10) || 0;

            if (value > 0) {
                attributes += ' data-pg-' + pair[1] + '="' + value + '"';
            }
        });

        var type = String(facts.type || name.split('.').pop() || '').toLowerCase();

        if (/^[a-z0-9]+$/.test(type)) {
            attributes += ' data-pg-type="' + type + '"';
        }

        if (facts.optimized === true || String(facts.optimized) === '1') {
            attributes += ' data-pg-opt="1"';
        }

        // A pick is listed from the folders the person may edit and an
        // upload went into one, so the menu offers the file actions; the
        // picture_file endpoint checks the right again (a design file).
        if (facts.edit !== false && (parseInt(facts.id, 10) || 0) > 0) {
            attributes += ' data-pg-edit="1"';
        }
    }

    return '<div class="item pg-pic" data-pg-name="' + h(name) + '"' + attributes + '>'
        + '<input type="hidden" name="' + h(String(inputName)) + '" value="' + h(String(inputValue)) + '"/>'
        + '<img class="pg-pic-img" src="' + h(thumb) + '" data-pg-full="' + h(src) + '" data-pg-thumb="' + h(thumb) + '" alt="" draggable="false" loading="lazy"/>'
        + '<span class="pg-pic-tools pg-pic-tools-start"><button type="button" class="pg-pic-tool pg-pic-grip pg-pb-move" aria-label="' + h(pgLang('Move photo')) + '"><i class="bi bi-grip-vertical" aria-hidden="true"></i></button></span>'
        + '<span class="pg-pic-tools pg-pic-tools-end">'
        + '<button type="button" class="pg-pic-tool pg-pic-menu" aria-haspopup="menu" aria-expanded="false" aria-label="' + h(pgLang('Picture menu')) + '" title="' + h(pgLang('Picture menu')) + '"><i class="bi bi-three-dots" aria-hidden="true"></i></button>'
        + '<button type="button" class="pg-pic-tool pg-pic-remove" aria-label="' + h(pgLang('Remove')) + '" title="' + h(pgLang('Remove')) + '"><i class="bi bi-x-lg" aria-hidden="true"></i></button></span>'
        + '<span class="pg-pic-marks">' + (remote ? '<span class="pg-pic-mark pg-pic-mark-address"><i class="bi bi-link-45deg" aria-hidden="true"></i>' + h(pgLang('Address')) + '</span>' : '') + '</span>'
        + '</div>';
};

//::::::::::::::::::File Picker::::::::::::::::::
// Pictures for the product builder and a contact's photo, both as picture
// tiles. {initialize: true}
// opens the picker dialog (pgEditorPicker.pictures(), pg_ckeditor_picker.js;
// the screen prints pg_editor_bridge_script()): several pictures, or one with
// SingleImage. Each pick comes back through window.software_image_picker({
// return: true, ...}), looked up at call time, so a screen that wraps the
// function (the product builder's variant strips) still gets it.
function software_image_picker(properties) {
    if (properties.initialize !== undefined) {
        var single = properties.SingleImage === true;
        if (!window.pgEditorPicker || !window.pgEditorPicker.usable()) {
            alert(pgLang('The picker is not loaded on this screen.'));
            return;
        }
        window.pgEditorPicker.pictures({ multiple: !single }).then(function (picks) {
            (picks || []).forEach(function (pick) {
                window.software_image_picker({
                    'return': true,
                    SingleImage: single,
                    file_input_name: properties.file_input_name || '',
                    // An Unsplash photo is no file: its address is the name
                    // and its file id 0 (the save then reads image_url).
                    image_name: pick.url ? pick.url : encodeURIComponent(pick.name),
                    file_id: pick.url ? 0 : pick.id,
                    // The file's facts for the tile's menu: no request per tile.
                    facts: pick.url ? null : pick
                });
            });
        });
        return;
    }
    if (properties.return !== undefined) {
        if ($('#software_image_picker_container').length) {
            //if this file already added, dont add it again.
            if ($('#software_image_picker_container [name="selected_images[]"][value="' + properties.image_name + '"]').length < 1) {


                if (properties.SingleImage !== undefined && properties.SingleImage === true) {
                    $('#software_image_picker_container').empty();
                }

                //default
                $output_input_name = 'selected_images[]';
                $output_input_value = decodeURIComponent(properties.image_name);
                var _image_url_input = '';
                if (properties.file_input_name !== undefined && properties.file_input_name !== '') {
                    $output_input_name = decodeURIComponent(properties.file_input_name);
                    if (properties.file_input_name == 'file_id') {
                        $output_input_value = properties.file_id;
                        // An Unsplash image is no file (file_id 0): its address
                        // goes along as image_url, or the pick was lost on save.
                        if (/^https?:\/\//.test(properties.image_name)) {
                            _image_url_input = '<input type="hidden" name="image_url" value="' + h(properties.image_name) + '"/>';
                        }
                    }
                }
                // Support absolute URLs (e.g. Unsplash) — don't prepend path
                var _img_src = /^https?:\/\//.test(properties.image_name)
                    ? properties.image_name
                    : path + decodeURIComponent(properties.image_name);
                // A picture tile (pgPicsTile()): the product screens' Pictures
                // card, or the contact photo's one tile (SingleImage), which
                // has no grip, draws the picture itself and posts an Unsplash
                // photo's address beside its file_id 0.
                var $tile = $(window.pgPicsTile(_img_src, $output_input_name, $output_input_value, decodeURIComponent(properties.image_name), properties.facts));
                if (properties.SingleImage) {
                    $tile.find('.pg-pic-tools-start').remove();
                    $tile.find('.pg-pic-img').attr('src', _img_src);
                    $tile.append(_image_url_input);
                }
                $('#software_image_picker_container').append($tile);

            } else {
                // The image is already picked: shake its tile (four times,
                // 5px, one second) instead of adding it again.
                $('#software_image_picker_container [name="selected_images[]"][value="' + decodeURIComponent(properties.image_name) + '"]').closest('.item').each(function () {
                    if (typeof this.animate === 'function' && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                        var frames = [{ transform: 'none' }];
                        for (var i = 0; i < 4; i++) {
                            frames.push({ transform: 'translateX(-5px)' }, { transform: 'translateX(5px)' });
                        }
                        frames.push({ transform: 'none' });
                        this.animate(frames, { duration: 1000, easing: 'ease-in-out' });
                    }
                });
            }

        }
    }
}

// A list table driver row's button (a delete in the mail queue) asks its
// data-confirm-content question here: the software-wide confirm handler
// binds at DOM ready to the buttons on the page then, before rows loaded
// later exist. Such a button is marked no-submit, so the rows printed with
// the page are not asked twice.
$(function () {
    $(document).on('click', '.pg-list-table button.no-submit[data-confirm-content]', function (event) {
        window.pgConfirmClick(this, event);
    });
});

// Folds text for a Turkish list search with window.pgFoldTR (I, İ, ı and i
// are one letter, ş is s, ç is c), then the other marks stripped, the same
// on both sides of a comparison.
function pgListTurkishFold(s) {
    s = window.pgFoldTR(s);

    return s.normalize ? s.normalize('NFD').replace(/[\u0300-\u036f]/g, '') : s;
}

/**
 * Whether a row's search text holds every word of a search the way a Turkish
 * reader means it. The words are split on spaces, a "quoted phrase" is one
 * word, a !word must be missing. A word is found by a case-insensitive
 * match with its marks stripped (IPHONE finds
 * iPhone, DEMİR finds Demir) or when it occurs folded the Turkish way
 * (YILDIZ and yildiz find Yıldız, isik finds Işık).
 */
function pgListTurkishMatch(term, text) {
    var words = String(term).match(/!?["“][^"”]+["”]|[^ ]+/g) || [];
    var plain = String(text);
    var folded = pgListTurkishFold(plain);

    // The plain match: the text as it is and with its marks stripped, the
    // word with its marks stripped, case-insensitive.
    if (plain.normalize) {
        plain = plain + '\n' + plain.normalize('NFD').replace(/[\u0300-\u036f]/g, '');
    }

    for (var i = 0; i < words.length; i++) {
        var word = words[i];
        var negative = word.charAt(0) === '!';

        if (negative) {
            word = word.substring(1);
        }

        word = word.replace(/^["“](.*)["”]$/, '$1').replace(/"/g, '');

        if (word === '' || (negative && word.length < 2)) {
            continue;
        }

        var bare = word.normalize ? word.normalize('NFD').replace(/[\u0300-\u036f]/g, '') : word;
        var found = new RegExp(bare.replace(/[.*+?^${}()|[\]\\\-]/g, '\\$&'), 'i').test(plain)
            || folded.indexOf(pgListTurkishFold(word)) !== -1;

        if (found === negative) {
            return false;
        }
    }

    return true;
}

//::::::::::::::::::PUSH NOTIFICATIONS::::::::::::::::::

// Web push turns the panel from something that has to be looked at into
// something that speaks up. The bell above still polls - a browser that refuses
// the permission, or a device the operator never enabled, keeps working exactly
// as it did - and this only adds the case where nothing is looking at all.
var pg_push = {
    strings: {},
    version: '',
    key: '',
    registration: null,
    subscribed: false,
    busy: false
};

// The texts and version of the worker, printed beside the bell
// (#pg-push-config). Read once; a page without it leaves both empty and the
// worker falls back to its English texts.
var pg_push_config_done = false;

function pg_push_config_read() {

    if (pg_push_config_done) {
        return;
    }

    pg_push_config_done = true;

    try {
        var config = JSON.parse($('#pg-push-config').text() || '{}');
        pg_push.strings = config.strings || {};
        pg_push.version = config.version || '';
    } catch (error) {
        pg_push.strings = {};
        pg_push.version = '';
    }
}

// The panel's one worker (sw.js): push, and the offline notice it answers
// when a page cannot be reached. Registered on every panel page, not only
// where push is offered, so the notice works for everyone. One address for
// both uses: a second address for the same scope would replace the worker.
// Null where a worker cannot run (no support, or not a secure context).
var pg_sw_registering = null;

function pg_sw_register() {

    if (pg_sw_registering) {
        return pg_sw_registering;
    }

    if (!('serviceWorker' in navigator) || !window.isSecureContext || ($('#pg-push-config').length === 0)) {
        return null;
    }

    pg_push_config_read();

    pg_sw_registering = navigator.serviceWorker.register('sw.js?v=' + encodeURIComponent(pg_push.version) + '&strings=' + encodeURIComponent(JSON.stringify({
        title: pg_push.strings.title || '',
        body: pg_push.strings.body || '',
        lang: document.documentElement.lang || '',
        offline_title: pg_push.strings.offline_title || '',
        offline_body: pg_push.strings.offline_body || '',
        offline_retry: pg_push.strings.offline_retry || ''
    })));

    // Refused on a panel served from a folder the worker may not control,
    // and by a browser in private mode: nothing the operator can act on.
    pg_sw_registering.catch(function () {
        return null;
    });

    return pg_sw_registering;
}

// "Install Pinegrap" in the account menu (#pg_install_app), shown only once
// the browser says the panel can be installed (beforeinstallprompt, Chromium
// browsers), and gone once it is. Listened for as the script loads: the
// event can come before the page is ready.
var pg_install_prompt = null;

window.addEventListener('beforeinstallprompt', function (event) {
    // The menu row offers it instead of the browser's own bar.
    event.preventDefault();
    pg_install_prompt = event;
    $(function () {
        $('#pg_install_app').removeClass('d-none');
    });
});

window.addEventListener('appinstalled', function () {
    pg_install_prompt = null;
    $('#pg_install_app').addClass('d-none');
});

function pg_install_init() {

    if (pg_install_prompt) {
        $('#pg_install_app').removeClass('d-none');
    }

    $(document).on('click', '#pg_install_app [data-pg-install]', function (event) {
        event.preventDefault();

        if (!pg_install_prompt) {
            return;
        }

        var offer = pg_install_prompt;

        // A prompt can be shown once; the browser fires a new event if it
        // may be offered again.
        pg_install_prompt = null;
        $('#pg_install_app').addClass('d-none');
        offer.prompt();
    });
}

function pg_push_init() {

    var $row = $('#push_row');

    if ($row.length === 0) {
        return;
    }

    // A worker needs a secure context, and the permission is meaningless
    // without one. A panel reached over plain http simply does not offer this.
    if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window) || !window.isSecureContext) {
        return;
    }

    pg_push_config_read();

    // iOS only hands a push subscription to a site that was added to the home
    // screen, and asking before that is done fails in a way the operator cannot
    // act on. Say what to do instead of showing a button that cannot work.
    if (pg_push_is_ios() && !pg_push_is_installed()) {
        pg_push_hint(pg_push.strings.installed_first || '');
        return;
    }

    var registering = pg_sw_register();

    if (!registering) {
        return;
    }

    registering.then(function (registration) {

        pg_push.registration = registration;

        return registration.pushManager.getSubscription();

    }).then(function () {

        pg_push_refresh();
        pg_push_watch();

    }).catch(function () {
        // Registration is refused on a panel served from a folder the worker
        // may not control, and by a browser in private mode. Neither is an
        // error the operator can do anything about, so the row stays hidden.
    });

    // Delegated: the system status card is drawn by ajax and redrawn every time
    // one of its jobs finishes, so its button is never the same element twice.
    // The bell's switch moves on the click; a click that starts nothing
    // (a request still running, the browser refusing) puts it back, and a
    // finished request paints the truth (pg_push_paint()).
    $(document).on('click', '.pg-push-toggle', function () {
        pg_push_toggle();

        if ((this.type === 'checkbox') && !pg_push.busy) {
            this.checked = !!pg_push.subscribed;
        }
    });
}

// The permission is read at the moment it is asked for, and it can change
// while the panel sits open - somebody turns the site back on in the browser,
// or on Android in the notification settings of the installed application,
// which is where the permission moves to once the panel is installed. Without
// this, the row would keep repeating what was true when the page loaded and
// the operator would think the change did not take.
function pg_push_refresh() {

    if (!pg_push.registration) {
        return;
    }

    pg_push.registration.pushManager.getSubscription().then(function (subscription) {

        if ((!subscription) && (Notification.permission === 'denied')) {
            pg_push_hint(pg_push.strings.blocked || '');
            return null;
        }

        $('#push_hint').addClass('d-none');
        $('#push_row').removeClass('d-none').addClass('d-flex');

        if (!subscription) {
            pg_push_paint(false);
            return null;
        }

        // The browser keeps its subscription even after the site has forgotten
        // it - an operator ending it from the sessions screen, a database
        // restored from before it was made. Asking makes the button tell the
        // truth: it says "on" only when this site would actually send here.
        return pg_push_send('push_config', { endpoint: subscription.endpoint }).then(function (response) {

            var known = !!(response && response.status === 'success' && response.data && response.data.known);

            if ((response) && (response.status === 'success') && (response.data) && (response.data.public_key)) {
                pg_push.key = response.data.public_key;
            }

            pg_push_paint(known);

        }, function () {
            // The question could not be asked; believe the browser.
            pg_push_paint(true);
        });

    }).catch(function () {
        // Nothing to repaint if the browser will not say what it holds.
    });
}

// Three ways to notice. The permissions API reports the change as it happens
// where it is supported; coming back to the tab covers the person who left to
// change a setting; opening the bell covers the rest.
function pg_push_watch() {

    if ((navigator.permissions) && (navigator.permissions.query)) {

        navigator.permissions.query({ name: 'notifications' }).then(function (status) {
            status.onchange = function () {
                pg_push_refresh();
            };
        }).catch(function () {
            // Not every browser knows this permission name.
        });
    }

    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) {
            pg_push_refresh();
        }
    });

    pgUI.drawer.on('#notifications', 'show', function () {
        pg_push_refresh();
    });
}

// ── Chat: the menu row's count and the doors ─────────────────────────────
// The chat lives on its own page, conversations.php (the main menu's "Chat"
// row). Every other panel page keeps the row's count fresh, shows it in the
// title and, on a phone, as a dot on the menu button, and leads the chat's
// doors to the page. On the page itself chat_backend.src.js redefines the
// doors to open the talk in place and feeds the count from its list.

var pg_chat_title = document.title.replace(/^\(\d+\+?\) /, '');

// The page's address, from the menu row where there is one (the front-end
// toolbar's menu carries absolute addresses), else beside this page.
function pg_chat_page_url(query) {
    var row = document.getElementById('menu_item_30');
    var url = row ? row.getAttribute('href') : 'conversations.php';

    return url + (query ? '?' + query : '');
}

// The count on the row, in the title and on a phone's menu button.
window.pgChatUnread = function (count) {
    var row = document.getElementById('menu_item_30');
    var toggle = document.getElementById('menu_mode_toggle');
    var badge;

    count = parseInt(count, 10) || 0;

    if (row) {
        badge = row.querySelector('.pg-menu-badge');

        if ((count > 0) && !badge) {
            badge = document.createElement('span');
            badge.className = 'pg-menu-badge badge rounded-pill theme-danger';
            row.querySelector('.list-group-text').insertAdjacentElement('afterend', badge);
        }

        if (count > 0) {
            badge.textContent = (count > 99) ? '99+' : String(count);
        } else if (badge) {
            badge.remove();
        }
    }

    if (toggle) {
        toggle.classList.toggle('pg-chat-unread', count > 0);
    }

    document.title = ((count > 0) ? '(' + ((count > 99) ? '99+' : count) + ') ' : '') + pg_chat_title;

    if (window.pgFaviconRefresh) {
        window.pgFaviconRefresh();
    }
};

// Leaves for the chat page; from the visual designer or an open Artifact
// Canvas, where leaving would drop the work on screen, in a new tab.
function pg_chat_go(query) {
    var url = pg_chat_page_url(query);

    if ((typeof window.StyleDesigner !== 'undefined') || document.querySelector('.pgie')) {
        window.open(url, '_blank', 'noopener');
    } else {
        window.location.href = url;
    }
}

function pg_chat_doors_init() {

    // The chat page defines its own doors and count.
    if (document.getElementById('pg-chat-root')) {
        return;
    }

    window.pgChatOpenWith = function (userId) {
        userId = parseInt(userId, 10);

        if (userId) {
            pg_chat_go('with=' + userId);
        }
    };

    window.pgChatOpenConversation = function (conversationId) {
        conversationId = parseInt(conversationId, 10);

        if (conversationId) {
            pg_chat_go('chat=' + conversationId);
        }
    };

    // A chat banner's old address (?chat=N on another page) goes to the
    // conversation on the chat page.
    var requested = parseInt((window.location.search.match(/[?&]chat=(\d+)/) || [])[1], 10);

    // A team member's chat row is slot 23 (the Workspace's list holds the
    // chat's "Site visitors"), so either row leads there; the chat page
    // sends such a person on to the talk in the Workspace's frame. The
    // frame's own screen (workspace.php?chat=N, which carries the chat's
    // config) opens the talk itself.
    if (requested && !document.getElementById('pg-chat-config') && (document.getElementById('menu_item_30') || document.getElementById('menu_item_23'))) {
        window.location.replace(pg_chat_page_url('chat=' + requested));
        return;
    }

    // Slot 23 in its "Chat" form: the dot on a phone's menu button from the
    // count the page was drawn with; the Workspace list moves it after.
    var dotRow = document.querySelector('[data-pg-chat-dot]');
    var toggle = document.getElementById('menu_mode_toggle');

    if (dotRow && toggle && dotRow.querySelector('.pg-menu-badge')) {
        toggle.classList.add('pg-chat-unread');
    }

    if (!document.getElementById('menu_item_30')) {
        return;
    }

    if (document.getElementById('menu_item_30').querySelector('.pg-menu-badge')) {
        window.pgChatUnread(parseInt(document.getElementById('menu_item_30').querySelector('.pg-menu-badge').textContent, 10) || 0);
    }

    pg_poll_while_visible(function () {
        return pg_push_send('chat_unread_check', {}).done(function (response) {
            if (response && (response.status === 'success') && response.data) {
                window.pgChatUnread(response.data.unread || 0);
            }
        });
    }, 60000);
}

// The account menu (pg_account_menu(), includes/fn/output.php). Bootstrap
// opens and closes it; what is added here is the close button of the phone
// sheet, which covers the screen below the header. (That the drawer of the
// main menu gives way to it is initMenuDrawer()'s business.)
function pg_account_menu_init() {

    var toggle = document.getElementById('user_menu_toggle');

    if (!toggle || !window.pgUI) {
        return;
    }

    document.addEventListener('click', function (event) {

        if (!event.target.closest || !event.target.closest('[data-pg-account-close]')) {
            return;
        }

        pgUI.menu.hide(toggle);
        toggle.focus();
    });
}

// A campaign this browser has not shown this person: the licence card stands
// open the first time the account menu opens. The row carries the campaigns'
// ids (license_check(), includes/fn/output.php). They are kept before the
// card opens, so a browser that refuses storage never opens it by itself.
function pg_licence_campaign_init() {

    var toggle = document.getElementById('user_menu_toggle');
    var row = document.querySelector('.pg-lic-row[data-pg-campaigns]');
    var panel = document.getElementById('pg_license_panel');

    if (!toggle || !row || !panel || !window.pgUI) {
        return;
    }

    var key = 'pg.licence.campaigns:' + ((typeof path !== 'undefined') ? path : '') + ((typeof software_directory !== 'undefined') ? software_directory : '') + ':' + String(window.software_user || 0);

    pgUI.menu.on(toggle, 'show', function () {
        var ids, seen, fresh;

        try {
            ids = JSON.parse(row.getAttribute('data-pg-campaigns'));
            seen = JSON.parse(window.localStorage.getItem(key) || '[]');
        } catch (error) {
            seen = [];
        }

        if (!Array.isArray(ids)) {
            return;
        }

        if (!Array.isArray(seen)) {
            seen = [];
        }

        fresh = ids.filter(function (id) {
            return seen.indexOf(id) < 0;
        });

        if (!fresh.length) {
            return;
        }

        try {
            window.localStorage.setItem(key, JSON.stringify(seen.concat(fresh).slice(-50)));
        } catch (error) {
            return;
        }

        panel.classList.add('show');
        row.classList.remove('collapsed');
        row.setAttribute('aria-expanded', 'true');
    });
}

// The keyboard shortcuts (pg_shortcuts_dialog(), includes/fn/output.php).
// ? opens them from anywhere outside a field, the key most web applications
// use for the same sheet; the search box offers them as a line and calls
// window.pgShowShortcuts().
function pg_shortcuts_init() {

    var dialog = document.getElementById('pg_shortcuts');

    // The command key stands where Ctrl does on an Apple keyboard: in the
    // sheet and in the Ctrl+K hint of the header.
    var platform = (navigator.userAgentData && navigator.userAgentData.platform) || navigator.platform || navigator.userAgent || '';

    if (/mac|iphone|ipad|ipod/i.test(platform)) {
        document.querySelectorAll('[data-pg-mod]').forEach(function (key) {
            key.textContent = '⌘';
        });
    }

    if (!dialog || !window.pgUI) {
        return;
    }

    window.pgShowShortcuts = function () {
        pgUI.dialog.show(dialog);
    };

    document.addEventListener('keydown', function (event) {

        if ((event.key !== '?') || event.ctrlKey || event.metaKey || event.altKey || event.defaultPrevented) {
            return;
        }

        var on = document.activeElement;

        if (on && ((on.tagName === 'INPUT') || (on.tagName === 'TEXTAREA') || (on.tagName === 'SELECT') || on.isContentEditable)) {
            return;
        }

        // Not over another dialog: it would open under that one's backdrop.
        if (pgUI.anyOpen('dialog') && !pgUI.dialog.isOpen(dialog)) {
            return;
        }

        event.preventDefault();
        pgUI.dialog.toggle(dialog);
    });
}

// The address book form at the top of the account menu (pg_account_menu(),
// includes/fn/output.php), there while the name or the picture is missing.
// The texts and the address come with the form.
function pg_contact_quick_init() {

    var item = document.getElementById('pg_contact_quick');
    var form = item ? item.querySelector('[data-pg-contact-quick]') : null;
    var LATER = 'pg_contact_photo_later';

    if (!form) {
        return;
    }

    // "Not now" on the picture keeps it out of the menu for a month.
    if (item.hasAttribute('data-photo-only')) {
        try {
            if ((parseInt(window.localStorage.getItem(LATER), 10) || 0) > Date.now()) {
                item.hidden = true;
                return;
            }
        } catch (error) {}
    }

    var later = form.querySelector('[data-pg-contact-later]');

    if (later) {
        later.addEventListener('click', function () {
            try { window.localStorage.setItem(LATER, String(Date.now() + 30 * 86400000)); } catch (error) {}
            item.hidden = true;
        });
    }

    var photo = '';
    var file = form.elements.photo;
    var preview = form.querySelector('[data-pg-contact-preview]');
    var error = form.querySelector('[data-pg-contact-error]');

    // Cut square and made small in the browser: the upload stays light and
    // carries nothing but the picture.
    file.addEventListener('change', function () {
        var chosen = file.files && file.files[0];

        photo = '';
        error.textContent = '';

        if (!chosen) {
            return;
        }

        var reader = new FileReader();

        reader.onload = function () {
            var image = new Image();

            image.onload = function () {
                var side = Math.min(image.naturalWidth, image.naturalHeight);
                var size = Math.min(256, side);
                var canvas = document.createElement('canvas');

                canvas.width = size;
                canvas.height = size;

                var context = canvas.getContext('2d');
                context.fillStyle = '#fff';
                context.fillRect(0, 0, size, size);
                context.drawImage(image, (image.naturalWidth - side) / 2, (image.naturalHeight - side) / 2, side, side, 0, 0, size, size);

                try {
                    photo = canvas.toDataURL('image/jpeg', 0.88);
                } catch (drawError) {
                    photo = String(reader.result || '');
                }

                preview.src = photo;
            };

            image.onerror = function () {
                error.textContent = form.getAttribute('data-error-type') || '';
            };

            image.src = String(reader.result || '');
        };

        reader.readAsDataURL(chosen);
    });

    form.addEventListener('submit', function (event) {
        event.preventDefault();

        var button = form.querySelector('button[type=submit]');
        var body = {
            action: 'contact_quick_save',
            photo: photo
        };

        ['first_name', 'last_name', 'mobile_phone'].forEach(function (name) {
            if (form.elements[name]) { body[name] = form.elements[name].value; }
        });

        button.disabled = true;
        error.textContent = '';

        window.pgTokenFetch(body).then(function (json) {
            if (json && json.status === 'success') {
                window.location.reload();
                return;
            }

            error.textContent = (json && json.message) ? json.message : (form.getAttribute('data-error-save') || '');
            button.disabled = false;
        }).catch(function () {
            error.textContent = form.getAttribute('data-error-save') || '';
            button.disabled = false;
        });
    });
}

// The quick note in the header (ws_notes_quick_markup(), includes/workspace/
// notes.php): what is written in the box becomes one of the person's
// workspace notes through the same action the notes screen saves with. The
// texts and addresses come with the form, so a screen without the workspace
// carries none of this.
function pg_quick_note_init() {

    var form = document.querySelector('[data-pg-quick-note]');

    if (!form) {
        return;
    }

    var text = form.elements.body;
    var button = form.querySelector('button[type=submit]');
    var status = form.querySelector('[data-pg-quick-note-status]');
    var toggle = document.getElementById('pg_quick_note_toggle');
    var saving = false;
    // The words whose save got no answer, and their key: sent again, they are
    // the note the server may have made already (includes/panel/sent_once.php).
    var lost = null;

    // Bootstrap fires its dropdown events at the toggle.
    if (toggle) {
        pgUI.menu.on(toggle, 'shown', function () {
            text.focus();
        });
    }

    function say(message, note_id) {

        status.textContent = '';
        status.className = 'small ms-auto ' + (note_id ? 'fg-success' : 'fg-danger');
        status.appendChild(document.createTextNode(message));

        if (note_id) {
            var link = document.createElement('a');

            link.href = form.getAttribute('data-note-url') + encodeURIComponent(note_id);
            link.className = 'ms-1';
            link.textContent = form.getAttribute('data-open');

            if (window.self !== window.top) {
                link.target = '_parent';
            }

            status.appendChild(link);
        }
    }

    function save() {

        var body = text.value.replace(/\s+$/, '');

        if (saving) {
            return;
        }

        if (body.trim() === '') {
            text.focus();
            return;
        }

        saving = true;
        button.disabled = true;
        status.textContent = '';

        var key = (lost && (lost.body === body)) ? lost.key : !window.crypto ? '' : Array.prototype.map.call(window.crypto.getRandomValues(new Uint8Array(16)), function (byte) {
            return ('0' + byte.toString(16)).slice(-2);
        }).join('');

        lost = { body: body, key: key };

        window.pgTokenFetch({ action: 'ws_note_save', title: '', body: body, send_key: key }).then(function (json) {
            var note = (json && json.status === 'success' && json.data) ? json.data.note : null;

            lost = null;

            if (note && note.id) {
                // Words typed while the note was being saved stay for the next.
                text.value = (text.value.indexOf(body) === 0) ? text.value.slice(body.length).replace(/^\s+/, '') : text.value;
                say(form.getAttribute('data-saved'), note.id);
            } else {
                say((json && json.message) ? json.message : form.getAttribute('data-failed'), 0);
            }
        }).catch(function () {
            say(form.getAttribute('data-failed'), 0);
        }).then(function () {
            saving = false;
            button.disabled = false;
        });
    }

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        save();
    });

    text.addEventListener('keydown', function (event) {
        if ((event.ctrlKey || event.metaKey) && (event.key === 'Enter')) {
            event.preventDefault();
            save();
        }
    });

    text.addEventListener('input', function () {
        if (status.textContent !== '') {
            status.textContent = '';
        }
    });
}

function pg_push_hint($text) {

    var $hint = $('#push_hint');

    $('#push_row').addClass('d-none').removeClass('d-flex');

    // The card has no room for the explanation, so its row says the state and
    // the button stays out of reach rather than promising something it cannot
    // do.
    $('.pg-push-note').text(pg_push.strings.state_blocked || '');
    $('.pg-push-toggle').prop('disabled', true);
    $('.pg-push-row').removeClass('d-none');

    // The element is rendered with the home-screen sentence already in it, so an
    // empty string here means "show what is there", not "blank the row". A
    // browser that refuses puts "Notifications are off for this site" over
    // the sentence.
    var refused = ($text !== '') && ($text === (pg_push.strings.blocked || ''));

    if ($text !== '') {
        $hint.find('.pg-bell-foot-hint').text(refused ? (pg_push.strings.blocked_hint || $text) : $text);
    }

    $hint.find('.pg-bell-foot-refused').prop('hidden', !refused);

    $hint.removeClass('d-none');
}

function pg_push_is_ios() {
    return (/iphone|ipad|ipod/i.test(navigator.userAgent))
        || ((navigator.platform === 'MacIntel') && (navigator.maxTouchPoints > 1));
}

function pg_push_is_installed() {
    return (window.navigator.standalone === true)
        || (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches);
}

// The same state is drawn in three places - under the bell, in the system
// status card and in Site Settings' Tools row - and the card and the row
// arrive by ajax long after this file has run. Both
// are painted by class rather than by id so that neither has to know the other
// exists, and the card's row is revealed here because until this runs there is
// nothing true to put in it.
function pg_push_paint($subscribed)
{
    pg_push.subscribed = $subscribed;

    $('.pg-push-toggle').prop('disabled', false);
    $('.pg-push-label').text($subscribed ? (pg_push.strings.on || '') : (pg_push.strings.off || ''));

    // The bell's foot is a switch row: the switch says the state, the bell
    // beside it is filled while this device is told.
    $('#push_toggle').prop('checked', !!$subscribed);
    $('#push_row .pg-bell-foot-icon').toggleClass('bi-bell', !$subscribed).toggleClass('bi-bell-fill', !!$subscribed);

    $('.pg-push-note').text($subscribed ? (pg_push.strings.state_on || '') : (pg_push.strings.state_off || ''));
    $('.pg-push-row').removeClass('d-none');
}

// The permission prompt must be asked for by the click itself. Anything awaited
// first - even reading the current subscription - can spend the browser's
// transient activation, and a request made without it is refused silently: no
// prompt, no error, nothing for the operator to see. So the subscribed state is
// remembered from the last paint rather than looked up here, and the request is
// the first thing the branch does.
function pg_push_toggle() {

    if (pg_push.busy) {
        return;
    }

    // The worker is registered asynchronously and the row is only revealed once
    // that resolved, so this should not happen - but a click that answers with
    // nothing is the one outcome worth ruling out entirely.
    if (!pg_push.registration) {
        pg_push_message(pg_push.strings.not_ready || '');
        return;
    }

    if (pg_push.subscribed) {
        pg_push_busy(true);

        pg_push.registration.pushManager.getSubscription().then(function (subscription) {
            return subscription ? pg_push_off(subscription) : false;
        }).then(function ($subscribed) {
            pg_push_busy(false);
            pg_push_paint($subscribed);
        }).catch(function () {
            pg_push_busy(false);
            pg_push_paint(false);
        });

        return;
    }

    if (Notification.permission === 'denied') {
        pg_push_hint(pg_push.strings.blocked || '');
        pg_push_message(pg_push.strings.blocked || '');
        return;
    }

    pg_push_busy(true);

    Notification.requestPermission().then(function (permission) {

        if (permission !== 'granted') {

            if (permission === 'denied') {
                pg_push_message(pg_push.strings.blocked || '');
                return false;
            }

            // 'default' means the prompt was dismissed - or never drawn at all.
            // Chrome suppresses it for people who usually block notifications
            // and for sites with a low acceptance rate, showing a small bell in
            // the address bar instead; in a standalone window there is no
            // address bar, so absolutely nothing appears. Saying so is the
            // difference between a button that is refused and a button that
            // looks broken.
            pg_push_message(pg_push.strings.dismissed || '');

            return false;
        }

        return pg_push_subscribe();

    }).then(function ($subscribed) {
        pg_push_busy(false);
        pg_push_paint($subscribed);
    }).catch(function () {
        pg_push_busy(false);
        pg_push_paint(false);
    });
}

function pg_push_busy($busy) {

    pg_push.busy = $busy;

    if ($busy) {
        $('.pg-push-toggle').prop('disabled', true);
        $('.pg-push-label').text(pg_push.strings.working || '');
    }
}

function pg_push_subscribe() {

    return pg_push_key().then(function (key) {

        if (key === '') {
            return false;
        }

        // subscribe() answers with the existing subscription when the browser
        // already holds one for this key, so a device the site has forgotten
        // re-registers itself rather than asking the push service for a second
        // address.
        return pg_push.registration.pushManager.subscribe({
            userVisibleOnly: true,
            applicationServerKey: pg_push_key_bytes(key)
        }).then(function (subscription) {

            return pg_push_send('push_subscribe', { subscription: subscription.toJSON() }).then(function (response) {

                // A subscription the server could not store would deliver to
                // nobody, so it is given back rather than left behind in the
                // browser as a promise the panel cannot keep.
                if (!response || response.status !== 'success') {
                    return subscription.unsubscribe().then(function () { return false; });
                }

                return true;
            });
        });
    });
}

function pg_push_off(subscription) {

    var $endpoint = subscription.endpoint;

    return subscription.unsubscribe().then(function () {
        return pg_push_send('push_unsubscribe', { endpoint: $endpoint });
    }).then(function () {
        return false;
    });
}

function pg_push_key() {

    if (pg_push.key !== '') {
        return $.Deferred().resolve(pg_push.key).promise();
    }

    return pg_push_send('push_config', {}).then(function (response) {

        if ((response) && (response.status === 'success') && (response.data.available)) {
            pg_push.key = response.data.public_key;
        }

        return pg_push.key;
    });
}

// The application server key travels as base64url text and has to be handed to
// the browser as bytes.
function pg_push_key_bytes($key) {

    var padded = ($key + '='.repeat((4 - ($key.length % 4)) % 4)).replace(/-/g, '+').replace(/_/g, '/');
    var raw = window.atob(padded);
    var bytes = new Uint8Array(raw.length);

    for (var i = 0; i < raw.length; i++) {
        bytes[i] = raw.charCodeAt(i);
    }

    return bytes;
}

function pg_push_send($action, $data) {

    return pg_token_ajax($.extend({ action: $action }, $data));
}

function pg_push_message($text) {

    if ($text === '') {
        return;
    }

    if (typeof window.pgToast === 'function') {
        window.pgToast({ message: $text, variant: 'warning' });
    } else {
        window.alert($text);
    }
}

//::::::::::::::::::FAVICON::::::::::::::::::
// The panel's favicon (includes/fn/panel_favicon.php) is the open row's tile
// as an SVG data address, one colour set for a light and a dark tab strip. It
// gets the red dot while the screen's own menu row has a count or the bell has
// unread notifications, and loses it when both are clear. Counts on other rows
// (orders to ship, overdue ERP records, unread forms) are standing counts and
// never light it. The server printed the starting state.
var pgFaviconBellUnread = 0;
var pgFaviconBase = null;
var pgFaviconFrame = 0;

// Whether the screen's own main menu row (the one output_menu() marks active)
// carries a count; pg_panel_favicon_own_row_count() reads the server's markup
// the same way. A screen with no row of its own has none.
function pgFaviconOwnRowCount() {
    return !!document.querySelector('#menu .pg-menu-main a.list-group-item.active[id^="menu_item_"] .pg-menu-badge');
}

window.pgFaviconRefresh = function () {
    var link = document.querySelector('link[rel="icon"][data-pg-favicon]');

    if (!link) {
        return;
    }

    var dot = link.getAttribute('data-pg-favicon-dot') || '';

    if (pgFaviconBase === null) {
        var href = link.getAttribute('href') || '';

        try {
            pgFaviconBase = decodeURIComponent(href.slice(href.indexOf(',') + 1)).replace(dot, '');
        } catch (e) {
            return;
        }
    }

    var unread = (pgFaviconBellUnread > 0) || pgFaviconOwnRowCount();
    var svg = pgFaviconBase;

    if (unread && (dot !== '')) {
        svg = svg.replace('</svg>', dot + '</svg>');
    }

    var next = 'data:image/svg+xml,' + encodeURIComponent(svg);

    if (link.getAttribute('href') !== next) {
        link.setAttribute('href', next);
    }
};

// A count added, changed or removed in the main menu (chat's row, the
// Workspace list's rows) is seen here, so no screen's script has to call in;
// pgFaviconOwnRowCount() keeps only the screen's own row.
function pg_favicon_init() {
    var menu = document.getElementById('menu');
    var schedule = function () {
        if (pgFaviconFrame) {
            return;
        }

        pgFaviconFrame = window.requestAnimationFrame(function () {
            pgFaviconFrame = 0;
            window.pgFaviconRefresh();
        });
    };

    if (!document.querySelector('link[rel="icon"][data-pg-favicon]')) {
        return;
    }

    if (menu && window.MutationObserver) {
        new MutationObserver(schedule).observe(menu, {childList: true, subtree: true, characterData: true});
    }

    window.pgFaviconRefresh();
}

document.addEventListener('DOMContentLoaded', pg_favicon_init);

//::::::::::::::::::NOTIFICATION::::::::::::::::::
// The unread count the open list shows. It survives across polls and is set
// by every drawing of the list (opening the bell reads nothing), so a poll
// redraws the open list only when the count really rises.
var $unreadsCallback = 0;

function check_unread_notifications(refresh_type) {

    if ($('#notifications').length > 0) {
        $unreads = 0;
        var asking = {
            action: 'check_unread_notifications',
            token: software_token, // token is important.
            page_person: window.software_user || 0
        };
        // The Assistant column of the tab in front, while it watches the
        // screen: a look at it, or values for it, may wait (pg_assistant_panel.js).
        var screenAsks = window.pgAssistantScreen ? window.pgAssistantScreen.asks() : null;
        if (screenAsks) {
            asking.assistant_screen = screenAsks;
        }
        // we check unread notifications from api.php with ajax.
        return $.ajax({
            contentType: 'application/json',
            url: 'api.php',
            data: JSON.stringify(asking),
            type: 'POST',
            success: function (response) {

                $status = response.status;

                // if we get response and its response.status is "success" than we check unread notifications. if someone saw a notification before its check readed.
                // we only check notifications nobody seen before.
                if ($status == "success") {


                    //if notifications active, edit callback and there is no notifications, get it. fix a issue when last notification removed.
                    if (pgUI.drawer.isOpen('#notifications')) {
                        if (refresh_type == 'editcallback_check') {
                            if ($('#notifications .pg-bell-scroll .list-group li.software_notification').length <= 1) {
                                get_notifications();
                            }

                        }
                    }

                    $unreads = response.number_of_unread_notifications;
                    // An open list is redrawn when the count moved since it
                    // was drawn: something new came in, or rows were read
                    // on another device or tab. Drawing it reads nothing; a
                    // change made in this list sends editcallback_check and
                    // is drawn already.
                    if (pgUI.drawer.isOpen('#notifications')) {
                        if ($unreads !== $unreadsCallback && refresh_type != 'editcallback_check') {
                            get_notifications(true);
                        }
                    }
                    // if there is at least 1 unreaded notification that user is accessable than prepare for output notification badge.
                    // this check system dont get notifications we dont wanna more traffic.
                    if ($unreads > 0) {
                        $output_unreads = 0;
                        if ($unreads > 99) {
                            $output_unreads = '99+';
                        } else {
                            $output_unreads = $unreads;
                        }
                        //everything is allright, and there is new notifications. We output notificationn button with notices and badges.
                        $('#notification_toggle').addClass('fg-success');
                        $('#notification_toggle .has-notification-icon').html($output_unreads);
                        // Where the bell is in the drawer (Page Design
                        // Studio), a dot on the button that opens it.
                        $('[data-pg-menu-drawer-toggle]').addClass('pg-menu-unread');
                    } else {
                        // we check but there is no notifications so we output only notification button.
                        $('#notification_toggle').removeClass('fg-success');
                        $('#notification_toggle .has-notification-icon').html('');
                        $('[data-pg-menu-drawer-toggle]').removeClass('pg-menu-unread');
                    }
                    // we set callback equal to unreads we need this for check to new notifications is really new one or we seen old one.
                    $unreadsCallback = $unreads;
                    pgFaviconBellUnread = $unreads;
                    window.pgFaviconRefresh();

                    // A Workspace call ringing the person: its card on this
                    // screen (assets/js/pg_call_ring.js).
                    if (window.PGCallRing) {
                        window.PGCallRing.frame(response.calls || null);
                    }
                    if (window.pgAssistantScreen) {
                        window.pgAssistantScreen.frame(response.assistant_screen || null);
                    }
                } else {
                    // there is a error from api.php so we log in console user may check. this notification check is not done.
                    console.log(response.message);
                }
            },
            error: function (xhr, ajaxOptions, thrownError) {
                // there is a error from ajax so we log in console user may check. this notification check is not done.
                console.log('Error while get number of unread notifications.EC:' + xhr.status);
            }
        });
    }
};
var notification_scrollTop = 0;
// The latest list request: the bell's click and its shown event both ask
// for the list on one opening, and only the last answer is drawn, so the
// list (and the buttons above it) is never drawn twice.
var pgBellLoad = 0;

// What the list is doing: loading (skeleton rows), failed (the failed
// state) or ready (the rows, or the state the filters leave).
var pgBellState = 'loading';

// The loading state: a heading's bar and four rows of a tile and two bars,
// as the list will stand; the reader of a screen hears "Loading...".
function pg_bell_skeleton() {
    var row = '<div class="pg-bell-skeleton-row"><span class="pg-bell-skeleton-tile"></span><span class="pg-bell-skeleton-lines"><span class="pg-bell-skeleton-bar"></span><span class="pg-bell-skeleton-bar"></span></span></div>';

    return '<div class="pg-bell-skeleton" role="status"><span class="visually-hidden">' + h(lang('Loading...')) + '</span>'
        + '<span class="pg-bell-skeleton-bar pg-bell-skeleton-day" aria-hidden="true"></span>'
        + '<div aria-hidden="true">' + row + row + row + row + '</div></div>';
}

// What a refused or failed bell request says: the server's own sentence (a
// translated refusal such as an ended session) or the generic failure line.
function pg_bell_refusal(response, xhr) {
    if (response && response.message) {
        return String(response.message);
    }

    if (xhr && xhr.responseJSON && xhr.responseJSON.message) {
        return String(xhr.responseJSON.message);
    }

    return lang('An error occurred.');
}

// Shows a refused bell action as a danger toast, so the reader learns the
// list did not change on the server.
function pg_bell_refused(response, xhr) {
    if (typeof window.pgToast === 'function') {
        window.pgToast({ message: pg_bell_refusal(response, xhr), variant: 'danger' });
    }
}

// The Workspace count the bell's answer carries after a read or a delete
// (pg_notification_notice_count()), painted on the menu's Workspace row; the
// Workspace list, where it is drawn, asks for its rows' counts again
// (workspace_side.js). Where it is not loaded the row takes its whole count
// (menu_notices, with the direct messages and the chat).
function pg_bell_notice_count(response) {
    if (response && (typeof response.notices === 'number') && window.PGWsSide && (typeof window.PGWsSide.notices === 'function')) {
        window.PGWsSide.notices(response.notices, response.menu_notices);
    }
}

function remove_all_notifications() {
    pg_token_ajax({
        action: 'remove_notifications'
    }).done(function (response) {
        // if we get response and its response.status is "success" than we know all notifications are deleted.
        $status = response.status;
        if ($status == "success") {
            pg_bell_notice_count(response);

            // if success we check notifications if we really done it. and it trigger all other checks.
            get_notifications();
        } else {
            // Refused (an ended session, a stale token): nothing was
            // deleted, and the reader is told so.
            pg_bell_refused(response);
        }
    }).fail(function (xhr) {
        pg_bell_refused(null, xhr);
    });
};


// keep_place: a redraw the reader did not ask for (the unread poll) keeps the
// old list until the new one arrives, then puts back its scroll position and
// the focus on the same notification row.
function get_notifications(keep_place) {
    const notifications = $('#notifications');
    const notifications_body = $('#notifications .pg-bell-scroll');
    const notifications_content = $('#notifications .pg-bell-scroll *');
    var scroll_area = notifications_body;
    var kept_scroll = 0;
    var kept_row = '';
    var kept_index = -1;

    if (keep_place) {
        kept_scroll = scroll_area.scrollTop();
        var focused_row = $(document.activeElement).closest('li[notification-id]');
        if (focused_row.length && notifications.has(focused_row[0]).length) {
            kept_row = String(focused_row.attr('notification-id'));
            kept_index = focused_row.find('button, a, [tabindex]').index(document.activeElement);
        }
    } else {
        scroll_area.scrollTop(0);
        notifications_content.remove();

        // Four skeleton rows under a heading stand where the list will be.
        pgBellState = 'loading';
        pgBellOpening = true;
        pg_bell_filter_apply();
        notifications_body.prepend(pg_bell_skeleton());
    }

    // Puts the scroll position and the focused row back after a keep_place
    // redraw; a row that is gone leaves the focus where it was.
    var restore_place = function () {
        scroll_area.scrollTop(kept_scroll);
        if (kept_row === '') {
            return;
        }
        var row = notifications.find('li[notification-id="' + kept_row + '"]');
        var focusables = row.find('button, a, [tabindex]');
        var target = kept_index >= 0 && kept_index < focusables.length ? focusables.eq(kept_index) : focusables.first();
        if (target.length) {
            target.trigger('focus');
        }
    };

    var skeleton = $('#notifications .pg-bell-skeleton');
    var load = ++pgBellLoad;

    // A refused or failed load: a list the reader opened shows the failed
    // state in place of the skeleton, with the server's sentence and "Try
    // again". A keep_place redraw keeps the list it had. The unread badge
    // is never touched: drawing the list reads nothing.
    var load_failed = function (response, xhr) {
        if (keep_place) {
            return;
        }

        skeleton.remove();
        notifications.find('.pg-bell-failed .pg-bell-note-text').text(pg_bell_refusal(response, xhr));
        pgBellState = 'failed';
        pg_bell_filter_apply();
    };

    // we check notifications from api.php with ajax.
    pg_token_ajax({
        action: 'get_notifications'
    }).done(function (response) {

        if (load !== pgBellLoad) {
            return;
        }

        // if we get response and its response.status is "success" than we get all notifications json encoded from api.php.
        $status = response.status;
        if ($status == "success") {
            let i = 0;

            // there is at least 1 notifications, so we will output it.
            var data_length = response.data.length;

            // The poll redraws this list only when the count rises
            // above what it shows.
            var shown_unread = response.data.filter(function (row) {
                return row.readed != 1;
            }).length;
            $unreadsCallback = shown_unread;

            var output_notifications = '';
            if (keep_place) {
                notifications_body.children().remove();
            }
            skeleton.remove();
            pgBellState = 'ready';
            if (data_length > 0) {

                // Each row laid out for the drawer (pg_bell_row()),
                // under its day heading. A fold's runs follow their head
                // and carry its day (pg_notification_fold()), so they
                // never open one. "Mark all as read" waits in every
                // heading and in the head's menu; pg_bell_filter_apply()
                // shows it at the first shown heading.
                output_notifications = '<ul class="list-group list-group-flush pg-bell-list">';

                var notification_day = '';
                var notification_days = pg_bell_words().day;
                var draw = { fill: true };
                while (i < data_length) {
                    if ((parseInt(response.data[i].fold_head, 10) || 0) === 0) {
                        var row_day = notification_days[response.data[i].day] ? String(response.data[i].day) : 'earlier';

                        if (row_day !== notification_day) {
                            notification_day = row_day;
                            output_notifications += '<li class="pg-bell-day" data-pg-bell-day="' + row_day + '"><span class="pg-bell-day-name">' + h(notification_days[row_day]) + '</span>'
                                + '<button type="button" class="pg-bell-mark-all pg-bell-day-all no-popover" hidden><span class="bi bi-check2-all" aria-hidden="true"></span>' + h(lang('Mark all as read')) + '</button></li>';
                        }
                    }

                    output_notifications += pg_bell_row(response.data[i], draw);
                    i++;
                }
                output_notifications += '</ul>';

                notifications_body.append(output_notifications);
                pg_bell_filter_apply();
                if (keep_place) {
                    restore_place();
                } else {
                    scroll_area.scrollTop(0);
                }
                // The unread poll can redraw the list while the opening's
                // own load is on its way, and only the later one is drawn.
                if (pgBellOpening) {
                    pgBellOpening = false;
                    pg_bell_chip_in_sight();
                }
            } else {
                // No row at all: pg_bell_filter_apply() shows the empty state.
                pg_bell_filter_apply();
                scroll_area.scrollTop(0);
            }

        } else {
            load_failed(response);
        }
    }).fail(function (xhr) {
        if (load === pgBellLoad) {
            load_failed(null, xhr);
        }
    });
};

// The names a bell row is drawn with: its module's tag
// (pg_notification_module()), the job of its one button
// (pg_notification_button()) and the day headings (pg_notification_day()).
function pg_bell_words() {
    return {
        module: { shop: lang('Shop'), erp: lang('Accounting'), content: lang('Content'), team: lang('Team'), system: lang('System') },
        button: { reply: lang('Reply'), show: lang('Show'), join: lang('Join'), approve: lang('Approve'), call_back: lang('Call back') },
        act: { approve: lang('Approve'), retry: lang('Try again'), done: lang('Mark as done') },
        day: { today: lang('Today'), yesterday: lang('Yesterday'), earlier: lang('Earlier') }
    };
}

// The tile of a bell row: the module names its tone (team blue, shop teal,
// content rose, accounting amber, system gray); a warning is amber and an
// error rose whatever the module, so a state is told by the tile and never
// by the title's colour. The glyph names what happened; a Workspace row
// brings its own.
function pg_bell_tile(row, module) {
    var tones = { shop: 'teal', erp: 'amber', content: 'rose', team: 'blue', system: 'gray' };
    var glyphs = {
        new_order: 'bi-bag', order_return: 'bi-arrow-return-left', out_stock: 'bi-box-seam',
        booking_refused: 'bi-calendar-x', form_submited: 'bi-ui-checks', new_comment: 'bi-chat-left-text',
        software_update: 'bi-arrow-repeat', erp_overdue: 'bi-exclamation-triangle', erp_money: 'bi-cash-coin',
        erp_low_stock: 'bi-box-seam', erp_quote_expiry: 'bi-hourglass-split', erp_auto_invoice: 'bi-receipt',
        mail_failed: 'bi-envelope-exclamation', ops: 'bi-activity', workspace: 'bi-chat-dots',
        whatsapp_message: 'bi-whatsapp', prototype_comment: 'bi-chat-square-text',
        launch_answer: 'bi-clipboard-check', goal_reached: 'bi-bullseye'
    };
    var action = String(row.action || '');
    var glyph = /^bi-[a-z0-9-]+$/.test(String(row.glyph || '')) ? String(row.glyph) : (glyphs[action] || 'bi-bell');
    var tone = tones[module] || 'gray';

    if ((row.type === 'warning') || (action === 'out_stock')) {
        tone = 'amber';
    } else if (row.type === 'error') {
        tone = 'rose';
    }

    return '<span class="pg-icon-tile pg-tone-' + tone + '" aria-hidden="true"><span class="bi ' + glyph + '"></span></span>';
}

// One bell row in look A (the recipes' .pg-list-row): the tile; the title
// on one line with the time at its right, the quick actions ("Mark as read",
// "More actions") in the time's place on hover or focus; the text, two lines
// at most; the button and the place only when the row asks for something;
// the unread dot at the right. A fold's head carries its count beside the
// title and the way to its runs, which follow it as gathered lines
// (pg_bell_run()).
// title, place, description and details arrive from the server as
// ready-made HTML (pg_notification_display() escapes the row's values and
// adds the markup). time is also server-built markup: get_relative_time()
// wraps the relative time in a <time> element that carries the absolute time
// as a tooltip. Everything else is a raw value and is escaped here before it
// becomes markup. The target URL travels in a data attribute and is read by
// the delegated click handler below, never spliced into an inline onclick.
// draw, shared by one drawing of the list, gives the first asking row's
// button the filled look: one filled button in the view.
function pg_bell_row(row, draw) {
    var words = pg_bell_words();
    var id = parseInt(row.id, 10) || 0;
    var module = words.module[row.module] ? String(row.module) : 'system';
    // The bell is the one inbox: a row is the site's or the workspace's, and
    // the older runs of a flow follow the newest folded under it
    // (pg_notification_fold()). The module names the row's filter chip; ask
    // puts it under "Asked of me"; was-new keeps a row read under "Unread
    // only" in sight till the list is drawn again.
    var group = (row.group === 'workspace') ? 'workspace' : 'site';
    var fold_head = parseInt(row.fold_head, 10) || 0;
    var fold_count = parseInt(row.fold_count, 10) || 1;
    var join = /^https?:\/\//i.test(String(row.join || '')) ? String(row.join) : '';
    // A missed call's Call back: the conversation, opened to call again
    // (ws_call_notice_back_url()); an address of the panel's own only.
    var call_back = /^[a-z][a-z0-9+.-]*:|^\/\/|\\/i.test(String(row.call_back || '')) ? '' : String(row.call_back || '');
    var job = words.button[row.button] ? String(row.button) : '';
    var unread = (row.readed != 1);
    var ask = (parseInt(row.ask, 10) === 1);
    var url = h(String(row.url || ''));
    var title_id = 'pg_bell_title_' + id;
    var type = h(String(row.type || ''));
    var text = String(row.description || '');
    var place = String(row.place || '');
    var title;
    var button = '';
    // The button acts in place where the reader may (ws_bell_act()): it
    // approves, tries a failed run again or marks a task done; the title
    // still opens the row's place.
    var act_row = (row.act && (typeof row.act === 'object')) ? row.act : {};
    var act = words.act[act_row.kind] ? String(act_row.kind) : '';
    var act_data = '';
    var attributes = ' notification-id="' + id + '" data-pg-bell-group="' + group + '" data-pg-bell-module="' + module + '"'
        + (ask ? ' data-pg-bell-ask="1"' : '')
        + (unread ? ' data-pg-bell-was-new="1"' : '');

    if (act === 'approve') {
        act_data = ' data-approval-id="' + (parseInt(act_row.approval_id, 10) || 0) + '"';
    } else if (act === 'retry') {
        act_data = ' data-run-id="' + (parseInt(act_row.run_id, 10) || 0) + '" data-node-id="' + h(String(act_row.node_id || '')) + '"';
    } else if (act === 'done') {
        act_data = ' data-task-id="' + (parseInt(act_row.task_id, 10) || 0) + '"';
    }

    // A site row's details are its text when it has no excerpt (an order's
    // total, a form's reference code), else its place; the sender stands in
    // when there is neither.
    var details = String(row.details || '').replace(/<br\s*\/?>/gi, ' · ');

    if (text === '') {
        text = details;
    } else if (place === '') {
        place = details;
    }

    if ((place === '') && (text === '')) {
        text = h(String(row.user || ''));
    }

    // A meeting without its call opens the row's place like Show.
    if ((job === 'join') && (join === '')) {
        job = 'show';
    }

    // An older run of a flow is one gathered line under its newest.
    if (fold_head > 0) {
        return pg_bell_run(row, attributes + ' data-pg-bell-fold="' + fold_head + '"', type, job, url, text, unread);
    }

    // The title opens the row's place as the button does; a custom row has
    // neither. A fold's head counts its runs beside the title.
    title = String(row.title || '');

    if (job !== '') {
        title = '<button type="button" class="pg-list-row-title pg-bell-title notification-title notification-go no-popover" id="' + title_id + '" data-url="' + url + '">' + title + '</button>';
    } else {
        title = '<div class="pg-list-row-title pg-bell-title notification-title" id="' + title_id + '">' + title + '</div>';
    }

    if (fold_count > 1) {
        title = '<span class="pg-bell-title-wrap">' + title + '<span class="pg-count">' + fold_count + '</span></span>';
    }

    // A button only when the row asks for something: an answer, an approval,
    // a meeting to join, an action in place, or an unread warning to look
    // at. Every other row opens from its title.
    if (call_back !== '') {
        // Filled, as the one thing a missed call asks for.
        button = '<button type="button" class="pg-button pg-button-sm pg-button-fill pg-bell-act notification-go no-popover" data-url="' + h(call_back) + '" aria-describedby="' + title_id + '">' + h(words.button.call_back) + '</button>';

        if (draw) {
            draw.fill = false;
        }
    } else if ((act !== '') || (job === 'reply') || (job === 'approve') || (job === 'join') || ((job === 'show') && unread && ((row.type === 'warning') || (row.type === 'error')))) {
        var look = 'pg-button pg-button-sm pg-button-quiet';

        if (draw && draw.fill && ask && unread) {
            look = 'pg-button pg-button-sm pg-button-fill';
            draw.fill = false;
        }

        button = (act !== '')
            ? '<button type="button" class="' + look + ' pg-bell-act pg-bell-do no-popover" data-pg-bell-do="' + act + '"' + act_data + ' aria-describedby="' + title_id + '">' + h(words.act[act]) + '</button>'
            : (job === 'join')
            ? '<button type="button" class="' + look + ' pg-bell-act pg-bell-join no-popover" data-url="' + h(join) + '" aria-describedby="' + title_id + '">' + h(words.button.join) + '</button>'
            : '<button type="button" class="' + look + ' pg-bell-act notification-go no-popover" data-url="' + url + '" aria-describedby="' + title_id + '">' + h(words.button[job]) + '</button>';
    }

    return '<li' + attributes
        + ' class="software_notification pg-bell-row list-group-item ' + (unread ? 'new' : 'viewed') + ' ' + type + '">'
        + '<div class="notification-card pg-bell-card pg-list-row' + (unread ? '' : ' is-read') + '">'
        + pg_bell_tile(row, module)
        + '<div class="pg-list-row-main">'
        + '<div class="pg-list-row-head">'
        + title
        + pg_bell_quick(id, unread, title_id)
        + pg_bell_time(row, 'pg-list-row-time pg-bell-time')
        + '<span class="pg-unread-dot pg-bell-dot pg-bell-dot-head"></span>'
        + '</div>'
        + ((text !== '') ? '<p class="pg-list-row-text pg-bell-excerpt"' + (row.unwatched ? ' data-pg-secret=""' : '') + '>' + text + '</p>' : '')
        + ((fold_count > 1) ? pg_bell_fold_button(id, fold_count) : '')
        + (((button !== '') || (place !== ''))
            ? '<div class="pg-list-row-actions">' + button + ((place !== '') ? '<span class="pg-list-row-place pg-bell-place">' + place + '</span>' : '') + '</div>'
            : '')
        + '</div>'
        + '<div class="pg-list-row-side"><span class="pg-unread-dot pg-bell-dot"></span></div>'
        + '</div>'
        + '</li>';
}

// A row's time in its short form ("5 min", "3 h", "Yesterday", "9 Nov",
// pg_notification_short_time()); the full date and time is its title, the
// moment its datetime. All three are escaped here.
function pg_bell_time(row, classes) {
    var datetime = String(row.datetime || '');
    var full = String(row.time_title || '');

    return '<time' + ((classes !== '') ? ' class="' + classes + '"' : '')
        + ((datetime !== '') ? ' datetime="' + h(datetime) + '"' : '')
        + ((full !== '') ? ' title="' + h(full) + '"' : '')
        + '>' + h(String(row.time || '')) + '</time>';
}

// A row's quick actions, shown in the time's place on hover or focus: the
// unread row's "Mark as read" (pg_bell_read_button()) and "More actions",
// whose menu holds "Mark as read" (unread rows; a phone has no hover and
// shows only the menu button), "Mark as unread" (read rows) and Delete.
function pg_bell_quick(id, unread, title_id) {
    var menu_id = 'pg_bell_menu_' + id;

    return '<span class="pg-list-row-quick pg-bell-quick">'
        + pg_bell_read_button(id, unread)
        + '<span class="pg-bell-menu-wrap">'
        + '<button type="button" class="pg-icon-button pg-icon-button-sm pg-bell-menu-toggle no-popover" aria-expanded="false" aria-controls="' + menu_id + '" aria-label="' + h(lang('More actions')) + '" aria-describedby="' + title_id + '"><span class="bi bi-three-dots" aria-hidden="true"></span></button>'
        + '<span class="pg-bell-menu" id="' + menu_id + '" hidden>'
        + '<button type="button" class="pg-bell-menu-item pg-bell-read-item" data-pg-bell-read-item="' + id + '"' + (unread ? '' : ' hidden') + '><span class="bi bi-check2" aria-hidden="true"></span>' + h(lang('Mark as read')) + '</button>'
        + '<button type="button" class="pg-bell-menu-item pg-bell-unread" data-pg-bell-unread="' + id + '"' + (unread ? ' hidden' : '') + '><span class="bi bi-envelope" aria-hidden="true"></span>' + h(lang('Mark as unread')) + '</button>'
        + '<button type="button" class="pg-bell-menu-item pg-bell-delete" data-pg-bell-delete="' + id + '"><span class="bi bi-trash" aria-hidden="true"></span>' + h(lang('Delete')) + '</button>'
        + '</span>'
        + '</span>'
        + '</span>';
}

// An older run of a flow as one gathered line under its newest (the
// recipes' .pg-gather-line): its time in bold, what it says, the unread dot
// at the end, the quick actions on hover or focus. It stays a row of its
// own, so it is read, kept unread or deleted as before.
function pg_bell_run(row, attributes, type, job, url, text, unread) {
    var id = parseInt(row.id, 10) || 0;
    var title_id = 'pg_bell_title_' + id;
    var head = parseInt(row.fold_head, 10) || 0;
    var says = (text !== '') ? text : String(row.title || '');

    says = (job !== '')
        ? '<button type="button" class="pg-bell-title pg-bell-run-title notification-title notification-go no-popover" id="' + title_id + '" data-url="' + url + '">' + says + '</button>'
        : '<span class="pg-bell-title pg-bell-run-title notification-title" id="' + title_id + '">' + says + '</span>';

    return '<li' + attributes
        + ' class="software_notification pg-bell-row pg-bell-run list-group-item ' + (unread ? 'new' : 'viewed') + ' ' + type
        + (!pgBellOpenFolds[head] ? ' pg-bell-shut' : '') + '">'
        + '<div class="notification-card pg-bell-card pg-gather-line">'
        + '<b class="pg-bell-time">' + pg_bell_time(row, '') + '</b>'
        + says
        + '<span class="pg-gather-line-end">'
        + pg_bell_quick(id, unread, title_id)
        + '<span class="pg-unread-dot pg-bell-dot"></span>'
        + '</span>'
        + '</div>'
        + '</li>';
}

// The bell's filters (output.php): the selector (All, Unread, Asked of me),
// a module chip pressed or none, and the search, applied together. The
// selector and the chip stay for the next visit; the search is cleared when
// the drawer closes. The Workspace's old inbox address opens the bell on
// Team for that once (pgBellOpen()).
var pgBellFilters = ['all', 'shop', 'erp', 'content', 'team', 'system'];
var pgBellViews = ['all', 'unread', 'ask'];
pg_bell_kept_upgrade();
var pgBellFilter = pg_bell_filter_kept();
// A list the reader opened is not drawn yet; its chosen chip is then put in
// sight (pg_bell_chip_in_sight()).
var pgBellOpening = false;
var pgBellView = pg_bell_view_kept();
var pgBellSearch = '';
// The folded runs the reader opened, kept across the unread poll's redraw.
var pgBellOpenFolds = {};

// A module's name as the chips know it: the old Workspace filter reads as
// Team, the old Site filter as All. Anything else gives fallback.
function pg_bell_filter_name(name, fallback) {
    name = String(name || '');

    if (name === 'workspace') {
        return 'team';
    }

    if (name === 'site') {
        return 'all';
    }

    return (pgBellFilters.indexOf(name) > -1) ? name : fallback;
}

function pg_bell_store_get(key) {
    try {
        return localStorage.getItem(key);
    } catch (error) {
        return null;
    }
}

function pg_bell_store_set(key, value) {
    try {
        if (value === null) {
            localStorage.removeItem(key);
        } else {
            localStorage.setItem(key, value);
        }
    } catch (error) {
        // Kept for this page only.
    }
}

// The choices kept before the selector, read once: the "Unread only"
// switch (pg-bell-unread) becomes Unread, a kept "Asked of me" chip
// becomes Asked of me (it wins over the switch, being the narrower one), a
// kept module chip stays.
function pg_bell_kept_upgrade() {
    if (pg_bell_store_get('pg-bell-view') !== null) {
        return;
    }

    var view = 'all';

    if (pg_bell_store_get('pg-bell-filter') === 'ask') {
        view = 'ask';
        pg_bell_store_set('pg-bell-filter', 'all');
    } else if (pg_bell_store_get('pg-bell-unread') === '1') {
        view = 'unread';
    }

    pg_bell_store_set('pg-bell-view', view);
    pg_bell_store_set('pg-bell-unread', null);
}

function pg_bell_filter_kept() {
    return pg_bell_filter_name(pg_bell_store_get('pg-bell-filter') || 'all', 'all');
}

function pg_bell_view_kept() {
    var kept = String(pg_bell_store_get('pg-bell-view') || 'all');

    return (pgBellViews.indexOf(kept) > -1) ? kept : 'all';
}

// How far a line that scrolls sideways has to be scrolled for one of its
// items to stand whole in it: 0 while it does, the start of an item wider
// than the line first. Pure; the edges are those of the screen, so it holds
// for a line that runs from right to left too.
function pg_bell_scroll_by(line, item) {
    if (item.left < line.left) {
        return Math.floor(item.left - line.left);
    }

    return (item.right > line.right) ? Math.ceil(Math.min(item.right - line.right, item.left - line.left)) : 0;
}

// The chosen module chip stands in sight when the drawer opens: a chip kept
// from the last visit can be past the end of the line on a phone.
function pg_bell_chip_in_sight() {
    var line = document.querySelector('#notifications .pg-bell-chips');
    var chip = line ? line.querySelector('[data-pg-bell-filter][aria-pressed="true"]') : null;

    if (chip) {
        line.scrollLeft += pg_bell_scroll_by(line.getBoundingClientRect(), chip.getBoundingClientRect());
    }
}

// Text made comparable for the search: lower case, with the dotted and
// dotless i of Turkish read as one letter.
function pg_bell_search_text(text) {
    return String(text || '').toLocaleLowerCase().replace(/i̇/g, 'i').replace(/ı/g, 'i').replace(/\s+/g, ' ').trim();
}

// Whether a row is shown: the module chip, the selector and the search
// (the title, the place and the excerpt). Unread keeps a row read since
// the list was drawn (data-pg-bell-was-new), so it does not vanish under
// the pointer.
function pg_bell_row_matches(row, filter, view, search) {
    if ((filter !== 'all') && (row.getAttribute('data-pg-bell-module') !== filter)) {
        return false;
    }

    if ((view === 'ask') && (row.getAttribute('data-pg-bell-ask') !== '1')) {
        return false;
    }

    if ((view === 'unread') && !row.classList.contains('new') && (row.getAttribute('data-pg-bell-was-new') !== '1')) {
        return false;
    }

    if (search === '') {
        return true;
    }

    var text = Array.prototype.map.call(row.querySelectorAll('.pg-bell-title, .pg-bell-place, .pg-bell-excerpt'), function (part) {
        return part.textContent;
    }).join(' ');

    return pg_bell_search_text(text).indexOf(search) > -1;
}

// Marks what the search found in a shown row's title and text; the marks
// of the search before are taken out first. Each letter is compared as
// pg_bell_search_text() reads it, so the Turkish i matches either way.
function pg_bell_search_mark(box, search) {
    Array.prototype.forEach.call(box.querySelectorAll('mark.pg-bell-mark'), function (mark) {
        var parent = mark.parentNode;

        parent.replaceChild(document.createTextNode(mark.textContent), mark);
        parent.normalize();
    });

    if (search === '') {
        return;
    }

    Array.prototype.forEach.call(box.querySelectorAll('li.software_notification:not(.pg-bell-off) :is(.pg-bell-title, .pg-bell-excerpt)'), function (part) {
        var walker = document.createTreeWalker(part, NodeFilter.SHOW_TEXT);
        var nodes = [];

        while (walker.nextNode()) {
            nodes.push(walker.currentNode);
        }

        nodes.forEach(function (node) {
            var source = node.nodeValue;
            var folded = '';
            var from = [];

            for (var i = 0; i < source.length; i++) {
                var letter = /\s/.test(source[i]) ? ' ' : source[i].toLocaleLowerCase().replace(/i̇/g, 'i').replace(/ı/g, 'i');

                for (var j = 0; j < letter.length; j++) {
                    folded += letter[j];
                    from.push(i);
                }
            }

            var at = folded.indexOf(search);

            if (at < 0) {
                return;
            }

            var piece = document.createDocumentFragment();
            var done = 0;

            while (at > -1) {
                var start = from[at];
                var end = from[at + search.length - 1] + 1;
                var mark = document.createElement('mark');

                mark.className = 'pg-bell-mark';
                mark.textContent = source.slice(start, end);
                piece.appendChild(document.createTextNode(source.slice(done, start)));
                piece.appendChild(mark);
                done = end;
                at = folded.indexOf(search, at + search.length);
            }

            piece.appendChild(document.createTextNode(source.slice(done)));
            node.parentNode.replaceChild(piece, node);
        });
    });
}

// Shows the rows the filters leave, a chip for each module while a row of
// it is in the list (the line only with two modules or more), the unread
// counts of the selector and the chips, the "N new" pill, and one line
// when the filters leave nothing.
function pg_bell_filter_apply() {
    var box = document.getElementById('notifications');

    if (!box) {
        return;
    }

    var bar = box.querySelector('.pg-bell-filters');
    var filter = bar ? pgBellFilter : 'all';
    var view = bar ? pgBellView : 'all';
    var search = pg_bell_search_text(pgBellSearch);
    var rows = box.querySelectorAll('li.software_notification');
    var counts = {};
    var present = {};
    var modules = 0;
    var shown = 0;
    var live = 0;

    Array.prototype.forEach.call(rows, function (row) {
        var module = row.getAttribute('data-pg-bell-module') || 'system';
        var ask = row.getAttribute('data-pg-bell-ask') === '1';
        var off = !pg_bell_row_matches(row, filter, view, search);

        row.classList.toggle('pg-bell-off', off);

        if (!row.classList.contains('pg-bell-gone')) {
            live++;

            if (!present[module]) {
                present[module] = true;
                modules++;
            }
        }

        if (row.classList.contains('new')) {
            counts.unread = (counts.unread || 0) + 1;
            counts[module] = (counts[module] || 0) + 1;

            if (ask) {
                counts.ask = (counts.ask || 0) + 1;
            }
        }

        if (!off && !row.classList.contains('pg-bell-shut') && !row.classList.contains('pg-bell-gone')) {
            shown++;
        }
    });

    // A day heading stays while a row under it is shown; "Mark all as
    // read" stands at the first shown one while a row is unread and no
    // search is open.
    var heading = null;
    var heading_rows = 0;
    var first_heading = null;
    var heading_done = function () {
        if (heading) {
            heading.classList.toggle('pg-bell-off', heading_rows === 0);

            if ((heading_rows > 0) && !first_heading) {
                first_heading = heading;
            }
        }
    };

    Array.prototype.forEach.call(box.querySelectorAll('li.pg-bell-day, li.software_notification'), function (item) {
        if (item.classList.contains('pg-bell-day')) {
            heading_done();
            heading = item;
            heading_rows = 0;
        } else if (!item.classList.contains('pg-bell-off') && !item.classList.contains('pg-bell-shut') && !item.classList.contains('pg-bell-gone')) {
            heading_rows++;
        }
    });
    heading_done();

    Array.prototype.forEach.call(box.querySelectorAll('.pg-bell-day-all'), function (button) {
        button.hidden = !counts.unread || (search !== '') || (button.parentNode !== first_heading);
    });

    var count_text = function (count) {
        return (count > 99) ? '99+' : String(count || '');
    };

    // The pressed chip stays in sight while it has no row, so the reader
    // can leave it.
    if (bar) {
        Array.prototype.forEach.call(bar.querySelectorAll('[data-pg-bell-view]'), function (item) {
            var key = item.getAttribute('data-pg-bell-view');
            var count = item.querySelector('.pg-bell-count');

            item.setAttribute('aria-pressed', (key === view) ? 'true' : 'false');

            if (count) {
                count.textContent = count_text(counts[key]);
                count.hidden = !counts[key];
            }
        });

        Array.prototype.forEach.call(bar.querySelectorAll('[data-pg-bell-filter]'), function (chip) {
            var key = chip.getAttribute('data-pg-bell-filter');
            var count = chip.querySelector('.pg-bell-count');

            chip.setAttribute('aria-pressed', (key === filter) ? 'true' : 'false');
            chip.hidden = (key !== filter) && !present[key];

            if (count) {
                count.textContent = count_text(counts[key]);
                count.hidden = !counts[key];
            }
        });

        var chips = bar.querySelector('.pg-bell-chips');

        if (chips) {
            chips.hidden = (modules < 2) && (filter === 'all');
        }
    }

    var pill = box.querySelector('.pg-bell-new');

    if (pill) {
        pill.textContent = lang('{var:1} new').replace('{var:1}', count_text(counts.unread));
        pill.hidden = !counts.unread;
    }

    // One state of the list at most (pg_bell_state_note()): failed, no row
    // at all, Unread with nothing unread, or filters that leave nothing.
    // The filters stand only over rows, or while they load.
    var note = pg_bell_state(pgBellState, live, shown, view, counts.unread || 0);

    Array.prototype.forEach.call(box.querySelectorAll('.pg-bell-note'), function (item) {
        item.hidden = (item.getAttribute('data-pg-bell-note') !== note);
    });

    if (bar) {
        bar.hidden = (note === 'failed') || (note === 'empty');
    }

    pg_bell_search_mark(box, search);

    // The head's menu always stands: "Mark all as read" acts while a row
    // is unread; "Delete All Notifications" only while everything is shown
    // (All, no chip, no search) and there is more than one row. Each is
    // disabled while it has nothing to act on.
    var head_menu = $(box).find('.pg-bell-head-menu');
    var no_delete = (pgBellState !== 'ready') || (filter !== 'all') || (view !== 'all') || (search !== '') || (rows.length < 2);

    head_menu.find('.pg-bell-delete-all').prop('disabled', no_delete);
    head_menu.find('.pg-bell-mark-all').prop('disabled', !counts.unread);
}

// Which state the bell's list shows, '' for none: failed when the load
// failed, empty with no row at all, all-read when Unread is chosen and
// nothing is unread, no-match when the filters or the search leave no row.
function pg_bell_state(state, live, shown, view, unread) {
    if (state !== 'ready') {
        return (state === 'failed') ? 'failed' : '';
    }

    if (live === 0) {
        return 'empty';
    }

    if (shown > 0) {
        return '';
    }

    return ((view === 'unread') && (unread === 0)) ? 'all-read' : 'no-match';
}

// The states' buttons: "Try again" loads the list again; "Show all" chooses
// All; "Clear filters" chooses All, lets go of the chip and clears the
// search. The choice stays for the next visit, as the filters' own.
$(document).on('click', '#notifications [data-pg-bell-note-act]', function () {
    var act = String($(this).attr('data-pg-bell-note-act'));

    // The button goes with its state, so the focus waits on Close.
    if (act === 'failed') {
        $('#notifications .pg-bell-close').trigger('focus');
        get_notifications();
        return;
    }

    pgBellView = 'all';
    pg_bell_store_set('pg-bell-view', 'all');

    if (act === 'no-match') {
        pgBellFilter = 'all';
        pg_bell_store_set('pg-bell-filter', 'all');
        pgBellSearch = '';
        $('#notifications .pg-bell-search').val('');
        $('#notifications .pg-bell-search-clear').prop('hidden', true);
    }

    pg_bell_filter_apply();
    $('#notifications .pg-bell-view[data-pg-bell-view="all"]').trigger('focus');
});

// A row's quick "Mark as read", a check button; a read row keeps an empty
// mark in its place, and "Mark as unread" waits in its menu.
function pg_bell_read_button(notification_id, unread) {
    var id = parseInt(notification_id, 10) || 0;

    if (!unread) {
        return '<span class="pg-bell-read" data-pg-bell-read="' + id + '" hidden></span>';
    }

    return '<button type="button" class="pg-icon-button pg-icon-button-sm pg-bell-read no-popover" data-pg-bell-read="' + id + '" aria-label="' + h(lang('Mark as read')) + '" title="' + h(lang('Mark as read')) + '"><span class="bi bi-check2" aria-hidden="true"></span></button>';
}

// Draws a row read or unread: its classes, its dot and its menu's "Mark as
// unread".
function pg_bell_row_state($row, unread) {
    $row.toggleClass('new', unread).toggleClass('viewed', !unread);
    $row.children('.pg-list-row').toggleClass('is-read', !unread);
    $row.find('.pg-bell-read').each(function () {
        $(this).replaceWith(pg_bell_read_button($(this).attr('data-pg-bell-read'), unread));
    });
    $row.find('.pg-bell-unread').prop('hidden', unread);
    $row.find('.pg-bell-read-item').prop('hidden', !unread);
}

// Opens a row: an unread row is read first and open() runs once the server
// answered, either way, so the read is not lost to the page change and a
// refusal never keeps the reader from the page.
function pg_bell_open_row($button, open) {
    var $row = $button.closest('li[notification-id]');
    var notification_id = parseInt($row.attr('notification-id'), 10) || 0;

    if (!$row.hasClass('new') || notification_id < 1) {
        open();
        return;
    }

    edit_notification(notification_id, 'mark_read', open);
}

// The way to a flow's older runs gathered under its newest ("Show N more"),
// and back ("Hide").
function pg_bell_fold_button(notification_id, count) {
    var open = !!pgBellOpenFolds[notification_id];

    return '<button type="button" class="pg-gather-toggle pg-bell-more no-popover" data-pg-bell-more="' + notification_id + '" data-pg-bell-runs="' + (count - 1) + '" aria-expanded="' + (open ? 'true' : 'false') + '">'
        + h(open ? lang('Hide') : lang('Show {var:1} more').replace('{var:1}', String(count - 1)))
        + '<span class="bi ' + (open ? 'bi-chevron-up' : 'bi-chevron-down') + '" aria-hidden="true"></span></button>';
}

// Opens the bell on one filter: the Workspace's old inbox address
// (workspace.php?inbox=1) asks for 'workspace', which opens Team; 'ask' and
// 'unread' choose the selector. The kept choice comes back when the bell
// closes.
window.pgBellOpen = function (filter) {
    if (!document.getElementById('notifications') || !window.pgUI) {
        return false;
    }

    if (pgBellViews.indexOf(String(filter || '')) > 0) {
        pgBellView = String(filter);
    } else {
        pgBellFilter = pg_bell_filter_name(filter, '') || pg_bell_filter_kept();
    }

    // An open drawer only takes the filter; a page that asks while it loads
    // waits for Bootstrap.
    if (pgUI.drawer.isOpen('#notifications')) {
        pg_bell_filter_apply();
    } else {
        pgUI.ready(function () {
            pgUI.drawer.show('#notifications');
        });
    }

    return true;
};

// The selector stays for the next visit. Unread starts from the rows
// unread now.
$(document).on('click', '#notifications [data-pg-bell-view]', function () {
    var view = String($(this).attr('data-pg-bell-view'));

    pgBellView = (pgBellViews.indexOf(view) > -1) ? view : 'all';
    pg_bell_store_set('pg-bell-view', pgBellView);

    $('#notifications li.software_notification').each(function () {
        if ($(this).hasClass('new')) {
            this.setAttribute('data-pg-bell-was-new', '1');
        } else {
            this.removeAttribute('data-pg-bell-was-new');
        }
    });

    pg_bell_filter_apply();
});

// A module chip is a toggle: pressed it shows that module, pressed again
// every module. The choice stays for the next visit.
$(document).on('click', '#notifications [data-pg-bell-filter]', function () {
    var name = pg_bell_filter_name($(this).attr('data-pg-bell-filter'), 'all');

    pgBellFilter = (name === pgBellFilter) ? 'all' : name;
    pg_bell_store_set('pg-bell-filter', pgBellFilter);
    pg_bell_filter_apply();
});

// The search field takes the head's place; the arrow (or Escape) gives the
// head back, clears the search and returns the focus to Search (unless
// keep_focus: the drawer closing gives the focus back to the bell).
function pg_bell_search_show(open, keep_focus) {
    var box = $('#notifications');
    var bar = box.find('.pg-bell-search-bar');

    if (bar.prop('hidden') === !open) {
        return;
    }

    if (!open) {
        pgBellSearch = '';
        box.find('.pg-bell-search').val('');
        box.find('.pg-bell-search-clear').prop('hidden', true);
    }

    pg_bell_menu_close(box.find('.pg-bell-head-menu'), false);
    bar.prop('hidden', !open);
    box.find('.pg-bell-head-main').prop('hidden', open);
    box.find('.pg-bell-search-open').attr('aria-expanded', open ? 'true' : 'false');
    pg_bell_filter_apply();

    if (!keep_focus) {
        box.find(open ? '.pg-bell-search' : '.pg-bell-search-open').trigger('focus');
    }
}

$(document).on('click', '#notifications .pg-bell-search-open', function () {
    pg_bell_search_show(true);
});

$(document).on('click', '#notifications .pg-bell-search-back', function () {
    pg_bell_search_show(false);
});

$(document).on('click', '#notifications .pg-bell-search-clear', function () {
    pgBellSearch = '';
    $('#notifications .pg-bell-search').val('').trigger('focus');
    $(this).prop('hidden', true);
    pg_bell_filter_apply();
});

$(document).on('input', '#notifications .pg-bell-search', function () {
    pgBellSearch = String(this.value || '');
    $('#notifications .pg-bell-search-clear').prop('hidden', pgBellSearch === '');
    pg_bell_filter_apply();
});

// Escape closes an open search before the drawer. An open menu takes it
// first (pg_bell_menu_key(), which marks the event handled).
function pg_bell_search_key(event) {
    if ((event.key !== 'Escape') || event.defaultPrevented || !(event.target instanceof Element) || !event.target.closest('#notifications')) {
        return;
    }

    if ($('#notifications .pg-bell-search-bar').prop('hidden')) {
        return;
    }

    event.preventDefault();
    event.stopPropagation();
    pg_bell_search_show(false);
}

$(document).on('click', '#notifications .pg-bell-more', function () {
    var head = parseInt($(this).attr('data-pg-bell-more'), 10) || 0;
    var open = !pgBellOpenFolds[head];

    if (open) {
        pgBellOpenFolds[head] = true;
    } else {
        delete pgBellOpenFolds[head];
    }

    $('#notifications li[data-pg-bell-fold="' + head + '"]').toggleClass('pg-bell-shut', !open);
    $(this).replaceWith(pg_bell_fold_button(head, (parseInt($(this).attr('data-pg-bell-runs'), 10) || 0) + 1));
    $('#notifications [data-pg-bell-more="' + head + '"]').trigger('focus');
    pg_bell_filter_apply();
});

// A meeting's call opens in a tab of its own, cut off from the panel. The
// tab opens at once (a popup must follow the click) and the row is read.
// A row's in-place action, through the Workspace's own actions, which check
// the reader again. After success the row is read and the list drawn anew;
// a refusal shows the bell's toast. The button keeps its label and is
// disabled only while the request runs.
$(document).on('click', '#notifications .pg-bell-do', function () {
    var button = this;
    var $row = $(button).closest('li[notification-id]');
    var notification_id = parseInt($row.attr('notification-id'), 10) || 0;
    var kind = String($(button).attr('data-pg-bell-do'));
    var request = {};

    if (kind === 'approve') {
        request.action = 'ws_approval_decide';
        request.approval_id = parseInt($(button).attr('data-approval-id'), 10) || 0;
        request.decision = 'approve';
    } else if (kind === 'retry') {
        request.action = 'ws_flow_step_mend';
        request.run_id = parseInt($(button).attr('data-run-id'), 10) || 0;
        request.node_id = String($(button).attr('data-node-id') || '');
        request.how = 'retry';
    } else if (kind === 'done') {
        request.action = 'ws_task_status';
        request.task_id = parseInt($(button).attr('data-task-id'), 10) || 0;
        request.status = 'done';
    } else {
        return;
    }

    var redraw = function () {
        get_notifications(true);
    };

    button.disabled = true;
    pg_token_ajax(request).done(function (response) {
        if (!response || response.status !== 'success') {
            button.disabled = false;
            pg_bell_refused(response);
            return;
        }

        if ($row.hasClass('new') && (notification_id > 0)) {
            edit_notification(notification_id, 'mark_read', redraw);
        } else {
            redraw();
        }
    }).fail(function (xhr) {
        button.disabled = false;
        pg_bell_refused(null, xhr);
    });
});

$(document).on('click', '#notifications .pg-bell-join', function () {
    var url = String($(this).attr('data-url') || '');

    if (!/^https?:\/\//i.test(url)) {
        return;
    }

    var opened = window.open(url, '_blank', 'noopener');

    if (opened) {
        opened.opener = null;
    }

    pg_bell_open_row($(this), function () {});
});

// The unread dot reads the row; the focus moves on to the row's menu, as
// the dot is gone once the row is read.
$(document).on('click', '#notifications button.pg-bell-read', function () {
    var notification_id = parseInt($(this).attr('data-pg-bell-read'), 10) || 0;
    var $row = $(this).closest('li[notification-id]');

    edit_notification(notification_id, 'mark_read');
    $row.find('.pg-bell-menu-toggle').trigger('focus');
});

// A row's menu (Delete, "Mark as unread"): a small disclosure of its own,
// not a nested Bootstrap menu, so it never closes the bell around it.
function pg_bell_menu_close($wrap, focus) {
    $wrap.each(function () {
        var $menu = $(this).find('.pg-bell-menu');

        if ($menu.prop('hidden')) {
            return;
        }

        $menu.prop('hidden', true).removeClass('pg-bell-menu-up');
        $(this).find('.pg-bell-menu-toggle').attr('aria-expanded', 'false');

        if (focus) {
            $(this).find('.pg-bell-menu-toggle').trigger('focus');
        }
    });
}

function pg_bell_menu_items($wrap) {
    return $wrap.find('.pg-bell-menu-item').filter(function () {
        return !this.hidden && !this.disabled;
    });
}

// The keys of an open row menu: the arrows, Home and End move, Escape
// closes it. Bootstrap binds its menu keys on the document in the capture
// phase, where Escape would close the whole bell, so this listener sits on
// the window's capture phase and stops these keys before they get there.
function pg_bell_menu_key(event) {
    var wrap = (event.target instanceof Element) ? event.target.closest('#notifications .pg-bell-menu-wrap') : null;

    if (!wrap || ['Escape', 'ArrowDown', 'ArrowUp', 'Home', 'End'].indexOf(event.key) < 0) {
        return;
    }

    var $wrap = $(wrap);
    var $items = pg_bell_menu_items($wrap);
    var at = $items.index(document.activeElement);

    if ($wrap.find('.pg-bell-menu').prop('hidden')) {
        return;
    }

    event.preventDefault();
    event.stopPropagation();

    if (event.key === 'Escape') {
        pg_bell_menu_close($wrap, true);
    } else if (event.key === 'Home') {
        $items.first().trigger('focus');
    } else if (event.key === 'End') {
        $items.last().trigger('focus');
    } else if (at < 0) {
        ((event.key === 'ArrowDown') ? $items.first() : $items.last()).trigger('focus');
    } else {
        $items.eq((at + ((event.key === 'ArrowDown') ? 1 : ($items.length - 1))) % $items.length).trigger('focus');
    }
}

$(document).on('click', '#notifications .pg-bell-menu-toggle', function () {
    var $wrap = $(this).closest('.pg-bell-menu-wrap');
    var $menu = $wrap.find('.pg-bell-menu');
    var open = $menu.prop('hidden');

    pg_bell_menu_close($('#notifications .pg-bell-menu-wrap').not($wrap), false);

    if (!open) {
        pg_bell_menu_close($wrap, true);
        return;
    }

    $menu.prop('hidden', false);
    $(this).attr('aria-expanded', 'true');

    // Opens upwards when the bell's list has no room left below the row.
    var area = $(this).closest('.pg-bell-scroll')[0];

    if (area) {
        var room = area.getBoundingClientRect().bottom - this.getBoundingClientRect().bottom;

        $menu.toggleClass('pg-bell-menu-up', room < $menu.outerHeight() + 8);
    }

    pg_bell_menu_items($wrap).first().trigger('focus');
});

$(document).on('click', function (event) {
    var $open = $('#notifications .pg-bell-menu-wrap').filter(function () {
        return !$(this).find('.pg-bell-menu').prop('hidden') && !$.contains(this, event.target);
    });

    pg_bell_menu_close($open, false);
});

// "Mark as read" in a row's menu, as the quick check does.
$(document).on('click', '#notifications .pg-bell-read-item', function () {
    var $wrap = $(this).closest('.pg-bell-menu-wrap');

    pg_bell_menu_close($wrap, true);
    edit_notification(parseInt($(this).attr('data-pg-bell-read-item'), 10) || 0, 'mark_read');
});

$(document).on('click', '#notifications .pg-bell-unread', function () {
    var $wrap = $(this).closest('.pg-bell-menu-wrap');

    pg_bell_menu_close($wrap, true);
    edit_notification(parseInt($(this).attr('data-pg-bell-unread'), 10) || 0, 'mark_unread');
});

// Delete: the focus goes to the next row's menu, or the one before, so the
// keyboard is not dropped with the row.
$(document).on('click', '#notifications .pg-bell-delete', function () {
    var $row = $(this).closest('li[notification-id]');
    var shown = function () {
        return !$(this).is('.pg-bell-off, .pg-bell-shut, .pg-bell-gone');
    };
    var $next = $row.nextAll('li.software_notification').filter(shown).first();

    if (!$next.length) {
        $next = $row.prevAll('li.software_notification').filter(shown).first();
    }

    pg_bell_menu_close($(this).closest('.pg-bell-menu-wrap'), false);
    edit_notification(parseInt($(this).attr('data-pg-bell-delete'), 10) || 0, 'remove');

    if ($next.length) {
        $next.find('.pg-bell-menu-toggle').trigger('focus');
    } else {
        $('#notifications .pg-bell-close').trigger('focus');
    }
});

// "Delete All Notifications" in the head's menu; the focus stays in the
// drawer, on its close button.
$(document).on('click', '#notifications .pg-bell-delete-all', function () {
    pg_bell_menu_close($(this).closest('.pg-bell-menu-wrap'), false);
    $('#notifications .pg-bell-close').trigger('focus');
    remove_all_notifications();
});

// "Mark all as read" at the first day heading or in the head's menu: every
// row the reader sees. The button goes once nothing is unread, so the focus
// stays in the drawer, on its close button.
$(document).on('click', '#notifications .pg-bell-mark-all', function () {
    pg_bell_menu_close($(this).closest('.pg-bell-menu-wrap'), false);
    $('#notifications .pg-bell-close').trigger('focus');
    edit_notification(0, 'mark_all_read');
});

// Opens the page a notification points to. The URL sits in a data attribute
// (see get_notifications()), so a notification title or comment that
// contains quotes or markup cannot break out into script. Only a relative
// panel path is accepted: the server builds these from a script name and an
// integer id, anything else is ignored.
$(document).on('click', '#notifications .notification-go', function () {
    var url = String($(this).attr('data-url') || '');

    if (url === '' || /^[a-z][a-z0-9+.-]*:/i.test(url) || url.indexOf('//') === 0 || url.indexOf('\\') !== -1) {
        return;
    }

    // The row is read first, then its page opens.
    pg_bell_open_row($(this), function () {
        if (window.location.href.indexOf('toolbar.php') > -1) {
            parent.document.location.href = url;
        } else {
            location.href = url;
        }
    });
});

// do_action: remove, mark_read, mark_unread (one row) or mark_all_read
// (every row the reader sees; notification_id is 0). done, when given, runs
// once the server answered, whatever it said (pg_bell_open_row()).
function edit_notification(notification_id, do_action, done) {

    var all = (do_action === 'mark_all_read');
    var $target = all
        ? $('#notifications li.software_notification')
        : $('#notifications li[notification-id="' + String(notification_id).replace(/["\\]/g, '') + '"]');
    var runs = [];
    var kept = [];

    // A fold's head is read with the runs drawn under it.
    if (do_action === 'mark_read') {
        $('#notifications li[data-pg-bell-fold="' + (parseInt(notification_id, 10) || 0) + '"]').each(function () {
            if ($(this).hasClass('new')) {
                runs.push(parseInt($(this).attr('notification-id'), 10) || 0);
                $target = $target.add(this);
            }
        });
    }

    $target.each(function () {
        kept.push({ row: $(this), unread: $(this).hasClass('new') });
    });

    // The row changes at once, but it is removed only once the server has
    // deleted it: a refused edit puts the rows back as they were, so the
    // list never shows a state the server does not hold.
    var put_back = function () {
        kept.forEach(function (entry) {
            entry.row.stop(true, true).removeClass('pg-bell-gone').show();
            pg_bell_row_state(entry.row, entry.unread);
        });
        pg_bell_filter_apply();
    };

    if (do_action === 'remove') {
        $target.addClass('pg-bell-gone').hide('slow');
    } else if ((do_action === 'mark_read') || all) {
        $target.each(function () {
            pg_bell_row_state($(this), false);
        });
    } else if (do_action === 'mark_unread') {
        pg_bell_row_state($target, true);
    }
    pg_bell_filter_apply();

    // we check notifications from api.php with ajax.
    pg_token_ajax({
        action: 'edit_notifications',
        do_action: do_action,
        id: notification_id,
        runs: runs
    }).done(function (response) {
        // if we get response and its response.status is "success" than we get all notifications json encoded from api.php.
        $status = response.status;
        if ($status == "success") {
            pg_bell_notice_count(response);

            if (do_action === 'remove') {
                $target.stop(true, true).remove();
                pg_bell_filter_apply();
            }

            //we check notifications because maybe change notification number

            check_unread_notifications('editcallback_check');
        } else {
            put_back();
            pg_bell_refused(response);
        }
    }).fail(function (xhr) {
        put_back();
        pg_bell_refused(null, xhr);
    }).always(function () {
        if (typeof done === 'function') {
            done();
        }
    });
};


//::::::::::::::::::Submit Form::::::::::::::::::
function submit_form(form_name) {
    document.getElementById(form_name).submit();
}

function submit_optimize_content() {
    // if save and analyze button was clicked, then show analysis notice and determine if form should be submitted
    if (submit_button == 'save_and_analyze') {
        // show analysis notice
        document.getElementById('analysis_notice').style.display = '';

        // if analysis is allowed, then submit form
        if (allow_analysis == true) {
            return true;

            // else analysis is not allowed, so do not submit form
        } else {
            return false;
        }

        // else save and return button was clicked, so submit form
    } else {
        return true;
    }
}
function update_menu_backdrop_height() {
    var menu = document.getElementById('menu');
    var menu_backdrop_style = document.getElementById('menu_backdrop_style');
    if (menu_backdrop_style && menu.className.match(/show/)) {
        menu_backdrop_style.innerHTML = '';
        menu_backdrop_style.innerHTML = '.advanced-visuals #menu.backdrop:before,.advanced-visuals #menu.backdrop:after{height:' + menu.scrollHeight + 'px;}';
    }
}




function prepare_content_for_html(content) {
    var chars = new Array('&', '\u00e0', '\u00e1', '\u00e2', '\u00e3', '\u00e4', '\u00e5', '\u00e6', '\u00e7', '\u00e8', '\u00e9', '\u00ea', '\u00eb', '\u00ec', '\u00ed', '\u00ee', '\u00ef', '\u00f0', '\u00f1', '\u00f2', '\u00f3', '\u00f4', '\u00f5', '\u00f6', '\u00f8', '\u00f9', '\u00fa', '\u00fb', '\u00fc', '\u00fd', '\u00fe', '\u00ff', '\u00c0', '\u00c1', '\u00c2', '\u00c3', '\u00c4', '\u00c5', '\u00c6', '\u00c7', '\u00c8', '\u00c9', '\u00ca', '\u00cb', '\u00cc', '\u00cd', '\u00ce', '\u00cf', '\u00d0', '\u00d1', '\u00d2', '\u00d3', '\u00d4', '\u00d5', '\u00d6', '\u00d8', '\u00d9', '\u00da', '\u00db', '\u00dc', '\u00dd', '\u00de', '\u20ac', '\u0022', '\u00df', '\u003c', '\u003e', '\u00a2', '\u00a3', '\u00a4', '\u00a5', '\u00a6', '\u00a7', '\u00a8', '\u00a9', '\u00aa', '\u00ab', '\u00ac', '\u00ad', '\u00ae', '\u00af', '\u00b0', '\u00b1', '\u00b2', '\u00b3', '\u00b4', '\u00b5', '\u00b6', '\u00b7', '\u00b8', '\u00b9', '\u00ba', '\u00bb', '\u00bc', '\u00bd', '\u00be');

    var entities = new Array('amp', 'agrave', 'aacute', 'acirc', 'atilde', 'auml', 'aring', 'aelig', 'ccedil', 'egrave', 'eacute', 'ecirc', 'euml', 'igrave', 'iacute', 'icirc', 'iuml', 'eth', 'ntilde', 'ograve', 'oacute', 'ocirc', 'otilde', 'ouml', 'oslash', 'ugrave', 'uacute', 'ucirc', 'uuml', 'yacute', 'thorn', 'yuml', 'Agrave', 'Aacute', 'Acirc', 'Atilde', 'Auml', 'Aring', 'AElig', 'Ccedil', 'Egrave', 'Eacute', 'Ecirc', 'Euml', 'Igrave', 'Iacute', 'Icirc', 'Iuml', 'ETH', 'Ntilde', 'Ograve', 'Oacute', 'Ocirc', 'Otilde', 'Ouml', 'Oslash', 'Ugrave', 'Uacute', 'Ucirc', 'Uuml', 'Yacute', 'THORN', 'euro', 'quot', 'szlig', 'lt', 'gt', 'cent', 'pound', 'curren', 'yen', 'brvbar', 'sect', 'uml', 'copy', 'ordf', 'laquo', 'not', 'shy', 'reg', 'macr', 'deg', 'plusmn', 'sup2', 'sup3', 'acute', 'micro', 'para', 'middot', 'cedil', 'sup1', 'ordm', 'raquo', 'frac14', 'frac12', 'frac34');

    for (var i = 0; i < chars.length; i++) {
        content = content.split(chars[i]).join('&' + entities[i] + ';');
    }

    return content;
}

// Create a new HTML escaping function with a shorter name
// and that is probably faster than the one above.
function h(content) {
    if (typeof content === 'undefined') {
        return '';
    }

    content = content.replace(/&/g, '&amp;');
    content = content.replace(/</g, '&lt;');
    content = content.replace(/>/g, '&gt;');
    content = content.replace(/"/g, '&quot;');

    return content;
}


function init_product_groups(properties) {
    var group_options = properties.group_options;
    var label = properties.labels;
    var selected_groups = properties.selected_groups;
    var current_id = 0;
    $('.add_group').click(add_group);

    if (selected_groups) {
        $.each(selected_groups, function (index, group) {
            add_group(group);
        });
    }

    function add_group(group) {
        current_id++;

        var id = current_id;

        $('.group_list').append(
            '<div class="col-12">\
                <div class="input-group my-3 group group_' + id + '" >\
                    <select name="product_group" class="form-control product_group" data-pg-combobox data-allow-clear="true"><option value=""></option>' + group_options + '</select>\
                    <a href="javascript:void(0)" title="' + label['Remove'] + '" class="remove btn btn-solid theme-danger no-popover">x</a>\
                </div>\
            </div>');

        // The combobox reads its placeholder from the data attribute.
        var select = $('.group_' + id + ' .product_group').attr('data-placeholder', '-' + label['Select Group'] + '-')[0];

        if (window.pgCombobox) {
            pgCombobox.init(select);
        }

        // If this group is an existing group for the product,
        // then set value and trigger change event so that option pick list appears.
        if (typeof group.product_group !== 'undefined') {
            if (window.pgCombobox) {
                pgCombobox.set(select, group.product_group);
            } else {
                $(select).val(group.product_group).trigger('change');
            }
        }

        $('.group_' + id + ' .remove').click(function () {
            $(this).parent().parent().remove();
        });
    }

    // Once the create/edit product form is submitted,
    // put groups into a JSON string in a hidden form field.
    $('.product_form').submit(function () {
        // Create an array of groups by looping through all of the option fields.

        var groups = [];

        $('.group').each(function () {
            var product_group = $('.product_group', this).val();

            // If an group and an option was selected, then add them to array.
            if (product_group) {
                groups.push({
                    product_group: product_group
                });
            }
        });

        // If there is at least one group, then add a hidden field to the form
        // with a JSON value that contains the groups.
        if (groups.length) {
            var hidden_field = $('<input type="hidden" name="groups">');

            hidden_field.val(JSON.stringify(groups));

            $('.groups').append(hidden_field);
        }

        return true;
    });
}


function init_product_group_attributes(properties) {
    var attributes = properties.attributes;
    var label = properties.labels;


    $.each(attributes, function (index, attribute) {
        var output_options = '';

        $.each(attribute.options, function (index, option) {
            var output_selected = '';

            if (option.id == attribute.default_option_id) {
                var output_selected = ' selected="selected"';
            }

            output_options += '<option value="' + option.id + '"' + output_selected + '>' + h(option.label) + '</option>';
        });

        $('.attributes').append(
            '<div class="col-12 my-3 attribute attribute_' + attribute.id + '" data-attribute-id="' + attribute.id + '">\
                <label class="form-label" for="default_option_id_' + attribute.id + '">' + h(attribute.name) + '</label>\
                <div class="input-group pg-attribute-default">\
                    <label class="input-group-text pg-attribute-default-label" for="default_option_id_' + attribute.id + '">' + label['Default Option'] + ':</label>\
                    <select id="default_option_id_' + attribute.id + '" class="default_option_id form-control">\
                        <option value="">-' + label['None'] + '-</option>\
                        ' + output_options + '\
                    </select>\
                    <button type="button" class="move move_up btn btn-solid theme-secondary border no-popover" aria-label="' + h(label['Move Up']) + '"><span class="material-icons" aria-hidden="true">north</span></button>\
                    <button type="button" class="move move_down btn btn-solid theme-primary border no-popover" aria-label="' + h(label['Move Down']) + '"><span class="material-icons" aria-hidden="true">south</span></button>\
                </div>\
            </div>');

        $('.attribute_' + attribute.id + ' .move_up').click(function () {
            var row = $(this).parents('div').parents('div.attribute');
            row.insertBefore(row.prev());
            update_move_buttons();
        });

        $('.attribute_' + attribute.id + ' .move_down').click(function () {
            var row = $(this).parents('div').parents('div.attribute');
            row.insertAfter(row.next());
            update_move_buttons();
        });
    });

    update_move_buttons();

    function update_move_buttons() {
        var number_of_attributes = $('.attribute').length;

        $('.attribute').each(function () {
            var attribute = $(this);
            var move_up = $('.move_up', attribute);
            var move_down = $('.move_down', attribute);

            // Enable both buttons until we find out if they need to be disabled.
            move_up.prop('disabled', false);
            move_down.prop('disabled', false);

            // If there is only 1 attribute, then disable both buttons.
            if (number_of_attributes == 1) {
                move_up.prop('disabled', true);
                move_down.prop('disabled', true);

                // Otherwise, if this is the first attribute, then disable the move up button.
            } else if (attribute.index() == 0) {
                move_up.prop('disabled', true);

                // Otherwise, if this is the last attribute, then disable the move down button.
            } else if (attribute.is(':last-child')) {
                move_down.prop('disabled', true);
            }
        });
    }

    // Prepare attributes when form is submitted.
    $('.product_group_form').submit(function () {
        // Create an array of attributes by looping through all of the attribute.

        var attributes = [];

        $('.attribute').each(function () {
            var attribute = $(this);

            attributes.push({
                id: attribute.attr('data-attribute-id'),
                default_option_id: $('.default_option_id', attribute).val()
            });
        });

        // Add a hidden field to the form with a JSON value that contains the attributes.

        var hidden_field = $('<input type="hidden" name="attributes">');

        hidden_field.val(JSON.stringify(attributes));

        $(this).append(hidden_field);

        return true;
    });
}




function init_product_attribute_options(properties) {

    var options = properties.options;
    var label = properties.labels;
    var option_products = properties.products || {};
    // What the kinds and uses ask of the form
    // (pg_product_attribute_form_script()), null on a site without them.
    var kinds = properties.kinds || null;
    var form = $('.product_attribute_form');
    // The rows are drawn first, then what depends on all of them once.
    var drawn = false;

    var current_id = 0;

    $('.add_option').click(add_option);

    $.each(options, function (index, option) {
        add_option(option);
    });

    if (kinds) {
        form.on('change', 'input[name="role"]', function () { choose_role(); apply_kinds(); });
        form.on('change', 'input[name="kind"]', apply_kinds);
        form.on('change', '#view_in_lists', function () { $('#view_list_row').prop('hidden', !this.checked); });
        form.on('input change', update_sample);
        form.on('change', '#meaning', function () { $('.option', form).each(function () { show_meaning($(this), false); }); update_meaning_open(); });
        form.on('change', '.option_meaning', function () {
            $(this).closest('.option').data('meaning_chosen', true);
            update_meaning_open();
        });
        form.on('click', '#option_meaning_fill', function () {
            var fields = open_meanings().filter(function () { return known_of(this) !== ''; });
            fields.each(function () { $(this).val(known_of(this)); });
            update_meaning_open();
            fields.first().focus();
        });
        form.on('input', '.option_label', function () { fill_meaning($(this).closest('.option')); update_meaning_open(); });
        form.on('change', '.option_no_value', function () { show_meaning($(this).closest('.option'), true); update_meaning_open(); });
        form.on('input', '.pg-color-box', function () {
            $(this).siblings('.pg-color-hex').val(this.value.toUpperCase()).removeAttr('aria-invalid').trigger('change');
        });
        form.on('input change', '.pg-color-hex', function (event) { color_typed($(this), event.type === 'change'); });
        form.on('click', '.option_second_add', function () { show_second($(this).closest('.option'), true).find('.pg-color-hex').focus(); });
        form.on('click', '.option_second_remove', function () {
            var row = $(this).closest('.option');
            color_typed($('.option_color2', row).val(''), true);
            show_second(row, false);
            $('.option_second_add', row).focus();
            update_sample();
        });

        // The cards after this one are printed after the script that calls
        // this function.
        $(function () {
            drawn = true;
            apply_kinds();
            update_meaning_open();
        });
    }

    // The six hex digits of a typed color, '' while it is none.
    function hex_of(text) {
        var found = /^#?([0-9a-f]{6})$/i.exec($.trim(text || ''));
        return found ? found[1].toUpperCase() : '';
    }

    // The browser's box follows the typed color; white stands for none, as
    // the box cannot be empty. Only a finished text is marked as wrong.
    function color_typed(field, finished) {
        var hex = hex_of(field.val());
        var wrong = (hex === '') && ($.trim(field.val()) !== '');
        field.siblings('.pg-color-box').val('#' + (hex || 'ffffff').toLowerCase());
        if (!wrong) {
            field.removeAttr('aria-invalid');
        } else if (finished) {
            field.attr('aria-invalid', 'true');
        }
    }

    function show_second(row, on) {
        $('.option_second_add', row).prop('hidden', on);
        return $('.option_second', row).prop('hidden', !on);
    }

    function chosen(name) {
        return $('input[name="' + name + '"]:checked', form).val() || '';
    }

    function listed(element, attribute, value) {
        var list = element.getAttribute(attribute);
        return (list === null) || (list.split(' ').indexOf(value) !== -1);
    }

    // A use may allow fewer kinds: a kind it has not gives way to the first
    // it has, and comes back with the use it belonged to.
    var left_kind = null;

    function choose_role() {
        var role = chosen('role');
        var cards = $('input[name="kind"]', form);
        var allowed = cards.filter(function () { return listed(this.closest('.form-field-card'), 'data-pg-attr-roles', role); });

        if (!allowed.filter(':checked').length) {
            left_kind = chosen('kind');
            allowed.first().prop('checked', true);
        } else if ((left_kind !== null) && allowed.filter('[value="' + left_kind + '"]').length) {
            allowed.filter('[value="' + left_kind + '"]').prop('checked', true);
            left_kind = null;
        }
    }

    // Shows what belongs to the chosen use and kind and hides the rest. The
    // card of a kind already chosen stays, whatever its use allows.
    function apply_kinds() {
        var role = chosen('role');
        var kind = chosen('kind');

        $('[data-pg-attr-roles], [data-pg-attr-kinds]', form).each(function () {
            this.hidden = !(listed(this, 'data-pg-attr-roles', role) && listed(this, 'data-pg-attr-kinds', kind))
                && !$('input[name="kind"]:checked', this).length;
        });

        $('.option_label', form).attr('inputmode', kinds.drawn[kind].number ? 'decimal' : 'text');
        update_first();
        update_sample();
    }

    function update_first() {
        $('.option_first', form).each(function () {
            this.hidden = !listed(this, 'data-pg-attr-roles', chosen('role')) || !$(this).closest('.option').is(':first-child');
        });
    }

    // One option as pg_product_attribute_sample() draws it.
    function sample(kind, option, unit) {
        var fields = kinds.drawn[kind].fields;
        var as = (fields.length && !option[fields[0]]) ? kinds.drawn[kind].bare : kind;
        var node = $('<span>');

        if (!kinds.drawn[as].thing) {
            return node.text(option.label + ((kinds.drawn[as].number && unit) ? ' ' + unit : ''));
        }

        node.addClass('pg-option-sample pg-option-sample-' + as);

        if (fields.length && (as === kind)) {
            node.attr('title', option.label);

            if (option.picture) {
                node.append($('<img alt="" width="24" height="24">').attr('src', option.picture));
            } else if (option.color) {
                node[0].style.setProperty('--pg-option-1', '#' + option.color);
                if (option.color2) {
                    node[0].style.setProperty('--pg-option-2', '#' + option.color2);
                }
            }

            return node.append($('<span class="visually-hidden">').text(option.label));
        }

        return node.text(option.label);
    }

    // The options as they are typed, drawn as the site draws them.
    function update_sample() {
        if (!drawn) {
            return;
        }

        var kind = chosen('kind');
        var unit = $.trim($('#unit').val() || '');
        var title = $.trim($('#label').val()) || $.trim($('#name').val());
        var box = $('#product_attribute_sample').empty();

        if (title) {
            box.append($('<strong>').text(title.replace(/[\s:]+$/, '') + ':'));
        }

        $('.option', form).each(function () {
            var option = read_option($(this));
            option.label = $.trim(option.label);
            option.color = hex_of(option.color);
            option.color2 = hex_of(option.color2);
            option.picture = $('.pg-pfield-box > .pg-pfield-thumb img', this).attr('src') || '';
            option.image_name = option.picture;

            if (option.label) {
                box.append(sample(kind, option, unit));
            }
        });

        // Nothing typed yet, nothing to show.
        box.closest('.card').prop('hidden', !box.children().not('strong').length);
    }

    // The fixed values of the chosen meaning, undefined where it takes any text.
    function meaning_of() {
        return kinds.meanings[$('#meaning').val()];
    }

    // The value a label is a word for, '' for none: the whole label, with "I"
    // read the English and the Turkish way
    // (pg_product_attribute_meaning_known()).
    function known_value(words, label) {
        var text = $.trim(label || '').replace(/\s+/g, ' ').replace(/\u2019/g, "'").replace(/\u0130/g, 'i');
        var keys = [text.toLowerCase(), text.replace(/I/g, '\u0131').toLowerCase()];
        var found = '';
        $.each(keys, function (index, key) {
            if (!found && Object.prototype.hasOwnProperty.call(words, key)) {
                found = words[key];
            }
        });
        return found;
    }

    // Shows a row's list with the values of the chosen meaning, or hides it.
    // A value chosen under another meaning is kept by the row, so that it is
    // there again when a person changes the meaning back; a meaning new to the
    // row starts with what its label is a word for.
    function show_meaning(row, same) {
        var field = $('.option_meaning', row);
        var meaning = $('#meaning').val();
        var spec = meaning_of();
        var kept = row.data('meaning_values') || {};
        var before = row.data('meaning');

        if (before && kinds.meanings[before]) {
            kept[before] = field.val() || '';
        }

        row.data('meaning_values', kept);
        row.data('meaning', meaning);

        if (!spec || !field.length) {
            field.prop('hidden', true);
            return;
        }

        if (!same || !field.children().length) {
            field.empty().append($('<option value="">').text(kinds.not_chosen));
            $.each(spec.choices, function (index, choice) {
                field.append($('<option>').val(choice.value).text(choice.text));
            });
            row.data('meaning_chosen', !!row.data('meaning_chosen') && (kept[meaning] !== undefined));
            field.val((kept[meaning] !== undefined) ? kept[meaning] : known_value(spec.words, $('.option_label', row).val()));
        }

        field.prop('hidden', $('.option_no_value', row).is(':checked'));
    }

    // A new option follows its label until a person chooses.
    function fill_meaning(row) {
        var spec = meaning_of();

        if (spec && !$('.option_id', row).val() && !row.data('meaning_chosen')) {
            $('.option_meaning', row).val(known_value(spec.words, $('.option_label', row).val()));
        }
    }

    // What the label beside a list is a known word for.
    function known_of(field) {
        return known_value(meaning_of().words, $('.option_label', field.closest('.option')).val());
    }

    // The lists of the options that have a label and no value.
    function open_meanings() {
        return $('.option_meaning', form).filter(function () {
            return meaning_of() && !this.hidden && !this.value && $.trim($('.option_label', this.closest('.option')).val());
        });
    }

    // Names the options tied to no value under the list, and offers to fill in
    // those whose label is a known word.
    function update_meaning_open() {
        var spec = meaning_of();
        var fields = open_meanings();
        var open = fields.map(function () { return $.trim($('.option_label', this.closest('.option')).val()); }).get();

        $('#option_meaning_fill').prop('hidden', !fields.filter(function () { return known_of(this) !== ''; }).length);
        $('#option_meaning_help').prop('hidden', !spec);
        $('#option_meaning_open').prop('hidden', !open.length).find('strong').text(open.join(', '));
    }

    // What a row beside its label holds for the kinds and uses.
    function add_parts(row, option) {
        var number = current_id;
        var template = document.getElementById('product_attribute_row_parts');
        var counts = kinds.pictured;
        var second = !!option.color2;

        $('.option_label', row).after(template.innerHTML.replace(/__row__/g, number));
        $('.option_no_value', row).closest('.option_no_thanks').attr('data-pg-attr-roles', kinds.no_value_roles);

        if (option.image_name && kinds.pictures[option.image_name]) {
            $('.option_picture', row).html(kinds.pictures[option.image_name].replace(/__row__/g, number));
        }

        $.each(['color', 'color2'], function (index, column) {
            var field = $('.option_' + column, row).val(option[column] ? (hex_of(option[column]) ? '#' + hex_of(option[column]) : option[column]) : '');
            color_typed(field, true);
        });

        show_second(row, second);

        // What is stored, else what the option goes out as today: its label,
        // where that is one of the values itself. A row without an id is new.
        var spec = meaning_of();

        if (spec && ((option.meaning_value !== undefined) || option.id)) {
            var own = known_value(spec.words, option.label);
            var value = option.meaning_value || '';
            var kept = {};

            if (!value && (spec.own.indexOf($.trim(option.label || '').toLowerCase()) !== -1)) {
                value = own;
            }

            kept[$('#meaning').val()] = value;
            row.data('meaning_values', kept);
            row.data('meaning_chosen', value !== own);
        }

        show_meaning(row, false);
        $('.option_pictured', row).text(counts[option.id] || counts['']);
    }

    function read_option(row) {
        var option = {
            id: $('.option_id', row).val(),
            label: $('.option_label', row).val(),
            no_value: $('.option_no_value', row).is(':checked') ? '1' : ''
        };

        // Sent as typed whatever the kind: the server reads what the posted
        // kind shows, and a refused form gives the rest back.
        if (kinds) {
            option.color = $('.option_color', row).val();
            option.color2 = $('.option_color2', row).val();
            option.image_name = $('input[name="option_image"]', row).val();

            if (meaning_of() && $('.option_meaning', row).length) {
                option.meaning_value = $('.option_meaning', row).val() || '';
            }
        }

        return option;
    }

    function update_move_buttons() {
        $('.option').each(function () {
            var option = $(this);
            var move_up = $('.move_up', option);
            var move_down = $('.move_down', option);

            move_up.prop('disabled', false);
            move_down.prop('disabled', false);

            if (option.is(':only-child')) {
                move_up.prop('disabled', true);
                move_down.prop('disabled', true);
            } else if (option.is(':first-child')) {
                move_up.prop('disabled', true);
            } else if (option.is(':last-child')) {
                move_down.prop('disabled', true);
            }
        });

        if (drawn) {
            update_first();
            update_sample();
            update_meaning_open();
        }
    }

    // A row at the end of the list has no more way to go in one direction:
    // the focus goes to the other arrow, not to the page.
    function keep_focus(button) {
        if (button.disabled) {
            $(button).siblings('.move').focus();
        }
    }

    function add_option(option) {

        current_id++;

        var id = '';

        if (option.id) {
            id = option.id;
        }

        // One row per option: the label field, the 'No Thanks' switch and
        // the move and remove buttons on one line, wrapping on a phone.
        $('.option_list').append(
            '<div class="option option_' + current_id + ' d-flex flex-wrap align-items-center gap-3 p-3 border rounded-4" role="listitem">\
                <input type="hidden" name="option_id" value="' + id + '" class="option_id">\
                <input type="text" name="option_label" maxlength="255" class="option_label pg-input flex-grow-1 w-auto" style="flex-basis:14rem; min-width:0;" aria-label="' + h(label['Option']) + '" placeholder="' + h(label['Option']) + '">\
                <div class="option_no_thanks d-flex align-items-center gap-3">\
                    <input class="option_no_value pg-switch" type="checkbox" id="option_no_value_' + current_id + '" name="option_no_value" value="1">\
                    <label class="pg-text-2" for="option_no_value_' + current_id + '">' + label['\u0027No Thanks\u0027 Option'] + '</label>\
                </div>\
                <div class="d-flex gap-2 ms-auto">\
                    <button type="button" class="move move_up pg-icon-button no-popover" aria-label="' + h(label['Move Up']) + '"><i class="bi bi-arrow-up" aria-hidden="true"></i></button>\
                    <button type="button" class="move move_down pg-icon-button no-popover" aria-label="' + h(label['Move Down']) + '"><i class="bi bi-arrow-down" aria-hidden="true"></i></button>\
                    <button type="button" class="remove pg-icon-button no-popover" aria-label="' + h(label['Remove']) + '"><i class="bi bi-trash3" aria-hidden="true"></i></button>\
                </div>\
            </div>');

        if (typeof option.label !== 'undefined') {
            $('.option_' + current_id + ' .option_label').val(option.label);

            if (option.no_value == 1) {
                $('.option_' + current_id + ' .option_no_value').prop('checked', true);
            }
        }

        if (kinds) {
            add_parts($('.option_' + current_id), option);
        }

        // If the add option button was clicked, then set focus to field that was just added.
        if (typeof option.label === 'undefined') {
            $('.option_' + current_id + ' .option_label').focus();
        }

        $('.option_' + current_id + ' .move_up').click(function () {
            var option = $(this).closest('.option');

            option.after(option.prev());

            update_move_buttons();
            keep_focus(this);
        });

        $('.option_' + current_id + ' .move_down').click(function () {
            var option = $(this).closest('.option');

            option.before(option.next());

            update_move_buttons();
            keep_focus(this);
        });

        $('.option_' + current_id + ' .remove').click(function () {
            var row = $(this).closest('.option');
            var near = row.next().add(row.prev()).first();

            row.remove();

            update_move_buttons();
            update_summary();

            // The focus stays by the options, not at the top of the page.
            (near.length ? $('.remove', near) : $('.add_option')).focus();
        });

        $('.option_' + current_id + ' .option_label').on('input', update_summary);

        update_move_buttons();
        update_summary();

        if (drawn) {
            apply_kinds();
        }
    }

    // The Summary counts the options that have a label, as the save does.
    function update_summary() {
        var count = 0;

        $('.option_label').each(function () {
            if ($.trim($(this).val()) !== '') {
                count++;
            }
        });

        $('#product_attribute_summary_options').text(count);
        update_save_question();
    }

    // Save asks first when an option that products have is gone from the list
    // or has no label left: the save takes it off those products.
    function update_save_question() {
        var kept = {};
        var products = 0;

        $('.option').each(function () {
            if ($.trim($('.option_label', this).val()) !== '') {
                kept[$('.option_id', this).val()] = true;
            }
        });

        $.each(option_products, function (option_id, count) {
            if (!kept[option_id]) {
                products += count;
            }
        });

        if (products > 0) {
            $('#submit_save').attr('data-confirm-content', label['Removed'].replace('{count}', products));
        } else {
            $('#submit_save').removeAttr('data-confirm-content');
        }
    }

    // Prepare options when form is submitted.
    $('.product_attribute_form').submit(function () {
        // Create an array of options by looping through all of the option fields.

        var options = [];

        $('.option').each(function () {
            options.push(read_option($(this)));
        });

        // Add a hidden field to the form with a JSON value that contains the options.

        var hidden_field = $('<input type="hidden" name="options">');

        hidden_field.val(JSON.stringify(options));

        $('.options').append(hidden_field);

        return true;
    });
}

function init_product_attributes(properties) {
    var attributes = properties.attributes;
    var label = properties.labels;
    var selected_attributes = properties.selected_attributes;

    var current_id = 0;

    $('.add_attribute').click(add_attribute);

    if (selected_attributes) {
        $.each(selected_attributes, function (index, attribute) {
            add_attribute(attribute);
        });
    }

    function add_attribute(attribute) {
        current_id++;

        var id = current_id;

        var output_options = '<option value="">-' + label['Select Attribute'] + '-</option>';

        $.each(attributes, function (index, attribute) {
            output_options += '<option value="' + attribute.id + '">' + h(attribute.name) + '</option>';
        });

        $('.attribute_list').append(
            '<div class="col-12 sm:col-auto ">\
                <div class="input-group my-3 attribute attribute_' + id + '" >\
                    <select name="attribute_id" class="form-control attribute_id">' + output_options + '</select>\
                    <a href="javascript:void(0)" class="remove btn btn-solid theme-danger no-popover" title="' + label['Remove'] + '">x</a>\
                </div>\
            </div>');

        // Once the user selects an attribute, then show option pick list.
        $('.attribute_' + id + ' .attribute_id').change(function () {
            $('.attribute_' + id + ' .option_id').remove();

            var selected_attribute_id = $('.attribute_' + id + ' .attribute_id').val();

            if (selected_attribute_id) {
                var output_options = '<option value="">-' + label['Select Option'] + '-</option>';

                var selected_attribute_index = 0;

                $.each(attributes, function (index, attribute) {
                    if (attribute.id == selected_attribute_id) {
                        selected_attribute_index = index;
                        return false;
                    }
                });

                $.each(attributes[selected_attribute_index].options, function (index, option) {
                    output_options += '<option value="' + option.id + '">' + h(option.label) + '</option>';
                });

                $('.attribute_' + id + ' .attribute_id').after(' <select name="option_id" class="form-control option_id">' + output_options + '</select>');

                // If this attribute is an existing attribute for the product,
                // then select correct option in pick list.
                if (typeof attribute.option_id !== 'undefined') {
                    $('.attribute_' + id + ' .option_id').val(attribute.option_id);
                }
            }
        });

        // If this attribute is an existing attribute for the product,
        // then set value and trigger change event so that option pick list appears.
        if (typeof attribute.attribute_id !== 'undefined') {
            $('.attribute_' + id + ' .attribute_id').val(attribute.attribute_id).change();
        }

        $('.attribute_' + id + ' .remove').click(function () {
            $(this).parent().parent().remove();
        });
    }

    // Once the create/edit product form is submitted,
    // put attributes into a JSON string in a hidden form field.
    $('.product_form').submit(function () {
        // Create an array of attributes by looping through all of the option fields.

        var attributes = [];

        $('.attribute').each(function () {
            var attribute_id = $('.attribute_id', this).val();
            var option_id = $('.option_id', this).val();

            // If an attribute and an option was selected, then add them to array.
            if (attribute_id && option_id) {
                attributes.push({
                    attribute_id: attribute_id,
                    option_id: option_id
                });
            }
        });

        // If there is at least one attribute, then add a hidden field to the form
        // with a JSON value that contains the attributes.
        if (attributes.length) {
            var hidden_field = $('<input type="hidden" name="attributes">');

            hidden_field.val(JSON.stringify(attributes));

            $('.attributes').append(hidden_field);
        }

        return true;
    });
}

// Create a function that will open a jQuery dialog that contains an iframe.
function open_dialog(properties) {
    var modal = properties.modal;
    var id = properties.id;
    var title = properties.title;
    var url = properties.url;
    var width = properties.width; // unused
    var height = properties.height; // unused


    // Add iframe to the body.

    var iframe = $('<iframe id="message_iframe" src="' + h(url) + '" frameBorder="0" style="display: block; margin: 0;width:100%;height:100%;" allowfullscreen></iframe>');

    $('body').append('\
    <dialog id="message_modal_id_' + id + '" class="dialog dialog-lg" data-bs-backdrop="static" data-bs-keyboard="false">\
                <div class="dialog-header"><h5 class="dialog-title">' + title + '</h5><button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="' + h(pgLang('Close')) + '"></button></div>\
                <div class="dialog-body p-0" style="height:100vh"></div>\
    </dialog>');
    $('body #message_modal_id_' + id + ' .dialog-body').append(iframe);

    pgUI.dialog.show(document.getElementById("message_modal_id_" + id));

}

function check_iframe_access(iframe) {
    var key = (+new Date) + "" + Math.random();

    try {
        var global = iframe.contentWindow;
        global[key] = "asd";
        return global[key] === "asd";
    } catch (e) {
        return false;
    }
}

function product_submit_form_update_custom_form_fields() {
    // The Custom Form is a page picker field: its value is the hidden input.
    var custom_form_page_id = $('input[name="submit_form_custom_form_page_id"]').val();

    submit_form_custom_form_fields = [];
    submit_form_custom_form_fields_missing = false;

    // If a custom form is selected, then get fields for that custom form,
    // so that we can create a pick list of fields.
    if (custom_form_page_id) {
        $.ajax({
            dataType: 'json',
            url: 'get_custom_form_fields.php',
            data: 'page_id=' + custom_form_page_id,
            async: false,
            success: function (data) {
                submit_form_custom_form_fields = data;
            },
            // A field stored with the product stays picked by its number
            // (product_submit_form_kept_field()), so a save does not lose it.
            error: function () {
                submit_form_custom_form_fields_missing = true;
                window.pgToast({ message: window.pg_submit_form_fields_missing_text || lang('An error occurred.'), variant: 'danger' });
            }
        });
    };

    // Update where pick list.
    init_product_submit_form_update_where();
}

// Whether the custom form's fields could not be read.
var submit_form_custom_form_fields_missing = false;

// The option that keeps a stored field while the list is missing.
function product_submit_form_kept_field(id) {
    return (submit_form_custom_form_fields_missing && id) ? '<option value="' + h(id) + '" selected="selected">#' + h(id) + '</option>' : '';
}

function product_submit_form_add_field(properties) {
    var action = properties.action;

    if (properties.form_field_id) {
        var form_field_id = properties.form_field_id;
    } else {
        var form_field_id = '';
    }

    if (properties.value) {
        var value = properties.value;
    } else {
        var value = '';
    }

    // Get field number by adding one to the current number of fields.
    var field_number = last_submit_form_field_number[action] + 1;

    var container = $('#submit_form_' + action + '_field');
    var output;

    // Label above each control in a wrapping row: on a narrow screen the
    // two fields stack at full width instead of squeezing side by side.
    output = '<div class="row g-5 align-items-end my-1 pg-submit-form-field-row">\
    <div class="col-12 md:col-5">\
    <label for="submit_form_' + action + '_field_' + field_number + '_form_field_id" class="form-label">' + prepare_content_for_html(lang('Field to set')) + '</label>\
    <select class="form-control" id="submit_form_' + action + '_field_' + field_number + '_form_field_id" name="submit_form_' + action + '_field_' + field_number + '_form_field_id"><option value=""></option>';

    // Assume that the selected field type is "text box" until we find out otherwise.
    // We use this to determine if a text box or text area should be displayed for the value field.
    var field_type = 'text box';
    var length = submit_form_custom_form_fields.length;
    // Loop through all custom form fields in order to prepare options for pick list.
    for (var index = 0; index < length; index++) {
        var status = '';

        // A File Upload field is filled only when a form is created: it takes
        // a copy of the product form's file its value names (^^photo^^).
        if ((action != 'create') && (submit_form_custom_form_fields[index]['type'] == 'file upload')) {
            continue;
        }

        // If this option should be selected by default, then select it.
        if (form_field_id == submit_form_custom_form_fields[index]['id']) {
            status = ' selected="selected"';

            field_type = submit_form_custom_form_fields[index]['type'];
        }
        output += '<option value="' + submit_form_custom_form_fields[index]['id'] + '"' + status + '>' + prepare_content_for_html(submit_form_custom_form_fields[index]['name']) + '</option>';
    }
    output += product_submit_form_kept_field(form_field_id) + '</select></div>';

    // The type is unknown then: a one line box would join a text of several.
    if (submit_form_custom_form_fields_missing && /\n/.test(value)) {
        field_type = 'text area';
    }

    if (field_type != 'text area') {
        output += '<div class="col-12 md:col-6" id="submit_form_' + action + '_field_' + field_number + '_value_cell">\
        <label for="submit_form_' + action + '_field_' + field_number + '_value" class="form-label">' + prepare_content_for_html(lang('New value')) + '</label>\
        <input class="form-control" id="submit_form_' + action + '_field_' + field_number + '_value" name="submit_form_' + action + '_field_' + field_number + '_value" type="text" value="' + prepare_content_for_html(value) + '"/>\
        </div>';
    } else {
        output += '<div class="col-12 md:col-6" id="submit_form_' + action + '_field_' + field_number + '_value_cell">\
        <label for="submit_form_' + action + '_field_' + field_number + '_value" class="form-label">' + prepare_content_for_html(lang('New value')) + '</label>\
        <textarea class="form-control" id="submit_form_' + action + '_field_' + field_number + '_value" name="submit_form_' + action + '_field_' + field_number + '_value">' + prepare_content_for_html(value) + '</textarea>\
        </div>';
    }

    output += '<div class="col-12 md:col-1">\
    <button type="button" class="btn btn-solid theme-danger material-icons" aria-label="' + prepare_content_for_html(lang('Remove')) + '" onclick="$(this).closest(\'.pg-submit-form-field-row\').remove()">delete</button>\
    </div>\
    </div>';
    container.append(output);

    // Update value field based on the field type when the selected field is changed.
    $('#submit_form_' + action + '_field_' + field_number + '_form_field_id').change(function () {
        var selected_form_field_id = $(this).val();

        // Assume that the selected field type is "text box" until we find out otherwise.
        // We use this to determine if a text box or text area should be displayed for the value field.
        var field_type = 'text box';

        var length = submit_form_custom_form_fields.length;

        // Loop through the custom form fields in order to determine the type for the selected field.
        for (var index = 0; index < length; index++) {
            // If this field is the selected field, then remember field type and break out of loop.
            if (submit_form_custom_form_fields[index]['id'] == selected_form_field_id) {
                field_type = submit_form_custom_form_fields[index]['type'];
                break;
            }
        }

        // Store the value so we don't lose it when we might change the value field type below.
        var previous_value = $('#submit_form_' + action + '_field_' + field_number + '_value').val();

        if (field_type != 'text area') {
            $('#submit_form_' + action + '_field_' + field_number + '_value_cell').html('<label for="submit_form_' + action + '_field_' + field_number + '_value" class="form-label">' + prepare_content_for_html(lang('New value')) + '</label>\
            <input class="form-control" id="submit_form_' + action + '_field_' + field_number + '_value" name="submit_form_' + action + '_field_' + field_number + '_value" type="text" value="' + prepare_content_for_html(previous_value) + '"/>');

        } else {
            $('#submit_form_' + action + '_field_' + field_number + '_value_cell').html('<label for="submit_form_' + action + '_field_' + field_number + '_value" class="form-label">' + prepare_content_for_html(lang('New value')) + '</label>\
        <textarea class="form-control" id="submit_form_' + action + '_field_' + field_number + '_value" name="submit_form_' + action + '_field_' + field_number + '_value">' + prepare_content_for_html(previous_value) + '</textarea>');

        }
    });

    // Update number of fields.
    last_submit_form_field_number[action]++;
    document.getElementById('last_submit_form_' + action + '_field_number').value = last_submit_form_field_number[action];
}

function init_product_submit_form_update_where(field) {
    var reference_code_selected = '';

    if (field == 'reference_code') {
        reference_code_selected = ' selected="selected"';
    }

    var options =
        '<option value=""></option>\
        <optgroup label="' + lang('System Fields') + '">\
            <option value="reference_code"' + reference_code_selected + '>' + lang('Reference Code') + '</option>\
        </optgroup>\
        <optgroup label="' + lang('Form Fields') + '">';

    var length = submit_form_custom_form_fields.length;

    // Loop through all custom form fields in order to prepare options for pick list.
    for (var index = 0; index < length; index++) {
        var selected = '';

        // A file is no value to find a form by.
        if (submit_form_custom_form_fields[index]['type'] == 'file upload') {
            continue;
        }

        // If this option should be selected by default, then select it.
        if (submit_form_custom_form_fields[index]['id'] == field) {
            selected = ' selected="selected"';
        }

        options += '<option value="' + submit_form_custom_form_fields[index]['id'] + '"' + selected + '>' + h(submit_form_custom_form_fields[index]['name']) + '</option>';
    }

    options += product_submit_form_kept_field((field != 'reference_code') ? field : '') + '</optgroup>';

    $('#submit_form_update_where_field').html(options);
}

function createXMLHttpRequest() {
    if (window.XMLHttpRequest) {
        try {
            return new XMLHttpRequest();
        } catch (error) {
            return false;
        }
    } else if (window.ActiveXObject) {
        try {
            return new ActiveXObject("Microsoft.XMLHTTP");
        } catch (error) {
            return false;
        }
    }
}

function show_or_hide_ecommerce_payment_gateway() {
    // hide all payment gateway fields until we determine which should be displayed
    document.getElementById('ecommerce_payment_gateway_transaction_type_row').style.display = 'none';
    document.getElementById('ecommerce_payment_gateway_mode_row').style.display = 'none';
    document.getElementById('ecommerce_paypal_payments_pro_gateway_mode_row').style.display = 'none';
    document.getElementById('ecommerce_iyzipay_installment_row').style.display = 'none';
    document.getElementById('ecommerce_iyzipay_threeds_row').style.display = 'none';
    document.getElementById('ecommerce_iyzipay_protected_currency_row').style.display = 'none';

    // Surcharge follows the Cards switch, as prep.php draws it.
    document.getElementById('ecommerce_surcharge_percentage_row').style.display = (document.getElementById('ecommerce_credit_debit_card').checked == true) ? '' : 'none';

    // if credit/debit card is checked, the prepare to show fields
    if (document.getElementById('ecommerce_credit_debit_card').checked == true) {
        // show different fields depending on payment gateway choice
        switch (document.getElementById('ecommerce_payment_gateway').options[document.getElementById('ecommerce_payment_gateway').selectedIndex].value) {
            case 'Authorize.Net':
                document.getElementById('ecommerce_payment_gateway_transaction_type_row').style.display = '';
                document.getElementById('ecommerce_payment_gateway_mode_row').style.display = '';
                break;

            case 'ClearCommerce':
                document.getElementById('ecommerce_payment_gateway_transaction_type_row').style.display = '';
                document.getElementById('ecommerce_payment_gateway_mode_row').style.display = '';
                break;

            case 'First Data Global Gateway':
                document.getElementById('ecommerce_payment_gateway_transaction_type_row').style.display = '';
                document.getElementById('ecommerce_payment_gateway_mode_row').style.display = '';
                break;

            case 'PayPal Payflow Pro':
                document.getElementById('ecommerce_payment_gateway_transaction_type_row').style.display = '';
                document.getElementById('ecommerce_payment_gateway_mode_row').style.display = '';
                break;

            case 'PayPal Payments Pro':
                document.getElementById('ecommerce_payment_gateway_transaction_type_row').style.display = '';
                document.getElementById('ecommerce_paypal_payments_pro_gateway_mode_row').style.display = '';
                break;

            case 'Sage':
                document.getElementById('ecommerce_payment_gateway_transaction_type_row').style.display = '';
                break;

            case 'Stripe':
                document.getElementById('ecommerce_payment_gateway_transaction_type_row').style.display = '';
                break;

            case 'Iyzipay':
                document.getElementById('ecommerce_payment_gateway_mode_row').style.display = '';
                document.getElementById('ecommerce_iyzipay_installment_row').style.display = '';
                document.getElementById('ecommerce_iyzipay_threeds_row').style.display = '';
                if (document.getElementById('ecommerce_multicurrency').checked == 1) {
                    document.getElementById('ecommerce_iyzipay_protected_currency_row').style.display = '';
                }
                break;
        }
    }

    // The connection of the chosen gateway whose keys are kept on its page of
    // Connections (pg_payment_gateway_connections_html()).
    var card_on = document.getElementById('ecommerce_credit_debit_card').checked == true;
    var chosen_gateway = document.getElementById('ecommerce_payment_gateway').value;

    Array.prototype.forEach.call(document.querySelectorAll('[data-pg-gateway-connection]'), function (row) {
        row.style.display = (card_on && (row.getAttribute('data-pg-gateway-connection') === chosen_gateway)) ? '' : 'none';
    });

    // Running subscriptions another service still charges
    // (pg_subscription_left_drivers_html()): the chosen gateway's own line
    // says nothing.
    Array.prototype.forEach.call(document.querySelectorAll('[data-pg-gateway-left]'), function (line) {
        line.style.display = (line.getAttribute('data-pg-gateway-left') === chosen_gateway) ? 'none' : '';
    });

    // The fields of the driver-based gateways name the gateway they belong to
    // (pg_payment_settings_card_rows()), so a new driver needs no case here.
    // Such a gateway takes the store's Transaction Type; its keys say whether
    // it runs in test or live mode, so the mode row stays hidden.
    var card = document.getElementById('ecommerce_credit_debit_card').checked == true;
    var gateway = document.getElementById('ecommerce_payment_gateway').value;
    var driver_gateway = false;

    Array.prototype.forEach.call(document.querySelectorAll('[data-pg-payment-gateway]'), function (row) {
        var own = (card && (row.getAttribute('data-pg-payment-gateway') === gateway));
        row.style.display = own ? '' : 'none';
        driver_gateway = driver_gateway || own;
    });

    if (driver_gateway) {
        document.getElementById('ecommerce_payment_gateway_transaction_type_row').style.display = '';
    }
}

// Example starter JavaScript for disabling form submissions if there are invalid fields
(function () {
    'use strict'

    // Fetch all the forms we want to apply custom Bootstrap validation styles to
    var forms = document.querySelectorAll('.needs-validation')

    // Loop over them and prevent submission
    Array.prototype.slice.call(forms)
        .forEach(function (form) {
            form.addEventListener('submit', function (event) {
                if (!form.checkValidity()) {
                    event.preventDefault()
                    event.stopPropagation()
                }

                form.classList.add('was-validated')
            }, false)
        })
})();

function change_field_type($field_type) {
    $('#rss_field_row').removeClass('show');
    $('#label_row').removeClass('show');
    $('#size_row').removeClass('show');
    $('#maxlength_row').removeClass('show');
    $('#position_row').removeClass('show');
    $('#information_row').removeClass('show');
    $('#spacing_row').removeClass('show');
    $('#default_value_row').removeClass('show');
    $('#contact_field_row').removeClass('show');
    $('#required_row').removeClass('show');
    $('#office_use_only_row').removeClass('show');
    $('#translate_values_row').removeClass('show');
    $('#upload_folder_id_row').removeClass('show');
    $('#wysiwyg_row').removeClass('show');
    $('#rows_row').removeClass('show');
    $('#multiple_row').removeClass('show');
    $('#quiz_question_row').removeClass('show');
    $('#choices_row').removeClass('show');
    // show needed objects
    switch ($field_type) {
        case 'text box':
            $('#rss_field_row').addClass('show');
            $('#label_row').addClass('show');
            $('#position_row').addClass('show');
            $('#size_row').addClass('show');
            $('#maxlength_row').addClass('show');
            $('#default_value_row').addClass('show');
            $('#spacing_row').addClass('show');
            $('#contact_field_row').addClass('show');
            $('#required_row').addClass('show');
            $('#office_use_only_row').addClass('show');
            $('#translate_values_row').addClass('show');
            $('#quiz_question_row').addClass('show');
            break;

        case 'text area':
            $('#rss_field_row').addClass('show');
            $('#label_row').addClass('show');
            $('#position_row').addClass('show');
            $('#maxlength_row').addClass('show');
            $('#default_value_row').addClass('show');
            $('#spacing_row').addClass('show');
            $('#contact_field_row').addClass('show');
            $('#required_row').addClass('show');
            $('#office_use_only_row').addClass('show');
            $('#translate_values_row').addClass('show');
            $('#wysiwyg_row').addClass('show');
            $('#rows_row').addClass('show');
            break;

        case 'pick list':
            $('#rss_field_row').addClass('show');
            $('#label_row').addClass('show');
            $('#position_row').addClass('show');
            $('#size_row').addClass('show');
            $('#default_value_row').addClass('show');
            $('#spacing_row').addClass('show');
            $('#contact_field_row').addClass('show');
            $('#required_row').addClass('show');
            $('#office_use_only_row').addClass('show');
            $('#multiple_row').addClass('show');
            $('#quiz_question_row').addClass('show');
            $('#choices_row').addClass('show');
            break;

        case 'radio button':
            $('#rss_field_row').addClass('show');
            $('#label_row').addClass('show');
            $('#position_row').addClass('show');
            $('#default_value_row').addClass('show');
            $('#spacing_row').addClass('show');
            $('#contact_field_row').addClass('show');
            $('#required_row').addClass('show');
            $('#office_use_only_row').addClass('show');
            $('#quiz_question_row').addClass('show');
            $('#choices_row').addClass('show');
            break;

        case 'check box':
            $('#rss_field_row').addClass('show');
            $('#label_row').addClass('show');
            $('#position_row').addClass('show');
            $('#default_value_row').addClass('show');
            $('#spacing_row').addClass('show');
            $('#contact_field_row').addClass('show');
            $('#required_row').addClass('show');
            $('#office_use_only_row').addClass('show');
            $('#quiz_question_row').addClass('show');
            $('#choices_row').addClass('show');
            break;

        case 'file upload':
            $('#rss_field_row').addClass('show');
            $('#label_row').addClass('show');
            $('#position_row').addClass('show');
            $('#size_row').addClass('show');
            $('#required_row').addClass('show');
            $('#spacing_row').addClass('show');
            $('#office_use_only_row').addClass('show');
            $('#upload_folder_id_row').addClass('show');
            $('#contact_field_row').addClass('show');
            break;

        case 'signature':
            $('#label_row').addClass('show');
            $('#position_row').addClass('show');
            $('#required_row').addClass('show');
            $('#spacing_row').addClass('show');
            $('#upload_folder_id_row').addClass('show');
            break;

        case 'date':
            $('#rss_field_row').addClass('show');
            $('#label_row').addClass('show');
            $('#position_row').addClass('show');
            $('#size_row').addClass('show');
            $('#default_value_row').addClass('show');
            $('#spacing_row').addClass('show');
            $('#required_row').addClass('show');
            $('#office_use_only_row').addClass('show');
            $('#quiz_question_row').addClass('show');
            break;

        case 'date and time':
            $('#rss_field_row').addClass('show');
            $('#label_row').addClass('show');
            $('#position_row').addClass('show');
            $('#size_row').addClass('show');
            $('#default_value_row').addClass('show');
            $('#spacing_row').addClass('show');
            $('#required_row').addClass('show');
            $('#office_use_only_row').addClass('show');
            $('#quiz_question_row').addClass('show');
            break;

        case 'email address':
            $('#rss_field_row').addClass('show');
            $('#label_row').addClass('show');
            $('#position_row').addClass('show');
            $('#size_row').addClass('show');
            $('#maxlength_row').addClass('show');
            $('#default_value_row').addClass('show');
            $('#spacing_row').addClass('show');
            $('#contact_field_row').addClass('show');
            $('#required_row').addClass('show');
            $('#office_use_only_row').addClass('show');
            $('#quiz_question_row').addClass('show');
            break;

        case 'information':
            $('#information_row').addClass('show');
            $('#position_row').addClass('show');
            $('#spacing_row').addClass('show');
            $('#office_use_only_row').addClass('show');
            break;

        case 'time':
            $('#rss_field_row').addClass('show');
            $('#label_row').addClass('show');
            $('#position_row').addClass('show');
            $('#size_row').addClass('show');
            $('#default_value_row').addClass('show');
            $('#spacing_row').addClass('show');
            $('#required_row').addClass('show');
            $('#office_use_only_row').addClass('show');
            $('#quiz_question_row').addClass('show');
            break;
    }
}

// "Include in translation" on Add Field and Edit Field: while nobody has
// turned the switch (it is as translate_values_shown says), it goes off with
// "Hide This Field from Submitter" and comes back on with it, as the save
// stores it (pg_tr_field_on()). A collection's field has no such mark.
$(document).on('change', '#office_use_only', function () {
    var box = document.getElementById('translate_values'), shown = document.getElementById('translate_values_shown');
    if (!box || !shown || !box.dataset.offForStaff || (box.checked !== (shown.value === '1'))) return;
    box.checked = !this.checked;
    shown.value = box.checked ? '1' : '0';
});

function check_if_page_type_supports_layout(page_type) {
    switch (page_type) {
        case 'billing information':
        case 'catalog':
        case 'catalog detail':
        case 'change password':
        case 'set password':
        case 'custom form':
        case 'email preferences':
        case 'express order':
        case 'forgot password':
        case 'form item view':
        case 'form list view':
        case 'login':
        case 'membership entrance':
        case 'my account':
        case 'my account profile':
        case 'view order':
        case 'order form':
        case 'order preview':
        case 'order receipt':
        case 'photo gallery':
        case 'registration entrance':
        case 'search results':
        case 'shipping address and arrival':
        case 'shipping method':
        case 'shopping cart':
        case 'update address book':
            return true;
            break;

        default:
            return false;
            break;
    }
}

// The body page of a campaign profile is required only with the HTML
// format; with plain text its picker is hidden.
$(document).on('change', 'input[name="format"]', function () {
    var page = document.getElementById('page_id');

    if (page && document.getElementById('schedule_base') && this.checked) {
        page.required = (this.value === 'html');
    }
});

function change_email_campaign_profile_action() {
    // Hide all items until we determine which need to be shown.
    $('#calendar_event_id_row').removeClass('show');
    $('#custom_form_page_id_row').removeClass('show');
    $('#email_campaign_profile_id_row').removeClass('show');
    $('#product_id_row').removeClass('show');
    $('#contact_group_id_row').removeClass('show');
    $('#schedule_period').removeClass('show');
    $('#schedule_base').removeClass('show');
    $('#schedule_base_help').removeClass('show');
    $('#standard_schedule_period_and_base').removeClass('show');
    $('#subscription_fields_row').removeClass('show');
    $('#shipment_fields_row').removeClass('show');
    $('#booking_fields_row').removeClass('show');
    $('#credit_fields_row').removeClass('show');
    $('#access_fields_row').removeClass('show');
    $('#access_schedule_period_and_base').removeClass('show');

    var action = document.getElementById('action').options[document.getElementById('action').selectedIndex].value;

    // Only the item picker of the chosen action is required: a required
    // picker in a hidden row would stop the browser from sending the form.
    var item_fields = {
        calendar_event_reserved: 'calendar_event_id',
        custom_form_submitted: 'custom_form_page_id',
        email_campaign_sent: 'email_campaign_profile_id',
        product_ordered: 'product_id',
        contact_group_joined: 'contact_group_id'
    };

    $.each(item_fields, function (item_action, field_id) {
        $('#' + field_id).prop('required', item_action === action);
    });

    // Show certain rows based on which destination type was selected.
    switch (action) {
        case 'calendar_event_reserved':
            $('#calendar_event_id_row').addClass('show');
            $('#schedule_period').addClass('show');
            $('#schedule_base').addClass('show');
            $('#schedule_base_help').addClass('show');
            break;

        case 'custom_form_submitted':
            $('#custom_form_page_id_row').addClass('show');
            $('#standard_schedule_period_and_base').addClass('show');
            break;

        case 'email_campaign_sent':
            $('#email_campaign_profile_id_row').addClass('show');
            $('#standard_schedule_period_and_base').addClass('show');
            break;

        case 'order_completed':
            $('#standard_schedule_period_and_base').addClass('show');
            break;

        case 'product_ordered':
            $('#product_id_row').addClass('show');
            $('#standard_schedule_period_and_base').addClass('show');
            break;

        case 'contact_group_joined':
            $('#contact_group_id_row').addClass('show');
            $('#standard_schedule_period_and_base').addClass('show');
            break;

        case 'subscription_renewed':
        case 'subscription_failed':
        case 'subscription_cancelled':
        case 'subscription_price_changed':
        case 'subscription_updated':
            $('#subscription_fields_row').addClass('show');
            $('#standard_schedule_period_and_base').addClass('show');
            break;

        case 'order_shipped':
        case 'order_delivered':
            $('#shipment_fields_row').addClass('show');
            $('#standard_schedule_period_and_base').addClass('show');
            break;

        case 'booking_confirmed':
        case 'booking_reminder':
        case 'booking_rescheduled':
        case 'booking_cancelled':
            $('#booking_fields_row').addClass('show');
            $('#standard_schedule_period_and_base').addClass('show');
            break;

        case 'credit_issued':
        case 'credit_expiring':
            $('#credit_fields_row').addClass('show');
            $('#standard_schedule_period_and_base').addClass('show');
            break;

        case 'access_ending':
            $('#access_fields_row').addClass('show');
            $('#access_schedule_period_and_base').addClass('show');
            break;

        default:
            $('#standard_schedule_period_and_base').addClass('show');
            break;
    }
}

/* What Create Campaign Profile starts with follows the action: a notice goes
   at once and to every customer, a follow-up a day later and to opted-in
   contacts (pg_campaign_profile_starts(), in the form's data attribute; Edit
   Campaign Profile carries none, so nothing moves there). The delay and the
   purpose each follow until a person sets them. A form that comes back from
   a refused save, or from the browser's Back, holds what was sent: a value
   that is not its action's start was set by a person. */
var pg_campaign_profile_starts = {

    // The start of an action, with a reservation counted from its event or not.
    of: function (starts, action, from_event) {
        var start = starts[action] || starts[''];

        return { length: from_event ? start.event_length : start.length, unit: start.unit, purpose: start.purpose };
    },

    // The boxes to fill for the start now asked for: those nobody has set.
    moves: function (start, touched) {
        var moves = {};

        if (!touched.delay) {
            moves.schedule_length = start.length;
            moves.schedule_unit = start.unit;
        }

        if (!touched.purpose) {
            moves.purpose = start.purpose;
        }

        return moves;
    },

    bind: function (form) {
        var self = this;
        var starts = JSON.parse(form.getAttribute('data-pg-profile-starts'));
        var fields = form.elements;

        var asked = function () {
            var from_event = (fields.action.value === 'calendar_event_reserved')
                && ((fields.schedule_period.value === 'before') || (fields.schedule_base.value.indexOf('calendar_event_') === 0));

            return self.of(starts, fields.action.value, from_event);
        };

        var start = asked();
        var touched = {
            delay: (fields.schedule_length.value !== start.length) || (fields.schedule_unit.value !== start.unit),
            purpose: fields.purpose.value !== start.purpose
        };

        $(form).on('input change', '[name="schedule_length"], [name="schedule_unit"]', function () {
            touched.delay = true;
        });

        $(form).on('change', '[name="purpose"]', function () {
            touched.purpose = true;
        });

        $(form).on('change', '[name="action"], [name="schedule_period"], [name="schedule_base"]', function () {
            $.each(self.moves(asked(), touched), function (name, value) {
                if (fields[name].value !== value) {
                    fields[name].value = value;
                }
            });
        });
    }
};

$(function () {
    $('form[data-pg-profile-starts]').each(function () {
        pg_campaign_profile_starts.bind(this);
    });
});

/* The expiration date that hangs off a private-folder grant. Shown when the
   folder is ticked, hidden when it is not - derived from the checkbox rather
   than driven by a click handler, because "select all" ticks boxes
   programmatically and fires no event on any of them. */
function show_or_hide_view_expiration_date(folder_id) {

    var box       = document.getElementById('view_' + folder_id);
    var container = document.getElementById('view_' + folder_id + '_expiration_date_container');

    if (!box || !container) {
        return;
    }

    if (box.checked) {

        container.style.display = '';

        // pgDatePicker.init() draws a field once and leaves a drawn one
        // alone, so a date the operator has just typed stays.
        var field = container.querySelector('input');

        if (field && window.pgDatePicker) {
            pgDatePicker.init(field);
        }

    } else {
        container.style.display = 'none';
    }
}

/* Bring every expiry box in a container up to date with its checkbox, and open
   the ones that already carry a date so an existing expiry is never hidden
   behind a button. */
function pgSyncAclExpiry(scope) {

    var root = scope || document;

    Array.prototype.forEach.call(root.querySelectorAll('[id$="_expiration_date_container"]'), function (container) {

        show_or_hide_view_expiration_date(container.id.replace('view_', '').replace('_expiration_date_container', ''));

        var field = container.querySelector('.pg-acl-expiry-input');

        if (field && field.value !== '') {
            pgOpenAclExpiry(container, false);
        }
    });
}

/* Open the date field of one expiry box. Binding the datepicker is deferred to
   here rather than done for every folder up front: a list of forty folders
   would otherwise build forty calendars nobody asked for. */
function pgOpenAclExpiry(container, focus) {

    container.classList.add('is-open');

    var trigger = container.querySelector('.pg-acl-expiry-add');
    var field   = container.querySelector('.pg-acl-expiry-input');

    if (trigger) {
        trigger.setAttribute('aria-expanded', 'true');
    }

    if (!field) {
        return;
    }

    // The folder tree prints pg_fields.js with it (get_acl_folder_tree()).
    if (window.pgDatePicker) {
        pgDatePicker.init(field);
    }

    if (focus) {
        field.focus();
    }
}

/* Close it again and drop the date: an expiry the operator cannot see is one
   they cannot know about, so hiding the field has to clear the value with it. */
function pgCloseAclExpiry(container) {

    container.classList.remove('is-open');

    var trigger = container.querySelector('.pg-acl-expiry-add');
    var field   = container.querySelector('.pg-acl-expiry-input');

    if (trigger) {
        trigger.setAttribute('aria-expanded', 'false');
    }

    if (field) {
        field.value = '';
        field.style.color = '';
    }
}

/* The "select all" switch of one checkbox list: three states rather than two,
   plus the count beside it where the list has one. The plugin that drives the
   list only ever sets checked/unchecked, so a half-selected list used to show
   the switch off - the one state it could not be. */
function pgSyncCheckboxList(list) {

    var boxes = Array.prototype.filter.call(
        list.querySelectorAll('input.multiselect-checkbox'),
        function (box) { return !box.disabled; });

    var checked = boxes.filter(function (box) { return box.checked; }).length;
    var checker = list.querySelector('.multiselect-checkbox-checker');

    if (checker) {
        checker.indeterminate = ((checked > 0) && (checked < boxes.length));
        checker.checked = ((checked > 0) && (checked === boxes.length));
    }

    var counter = list.querySelector('[data-pg-list-count]');

    if (counter) {
        counter.textContent = boxes.length
            ? String(counter.getAttribute('data-pg-list-count')).replace('{n}', checked).replace('{m}', boxes.length)
            : '';
    }
}

function pgSyncCheckboxLists(scope) {
    Array.prototype.forEach.call((scope || document).querySelectorAll('.multiselect-checkbox-container'), pgSyncCheckboxList);
}

function change_user_role(user_role) {
    pgUserPermissionRole(user_role);
}

function change_offer_action_type($offer_action_type) {
    // hide all objects
    $('#discount_order').removeClass('show');
    $('#discount_product').removeClass('show');
    $('#add_product').removeClass('show');
    $('#discount_shipping').removeClass('show');

    // show needed objects
    switch ($offer_action_type) {
        case 'discount order':
            $('#discount_order').addClass('show');
            break;

        case 'discount product':
            $('#discount_product').addClass('show');
            break;

        case 'add product':
            $('#add_product').addClass('show');
            break;

        case 'discount shipping':
            $('#discount_shipping').addClass('show');
            break;
    }
}


// loop through all filters in order to create rows for filters
function initialize_filters() {
    for (var i = 0; i < filters.length; i++) {
        create_filter(filters[i]);
    }
}

// The accessible name of a filter row's control: its column heading and the
// row, e.g. "Field, Filter 2"; the rows have no visible label of their own.
function pg_filter_control_name(heading, filter_number) {
    return heading + ', ' + lang('Filter {var:1}').replace('{var:1}', String(filter_number));
}

// create row for filter
function create_filter(properties) {
    // if no properties were passed, then set blank values
    if (!properties) {
        var properties = new Array();
        properties['field'] = '';
        properties['operator'] = '';
        properties['value'] = '';
        properties['dynamic_value'] = '';
        properties['dynamic_value_attribute'] = '';
    }

    // A stored filter that cannot be applied: 'field' (its field is not in the
    // form) or 'operator' (Edit Form List View; the other screens send none).
    // The row keeps what is stored and says so until another one is chosen.
    var problem = properties['problem'] || '';
    var again = ' ' + lang('(incompatible — choose again)');

    // get filter number by adding one to the current number of filters
    var filter_number = last_filter_number + 1;

    var tbody = document.getElementById('filter_table').getElementsByTagName('tbody')[0];
    var tr = document.createElement('tr');

    // prepare content for field cell
    var field_cell_html =
        '<select class="form-control" id="filter_' + filter_number + '_field" name="filter_' + filter_number + '_field" aria-label="' + prepare_content_for_html(pg_filter_control_name(lang('Field'), filter_number)) + '" onchange="update_value_cell(' + filter_number + '); update_dynamic_value(' + filter_number + '); update_filter_rules(' + filter_number + ')">\n\
            <option value=""></option>';

    // loop through all field options in order to prepare field options for pick list
    for (var i = 0; i < field_options.length; i++) {
        // if the option is a starting optgroup, then prepare starting optgroup
        if (field_options[i]['value'] == '<optgroup>') {
            field_cell_html += '<optgroup label="' + prepare_content_for_html(field_options[i]['name']) + '">';

            // else if option is an ending optgroup, then prepare ending optgroup
        } else if (field_options[i]['value'] == '</optgroup>') {
            field_cell_html += '</optgroup>';

            // else option is a standard option, so prepare standard option
        } else {
            var status = '';

            // if this option should be selected by default, then select option by default
            if (properties['field'] == field_options[i]['value']) {
                status = ' selected="selected"';
            }

            field_cell_html += '<option value="' + field_options[i]['value'] + '"' + status + '>' + prepare_content_for_html(field_options[i]['name']) + '</option>';
        }
    }

    if (problem == 'field') {
        field_cell_html += '<option value="' + prepare_content_for_html(properties['field']) + '" selected="selected">' + prepare_content_for_html(lang('Field') + again) + '</option>';
    }

    field_cell_html += '</select>';

    // insert content into field cell
    var td_1 = document.createElement('td');
    td_1.innerHTML = field_cell_html;

    // prepare content for operator cell
    var operator_cell_html = '<select class="form-control" name="filter_' + filter_number + '_operator" aria-label="' + prepare_content_for_html(pg_filter_control_name(lang('Operator'), filter_number)) + '">';

    // create array for operator options
    var operators = new Array(
        '', 'contains', 'does not contain', 'is equal to', 'is not equal to', 'is less than', 'is less than or equal to', 'is greater than', 'is greater than or equal to');

    // loop through all operators in order to prepare options
    for (var i = 0; i < operators.length; i++) {
        var status = '';

        // if this operator should be selected by default, then select operator by default
        if (properties['operator'] == operators[i]) {
            status = ' selected="selected"';
        }
        if (operators[i] == '') {
            operator_cell_html += '<option value="' + operators[i] + '"' + status + '>' + operators[i] + '</option>';
        } else {
            operator_cell_html += '<option value="' + operators[i] + '"' + status + '>' + lang(operators[i]) + '</option>';
        }

    }

    // the server stores any value outside the list as no operator
    if (problem == 'operator') {
        operator_cell_html += '<option value="unknown" selected="selected">' + prepare_content_for_html(lang('Operator') + again) + '</option>';
    }

    operator_cell_html += '</select>';

    // insert content into operator cell
    var td_2 = document.createElement('td');
    td_2.innerHTML = operator_cell_html;

    var td_3 = document.createElement('td');
    td_3.id = 'filter_' + filter_number + '_value_cell';

    // prepare content for dynamic value cell; the day count of "Day(s) Ago"
    // is a whole number from 0 (the server refuses anything else) with its
    // unit beside it
    var dynamic_value_cell_html =
        '<div class="input-group">\
            <input class="form-control" id="filter_' + filter_number + '_dynamic_value_attribute" name="filter_' + filter_number + '_dynamic_value_attribute" type="number" min="0" step="1" inputmode="numeric" value="' + prepare_content_for_html(properties['dynamic_value_attribute']) + '" aria-label="' + prepare_content_for_html(pg_filter_control_name(lang('Day(s) Ago'), filter_number)) + '" style="display: none; max-width: 6rem" />\
            <span class="input-group-text" id="filter_' + filter_number + '_dynamic_value_unit" aria-hidden="true" style="display: none">' + prepare_content_for_html(lang('day(s)')) + '</span>\
            <select class="form-control" id="filter_' + filter_number + '_dynamic_value" name="filter_' + filter_number + '_dynamic_value" aria-label="' + prepare_content_for_html(pg_filter_control_name(lang('Dynamic Value'), filter_number)) + '" style="display: none" onchange="update_dynamic_value_attribute(' + filter_number + '); clear_value(' + filter_number + ')"></select>\
        </div>';

    // insert content into dynamic value cell
    var td_4 = document.createElement('td');
    td_4.innerHTML = dynamic_value_cell_html;

    // prepare content for delete cell: named by its action, the icon's
    // ligature text is hidden from screen readers
    var delete_name = prepare_content_for_html(lang('Delete filter') + ', ' + lang('Filter {var:1}').replace('{var:1}', String(filter_number)));
    var delete_cell_html = '<button type="button" class="btn btn-solid theme-danger" aria-label="' + delete_name + '" title="' + delete_name + '" onclick="delete_filter(this.parentNode.parentNode)"><span class="material-icons" aria-hidden="true">delete</span></button>';

    var td_5 = document.createElement('td');
    td_5.innerHTML = delete_cell_html;

    tr.appendChild(td_1);
    tr.appendChild(td_2);
    tr.appendChild(td_3);
    tr.appendChild(td_4);
    tr.appendChild(td_5);

    tbody.appendChild(tr);

    update_value_cell(filter_number, properties['value']);
    update_dynamic_value(filter_number, properties['dynamic_value'], properties['dynamic_value_attribute']);
    update_filter_rules(filter_number, properties['operator']);

    if (problem) {
        show_filter_problem(filter_number, problem, properties);
    }

    // update number of filters
    last_filter_number++;
    document.getElementById('last_filter_number').value = last_filter_number;

}

// Says under a filter's field or operator why the list shows no record, until
// another one is chosen there. A field that is not in the form has no type, so
// its row gets a plain value box and its stored dynamic value here.
function show_filter_problem(filter_number, problem, properties) {
    var select = document.getElementsByName('filter_' + filter_number + '_' + problem)[0];
    var stored = select.value;
    var note = document.createElement('div');

    if (problem == 'field') {
        document.getElementById('filter_' + filter_number + '_value_cell').innerHTML = '<input class="form-control" id="filter_' + filter_number + '_value" name="filter_' + filter_number + '_value" type="text" value="' + prepare_content_for_html(properties['value']) + '" maxlength="255" aria-label="' + prepare_content_for_html(pg_filter_control_name(lang('Value'), filter_number)) + '" />';

        if (properties['dynamic_value']) {
            document.getElementById('filter_' + filter_number + '_dynamic_value').add(new Option(properties['dynamic_value'], properties['dynamic_value'], true, true));
        }
    }

    note.id = 'filter_' + filter_number + '_problem';
    note.className = 'small fg-emphasis-warning mt-2';
    // on a phone the table scrolls sideways rather than breaking the line at every word
    note.style.minWidth = '15rem';
    document.getElementById('filter_' + filter_number + '_value_cell').style.minWidth = '9rem';
    note.innerHTML = '<span class="bi bi-exclamation-triangle me-2" aria-hidden="true"></span>' + prepare_content_for_html((problem == 'field')
        ? lang('This field is not in the form, so no record is shown. Choose the field again.')
        : lang('This operator is not known, so no record is shown. Choose the operator again.'));
    select.setAttribute('aria-describedby', note.id);
    select.parentNode.appendChild(note);

    select.addEventListener('change', function () {
        note.hidden = (select.value != stored);
    });
}

function delete_filter(tr) {
    // a date or time value box takes its control with it
    var value_box = tr.querySelector('td[id$="_value_cell"] input');

    if (value_box && window.pgFields) {
        window.pgFields.destroy(value_box);
    }

    tbody = tr.parentNode;
    tbody.removeChild(tr);
}

// The hook a filter's value box gets for a date or time field.
var FILTER_VALUE_HOOKS = {'date': 'data-pg-date', 'date and time': 'data-pg-datetime', 'time': 'data-pg-time'};

function update_value_cell(filter_number, value) {
    // if value is not defined, then set value to empty string
    if (!value) {
        value = '';
    }

    // get field value for filter
    var field_value = document.getElementById('filter_' + filter_number + '_field').value;

    // loop through field options in order to determine if there are value options for field

    for (var i = 0; i < field_options.length; i++) {
        // if the option is the currently selected option, then prepare value cell HTML
        if (field_options[i]['value'] == field_value) {
            var value_cell_html = '';

            // if there are value options for the field, then create HTML for pick list of value options
            if (field_options[i]['value_options']) {
                value_cell_html =
                    '<select class="form-control" id="filter_' + filter_number + '_value" name="filter_' + filter_number + '_value" aria-label="' + prepare_content_for_html(pg_filter_control_name(lang('Value'), filter_number)) + '">\n\
                        <option value=""></option>';

                // loop through all value options in order to prepare values options for pick list
                for (var j = 0; j < field_options[i]['value_options'].length; j++) {
                    var status = '';

                    // if this option should be selected by default, then select option by default
                    if (value == field_options[i]['value_options'][j]['value']) {
                        status = ' selected="selected"';
                    }

                    value_cell_html += '<option value="' + field_options[i]['value_options'][j]['value'] + '"' + status + '>' + prepare_content_for_html(field_options[i]['value_options'][j]['name']) + '</option>';
                }

                value_cell_html += '</select>';

                // else there are not value options for the field, so create HTML for value text box,
            // on the date-and-time control for a date or time field (the text the server reads stays the same)
            } else {
                var hook = FILTER_VALUE_HOOKS[field_options[i]['type']] || '';

                value_cell_html = '<input class="form-control" id="filter_' + filter_number + '_value" name="filter_' + filter_number + '_value" type="text" value="' + prepare_content_for_html(value) + '" maxlength="255" aria-label="' + prepare_content_for_html(pg_filter_control_name(lang('Value'), filter_number)) + '"' + (hook ? ' ' + hook : '') + ' />';
            }

            // update value cell with HTML; the previous box's control goes first
            var cell = document.getElementById('filter_' + filter_number + '_value_cell');
            var old_value = document.getElementById('filter_' + filter_number + '_value');

            if (old_value && window.pgFields) {
                window.pgFields.destroy(old_value);
            }

            cell.innerHTML = value_cell_html;

            if (window.pgFields) {
                window.pgFields.init(cell);
            }

            break;
        }
    }
}

// What the chosen field asks of its row: a field with 'no_sizes' is not
// offered the size operators (a saved filter keeps the one it has, stored,
// until another is chosen), and its 'help' line stands under the value box.
function update_filter_rules(filter_number, stored) {
    var field_value = document.getElementById('filter_' + filter_number + '_field').value;
    var select = document.getElementsByName('filter_' + filter_number + '_operator')[0];
    var value_box = document.getElementById('filter_' + filter_number + '_value');
    var chosen = select.value;
    var rules = {};

    for (var i = 0; i < field_options.length; i++) {
        if (field_options[i]['value'] == field_value) {
            rules = field_options[i];
            break;
        }
    }

    // the whole list is kept beside the select, so another field gets it back
    select.pgOperators = select.pgOperators || Array.prototype.slice.call(select.options);
    select.pgOperators.forEach(function (option) {
        if (rules['no_sizes'] && (option.value != stored) && /^is (less|greater) than/.test(option.value)) {
            option.remove();
        } else {
            select.appendChild(option);
        }
    });

    select.value = chosen;

    if (select.value != chosen) {
        select.value = 'is equal to';
    }

    if (rules['help'] && value_box) {
        var help = document.createElement('div');

        help.id = 'filter_' + filter_number + '_help';
        help.className = 'form-text text-start';
        help.textContent = rules['help'];
        value_box.setAttribute('aria-describedby', help.id);
        value_box.parentNode.appendChild(help);
    }
}

function update_dynamic_value(filter_number, dynamic_value, dynamic_value_attribute) {
    // get field value for filter
    field_value = document.getElementById('filter_' + filter_number + '_field').value;

    // get field type
    var field_type = '';

    // loop through all field options in order to find type
    for (var i = 0; i < field_options.length; i++) {
        // if this field option is the selected field option, then set type
        if (field_options[i]['value'] == field_value) {
            field_type = field_options[i]['type'];
            break;
        }
    }

    // create array for dynamic value options
    var dynamic_value_options = new Array();

    dynamic_value_options[0] = new Array();
    dynamic_value_options[0]['name'] = '';
    dynamic_value_options[0]['value'] = '';

    // if field type is date then add options for date
    if (field_type == 'date') {
        var index = dynamic_value_options.length;
        dynamic_value_options[index] = new Array();
        dynamic_value_options[index]['name'] = lang('Current Date');
        dynamic_value_options[index]['value'] = 'current date';
    }

    // if field type is date and time then add options for date and time
    if (field_type == 'date and time') {
        var index = dynamic_value_options.length;
        dynamic_value_options[index] = new Array();
        dynamic_value_options[index]['name'] = lang('Current Date & Time');
        dynamic_value_options[index]['value'] = 'current date and time';
    }

    // if field type is date and time then add options for date and time
    if ((field_type == 'date') || (field_type == 'date and time')) {
        var index = dynamic_value_options.length;
        dynamic_value_options[index] = new Array();
        dynamic_value_options[index]['name'] = lang('Day(s) Ago');
        dynamic_value_options[index]['value'] = 'days ago';
    }

    // if field type is time then add options for time
    if (field_type == 'time') {
        var index = dynamic_value_options.length;
        dynamic_value_options[index] = new Array();
        dynamic_value_options[index]['name'] = lang('Current Time');
        dynamic_value_options[index]['value'] = 'current time';
    }

    // if field type is username then add options for username
    if (field_type == 'username') {
        var index = dynamic_value_options.length;
        dynamic_value_options[index] = new Array();
        dynamic_value_options[index]['name'] = lang('Viewer');
        dynamic_value_options[index]['value'] = 'viewer';
    }

    // if field type is email address then add options for email address
    if (field_type == 'email address') {
        var index = dynamic_value_options.length;
        dynamic_value_options[index] = new Array();
        dynamic_value_options[index]['name'] = lang('Viewer\'s E-mail Address');
        dynamic_value_options[index]['value'] = 'viewers email address';
    }

    // remove any existing options from dynamic value pick list
    document.getElementById('filter_' + filter_number + '_dynamic_value').options.length = 0;

    // loop through all dynamic value options in order to add options to dynamic value pick list
    for (var i = 0; i < dynamic_value_options.length; i++) {
        document.getElementById('filter_' + filter_number + '_dynamic_value').options[i] = new Option(dynamic_value_options[i]['name'], dynamic_value_options[i]['value']);

        // if this dynamic value option should be selected by default, then select dynamic value option by default
        if (dynamic_value_options[i]['value'] == dynamic_value) {
            document.getElementById('filter_' + filter_number + '_dynamic_value').selectedIndex = i;
        }
    }

    // if there is more than one dynamic value option, then show dynamic value pick list
    if (dynamic_value_options.length > 1) {
        document.getElementById('filter_' + filter_number + '_dynamic_value').style.display = 'inline';

        // else there is not at least one dynamic value option, so hide dynamic value pick list and attribute
    } else {
        document.getElementById('filter_' + filter_number + '_dynamic_value').style.display = 'none';
    }

    update_dynamic_value_attribute(filter_number, dynamic_value_attribute);
}

function update_dynamic_value_attribute(filter_number, dynamic_value_attribute) {
    // get dynamic value for filter
    dynamic_value = document.getElementById('filter_' + filter_number + '_dynamic_value').value;

    // if the dynamic value is days ago, then show attribute and its unit
    var shown = (dynamic_value == 'days ago') ? 'inline' : 'none';
    var unit = document.getElementById('filter_' + filter_number + '_dynamic_value_unit');

    document.getElementById('filter_' + filter_number + '_dynamic_value_attribute').style.display = shown;

    if (unit) {
        unit.style.display = shown;
    }
}

function clear_value(filter_number) {
    // if an option was selected for dynamic value pick list, then clear value
    if (document.getElementById('filter_' + filter_number + '_dynamic_value').options[document.getElementById('filter_' + filter_number + '_dynamic_value').selectedIndex].value != '') {
        pg_filter_value_clear(document.getElementById('filter_' + filter_number + '_value'));
    }
}

// Empties a filter's value box; a date or time box on the date-and-time
// control is emptied through its wrapper, so the box it shows empties too.
function pg_filter_value_clear(field) {
    if (field.hasAttribute('data-pg-date') && window.pgDatePicker) {
        window.pgDatePicker.set(field, '');
    } else if ((field.hasAttribute('data-pg-datetime') || field.hasAttribute('data-pg-time')) && window.pgDateTimeField) {
        window.pgDateTimeField.set(field, '');
    } else {
        field.value = '';
    }
}

// A date picked in a box marked data-pg-add-to-chips="<id>" (the shipping
// method's excluded dates) is added to those chips, once, and the box is
// emptied for the next one.
$(document).on('change', '[data-pg-add-to-chips]', function () {
    var value = this.value.trim();
    var chips = document.getElementById(this.getAttribute('data-pg-add-to-chips'));

    if (!value || !chips || !window.pgChips || !window.pgDatePicker || !window.pgDatePicker.get(this)) {
        return;
    }

    var list = window.pgChips.get(chips);

    if (list.indexOf(value) === -1) {
        window.pgChips.set(chips, list.concat(value));
    }

    window.pgDatePicker.set(this, '');
});

// The shipping method form's Service and Carrier Service fields
// (includes/forms/shipping_method_form.php): the Real-Time Rate switch is
// shown for a USPS or UPS service or a carrier service link, and the
// service code box for a carrier service without a service list.
function init_shipping_method_service() {
    var service = $('#service');
    var link = $('#label_link');
    var update = function () {
        var service_value = service.val() || '';
        var option = link.find('option:selected');
        var linked = !!link.val();

        // A linked method is priced by its carrier service alone, so the
        // switch shows only for a service that gives prices.
        $('#realtime_rate_row').toggleClass('show', linked ? option.attr('data-pg-rate') == '1' : (service_value.substr(0, 4) == 'usps' || service_value.substr(0, 3) == 'ups'));
        $('#label_service_code_row').toggleClass('show', linked && option.attr('data-pg-service-code') == '1');
    };

    service.change(update);
    link.change(update);

    // For the initial page load.
    update();
}




// Shows or hides a row of the page form (includes/forms/page_form.php,
// edit_page.php). The rows are hidden with d-none, never an inline display,
// which would beat the class. A row the screen does not print is skipped.
function pg_page_row(id, shown) {
    var row = document.getElementById(id);

    if (row) {
        row.classList.toggle('d-none', !shown);
    }
}

// Edit Page: the line under the submitter e-mail page is shown while the page
// mails its comments past its access, as pg_comment_mails_past_access()
// (comments.php) decides it: a folder that is not public and an e-mail page.
function bindPageCommentReaders() {
    var line = document.getElementById('comments_submitter_email_reads');
    var folder = document.getElementById('folder');
    var emailPage = document.querySelector('input[name="comments_submitter_email_page_id"]');

    if (!line || !folder || !emailPage) {
        return;
    }

    var draw = function () {
        var option = folder.options[folder.selectedIndex];
        var access = (option && option.getAttribute('data-access')) || 'public';

        line.classList.toggle('d-none', (access === 'public') || !(parseInt(emailPage.value, 10) > 0));
    };

    folder.addEventListener('change', draw);
    emailPage.addEventListener('change', draw);
    draw();
}

// The page type picker and Edit Page's comments switch. Called once by the
// screen after its form; the picker draws the chosen type's rows at once.
function bindPageTypePicker() {
    var picker = document.getElementById('page_type');
    var comments = document.getElementById('comments');

    if (picker) {
        // One line a type (pg_page_form_type_lines()), shown under the picker.
        var hint = document.getElementById('page_type_hint');
        var lines = {};
        try {
            lines = JSON.parse(picker.getAttribute('data-pg-type-lines') || '{}') || {};
        } catch (e) {
            lines = {};
        }

        picker.addEventListener('change', function () {
            change_page_type(picker.value);
            if (hint) {
                hint.textContent = lines[picker.value] || '';
            }
        });
        change_page_type(picker.value);
    }

    if (comments) {
        comments.addEventListener('change', show_or_hide_comments);
    }
}

function change_page_type(page_type) {

    pg_page_row('layout_type_row', check_if_page_type_supports_layout(page_type));

    // The named groups of a type's settings (Express Order's "Cart and
    // Products") show with that type's rows only.
    document.querySelectorAll('.pg-page-type-group').forEach(function (group) {
        group.classList.toggle('d-none', group.getAttribute('data-pg-type-group') !== page_type);
    });

    // The type the page was saved with, for the "Save & Continue" check below.
    var picker = document.getElementById('page_type');
    var original_page_type = picker ? picker.getAttribute('data-original-type') : '';

    // hide all objects
    pg_page_row('email_a_friend_submit_button_label_row', false);
    pg_page_row('email_a_friend_next_page_id_row', false);
    pg_page_row('folder_view_pages_row', false);
    pg_page_row('folder_view_files_row', false);
    pg_page_row('photo_gallery_number_of_columns_row', false);
    pg_page_row('photo_gallery_thumbnail_max_size_row', false);
    pg_page_row('update_address_book_address_type_row', false);

    // if e-commerce is on
    if (document.getElementById('order_form_product_layout_row_1')) {
        pg_page_row('catalog_product_group_id_row', false);
        pg_page_row('catalog_menu_row', false);
        pg_page_row('catalog_search_row', false);
        pg_page_row('catalog_number_of_featured_items_row', false);
        pg_page_row('catalog_number_of_new_items_row', false);
        pg_page_row('catalog_number_of_columns_row', false);
        pg_page_row('catalog_image_width_row', false);
        pg_page_row('catalog_image_height_row', false);
        pg_page_row('catalog_back_button_label_row', false);
        pg_page_row('catalog_catalog_detail_page_id_row', false);
        pg_page_row('catalog_detail_allow_customer_to_add_product_to_order_row', false);
        pg_page_row('catalog_detail_back_button_label_row', false);
        pg_page_row('express_order_shopping_cart_label_row', false);
        pg_page_row('express_order_quick_add_label_row', false);
        pg_page_row('express_order_quick_add_product_group_id_row', false);
        pg_page_row('express_order_product_description_type_row', false);
        pg_page_row('express_order_shipping_form_row', false);
        pg_page_row('express_order_special_offer_code_label_row', false);
        pg_page_row('express_order_special_offer_code_message_row', false);
        pg_page_row('express_order_custom_field_1_label_row', false);
        pg_page_row('express_order_custom_field_2_label_row', false);
        pg_page_row('express_order_po_number_row', false);
        pg_page_row('express_order_form_row', false);
        pg_page_row('express_order_form_notice', false);
        pg_page_row('express_order_form_name_row', false);
        pg_page_row('express_order_form_label_column_width_row', false);
        pg_page_row('express_order_card_verification_number_page_id_row', false);

        if (document.getElementById('express_order_offline_payment_always_allowed_row')) {
            pg_page_row('express_order_offline_payment_always_allowed_row', false);
            pg_page_row('express_order_offline_payment_label_row', false);
        }

        pg_page_row('express_order_terms_page_id_row', false);
        pg_page_row('express_order_update_button_label_row', false);
        pg_page_row('express_order_purchase_now_button_label_row', false);
        pg_page_row('express_order_auto_registration_row', false);

        // If hook code rows exists (i.e. user is a designer or administrator and hooks are enabled),
        // then hide hook code rows by default.
        if (document.getElementById('express_order_pre_save_hook_code_row')) {
            pg_page_row('express_order_pre_save_hook_code_row', false);
            pg_page_row('express_order_post_save_hook_code_row', false);
        }
        pg_page_row('express_order_order_receipt_email_row', false);
        pg_page_row('express_order_next_page_id_row', false);
        pg_page_row('order_form_product_layout_row_1', false);
        pg_page_row('order_form_product_group_id_row', false);
        pg_page_row('order_form_product_layout_row_1', false);
        pg_page_row('order_form_product_layout_row_2', false);
        pg_page_row('order_form_add_button_row', false);
        pg_page_row('order_form_skip_button_row', false);

        // If search folder row exists (i.e. advanced search is enabled), then hide it.
        if (document.getElementById('search_results_search_folder_id_row')) {
            pg_page_row('search_results_search_folder_id_row', false);
        }

        // if the ecommerce search results rows exist (i.e. if user has more than a user role), then hide them
        if (document.getElementById('search_results_search_catalog_items_row')) {
            pg_page_row('search_results_search_catalog_items_row', false);
        }

        pg_page_row('shopping_cart_shopping_cart_label_row', false);
        pg_page_row('shopping_cart_quick_add_label_row', false);
        pg_page_row('shopping_cart_quick_add_product_group_id_row', false);
        pg_page_row('shopping_cart_product_description_type_row', false);
        pg_page_row('shopping_cart_special_offer_code_label_row', false);
        pg_page_row('shopping_cart_special_offer_code_message_row', false);
        pg_page_row('shopping_cart_update_button_label_row', false);
        pg_page_row('shopping_cart_checkout_button_label_row', false);

        // If hook code row exists (i.e. user is a designer or administrator and hooks are enabled),
        // then hide hook code row by default.
        if (document.getElementById('shopping_cart_hook_code_row')) {
            pg_page_row('shopping_cart_hook_code_row', false);
        }

        pg_page_row('shopping_cart_next_page_id_with_shipping_row', false);
        pg_page_row('shopping_cart_next_page_id_without_shipping_row', false);
        pg_page_row('shipping_address_and_arrival_address_type_row', false);
        pg_page_row('shipping_address_and_arrival_form_row', false);
        pg_page_row('shipping_address_and_arrival_form_notice', false);
        pg_page_row('shipping_address_and_arrival_form_name_row', false);
        pg_page_row('shipping_address_and_arrival_form_label_column_width_row', false);
        pg_page_row('shipping_address_and_arrival_submit_button_row', false);
        pg_page_row('shipping_method_product_description_type_row', false);
        pg_page_row('shipping_method_submit_button_row', false);
        pg_page_row('billing_information_custom_field_1_label_row', false);
        pg_page_row('billing_information_custom_field_2_label_row', false);
        pg_page_row('billing_information_po_number_row', false);
        pg_page_row('billing_information_form_row', false);
        pg_page_row('billing_information_form_notice', false);
        pg_page_row('billing_information_form_name_row', false);
        pg_page_row('billing_information_form_label_column_width_row', false);
        pg_page_row('billing_information_submit_button_label_row', false);
        pg_page_row('billing_information_next_page_id_row', false);
        pg_page_row('order_preview_product_description_type_row', false);
        pg_page_row('order_preview_card_verification_number_page_id_row', false);

        if (document.getElementById('order_preview_offline_payment_always_allowed_row')) {
            pg_page_row('order_preview_offline_payment_always_allowed_row', false);
            pg_page_row('order_preview_offline_payment_label_row', false);
        }

        pg_page_row('order_preview_terms_page_id_row', false);
        pg_page_row('order_preview_submit_button_label_row', false);
        pg_page_row('order_preview_auto_registration_row', false);

        // If hook code rows exists (i.e. user is a designer or administrator and hooks are enabled),
        // then hide hook code rows by default.
        if (document.getElementById('order_preview_pre_save_hook_code_row')) {
            pg_page_row('order_preview_pre_save_hook_code_row', false);
            pg_page_row('order_preview_post_save_hook_code_row', false);
        }

        pg_page_row('order_preview_order_receipt_email_row', false);
        pg_page_row('order_preview_next_page_id_row', false);
        pg_page_row('order_receipt_product_description_type_row', false);
    }

    // if forms is on
    if (document.getElementById('custom_form_form_name_row')) {
        pg_page_row('custom_form_form_name_row', false);
        pg_page_row('custom_form_enabled_row', false);
        pg_page_row('custom_form_quiz_row', false);
        pg_page_row('custom_form_label_column_width_row', false);
        pg_page_row('custom_form_watcher_page_id_row', false);
        pg_page_row('custom_form_save_row', false);
        pg_page_row('custom_form_submit_button_label_row', false);
        pg_page_row('custom_form_auto_registration_row', false);

        // If hook code row exists (i.e. user is a designer or administrator and hooks are enabled),
        // then hide hook code row by default.
        if (document.getElementById('custom_form_hook_code_row')) {
            pg_page_row('custom_form_hook_code_row', false);
        }

        pg_page_row('custom_form_submitter_email_row', false);
        pg_page_row('custom_form_administrator_email_row', false);
        pg_page_row('custom_form_contact_group_id_row', false);
        pg_page_row('custom_form_membership_row', false);
        pg_page_row('custom_form_private_row', false);

        // If grant offer rows exist (i.e. commerce is enabled and user has access to commerce),
        // then hide grant offer rows.
        if (document.getElementById('custom_form_offer_row')) {
            pg_page_row('custom_form_offer_row', false);
        }

        pg_page_row('custom_form_confirmation_type_row', false);
        pg_page_row('custom_form_return_type_row', false);
        pg_page_row('custom_form_pretty_urls_row', false);
        pg_page_row('custom_form_confirmation_continue_button_label_row', false);
        pg_page_row('custom_form_confirmation_next_page_id_row', false);
        pg_page_row('form_list_view_custom_form_page_id_row', false);
        pg_page_row('form_list_view_form_item_view_page_id_row', false);
        pg_page_row('form_list_view_viewer_filter_row', false);
        pg_page_row('form_item_view_custom_form_page_id_row', false);
        pg_page_row('form_item_view_submitter_security_row', false);
        pg_page_row('form_item_view_submitted_form_editable_by_registered_user_row', false);
        pg_page_row('form_item_view_submitted_form_editable_by_submitter_row', false);

        // If hook code row exists (i.e. user is a designer or administrator and hooks are enabled),
        // then hide hook code row by default.
        if (document.getElementById('form_item_view_hook_code_row')) {
            pg_page_row('form_item_view_hook_code_row', false);
        }

        pg_page_row('form_view_directory_form_list_views_row', false);
        pg_page_row('form_view_directory_summary_row', false);
        pg_page_row('form_view_directory_form_list_view_heading_row', false);
        pg_page_row('form_view_directory_subject_heading_row', false);
        pg_page_row('form_view_directory_number_of_submitted_forms_heading_row', false);
    }

    // if calendars is on
    if (document.getElementById('calendar_view_default_view_row')) {
        pg_page_row('calendar_view_calendars_row', false);
        pg_page_row('calendar_view_default_view_row', false);
        pg_page_row('calendar_view_calendar_event_view_page_id_row', false);
        pg_page_row('calendar_event_view_calendars_row', false);
        pg_page_row('calendar_view_number_of_upcoming_events_row', false);
        pg_page_row('calendar_event_view_notes_row', false);
        pg_page_row('calendar_event_view_back_button_label_row', false);
    }

    // if affiliate program is on
    if (document.getElementById('affiliate_sign_up_form_terms_page_id_row')) {
        pg_page_row('affiliate_sign_up_form_terms_page_id_row', false);
        pg_page_row('affiliate_sign_up_form_submit_button_label_row', false);
        pg_page_row('affiliate_sign_up_form_next_page_id_row', false);
    }

    // show needed objects
    switch (page_type) {

        case 'email a friend':
            pg_page_row('email_a_friend_submit_button_label_row', true);
            pg_page_row('email_a_friend_next_page_id_row', true);
            break;

        case 'folder view':
            pg_page_row('folder_view_pages_row', true);
            pg_page_row('folder_view_files_row', true);
            break;

        case 'photo gallery':
            pg_page_row('photo_gallery_number_of_columns_row', true);
            pg_page_row('photo_gallery_thumbnail_max_size_row', true);
            break;

        case 'update address book':
            pg_page_row('update_address_book_address_type_row', true);
            break;

        case 'custom form':
            pg_page_row('custom_form_form_name_row', true);
            pg_page_row('custom_form_enabled_row', true);
            pg_page_row('custom_form_quiz_row', true);

            pg_page_row('custom_form_label_column_width_row', true);
            pg_page_row('custom_form_watcher_page_id_row', true);
            pg_page_row('custom_form_save_row', true);
            pg_page_row('custom_form_submit_button_label_row', true);
            pg_page_row('custom_form_auto_registration_row', true);

            // If hook code row exists (i.e. user is a designer or administrator and hooks are enabled),
            // then show row.
            if (document.getElementById('custom_form_hook_code_row')) {
                pg_page_row('custom_form_hook_code_row', true);
            }

            pg_page_row('custom_form_submitter_email_row', true);
            pg_page_row('custom_form_administrator_email_row', true);


            pg_page_row('custom_form_contact_group_id_row', true);
            pg_page_row('custom_form_membership_row', true);



            pg_page_row('custom_form_private_row', true);



            // If grant offer rows exist (i.e. commerce is enabled and user has access to commerce),
            // then show them.
            if (document.getElementById('custom_form_offer_row')) {
                pg_page_row('custom_form_offer_row', true);
            }

            pg_page_row('custom_form_confirmation_type_row', true);


            pg_page_row('custom_form_return_type_row', true);


            pg_page_row('custom_form_pretty_urls_row', true);

            break;

        case 'custom form confirmation':
            pg_page_row('custom_form_confirmation_continue_button_label_row', true);
            pg_page_row('custom_form_confirmation_next_page_id_row', true);
            break;

        case 'form list view':
            pg_page_row('form_list_view_custom_form_page_id_row', true);
            pg_page_row('form_list_view_form_item_view_page_id_row', true);
            pg_page_row('form_list_view_viewer_filter_row', true);
            break;

        case 'form item view':
            pg_page_row('form_item_view_custom_form_page_id_row', true);
            pg_page_row('form_item_view_submitter_security_row', true);
            pg_page_row('form_item_view_submitted_form_editable_by_registered_user_row', true);
            pg_page_row('form_item_view_submitted_form_editable_by_submitter_row', true);
            // If hook code row exists (i.e. user is a designer or administrator and hooks are enabled),
            // then show row.
            if (document.getElementById('form_item_view_hook_code_row')) {
                pg_page_row('form_item_view_hook_code_row', true);
            }

            break;

        case 'form view directory':
            pg_page_row('form_view_directory_form_list_views_row', true);
            pg_page_row('form_view_directory_summary_row', true);
            pg_page_row('form_view_directory_form_list_view_heading_row', true);
            pg_page_row('form_view_directory_subject_heading_row', true);
            pg_page_row('form_view_directory_number_of_submitted_forms_heading_row', true);
            break;

        case 'calendar view':
            pg_page_row('calendar_view_calendars_row', true);
            pg_page_row('calendar_view_default_view_row', true);
            pg_page_row('calendar_view_calendar_event_view_page_id_row', true);

            show_or_hide_calendar_view_number_of_upcoming_events();
            break;

        case 'calendar event view':
            pg_page_row('calendar_event_view_calendars_row', true);
            pg_page_row('calendar_event_view_notes_row', true);
            pg_page_row('calendar_event_view_back_button_label_row', true);
            break;

        case 'catalog':
            pg_page_row('catalog_product_group_id_row', true);
            pg_page_row('catalog_menu_row', true);
            pg_page_row('catalog_search_row', true);
            pg_page_row('catalog_number_of_featured_items_row', true);
            pg_page_row('catalog_number_of_new_items_row', true);
            pg_page_row('catalog_number_of_columns_row', true);
            pg_page_row('catalog_image_width_row', true);
            pg_page_row('catalog_image_height_row', true);
            pg_page_row('catalog_back_button_label_row', true);
            pg_page_row('catalog_catalog_detail_page_id_row', true);
            break;

        case 'catalog detail':
            pg_page_row('catalog_detail_allow_customer_to_add_product_to_order_row', true);
            pg_page_row('catalog_detail_back_button_label_row', true);
            break;

        case 'express order':
            pg_page_row('express_order_shopping_cart_label_row', true);
            pg_page_row('express_order_quick_add_label_row', true);
            pg_page_row('express_order_quick_add_product_group_id_row', true);
            pg_page_row('express_order_product_description_type_row', true);
            pg_page_row('express_order_shipping_form_row', true);
            pg_page_row('express_order_special_offer_code_label_row', true);
            pg_page_row('express_order_special_offer_code_message_row', true);
            pg_page_row('express_order_custom_field_1_label_row', true);
            pg_page_row('express_order_custom_field_2_label_row', true);
            pg_page_row('express_order_po_number_row', true);
            pg_page_row('express_order_form_row', true);
            show_or_hide_express_order_custom_billing_form();
            pg_page_row('express_order_card_verification_number_page_id_row', true);

            if (document.getElementById('express_order_offline_payment_always_allowed_row')) {
                pg_page_row('express_order_offline_payment_always_allowed_row', true);
                pg_page_row('express_order_offline_payment_label_row', true);
            }

            pg_page_row('express_order_terms_page_id_row', true);
            pg_page_row('express_order_update_button_label_row', true);
            pg_page_row('express_order_purchase_now_button_label_row', true);
            pg_page_row('express_order_auto_registration_row', true);

            // If hook code rows exists (i.e. user is a designer or administrator and hooks are enabled),
            // then show rows.
            if (document.getElementById('express_order_pre_save_hook_code_row')) {
                pg_page_row('express_order_pre_save_hook_code_row', true);
                pg_page_row('express_order_post_save_hook_code_row', true);
            }

            pg_page_row('express_order_order_receipt_email_row', true);
            pg_page_row('express_order_next_page_id_row', true);
            break;

        case 'order form':
            pg_page_row('order_form_product_group_id_row', true);
            pg_page_row('order_form_product_layout_row_1', true);
            pg_page_row('order_form_product_layout_row_2', true);
            pg_page_row('order_form_add_button_row', true);
            pg_page_row('order_form_skip_button_row', true);
            break;

        case 'search results':
            // If search folder row exists (i.e. advanced search is enabled), then show it.
            if (document.getElementById('search_results_search_folder_id_row')) {
                pg_page_row('search_results_search_folder_id_row', true);
            }

            // if e-commerce is on, then show e-commerce fields for search results
            if (document.getElementById('search_results_search_catalog_items_row')) {
                pg_page_row('search_results_search_catalog_items_row', true);
            }
            break;

        case 'shopping cart':
            pg_page_row('shopping_cart_shopping_cart_label_row', true);
            pg_page_row('shopping_cart_quick_add_label_row', true);
            pg_page_row('shopping_cart_quick_add_product_group_id_row', true);
            pg_page_row('shopping_cart_product_description_type_row', true);
            pg_page_row('shopping_cart_special_offer_code_label_row', true);
            pg_page_row('shopping_cart_special_offer_code_message_row', true);
            pg_page_row('shopping_cart_update_button_label_row', true);
            pg_page_row('shopping_cart_checkout_button_label_row', true);

            // If hook code row exists (i.e. user is a designer or administrator and hooks are enabled),
            // then show row.
            if (document.getElementById('shopping_cart_hook_code_row')) {
                pg_page_row('shopping_cart_hook_code_row', true);
            }

            pg_page_row('shopping_cart_next_page_id_with_shipping_row', true);
            pg_page_row('shopping_cart_next_page_id_without_shipping_row', true);
            break;

        case 'shipping address and arrival':
            pg_page_row('shipping_address_and_arrival_address_type_row', true);
            pg_page_row('shipping_address_and_arrival_form_row', true);
            show_or_hide_custom_shipping_form();
            pg_page_row('shipping_address_and_arrival_submit_button_row', true);
            break;

        case 'shipping method':
            pg_page_row('shipping_method_product_description_type_row', true);
            pg_page_row('shipping_method_submit_button_row', true);
            break;

        case 'billing information':
            pg_page_row('billing_information_custom_field_1_label_row', true);
            pg_page_row('billing_information_custom_field_2_label_row', true);
            pg_page_row('billing_information_po_number_row', true);
            pg_page_row('billing_information_form_row', true);
            show_or_hide_billing_information_custom_billing_form();
            pg_page_row('billing_information_submit_button_label_row', true);
            pg_page_row('billing_information_next_page_id_row', true);
            break;

        case 'order preview':
            pg_page_row('order_preview_product_description_type_row', true);
            pg_page_row('order_preview_card_verification_number_page_id_row', true);

            if (document.getElementById('order_preview_offline_payment_always_allowed_row')) {
                pg_page_row('order_preview_offline_payment_always_allowed_row', true);
                pg_page_row('order_preview_offline_payment_label_row', true);
            }

            pg_page_row('order_preview_terms_page_id_row', true);
            pg_page_row('order_preview_submit_button_label_row', true);
            pg_page_row('order_preview_auto_registration_row', true);

            // If hook code rows exists (i.e. user is a designer or administrator and hooks are enabled),
            // then show rows.
            if (document.getElementById('order_preview_pre_save_hook_code_row')) {
                pg_page_row('order_preview_pre_save_hook_code_row', true);
                pg_page_row('order_preview_post_save_hook_code_row', true);
            }

            pg_page_row('order_preview_order_receipt_email_row', true);

            pg_page_row('order_preview_next_page_id_row', true);
            break;

        case 'order receipt':
            pg_page_row('order_receipt_product_description_type_row', true);
            break;

        case 'affiliate sign up form':
            pg_page_row('affiliate_sign_up_form_terms_page_id_row', true);
            pg_page_row('affiliate_sign_up_form_submit_button_label_row', true);
            pg_page_row('affiliate_sign_up_form_next_page_id_row', true);
            break;
    }

    // if the selected page type is a valid page type for the sitemap, then show sitemap row
    if (
        (page_type == 'standard') ||
        (page_type == 'folder view') ||
        (page_type == 'photo gallery') ||
        (page_type == 'custom form') ||
        (page_type == 'form list view') ||
        (page_type == 'form item view') ||
        (page_type == 'form view directory') ||
        (page_type == 'calendar view') ||
        (page_type == 'calendar event view') ||
        (page_type == 'catalog') ||
        (page_type == 'catalog detail') ||
        (page_type == 'express order') ||
        (page_type == 'order form') ||
        (page_type == 'shopping cart') ||
        (page_type == 'search results')
    ) {

        pg_page_row('sitemap_row', true);
    } else {
        pg_page_row('sitemap_row', false);
    }
    // Page types that do not support any options, we dont output options row.
    if (
        (page_type == 'standard') ||
        (page_type == 'error') ||
        (page_type == 'logout') ||
        (page_type == 'registration confirmation') ||
        (page_type == 'membership confirmation') ||
        (page_type == 'affiliate sign up confirmation') ||
        (page_type == 'affiliate welcome')
    ) {
        $('#options_row').removeClass('show');
    } else {
        $('#options_row').addClass('show');
    }

    // if the comment fields exist (e.g. edit page screen, not create page screen), then show or hide the form item view comment fields
    if (document.getElementById('comments')) {
        show_or_hide_form_item_view_comment_fields();
    }

    // If a custom form was just enabled,
    // then update the submit button to contain "Save & Continue"
    if (
        ((page_type == 'custom form') && (original_page_type != 'custom form')) ||
        ((page_type == 'shipping address and arrival') && (document.getElementById('shipping_address_and_arrival_form').checked == true) && (original_shipping_address_and_arrival_form != 1)) ||
        ((page_type == 'billing information') && (document.getElementById('billing_information_form').checked == true) && (original_billing_information_form != 1)) ||
        (
            (page_type == 'express order') &&
            (
                (document.getElementById('express_order_shipping_form').checked && original_express_order_shipping_form != 1) ||
                (document.getElementById('express_order_form').checked && original_express_order_form != 1)
            )
        )
    ) {

        $("#create_button").val("Save & Continue");
        $("#create_button .pg-btn-label").text(lang("Save & Continue"));

        // else the submit button should contain the normal "Save"
    } else {
        $("#create_button").val("Save");
        $("#create_button .pg-btn-label").text(lang("Save"));
    }
}

function show_or_hide_billing_information_custom_billing_form() {
    if (document.getElementById('billing_information_form').checked == true) {
        pg_page_row('billing_information_form_name_row', true);
        pg_page_row('billing_information_form_label_column_width_row', true);

    } else {
        pg_page_row('billing_information_form_name_row', false);
        pg_page_row('billing_information_form_label_column_width_row', false);
    }

    // if the form is enabled and the form was not originally enabled, then show notice and update the submit button to contain "Save & Continue"
    if ((document.getElementById('billing_information_form').checked == true) && (original_billing_information_form != 1)) {
        pg_page_row('billing_information_form_notice', true);
        $("#create_button").val("Save & Continue");
        $("#create_button .pg-btn-label").text(lang("Save & Continue"));

        // else the form is disabled or the form was already enabled, so do not show notice and update the submit button to contain "Save"
    } else {
        pg_page_row('billing_information_form_notice', false);
        $("#create_button").val("Save");
        $("#create_button .pg-btn-label").text(lang("Save"));
    }
}

function toggle_express_order_custom_shipping_form() {

    // If the form is enabled and the form was not originally enabled, then show notice and update
    // the submit button to contain "Save & Continue"
    if (
        document.getElementById('express_order_shipping_form').checked &&
        original_express_order_shipping_form != 1
    ) {
        pg_page_row('express_order_shipping_form_notice', true);
        $("#create_button").val("Save & Continue");
        $("#create_button .pg-btn-label").text(lang("Save & Continue"));
        // Otherwise the form is disabled or the form was already enabled, so do not show notice and
        // update the submit button to contain "Save"
    } else {
        pg_page_row('express_order_shipping_form_notice', false);
        $("#create_button").val("Save");
        $("#create_button .pg-btn-label").text(lang("Save"));
    }
}

function show_or_hide_express_order_custom_billing_form() {
    if (document.getElementById('express_order_form').checked == true) {
        pg_page_row('express_order_form_name_row', true);
        pg_page_row('express_order_form_label_column_width_row', true);
    } else {
        pg_page_row('express_order_form_name_row', false);
        pg_page_row('express_order_form_label_column_width_row', false);
    }

    // if the form is enabled and the form was not originally enabled, then show notice and update the submit button to contain "Save & Continue"
    if ((document.getElementById('express_order_form').checked == true) && (original_express_order_form != 1)) {
        pg_page_row('express_order_form_notice', true);
        $("#create_button").val("Save & Continue");
        $("#create_button .pg-btn-label").text(lang("Save & Continue"));

        // else the form is disabled or the form was already enabled, so do not show notice and update the submit button to contain "Save"
    } else {
        pg_page_row('express_order_form_notice', false);
        $("#create_button").val("Save");
        $("#create_button .pg-btn-label").text(lang("Save"));
        // we check if its checked before
        toggle_express_order_custom_shipping_form();
    }
}

function show_or_hide_custom_shipping_form() {
    if (document.getElementById('shipping_address_and_arrival_form').checked == true) {
        pg_page_row('shipping_address_and_arrival_form_name_row', true);
        pg_page_row('shipping_address_and_arrival_form_label_column_width_row', true);
    } else {
        pg_page_row('shipping_address_and_arrival_form_name_row', false);
        pg_page_row('shipping_address_and_arrival_form_label_column_width_row', false);
    }

    // if the form is enabled and the form was not originally enabled, then show notice and update the submit button to contain "Save & Continue"
    if ((document.getElementById('shipping_address_and_arrival_form').checked == true) && (original_shipping_address_and_arrival_form != 1)) {
        pg_page_row('shipping_address_and_arrival_form_notice', true);
        $("#create_button").val("Save & Continue");
        $("#create_button .pg-btn-label").text(lang("Save & Continue"));
        // else the form is disabled or the form was already enabled, so do not show notice and update the submit button to contain "Save"
    } else {
        pg_page_row('shipping_address_and_arrival_form_notice', false);
        $("#create_button").val("Save");
        $("#create_button .pg-btn-label").text(lang("Save"));
    }
}

function show_or_hide_custom() {
    if (document.getElementById('custom').checked == true) {
        document.getElementById('custom_maximum_arrival_date_row').style.display = '';
        document.getElementById('shipping_cutoff_heading_row').style.display = 'none';
        document.getElementById('shipping_cutoff_row').style.display = 'none';
    } else {
        document.getElementById('custom_maximum_arrival_date_row').style.display = 'none';
        document.getElementById('shipping_cutoff_heading_row').style.display = '';
        document.getElementById('shipping_cutoff_row').style.display = '';
    }
}

function show_or_hide_comments() {
    // if comments is checked then prepare to show rows
    if (document.getElementById('comments').checked == true) {
        pg_page_row('comments_administrator_email_row', true);

        show_or_hide_form_item_view_comment_fields();

        pg_page_row('comments_watcher_email_row', true);

        // else hide all rows
    } else {
        pg_page_row('comments_administrator_email_row', false);
        pg_page_row('comments_administrator_email_conditional_administrators_row', false);
        pg_page_row('comments_submitter_email_row', false);
        pg_page_row('comments_watcher_email_row', false);
        pg_page_row('comments_watchers_managed_by_submitter_row', false);
    }
}

function show_or_hide_form_item_view_comment_fields() {
    // get page type
    // Without the picker (a user who may not set the type) the stored type.
    var picker = document.getElementById('page_type');
    var page_type = picker ? picker.value : document.getElementById('comments').getAttribute('data-page-type');

    // if comments are enabled and the page type is form item view then show rows
    if ((document.getElementById('comments').checked == true) && (page_type == 'form item view')) {
        pg_page_row('comments_administrator_email_conditional_administrators_row', true);
        pg_page_row('comments_submitter_email_row', true);
        pg_page_row('comments_watchers_managed_by_submitter_row', true);

        // else hide rows
    } else {
        pg_page_row('comments_administrator_email_conditional_administrators_row', false);
        pg_page_row('comments_submitter_email_row', false);
        pg_page_row('comments_watchers_managed_by_submitter_row', false);
    }
}

function show_or_hide_calendar_view_number_of_upcoming_events() {
    var view = document.getElementById('calendar_view_default_view');

    pg_page_row('calendar_view_number_of_upcoming_events_row', view.value == 'upcoming');
}

function change_order_by(number) {
    var order_by = document.getElementById('order_by_' + number).options[document.getElementById('order_by_' + number).selectedIndex].value;

    // if order by is blank or random, then hide ascending/descending pick list
    if ((order_by == '') || (order_by == 'random')) {
        document.getElementById('order_by_' + number + '_type').style.display = 'none';

        // else order by is not blank or random, so show ascending/descending pick list
    } else {
        document.getElementById('order_by_' + number + '_type').style.display = 'inline';
    }
}

function show_or_hide_edit_form_list_view_browse_field(field_id) {
    if (document.getElementById('browse_field_' + field_id).checked == true) {
        document.getElementById('browse_field_' + field_id + '_number_of_columns_cell').style.display = '';
        document.getElementById('browse_field_' + field_id + '_sort_order_cell').style.display = '';
        document.getElementById('browse_field_' + field_id + '_shortcut_cell').style.display = '';

        // If there is a date format field (i.e. field has a date or date and time type)
        // then show that cell also.
        if (document.getElementById('browse_field_' + field_id + '_date_format')) {
            document.getElementById('browse_field_' + field_id + '_date_format_cell').style.display = '';
        }

    } else {
        document.getElementById('browse_field_' + field_id + '_number_of_columns_cell').style.display = 'none';
        document.getElementById('browse_field_' + field_id + '_sort_order_cell').style.display = 'none';
        document.getElementById('browse_field_' + field_id + '_shortcut_cell').style.display = 'none';
        document.getElementById('browse_field_' + field_id + '_date_format_cell').style.display = 'none';
    }
}

function change_short_link_destination_type(destination_type) {
    // Hide all rows until we determine which need to be shown.
    document.getElementById('page_id_row').style.display = 'none';
    document.getElementById('catalog_page_id_row').style.display = 'none';
    document.getElementById('or_row').style.display = 'none';
    document.getElementById('catalog_detail_page_id_row').style.display = 'none';
    document.getElementById('product_group_id_row').style.display = 'none';
    document.getElementById('product_id_row').style.display = 'none';
    document.getElementById('url_row').style.display = 'none';
    document.getElementById('tracking_code_row').style.display = 'none';
    document.getElementById('file_row').style.display = 'none';

    // Show certain rows based on which destination type was selected.
    switch (destination_type) {
        case 'page':
            document.getElementById('page_id_row').style.display = '';
            document.getElementById('tracking_code_row').style.display = '';
            break;

        case 'product_group':
            document.getElementById('catalog_page_id_row').style.display = '';
            document.getElementById('or_row').style.display = '';
            document.getElementById('catalog_detail_page_id_row').style.display = '';
            document.getElementById('product_group_id_row').style.display = '';
            document.getElementById('tracking_code_row').style.display = '';
            break;

        case 'product':
            document.getElementById('catalog_detail_page_id_row').style.display = '';
            document.getElementById('product_id_row').style.display = '';
            document.getElementById('tracking_code_row').style.display = '';
            break;

        case 'url':
            document.getElementById('url_row').style.display = '';
            break;

        case 'file':
            document.getElementById('file_row').style.display = '';
            break;
    }
}

// Setup edit comment publish pick list functionality and date/time picker.
function init_edit_comment_publish() {
    var publish = $('#publish');
    var publish_date_and_time = $('#publish_date_and_time');
    var publish_schedule = $('#publish_schedule');

    // The date and time field is a data-pg-datetime hook (pg_fields.js).
    // The schedule box is shown and hidden with its hidden attribute; it is
    // shown while the schedule option is picked, also on the first load.
    publish_schedule.prop('hidden', publish.val() != 'schedule');

    // An arrow key on a closed select changes its value at once, so after a
    // navigation key the date box is shown but focus stays on the select;
    // Enter moves it there. A pointer pick, or a key that opens the list,
    // moves focus as soon as the schedule is picked.
    var publish_keyed = false;

    publish.on('keydown', function (event) {
        if (!event.altKey && (['ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight', 'Home', 'End', 'PageUp', 'PageDown'].indexOf(event.key) !== -1)) {
            publish_keyed = true;
        } else if ((event.key === 'Enter') && (publish.val() == 'schedule')) {
            if (window.pgFields) {
                event.preventDefault();
                window.pgFields.focus(publish_date_and_time[0]);
            }
        } else if (event.altKey || (event.key === 'F4') || (event.key === ' ')) {
            publish_keyed = false;
        }
    });

    publish.on('pointerdown', function () {
        publish_keyed = false;
    });

    // When the publish pick list is changed, then update fields.
    publish.change(function () {
        // If the schedule option is selected, then show fields for it.
        if (publish.val() == 'schedule') {
            publish_schedule.prop('hidden', false);

            // Focus the box of the date and time field, which opens its
            // calendar; the field itself is the hidden store.
            if (!publish_keyed && window.pgFields) {
                window.pgFields.focus(publish_date_and_time[0]);
            }

            // Otherwise the schedule option is not selected, so hide its fields.
        } else {
            publish_schedule.prop('hidden', true);
        }
    });
}



// Create a function that will be used to set the start and end time fields
// for calendar events so they either accept both a date & time if "all day" is disabled
// or just a date if "all day" is enabled.
function toggle_calendar_event_all_day() {
    // If all day is checked, then prepare start and end date fields to just contain dates.
    if (document.getElementById('all_day').checked == true) {
        document.getElementById('start_time_suffix').style.display = 'none';
        document.getElementById('end_time_suffix').style.display = 'none';
        document.getElementById('show_start_time_container').style.display = 'none';
        document.getElementById('show_end_time_container').style.display = 'none';

        // Turn both date and time fields into date fields that keep only
        // the date of what they held. The time is kept on the field, so
        // switching all day off again brings it back.
        ['start_time', 'end_time'].forEach(function (id) {
            var field = document.getElementById(id);
            var value = pgDateTimeField.get(field);
            var date = value.slice(0, 10);

            if (/ \d{1,2}:\d{2}$/.test(value)) {
                field.setAttribute('data-calendar-time', value.slice(11));
            }

            pgFields.switchKind(field, 'date');
            pgDatePicker.set(field, date);
        });

        // Update the size and maxlength of the fields to support just a date.
        $('#start_time').attr('size', 10);
        $('#start_time').attr('maxlength', 10);
        $('#end_time').attr('size', 10);
        $('#end_time').attr('maxlength', 10);

        // Otherwise all day is not checked, so prepare start and end date fields to contain both dates and times.
    } else {
        document.getElementById('start_time_suffix').style.display = '';
        document.getElementById('end_time_suffix').style.display = '';
        document.getElementById('show_start_time_container').style.display = '';
        document.getElementById('show_end_time_container').style.display = '';

        // Date and time pickers on both fields. A field that was a date field
        // gets its date back with the time it had before all day was switched
        // on (or the start or end of the day), so the store holds a full date
        // and time and the box shows what is posted. A field that already is a
        // date and time field (the call on page load) is left as it is.
        [['start_time', '00:00'], ['end_time', '23:59']].forEach(function (pair) {
            var field = document.getElementById(pair[0]);
            var date = field.hasAttribute('data-pg-date') ? pgDatePicker.get(field) : '';

            pgFields.switchKind(field, 'datetime');

            if (date) {
                pgDateTimeField.set(field, date + ' ' + (field.getAttribute('data-calendar-time') || pair[1]));
            }
        });

        // Update the size and maxlength of the fields to support both a date and time.
        $('#start_time').attr('size', 19);
        $('#start_time').attr('maxlength', 19);
        $('#end_time').attr('size', 19);
        $('#end_time').attr('maxlength', 19);
    }
}

function toggle_calendar_event_recurrence() {
    // Assume that rows should be hidden until we find out otherwise.
    document.getElementById('recurrence_days_of_the_week_row').style.display = 'none';
    document.getElementById('recurrence_month_type_row').style.display = 'none';

    // If recurrence is checked, then determine which recurrence rows should be shown.
    if (document.getElementById('recurrence').checked == true) {
        change_calendar_event_recurrence_type();
        document.getElementById('number_of_initial_spots_row').style.display = '';
    } else {
        // if this is the edit calendar event screen, then determine if we should show or hide initial spots
        // the initial spots field is always displayed on the create calendar event screen, so that is why we don't have to deal with it
        if (document.getElementById('number_of_remaining_spots_row')) {
            document.getElementById('number_of_initial_spots_row').style.display = 'none';
        } else {
            document.getElementById('number_of_initial_spots_row').style.display = '';
        }

    }

    // if this is a recurring event and reservations is enabled then show separate reservations field
    if (
        (document.getElementById('recurrence').checked == true)
        && (document.getElementById('reservations').checked == true)
    ) {
        document.getElementById('separate_reservations_row').style.display = '';

        if (document.getElementById('number_of_remaining_spots_row')) {
            if (document.getElementById('separate_reservations').checked == true) {
                document.getElementById('number_of_initial_spots_row').style.display = '';
            } else {
                document.getElementById('number_of_initial_spots_row').style.display = 'none';
            }
        } else {
            document.getElementById('number_of_initial_spots_row').style.display = '';
        }

        // else separate reservations should not be shown, so hide it
    } else {
        document.getElementById('separate_reservations_row').style.display = 'none';
    }


}

function change_calendar_event_recurrence_type() {
    // Hide various recurrence rows until we find out which should be shown.
    document.getElementById('recurrence_days_of_the_week_row').style.display = 'none';
    document.getElementById('recurrence_month_type_row').style.display = 'none';

    // Show different rows depending on the selected recurrence type.
    switch (document.getElementById('recurrence_type').options[document.getElementById('recurrence_type').selectedIndex].value) {
        case 'day':
            document.getElementById('recurrence_days_of_the_week_row').style.display = '';
            break;

        case 'month':
            document.getElementById('recurrence_month_type_row').style.display = '';
            break;
    }
}

// resize iframe by its content.
//<iframe onload="resizeIframe(this)"></iframe>
function resizeIframe(obj) {
    obj.style.height = obj.contentWindow.document.documentElement.scrollHeight + 'px';
    obj.style.width = '100%';
}

// create row for shipping cut-off
function create_shipping_cutoff(properties) {
    // if no properties were passed, then set blank values
    if (!properties) {
        var properties = new Array();
        properties['shipping_method_id'] = '';
        properties['date_and_time'] = '';
    }

    // get shipping cut-off number by adding one to the current number of shipping cut-offs
    var shipping_cutoff_number = last_shipping_cutoff_number + 1;

    var tbody = document.getElementById('shipping_cutoff_table').getElementsByTagName('tbody')[0];
    var tr = document.createElement('tr');

    // prepare content for shipping method id cell
    var shipping_method_id_cell_html =
        '<select id="shipping_cutoff_' + shipping_cutoff_number + '_shipping_method_id" name="shipping_cutoff_' + shipping_cutoff_number + '_shipping_method_id" class="form-control" aria-label="' + prepare_content_for_html(lang('Shipping Method')) + '">\n\
            <option value=""></option>';

    // loop through all shipping method id options in order to prepare options for pick list
    for (var i = 0; i < shipping_method_id_options.length; i++) {
        var status = '';

        // if this option should be selected by default, then select option by default
        if (properties['shipping_method_id'] == shipping_method_id_options[i]['value']) {
            status = ' selected="selected"';
        }

        shipping_method_id_cell_html += '<option value="' + shipping_method_id_options[i]['value'] + '"' + status + '>' + prepare_content_for_html(shipping_method_id_options[i]['name']) + '</option>';
    }

    shipping_method_id_cell_html += '</select>';

    // insert content into shipping method id cell
    var td_1 = document.createElement('td');
    td_1.innerHTML = shipping_method_id_cell_html;

    // prepare content for date and time cell
    var td_2 = document.createElement('td');
    td_2.innerHTML = '<input id="shipping_cutoff_' + shipping_cutoff_number + '_date_and_time" name="shipping_cutoff_' + shipping_cutoff_number + '_date_and_time" class="form-control" type="text" aria-label="' + prepare_content_for_html(lang('Cut-off Date & Time')) + '" value="' + prepare_content_for_html(String(properties['date_and_time'] || '')) + '" size="20" maxlength="22" data-pg-datetime />';

    // prepare content for delete cell
    var td_3 = document.createElement('td');
    td_3.innerHTML = '<button type="button" class="btn btn-solid theme-danger" onclick="delete_shipping_cutoff(this.parentNode.parentNode)" aria-label="' + prepare_content_for_html(lang('Delete')) + '" title="' + prepare_content_for_html(lang('Delete')) + '"><span class="material-icons" aria-hidden="true">delete</span></button>';

    tr.appendChild(td_1);
    tr.appendChild(td_2);
    tr.appendChild(td_3);

    tbody.appendChild(tr);

    if (window.pgDateTimeField) {
        pgDateTimeField.init(document.getElementById('shipping_cutoff_' + shipping_cutoff_number + '_date_and_time'));
    }

    // show the shipping cut-off table in case it was hidden
    document.getElementById('shipping_cutoff_table').style.display = '';

    // update number of shipping cut-offs
    last_shipping_cutoff_number++;
    document.getElementById('last_shipping_cutoff_number').value = last_shipping_cutoff_number;
}
function delete_shipping_cutoff(tr) {
    tbody = tr.parentNode;
    tbody.removeChild(tr);

    // if there is only one row in the table, then it is the heading row, so hide the whole table
    if (document.getElementById('shipping_cutoff_table').getElementsByTagName('tr').length == 1) {
        document.getElementById('shipping_cutoff_table').style.display = 'none';
    }
}


// Handle error state specifically for backup process
function software_backup_handleError(response, backup_btn) {
    software_backup_updateProgress(100, response.message, true);
    backup_btn.prop("disabled", false);
}

// Update progress bar and log messages for backup process. An error fills
// the bar in red and stops its animation, as on the update screens, so a
// failed step never looks like a running one.
function software_backup_updateProgress(percent, message, isError = false) {
    const Progress = $(".progress .progress-bar");
    const Progress_container = $(".progress");
    const LogBox = $(".logbox");

    Progress.attr("style", "width: " + percent + "%").attr("aria-valuenow", percent);
    Progress_container.removeClass("d-none");
    Progress.toggleClass("bg-danger", isError);
    Progress.toggleClass("progress-bar-animated", !isError && percent < 100);

    LogBox.empty().append(message);
    if (isError) {
        LogBox.addClass("software_error").removeClass("software_notice");
    } else {
        LogBox.addClass("software_notice").removeClass("software_error");
    }
}

// Run backup steps sequentially
async function software_backup_runSteps(backup_name) {
    const backup_btn = $("#backup");
    const steps = [
        { step: "create_backup_folder", progress: 15 },
        { step: "create_mysql_dumb", progress: 30 },
        { step: "clear_files_and_layouts", progress: 45 },
        { step: "move_files", progress: 60 },
        { step: "move_layouts", progress: 75 },
        { step: "create_htaccess_and_config", progress: 90 },
        { step: "check", progress: 100 }
    ];

    // The first step answers "confirm" when a backup of that name exists;
    // it is sent again with overwrite only after the person agrees.
    let overwrite = false;

    for (let i = 0; i < steps.length; i++) {
        const s = steps[i];
        let response;
        try {
            response = await pg_token_ajax({
                action: "software_backup",
                step: s.step,
                backup_name: backup_name,
                overwrite: overwrite
            });
        } catch (err) {
            // A PHP warning printed before the JSON, a timeout or a server
            // error page: the answer is not the step's, so say which step.
            software_backup_handleError({
                message: lang("The server's answer to the backup step could not be read ({var}). The server's PHP error log may say why.").replace("{var}", s.step)
            }, backup_btn);
            return;
        }

        if (response.status === "confirm" && !overwrite) {
            const agreed = (typeof window.pgConfirm === "function")
                ? await window.pgConfirm({ title: lang("Backup Manager"), message: response.message, confirmText: lang("Replace"), variant: "warning" })
                : window.confirm(response.message);
            if (!agreed) {
                software_backup_updateProgress(0, lang("The backup was not taken."));
                backup_btn.prop("disabled", false);
                return;
            }
            overwrite = true;
            backup_name = response.backup_name;
            i--;
            continue;
        }

        if (response.status === "success") {
            software_backup_updateProgress(s.progress, response.message);
            backup_name = response.backup_name;
        } else {
            software_backup_handleError(response, backup_btn);
            return;
        }
    }
    location.reload();
}



// Initialize backup process
function software_backup_start() {
    const backup_btn = $("#backup");
    const backup_folder_name = $("#backup_folder_name").val();

    backup_btn.prop("disabled", true);

    software_backup_updateProgress(0, lang("Backup Builder Starting..."));
    software_backup_runSteps(backup_folder_name);
}



// ─── SEO Character Counter ────────────────────────────────────────────────────
/* ════════════════════════════════════════════════════════════════════════
   BARCODE LABEL TEMPLATE EDITOR
   One template for the shop, edited in two places: the product screen's
   dialog (editBarcodeTemplate) and the drawer of Site Settings > Ecommerce >
   Store (data-pg-label-template, below). pgLabelTemplateForm() draws the form
   in both.
════════════════════════════════════════════════════════════════════════ */

/**
 * Draws the form into root: the field chips and the canvas in its
 * [data-pg-label-form], and what its [data-pg-label-reset] and
 * [data-pg-label-save] buttons do. Everything is found inside root, as the
 * dialog and the drawer can stand on one page. Called again it starts from
 * opts.labelTemplate, dropping what was not saved.
 *
 * @param {Element} root
 * @param {Object} opts { labelTemplate, barcodeValue, productImageSrc, shortDescription, sku, price, attributes, unitPrice, content }
 * @param {Function} saved called with the stored JSON; it shuts what the form stands in
 */
function pgLabelTemplateForm(root, opts, saved) {
    var _L = (typeof pgLang !== 'undefined') ? pgLang : function (k) { return k; };
    var box = root.querySelector('[data-pg-label-form]');
    var reset = root.querySelector('[data-pg-label-reset]');
    var save = root.querySelector('[data-pg-label-save]');

    // In the settings dialog a toast goes to the dialog's own place for them,
    // which holds one at a time; elsewhere (null) to the page's.
    function tell(message, variant) {
        var host = root.classList.contains('pg-sm-drawer') ? document.getElementById('pg_settings_modal_saved') : null;

        if (host) {
            $(host).empty();
        }

        window.pgToast({
            message: message,
            variant: variant,
            sticky: variant === 'danger',
            host: host
        });
    }

    box.innerHTML =
        '<div class="mb-5">' +
        '<small class="fg-secondary d-block mb-3">' + _L('Drag fields to canvas') + ':</small>' +
        '<div class="d-flex flex-wrap gap-3" data-pg-label-chips></div>' +
        '</div>' +
        '<div data-pg-label-editor></div>';

    // ── Field source chips (draggable onto canvas) ─────────────────────
    var chips = box.querySelector('[data-pg-label-chips]');

    [
        { key: 'sku', icon: 'bi-upc' },
        { key: 'short_description', icon: 'bi-tag' },
        { key: 'attributes', icon: 'bi-list-ul' },
        { key: 'unit_price', icon: 'bi-tags' },
        { key: 'content', icon: 'bi-box-seam' },
        { key: 'product_image', icon: 'bi-image' }
    ].forEach(function (f) {
        var $chip = $('<span class="badge border border-subtle-secondary fg-emphasis-secondary fw-normal px-3 py-1 d-inline-flex align-items-center gap-1" draggable="true" style="cursor:grab;user-select:none;">' +
            '<i class="bi ' + f.icon + '"></i>' + window.PgBarcode.fieldName(f.key) + '</span>');
        $chip[0].addEventListener('dragstart', function (e) {
            e.dataTransfer.setData('pg-field', f.key);
            e.dataTransfer.effectAllowed = 'copy';
        });
        chips.appendChild($chip[0]);
    });

    var editor = new window.PgBarcode.LabelEditor(box.querySelector('[data-pg-label-editor]'), {
        barcodeValue: opts.barcodeValue || '1234567890123',
        productImageSrc: opts.productImageSrc || '',
        tell: tell,
        fieldValues: {
            short_description: opts.shortDescription || '',
            sku: opts.sku || 'SKU-001',
            price: opts.price || '0.00',
            attributes: opts.attributes || '',
            unit_price: opts.unitPrice || '',
            content: opts.content || ''
        }
    });

    // Load existing template (or DEFAULT_TEMPLATE if none saved)
    editor.loadTemplate(opts.labelTemplate || null);

    reset.onclick = function () {
        window.pgConfirm({
            title: _L('Reset to Default'),
            message: _L('Reset to default template?'),
            confirmText: _L('Reset to Default'),
            look: 'a'
        }).then(function (agreed) {
            if (agreed) {
                editor.loadTemplate(null);
            }
        });
    };

    save.disabled = false;
    save.onclick = function () {
        var templateJson = JSON.stringify(editor.getTemplate());

        save.disabled = true;

        window.pgTokenFetch({ action: 'save_barcode_template', template: templateJson })
            .then(function (res) {
                save.disabled = false;

                if (res.status !== 'success') {
                    tell(res.message || _L('Error saving template.'), 'danger');
                    return;
                }

                // What this page prints with uses the new template at once.
                [window._pgBarcodeOpts, window._pgViewBarcodeOpts].forEach(function (page) {
                    if (page) {
                        page.labelTemplate = templateJson;
                    }
                });

                saved(templateJson);
                tell(res.message || '', 'success');
            })
            .catch(function () {
                save.disabled = false;
                tell(_L('Network error.'), 'danger');
            });
    };
}

function editBarcodeTemplate(opts) {
    // opts = window._pgBarcodeOpts: { productId, barcodeValue, shortDescription,
    //         sku, price, attributes, unitPrice, content, labelTemplate, productImageSrc, apiToken }
    opts = opts || {};
    var _L = (typeof pgLang !== 'undefined') ? pgLang : function (k) { return k; };

    if (typeof window.PgBarcode === 'undefined') {
        alert(_L('Label Designer') + ': ' + _L('Library not loaded.'));
        return;
    }

    var MODAL_ID = 'pg-bc-template-modal';
    var $modal = $('#' + MODAL_ID);

    // ── Build modal HTML once ──────────────────────────────────────────
    if (!$modal.length) {
        $('body').append(
            '<dialog class="dialog dialog-xl" id="' + MODAL_ID + '" aria-labelledby="pg-bc-template-title" data-bs-backdrop="static">' +
            '<div class="dialog-header py-3">' +
            '<h5 class="dialog-title fs-md fw-semibold" id="pg-bc-template-title"><i class="bi bi-upc-scan me-3"></i>' + _L('Label Designer') + '</h5>' +
            '<button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="' + h(_L('Close')) + '"></button>' +
            '</div>' +
            '<div class="dialog-body" data-pg-label-form></div>' +
            '<div class="dialog-footer py-3 gap-3">' +
            '<button data-pg-label-reset type="button" class="btn btn-outline theme-secondary btn-sm">' + _L('Reset to Default') + '</button>' +
            '<button data-bs-dismiss="dialog" type="button" class="btn btn-solid theme-secondary btn-sm">' + _L('Cancel') + '</button>' +
            '<button data-pg-label-save type="button" class="btn btn-solid theme-primary btn-sm">' + _L('Save Template') + '</button>' +
            '</div>' +
            '</dialog>'
        );
        $modal = $('#' + MODAL_ID);
    }

    // ── Show modal, draw the form after it's visible ───────────────────
    var bsModal = pgUI.dialog.get($modal[0]);

    pgUI.dialog.on($modal, 'shown', function () {
        pgLabelTemplateForm($modal[0], opts, function () {
            bsModal.hide();
        });
    }, { once: true });

    bsModal.show();
}

/*
 * The drawer of Site Settings that holds the form: data-pg-label-template
 * holds the stored template, data-pg-label-lib the JsBarcode file, read when
 * the drawer first opens. In the settings dialog a drawer opens with
 * .is-open, on the page with [open] (includes/settings/drawer.php).
 */
(function () {
    'use strict';

    function draw(drawer, holder) {
        pgLabelTemplateForm(drawer, { labelTemplate: holder.getAttribute('data-pg-label-template') || null }, function (json) {
            holder.setAttribute('data-pg-label-template', json);

            var close = drawer.querySelector('[data-pgdrawer-close], [data-bs-dismiss="drawer"]');

            if (close) {
                close.click();
            }
        });
    }

    function opened(drawer) {
        var holder = drawer.querySelector('[data-pg-label-template]');

        if (!holder) {
            return;
        }

        if (typeof window.JsBarcode !== 'undefined') {
            draw(drawer, holder);
            return;
        }

        var script = document.createElement('script');

        // Without the file the canvas says "Barcode preview" in its place.
        script.src = holder.getAttribute('data-pg-label-lib');
        script.onload = script.onerror = function () {
            draw(drawer, holder);
        };
        document.head.appendChild(script);
    }

    document.addEventListener('pg:drawer-open', function (event) {
        opened(event.target);
    });
    document.addEventListener('show.bs.drawer', function (event) {
        opened(event.target);
    });
})();

/* ════════════════════════════════════════════════════════════════════════
   PRODUCT BARCODE PRINT  (view_products.php)
   Fetches the first barcode for a product and opens a print window.
   Page must set window._pgViewBarcodeOpts = { labelTemplate };
   the button carries what the label prints in data-pg-barcode-product (JSON:
   pg_product_label_data()).
════════════════════════════════════════════════════════════════════════ */
function pgPrintProductBarcode(productId, button) {
    var opts = window._pgViewBarcodeOpts || {};
    var p = {};

    try {
        p = JSON.parse((button && button.getAttribute('data-pg-barcode-product')) || '{}') || {};
    } catch (e) {
        p = {};
    }

    /*
     * The print window has to be opened synchronously, while the click that started
     * this call is still the active user gesture. Safari (macOS and iOS) and Firefox
     * drop the gesture as soon as a network round trip is awaited, so opening the
     * window inside the fetch callback was silently blocked there while it happened
     * to survive in Chrome. Open first, fill in once the barcode arrives.
     */
    var w = window.open('', '_blank', 'width=600,height=400');
    if (!w) {
        alert(pgLang('Please allow pop-up windows for this site to print barcodes.'));
        return;
    }
    w.document.write('<!DOCTYPE html><html><head><meta charset="utf-8"></head><body></body></html>');

    var closeOnFailure = function () {
        try { w.close(); } catch (e) { }
    };

    window.pgTokenFetch({ action: 'get_product_barcodes', product_id: productId })
        .then(function (res) {
            if (res.status !== 'success' || !res.barcodes || !res.barcodes.length) {
                closeOnFailure();

                // A refusal (an ended sign-in) says so; the empty window
                // that closed again told nothing.
                if (res.status !== 'success' && res.message) {
                    alert(res.message);
                }
                return;
            }
            var b = res.barcodes[0];
            var tmpWrap = document.createElement('div');
            tmpWrap.style.cssText = 'position:absolute;left:-9999px;';
            document.body.appendChild(tmpWrap);
            var editor = new window.PgBarcode.LabelEditor(tmpWrap, { labelTemplate: opts.labelTemplate || null });
            editor.loadTemplate(opts.labelTemplate || null);
            var html = editor.buildPrintHTML({
                barcode: b.barcode,
                barcodeType: b.barcode_type,
                sku: p.sku || '',
                short_description: p.short_description || '',
                price: p.price || '',
                attributes: p.attributes || '',
                unit_price: p.unit_price || '',
                content: p.content || '',
                productImageSrc: p.productImageSrc || ''
            });
            document.body.removeChild(tmpWrap);
            w.document.open();
            w.document.write(html);
            w.document.close();
        })
        .catch(closeOnFailure);
}

// System Status widget: the jobs column.
//
// The widget is drawn by api.php and injected into whatever screen asks for
// it, so these handlers are delegated from document - a directly bound one
// would run before the rows exist and never see them. That is also why the
// software-wide confirm handler further up cannot serve them: it binds at DOM
// ready to the anchors that are on the page at that moment.
//
// Nothing here is scoped to a screen. The widget is the dashboard's, and the
// jobs travel with it wherever it is drawn.
$(function () {

    // Anything on the card that asks before it acts. The question text rides on
    // the control so the wording stays with the thing being confirmed, and
    // stays translated by PHP.
    $(document).on('click', '.pg-job-btn[data-confirm-content], [data-pg-tool][data-confirm-content]', function (event) {
        window.pgConfirmClick(this, event);
    });

    // Redrawing the whole card once a job has changed what it reports.
    //
    // The alternative was to patch the row that was pressed, which is wrong
    // twice over. All three jobs delete the ten-minute status file, so the
    // score, the arc, its colour and every tile behind it go stale together --
    // and writing the rules also decides whether the Fix button should still be
    // drawn at all. One request answers all of it, and it is the same request
    // welcome.php makes.
    //
    // The answer the operator is reading would be thrown away with the old
    // markup, so it is handed back in a callback and written into the fresh
    // panel. The ids are stable across a redraw, which is what makes that
    // possible.
    //
    // welcome.php keeps widget 2 out of its periodic refresh so that nothing
    // closes an open panel under the operator's hand. This is the deliberate
    // exception: it happens because they pressed something.
    window.pgHealthReload = function (after) {

        var $card = $('.card[widget-id="2"]');

        if ($card.length === 0) {
            if (typeof after === 'function') {
                after();
            }
            return;
        }

        $.ajax({
            contentType: 'application/json',
            url: 'api.php',
            type: 'POST',
            data: JSON.stringify({
                action: 'get_widget_data',
                token: software_token,
                widget_id: '2'
            }),
            success: function (response) {
                if (response.status === 'success') {
                    $card.find('.card-body-placeholder,.card-body,.card-footer').remove();
                    $card.append(response.data);

                    // The card brings a fresh notification row with it, blank
                    // and hidden. Only the browser knows what belongs in it.
                    if (typeof pg_push_refresh === 'function') {
                        pg_push_refresh();
                    }
                }
            },
            // Whether or not the redraw worked, the report has to land
            // somewhere: a job that finished and said nothing reads as a job
            // that did nothing.
            complete: function () {
                if (typeof after === 'function') {
                    after();
                }
            }
        });
    };

    // The three jobs that run over ajax share one shape: say what is happening,
    // refuse a second press, redraw the card, and put the answer in the panel
    // under their own row rather than in an alert -- it is a report, it names
    // files and counts, and the operator may want to read it twice.
    //
    // The same jobs are drawn in Site Settings' Tools row, which opens over the
    // old dashboard, so the parts are found from the pressed button's own id
    // (the widget's is the action, the row's pgset_tool_ and the action).
    function pg_health_job($button, action) {

        var id     = $button.attr('id'),
            idle   = $button.attr('data-idle-label'),
            busy   = $button.attr('data-busy-label'),
            failed = $button.attr('data-failed-label'),
            state  = '#' + id + '_state',
            result = '#' + id + '_result',
            note   = '#' + id + '_message';

        $button.prop('disabled', true);
        $(state).text(busy);
        $(result).addClass('d-none');

        // A button of Site Settings' Tools row: the pane is read again, so
        // the row's facts and its Fix follow the job, as the widget's do; the
        // answer is written into the fresh row. With an unsaved change in the
        // pane, refresh() leaves it alone and only the answer opens.
        function redraw(after) {
            window.pgHealthReload(function () {
                if (window.pgSettingsModal && (typeof window.pgSettingsModal.refresh === 'function')
                    && $('#' + id).closest('#pg_settings_modal_pane').length) {
                    window.pgSettingsModal.refresh(after);
                } else {
                    after();
                }
            });
        }

        function settle(summary, message) {
            redraw(function (tell) {
                var fresh = document.getElementById(id);
                var active = document.activeElement;

                // A Fix that worked takes its line out of the Tools row (the
                // line is drawn only while its Fix is offered): the answer
                // goes to the dialog's toast instead.
                if (!fresh && (typeof tell === 'function')) {
                    tell(message);
                }

                $(state).text(summary);
                $(note).text(message);
                $(result).removeClass('d-none');
                // The redraw brought a new button with it; the old one is gone
                // from the document, so this re-enables whichever is there now.
                $('#' + id).prop('disabled', false);

                // Focus was on the pressed button, which the redraw removed, so
                // it fell to the body. It goes to the new button, unless the
                // operator has moved on to something else meanwhile.
                if (fresh && (fresh !== active) && (!active || (active === document.body) || !document.contains(active) || $(active).closest('.card[widget-id="2"], #pg_settings_modal_pane').length)) {
                    fresh.focus({ preventScroll: true });
                }

                // The report panel arrives with its words, which a screen
                // reader does not read out by itself.
                if (typeof window.pgAnnounce === 'function') {
                    window.pgAnnounce(message);
                }
            });
        }

        pg_token_ajax({ action: action }).done(function (response) {
            settle(response.summary || idle, response.message || failed);
        }).fail(function () {
            settle(idle, failed);
        });
    }

    // Every job's button carries its action in data-pg-tool: the CHECK TABLE
    // sweep (minutes on a large database), the rules file and the write
    // permissions (whose reports name files and counts), the cache purge (it
    // used to be a link that took the card away) and the CA bundle update.
    //
    // A job that asks first is asked by the delegated data-confirm-content
    // handler above, which runs first: while it asks, the click stops there,
    // and the yes sends it again; the browser's box (no panel dialog) calls
    // preventDefault() on a "no", and a <button> has no default action to
    // stop, so the flag is read here.
    $(document).on('click', '[data-pg-tool]', function (event) {

        var $button = $(this);

        if (event.isDefaultPrevented() || $button.prop('disabled')) {
            return;
        }

        pg_health_job($button, $button.attr('data-pg-tool'));
    });
});

// Settings screen: land on the section a #pgset-… link asks for.
//
// The cards carry ids, so in principle the browser could do this by itself.
// In practice it cannot: the screen is several thousand pixels of form, the
// code editors and the status card only take their final height after the
// page has loaded, and the browser measures the anchor before that - it
// jumps a few pixels and gives up. So the jump is repeated once the layout
// has settled. Also handles the case where the screen is already open and
// only the hash changes, which loads nothing at all.
// Side rail on the settings screen.
//
// Three jobs, and the first one is the reason the others work. The twelve
// sections are written in the order they were added to the page over the
// years; the rail groups them by subject, and a rail whose order disagrees
// with the page is worse than no rail at all -- the highlight jumps backwards
// as you scroll. So the sections are put into rail order here, in the DOM, so
// that reading order, tab order and scroll order are the same one order. The
// stylesheet carries the same sequence as flex `order`, which is what holds
// the page steady in the moment before this runs.
//
// Nothing is moved out of the form and no field is touched, so what the page
// submits is exactly what it submitted before.
// Section rail placement.
//
// One placement for every screen that has a rail, so there is one thing to fix
// when it is wrong. The shell drops an empty slot before <main>; this moves it
// inside, wraps whatever the page drew in a body box beside it, and lets the
// stylesheet put the two side by side from xl up. Below that the wrapper is an
// ordinary block and the page looks exactly as it did.
//
// The list itself has two sources and the same markup either way: a screen with
// an opinion (settings, products) renders the links into the slot in PHP, and a
// screen without one gets them from the cards it drew.
function initSectionRail() {

    var slot = document.getElementById('pg_section_rail');
    var main = document.getElementById('content');

    // The stylesheet is holding the rail's space open, from a class the shell
    // put on the moment it decided this screen has a rail. Without it the page
    // drew full width and then lost 232px of it in one frame, and every line of
    // the form slid sideways after it was already readable.
    //
    // Handing the space back is part of putting the rail in it, so it happens
    // in the same breath as the move -- and on every way out of here, including
    // the ways that decide there is no rail after all.
    var reserved = document.querySelector('.software-content.pg-awaiting-rail');

    function releaseReservedSpace() {
        if (reserved) {
            reserved.classList.remove('pg-awaiting-rail');
            reserved = null;
        }
    }

    if (!slot || !main) {
        releaseReservedSpace();
        return;
    }

    var nav = slot.querySelector('.pg-settings-nav');

    if (!nav) {
        releaseReservedSpace();
        return;
    }

    if (!nav.querySelector('.pg-settings-link')) {
        buildSectionRailFromCards(nav, main);
    }

    // Nothing worth a rail. Two sections are a page you can see all of.
    if (nav.querySelectorAll('.pg-settings-link[data-pgset]').length < 3) {
        slot.remove();
        releaseReservedSpace();
        return;
    }

    var body = document.createElement('div');
    body.className = 'pg-page-body';

    while (main.firstChild) {
        body.appendChild(main.firstChild);
    }

    main.appendChild(slot);
    main.appendChild(body);
    main.classList.add('pg-has-rail');
    slot.hidden = false;

    // Same frame as the line above: the reservation and the rail are never both
    // on the page at a moment the browser paints.
    releaseReservedSpace();

    initSettingsNav();
}

// The rail a screen did not describe, read from what it drew: the cards inside
// its form, in the order they appear. A card is a section when it has a header
// -- that is the line the operator would look for anyway -- and the icon beside
// that header comes along, because it is already the mark for that section.
function buildSectionRailFromCards(nav, main) {

    var form = main.querySelector('form');

    if (!form) {
        return;
    }

    var seen = 0;

    Array.prototype.slice.call(form.querySelectorAll('.card > .card-header')).forEach(function (header) {

        var card = header.parentElement;

        // Only the outermost cards. A card inside a card is a panel within a
        // section, not a section, and listing both reads as a duplicate.
        if (card.parentElement.closest('.card')) {
            return;
        }

        // A header that is only controls -- a toolbar, a switch -- has no name
        // to put in the rail.
        var label = header.textContent.replace(/\s+/g, ' ').trim();

        if (!label) {
            return;
        }

        if (!card.id) {
            seen++;
            card.id = 'pgset-auto-' + seen;
        }

        var icon = header.querySelector('i.bi, span.bi');
        var glyph = icon ? (icon.className.match(/bi-[a-z0-9-]+/) || [''])[0] : '';

        var link = document.createElement('a');
        link.className = 'pg-settings-link';
        link.href = '#' + card.id;
        link.setAttribute('data-pgset', card.id);
        link.innerHTML = '<i class="bi ' + (glyph || 'bi-dot') + '" aria-hidden="true"></i><span></span>';
        link.querySelector('span').textContent = label;

        nav.appendChild(link);
    });
}

// Any screen that renders the rail gets its behaviour, without having to
// remember to call for it. The settings screen still calls this itself and the
// data-pgready guard makes the second call a no-op.
$(function () {
    initSectionRail();
    initUserPermissionRows();

    if (document.querySelector('.pg-settings-nav')) {
        initSettingsNav();
    }
});

function initSettingsNav() {

    var nav = document.querySelector('.pg-settings-nav');

    if (!nav || nav.getAttribute('data-pgready')) {
        return;
    }

    // Which box holds the sections is the page's business, not this function's:
    // the settings screen keeps them in its own column, the product screen in
    // the column beside its preview. The nav names it.
    // A screen that arranges its own sections names the box they sit in; one
    // that lets the rail read its cards has no such box, and the page itself
    // stands in for it. Only reordering ever reaches into it, and that is
    // opt-in, so standing in is enough.
    var panesSelector = nav.getAttribute('data-pgpanes');

    // Guarded rather than defaulted into the call: querySelector('') is a
    // syntax error, not an empty result, and it took the whole rail down
    // silently on every screen that does not name its own box.
    var panes = (panesSelector ? document.querySelector(panesSelector) : null)
        || document.querySelector('.pg-page-body')
        || document.getElementById('content');

    if (!panes) {
        return;
    }

    nav.setAttribute('data-pgready', '1');

    // Only the top-level links stand for sections. The commerce steps are jump
    // points inside one of them, so they are not moved, not observed and never
    // become the marked row -- their section is.
    var links = Array.prototype.slice.call(nav.querySelectorAll('.pg-settings-link[data-pgset]'));
    var sections = [];

    // Reordering is opt-in. The settings screen asks for it because its
    // sections were written in the order they were added over the years; the
    // product screen's order is deliberate -- inventory before variants,
    // because the matrix seeds its rows from the quantity typed there -- and
    // moving them would undo that.
    var reorder = nav.getAttribute('data-pgreorder');

    links.forEach(function (link) {

        var section = document.getElementById(link.getAttribute('data-pgset'));

        // A link to a section this page did not draw is a dead control. Some
        // sections depend on a feature being switched on, so the page decides
        // and the rail follows.
        if (!section) {
            link.hidden = true;
            return;
        }

        if (reorder) {
            panes.appendChild(section);
        }

        sections.push(section);
    });

    // A step list that names a switch is only shown while that switch is on,
    // because its steps live inside the collapse the switch owns and there is
    // nothing to link to while it is off. Bound to the checkbox rather than
    // read once at load: turning the feature on is something an operator does
    // on this very page. Step lists without a switch are always listed.
    Array.prototype.slice.call(nav.querySelectorAll('.pg-settings-subs[data-pgswitch]')).forEach(function (steps) {

        var gate = document.getElementById(steps.getAttribute('data-pgswitch'));

        if (!gate) {
            steps.hidden = false;
            return;
        }

        var sync = function () {
            steps.hidden = !gate.checked;
        };

        gate.addEventListener('change', sync);
        sync();
    });

    // A section the map does not name still belongs on the page; it goes to
    // the end rather than disappearing, and the rail simply never points at it.
    if (reorder) {
        Array.prototype.slice.call(panes.children).forEach(function (child) {
            if (child.id && child.id.indexOf('pgset-') === 0 && sections.indexOf(child) === -1) {
                panes.appendChild(child);
            }
        });
    }

    // On a narrow screen the rail is a panel under the header rather than a
    // column beside the page, and this button is what opens it. It carries the
    // section you are in rather than a menu glyph, so the thing that opens the
    // list also answers "where am I" -- which on a twelve-section form is the
    // question being asked most of the time.
    var toggle = document.querySelector('.pg-settings-toggle');
    var toggleText = toggle ? toggle.querySelector('.pg-settings-toggle-text') : null;
    var toggleIcon = toggle ? toggle.querySelector('.pg-settings-toggle-icon') : null;

    function closeNav() {
        if (toggle) {
            nav.classList.remove('is-open');
            toggle.setAttribute('aria-expanded', 'false');
        }
    }

    function activate(id) {

        links.forEach(function (link) {

            var on = link.getAttribute('data-pgset') === id;

            link.classList.toggle('is-active', on);
            link.classList.toggle('pg-chosen-fill', on);

            if (on) {
                link.setAttribute('aria-current', 'true');
            } else {
                link.removeAttribute('aria-current');
            }

            if (on && toggleText) {
                toggleText.textContent = link.textContent.trim();

                if (toggleIcon) {
                    toggleIcon.className = 'bi pg-settings-toggle-icon ' + (link.querySelector('i') || { className: '' }).className.replace('bi ', '');
                }
            }
        });
    }

    if (toggle) {

        toggle.addEventListener('click', function () {
            var open = nav.classList.toggle('is-open');
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        });

        document.addEventListener('click', function (event) {
            if (!nav.contains(event.target) && !toggle.contains(event.target)) {
                closeNav();
            }
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                closeNav();
            }
        });
    }

    // Scroll spy: the last section whose top has passed the reading line, which
    // sits below the fixed header rather than at the top of the viewport --
    // without the offset the section above stays marked while its successor
    // fills the screen.
    //
    // Geometry each time rather than a map of what is intersecting. Sections
    // here run from a few hundred pixels to a few thousand, so several are on
    // screen at once and "the first one intersecting" is not the one being
    // read; and a map has a state to go stale, which is how a rail ends up
    // pointing at a section that scrolled away minutes ago.
    function spy() {

        var line = 100;

        // The tail of the page is the one place the line cannot decide. The
        // last sections never bring their tops up to it -- the scroll runs out
        // first -- so at the very bottom, and only there, the last section
        // with anything on screen wins instead.
        //
        // "Unreachable" alone was not enough and was worse than the problem:
        // on a tall window a short page makes every section unreachable, and
        // the rail then pointed at the last one from the top of the page.
        var atBottom = (window.innerHeight + window.scrollY) >= (document.documentElement.scrollHeight - 2);
        var current = sections[0];
        var currentTop = null;

        for (var i = 0; i < sections.length; i++) {

            var top = sections[i].getBoundingClientRect().top;

            if (top <= line || (atBottom && top < window.innerHeight)) {

                // Strictly lower, so that cards standing side by side keep the
                // first of the row rather than the last. Some screens lay their
                // sections out two across, and there the rail cannot mean "the
                // one you scrolled past" -- both were passed at once.
                if (currentTop === null || top > currentTop) {
                    current = sections[i];
                    currentTop = top;
                }
            }
        }

        if (current) {
            activate(current.id);
        }
    }

    if (sections.length && 'IntersectionObserver' in window) {

        // The observer is the clock, not the answer: it wakes the spy when a
        // section edge crosses the viewport, which is far cheaper than a scroll
        // handler on a page this long.
        var observer = new IntersectionObserver(spy, { threshold: 0 });

        sections.forEach(function (section) {
            observer.observe(section);
        });

        $(window).on('scroll.pgsettings', spy);
    }

    nav.addEventListener('click', function (event) {

        var link = event.target.closest ? event.target.closest('.pg-settings-link') : null;

        if (!link) {
            return;
        }

        var section = document.getElementById(link.getAttribute('data-pgset') || link.getAttribute('data-pgsub'));

        if (!section) {
            return;
        }

        event.preventDefault();

        window.pgSettingsFoldReveal(section);

        // Instant for the same reason initSettingsAnchors is instant: this page
        // lays out as it scrolls -- code editors, charts -- and every shift on
        // the way down cancels a smooth scroll a few pixels in.
        section.scrollIntoView({ block: 'start', behavior: 'instant' });

        // A step marks the section it belongs to, not itself: the rail's mark
        // answers "which section", and the steps are places inside one.
        var owner = link.getAttribute('data-pgset') ? section : section.closest('[id^="pgset-"]');

        if (owner) {
            activate(owner.id);
        }

        closeNav();

        if (window.history && window.history.replaceState) {
            window.history.replaceState(null, '', '#' + section.id);
        }
    });

    if (/^#pgset-/.test(window.location.hash)) {
        activate(window.location.hash.slice(1));
    } else if (sections.length) {
        activate(sections[0].id);
    }

    $(window).on('hashchange', function () {
        if (/^#pgset-/.test(window.location.hash)) {
            activate(window.location.hash.slice(1));
        }
    });
}

function initSettingsAnchors() {
    function jump() {
        if (!/^#pgset-/.test(window.location.hash)) {
            return;
        }
        var target = document.getElementById(window.location.hash.slice(1));
        if (target && target.matches('dialog.drawer')) {
            // An address that names a card's drawer (pgset-ws-claude, an
            // agent's) opens it, with its button's row open behind it.
            window.pgSettingsFoldReveal(document.querySelector('#pg_settings_sections [data-bs-target="#' + target.id + '"]'));
            if (!target.open && window.bootstrap && window.bootstrap.Drawer) {
                window.bootstrap.Drawer.getOrCreateInstance(target).show();
            }
        } else if (target) {
            // A card in a folded row opens first.
            window.pgSettingsFoldReveal(target);
            // instant, not the page default of smooth: a smooth scroll is an
            // animation, and every layout shift on the way down cancels it.
            // On a screen this long that means it stops after a few pixels.
            target.scrollIntoView({ block: 'start', behavior: 'instant' });
        }
    }

    $(window).on('load', function () {
        window.setTimeout(jump, 60);
    });
    $(window).on('hashchange', jump);
    jump();
}

// Shared utility used by edit_page.php (static mode) and mass_edit.php (dynamic mode).
//
// Rules array items:
//   { sel, min, max }            → dynamic mode: counter div auto-created after each input (id = "seo_c_" + input.id)
//   { sel, counterId, min, max } → static mode:  uses a pre-existing div with the given counterId
//
// The wide letters, code points and ranges in hexadecimal: East Asian Width W
// or F of Unicode 17.0.0. The same list as pg_seo_wide_letters()
// (includes/fn/seo.php).
var PG_SEO_WIDE =
    '1100-115F 231A-231B 2329-232A 23E9-23EC 23F0 23F3 25FD-25FE 2614-2615 2630-2637 2648-2653 267F ' +
    '268A-268F 2693 26A1 26AA-26AB 26BD-26BE 26C4-26C5 26CE 26D4 26EA 26F2-26F3 26F5 26FA 26FD 2705 ' +
    '270A-270B 2728 274C 274E 2753-2755 2757 2795-2797 27B0 27BF 2B1B-2B1C 2B50 2B55 2E80-2E99 2E9B-2EF3 ' +
    '2F00-2FD5 2FF0-303E 3041-3096 3099-30FF 3105-312F 3131-318E 3190-31E5 31EF-321E 3220-3247 3250-A48C ' +
    'A490-A4C6 A960-A97C AC00-D7A3 F900-FAFF FE10-FE19 FE30-FE52 FE54-FE66 FE68-FE6B FF01-FF60 FFE0-FFE6 ' +
    '16FE0-16FE4 16FF0-16FF6 17000-18CD5 18CFF-18D1E 18D80-18DF2 1AFF0-1AFF3 1AFF5-1AFFB 1AFFD-1AFFE ' +
    '1B000-1B122 1B132 1B150-1B152 1B155 1B164-1B167 1B170-1B2FB 1D300-1D356 1D360-1D376 1F004 1F0CF ' +
    '1F18E 1F191-1F19A 1F200-1F202 1F210-1F23B 1F240-1F248 1F250-1F251 1F260-1F265 1F300-1F320 ' +
    '1F32D-1F335 1F337-1F37C 1F37E-1F393 1F3A0-1F3CA 1F3CF-1F3D3 1F3E0-1F3F0 1F3F4 1F3F8-1F43E 1F440 ' +
    '1F442-1F4FC 1F4FF-1F53D 1F54B-1F54E 1F550-1F567 1F57A 1F595-1F596 1F5A4 1F5FB-1F64F 1F680-1F6C5 ' +
    '1F6CC 1F6D0-1F6D2 1F6D5-1F6D8 1F6DC-1F6DF 1F6EB-1F6EC 1F6F4-1F6FC 1F7E0-1F7EB 1F7F0 1F90C-1F93A ' +
    '1F93C-1F945 1F947-1F9FF 1FA70-1FA7C 1FA80-1FA8A 1FA8E-1FAC6 1FAC8 1FACD-1FADC 1FADF-1FAEA ' +
    '1FAEF-1FAF8 20000-2FFFD 30000-3FFFD';

// Length of a title or description as the SEO score measures it
// (pg_seo_normalize_entity() trims, then pg_seo_text_length()): PHP's trim()
// set is removed from both ends, a character outside the BMP counts once and
// a wide letter twice.
function pgSeoMeasuredLength(value) {
    var letters = pgSeoLetters(value);

    return letters.length + letters.filter(pgSeoIsWide).length;
}

function pgSeoLetters(value) {
    return Array.from(String(value == null ? "" : value).replace(/^[ \t\n\r\0\x0B]+|[ \t\n\r\0\x0B]+$/g, ""));
}

function pgSeoIsWide(letter) {
    pgSeoIsWide.ranges = pgSeoIsWide.ranges || PG_SEO_WIDE.split(' ').map(function (range) {
        var ends = range.split('-');
        return [parseInt(ends[0], 16), parseInt(ends[1] || ends[0], 16)];
    });

    var code = letter.codePointAt(0);

    // Every wide letter stands past U+1100: Latin text is not searched.
    return code >= 0x1100 && pgSeoIsWide.ranges.some(function (range) {
        return code >= range[0] && code <= range[1];
    });
}

function initSeoCounters(rules) {
    function renderSeoCounter(input, counterId, min, max, words) {
        var $input = $(input);
        var $counter = $("#" + counterId);
        if (!$counter.length) {
            $counter = $("<div class='d-flex align-items-center gap-3 mt-1'></div>")
                .attr("id", counterId)
                .insertAfter($input);
        }
        // A screen reader hears the counter as the field's description, so
        // the count, the target range and the state are said in words; the
        // visible "45/60 \u2191" is hidden from it.
        var describedBy = ($input.attr("aria-describedby") || "").split(/\s+/).filter(Boolean);
        if (describedBy.indexOf(counterId) === -1) {
            describedBy.push(counterId);
            $input.attr("aria-describedby", describedBy.join(" "));
        }
        var len = pgSeoMeasuredLength($input.val()), cls, icon, said;
        var range = function (text) {
            return text.replace("{var:1}", len).replace("{var:2}", min).replace("{var:3}", max);
        };
        if (len === 0) {
            cls = "secondary"; icon = "";
            said = pgLang('No text yet. Aim for {var:1} to {var:2} characters.').replace("{var:1}", min).replace("{var:2}", max);
        }
        else if (len < min) { cls = "warning"; icon = " \u2191"; said = range(pgLang('{var:1} characters, too short. Aim for {var:2} to {var:3}.')); }
        else if (len <= max) { cls = "success"; icon = " \u2713"; said = range(pgLang('{var:1} characters, good length. Aim for {var:2} to {var:3}.')); }
        else if (len <= max + 10) { cls = "warning"; icon = " \u2193"; said = range(pgLang('{var:1} characters, too long. Aim for {var:2} to {var:3}.')); }
        else { cls = "danger"; icon = " \u2717"; said = range(pgLang('{var:1} characters, too long. Aim for {var:2} to {var:3}.')); }
        // Why the count is higher than the letters typed.
        var wide = pgSeoLetters($input.val()).some(pgSeoIsWide)
            ? pgLang('A wide letter (Chinese, Japanese, Korean) counts as two, and so do most emoji.') : "";
        said += wide ? " " + wide : "";
        var wideNote = wide ? "<span class='pg-text-meta fg-secondary w-100' aria-hidden='true'>" + h(wide) + "</span>" : "";
        if (words) {
            // In words, as Site Settings > SEO draws it: "52 characters ·
            // 50 to 60 reads best", the count in the state's colour.
            $counter.html(
                "<span class='pg-text-meta fg-secondary' aria-hidden='true'>" +
                "<b class='fg-" + cls + " fw-medium'>" + h(pgLang('{var:1} characters').replace("{var:1}", len)) + "</b> \u00b7 " +
                h(pgLang('{var:1} to {var:2} reads best').replace("{var:1}", min).replace("{var:2}", max)) +
                "</span>" +
                "<span class='visually-hidden'>" + h(said) + "</span>" +
                (wide ? "<div>" + wideNote + "</div>" : "")
            );
            return;
        }
        var pct = Math.min(100, Math.round(len / (max * 1.25) * 100));
        $counter.html(
            "<small class='fg-" + cls + " fw-semibold' style='min-width:60px' aria-hidden='true'>" +
            len + "/" + max + icon +
            "</small>" +
            "<span class='visually-hidden'>" + h(said) + "</span>" +
            "<div class='progress flex-grow-1' style='height:3px' aria-hidden='true'>" +
            "<div class='progress-bar bg-" + cls + "' style='width:" + pct + "%;transition:width .15s'></div>" +
            "</div>" + wideNote
        ).toggleClass("flex-wrap", wide !== "");
    }

    rules.forEach(function (r) {
        if (r.counterId) {
            // Static mode (edit_page.php): single input, pre-existing counter div
            var $el = $(r.sel);
            if (!$el.length) return;
            renderSeoCounter($el[0], r.counterId, r.min, r.max, !!r.words);
            $el.on("input", function () { renderSeoCounter(this, r.counterId, r.min, r.max, !!r.words); });
        } else {
            // Dynamic mode (mass_edit.php): multiple inputs, counter div created on-the-fly
            $(document).on("input", r.sel, function () {
                renderSeoCounter(this, "seo_c_" + $(this).attr("id"), r.min, r.max);
            });
            $(r.sel).each(function () {
                renderSeoCounter(this, "seo_c_" + $(this).attr("id"), r.min, r.max);
            });
        }
    });
}

// Search engine indexing switches, shared by the page screens (add_page.php,
// edit_page.php) and the Visual Editor's style settings panel
// (add_system_style.php, edit_system_style.php).
//
// Both dependent controls are driven from the master switch rather than being
// left in a state the save would silently discard: a page closed to search
// engines is dropped from the site map by the save, and nofollow only qualifies
// a noindex directive, so neither can stand on its own on screen either.
//
// The two screens use different element ids, so they are passed in. The page
// screens post a bare checkbox, where a disabled control sends nothing at all;
// the style panel pairs each checkbox with a hidden zero, which submits instead.
// Either way the disabled state and the save agree without trusting each other.
function bindPageIndexingSwitches(ids) {
    ids = ids || {};

    var noindex = document.getElementById(ids.noindex || 'noindex');

    if (!noindex) {
        return;
    }

    var nofollow = document.getElementById(ids.nofollow || 'nofollow');
    var sitemap = document.getElementById(ids.sitemap || 'sitemap');
    var hint = ids.hint ? document.getElementById(ids.hint) : null;
    // The site map switch as it was before noindex locked it, put back when
    // noindex is switched off again.
    var sitemapKept = sitemap ? sitemap.checked : false;

    function applyPageIndexingState() {
        if (nofollow) {
            nofollow.disabled = !noindex.checked;

            if (!noindex.checked) {
                nofollow.checked = false;
            }
        }

        if (sitemap) {
            if (noindex.checked) {
                if (!sitemap.disabled) {
                    sitemapKept = sitemap.checked;
                }

                sitemap.checked = false;
            } else if (sitemap.disabled) {
                sitemap.checked = sitemapKept;
            }

            sitemap.disabled = noindex.checked;
        }

        if (hint) {
            hint.style.display = noindex.checked ? '' : 'none';
        }
    }

    noindex.addEventListener('change', applyPageIndexingState);

    applyPageIndexingState();
}

// The box that keeps a renamed page's old address (edit_page.php): shown
// while the name differs from the stored one, read the way the save writes
// it (spaces, &, ?, % and + become _: pg_page_form_clean_name()). Hidden,
// it still posts its state, so the save compares the names itself.
function bindPageRenameRedirect(ids) {
    ids = ids || {};

    var nameField = document.getElementById(ids.name || 'name');
    var row = document.getElementById(ids.row || 'name_redirect_row');

    if (!nameField || !row) {
        return;
    }

    var current = row.getAttribute('data-current-name') || '';

    function applyPageRenameState() {
        var name = nameField.value.trim().replace(/[ &?%+]/g, '_');

        row.classList.toggle('d-none', (name === '') || (name === current));
    }

    nameField.addEventListener('input', applyPageRenameState);

    applyPageRenameState();
}

/* ─────────────────────────────────────────────────────────────────────────
   Barcode management and label editor for PineGrap CMS.
   Requires: JsBarcode (loaded from CDN on pages that use barcode features).
   Exports: window.PgBarcode = { LabelEditor, fieldName, initProductBarcode, initLabelDesigner, api }
───────────────────────────────────────────────────────────────────────── */
(function (window) {
    'use strict';

    /* ═══════════════════════════════════════════════════════════════════
       HELPER UTILITIES
    ═══════════════════════════════════════════════════════════════════ */
    function api(action, data) {
        return window.pgTokenFetch(Object.assign({ action }, data));
    }

    /* ═══════════════════════════════════════════════════════════════════
       NAMES OF THE STORED KEYS
       The template stores keys; the chips, the selected element's head and
       the sample text on the canvas show these names. A key without a name
       gives '', so a stored key never reaches the screen.
    ═══════════════════════════════════════════════════════════════════ */
    function fieldName(key) {
        switch (key) {
            case 'sku': return pgLang('SKU');
            case 'short_description': return pgLang('Product Name');
            case 'attributes': return pgLang('Attributes');
            case 'product_image': return pgLang('Product Image');
            case 'price': return pgLang('Price');
            case 'unit_price': return pgLang('Unit price (e.g. per kg)');
            case 'content': return pgLang('Content');
        }
        return '';
    }

    function typeName(type) {
        switch (type) {
            case 'barcode': return pgLang('Barcode');
            case 'text': return pgLang('Text');
            case 'image': return pgLang('Image');
            case 'rect': return pgLang('Rectangle');
        }
        return '';
    }

    /* ═══════════════════════════════════════════════════════════════════
       DEFAULT LABEL TEMPLATE
    ═══════════════════════════════════════════════════════════════════ */
    const DEFAULT_TEMPLATE = {
        label: { width: 60, height: 40, unit: 'mm', background: '#ffffff' },
        elements: [
            {
                id: 'barcode1', type: 'barcode',
                x: 5, y: 3, width: 50, height: 16,
                barcodeType: 'CODE128', showText: true
            },
            {
                id: 'text_name', type: 'text',
                field: 'short_description',
                x: 5, y: 22, width: 50, height: 7,
                fontSize: 9, fontWeight: 'bold', align: 'center', color: '#000000',
                scrollX: 0
            },
            {
                id: 'text_sku', type: 'text',
                field: 'sku',
                x: 5, y: 31, width: 25, height: 5,
                fontSize: 7, fontWeight: 'normal', align: 'left', color: '#555555',
                scrollX: 0
            },
            // Printed only for a product with a unit price.
            {
                id: 'text_unit_price', type: 'text',
                field: 'unit_price',
                x: 30, y: 31, width: 25, height: 5,
                fontSize: 8, fontWeight: 'bold', align: 'right', color: '#000000',
                scrollX: 0
            }
        ]
    };

    /* ═══════════════════════════════════════════════════════════════════
       LABEL EDITOR CLASS
    ═══════════════════════════════════════════════════════════════════ */
    function LabelEditor(containerEl, options) {
        this.container = containerEl;
        this.options = options || {};
        this.template = JSON.parse(JSON.stringify(DEFAULT_TEMPLATE));
        this.selected = null;      // selected element id
        this.dragging = null;      // { id, startX, startY, origX, origY }
        this.resizing = null;      // { id, handle, startX, startY, origW, origH, origX, origY }
        this.PX_PER_MM = 3.2;      // editor scale
        this.onchange = options.onchange || null;

        this._build();
    }

    LabelEditor.prototype = {

        /* ── Build DOM ─────────────────────────────────────────────── */
        _build() {
            this.container.innerHTML = '';
            this.container.style.display = 'flex';
            this.container.style.gap = '12px';
            this.container.style.alignItems = 'flex-start';
            this.container.style.flexWrap = 'wrap';

            // Left: canvas area
            const canvasWrap = document.createElement('div');
            canvasWrap.style.cssText = 'flex:0 0 auto;';
            this.canvasWrap = canvasWrap;

            this.canvas = document.createElement('div');
            this.canvas.style.cssText = `position:relative;overflow:hidden;border:1px solid #aaa;cursor:default;user-select:none;box-shadow:2px 2px 6px rgba(0,0,0,.15);`;
            canvasWrap.appendChild(this.canvas);

            // Dimensions label
            this.dimLabel = document.createElement('div');
            this.dimLabel.style.cssText = 'text-align:center;font-size:11px;color:#888;margin-top:4px;';
            canvasWrap.appendChild(this.dimLabel);

            // Right: properties panel
            this.panel = document.createElement('div');
            this.panel.style.cssText = 'flex:1 1 200px;min-width:200px;max-width:320px;';

            this.container.appendChild(canvasWrap);
            this.container.appendChild(this.panel);

            this._applyCanvasSize();
            this._bindCanvasEvents();
            this.render();
            this._renderPanel();
        },

        _applyCanvasSize() {
            const lbl = this.template.label;
            const w = Math.round(lbl.width * this.PX_PER_MM);
            const h = Math.round(lbl.height * this.PX_PER_MM);
            this.canvas.style.width = w + 'px';
            this.canvas.style.height = h + 'px';
            this.canvas.style.background = lbl.background || '#ffffff';
            this.dimLabel.textContent = lbl.width + ' \u00d7 ' + lbl.height + ' mm';
        },

        /* ── Rendering ─────────────────────────────────────────────── */
        render() {
            // Remove element divs (keep ruler/grid if any)
            Array.from(this.canvas.querySelectorAll('.pg-el')).forEach(el => el.remove());
            this.template.elements.forEach(el => this._renderElement(el));
        },

        _renderElement(el) {
            const pxX = Math.round(el.x * this.PX_PER_MM);
            const pxY = Math.round(el.y * this.PX_PER_MM);
            const pxW = Math.round(el.width * this.PX_PER_MM);
            const pxH = Math.round(el.height * this.PX_PER_MM);

            const div = document.createElement('div');
            div.className = 'pg-el';
            div.dataset.id = el.id;
            const zIdx = this.template.elements.indexOf(el);
            const rot = el.rotation ? `rotate(${el.rotation}deg)` : '';
            div.style.cssText = `position:absolute;left:${pxX}px;top:${pxY}px;width:${pxW}px;height:${pxH}px;box-sizing:border-box;overflow:hidden;cursor:move;z-index:${zIdx};${rot ? 'transform:' + rot + ';transform-origin:center center;' : ''}`;

            if (this.selected === el.id) {
                div.style.outline = '2px solid #0d6efd';
            }

            if (el.type === 'barcode') {
                this._renderBarcodeEl(div, el);
            } else if (el.type === 'text') {
                this._renderTextEl(div, el);
            } else if (el.type === 'image') {
                this._renderImageEl(div, el);
            } else if (el.type === 'rect') {
                this._renderRectEl(div, el);
            }

            // Resize handle (bottom-right corner) — hidden when element is rotated
            if (el.type !== 'rect' && !el.rotation) {
                const handle = document.createElement('div');
                handle.className = 'pg-resize-handle';
                handle.style.cssText = 'position:absolute;right:0;bottom:0;width:8px;height:8px;background:#0d6efd;cursor:se-resize;opacity:0;transition:opacity .2s;';
                div.appendChild(handle);
                div.addEventListener('mouseenter', () => handle.style.opacity = '1');
                div.addEventListener('mouseleave', () => handle.style.opacity = '0');
            }

            this.canvas.appendChild(div);
            this._bindElementEvents(div, el);
        },

        _renderBarcodeEl(div, el) {
            const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
            svg.style.cssText = 'width:100%;height:100%;display:block;';
            div.appendChild(svg);

            const barcodeVal = this.options.barcodeValue || '0000000000000';
            try {
                JsBarcode(svg, barcodeVal, {
                    format: el.barcodeType || 'CODE128',
                    displayValue: el.showText !== false,
                    fontSize: 9,
                    margin: 2,
                    width: 1.2,
                    height: Math.max(20, Math.round(el.height * this.PX_PER_MM) - (el.showText ? 14 : 4)),
                    lineColor: '#000000',
                });
            } catch (e) {
                div.innerHTML = `<div style="font-size:10px;color:#888;padding:2px;text-align:center;">${pgLang('Barcode preview')}</div>`;
            }
        },

        _renderTextEl(div, el) {
            const fieldValues = this.options.fieldValues || {};
            let text = '';
            if (el.field === 'custom') {
                text = el.text || '';
            } else if (el.field === 'short_description') {
                text = fieldValues.short_description || fieldName(el.field);
            } else if (el.field === 'sku') {
                text = fieldValues.sku || fieldName(el.field);
            } else if (el.field === 'price') {
                text = fieldValues.price || '0.00';
            } else if (el.field === 'attributes') {
                text = fieldValues.attributes || fieldName(el.field);
            } else if (el.field === 'unit_price') {
                text = fieldValues.unit_price || '0.00 / kg';
            } else if (el.field === 'content') {
                text = fieldValues.content || fieldName(el.field) + ': 250 g';
            } else {
                text = el.text || el.label || '';
            }

            div.style.display = 'flex';
            div.style.alignItems = 'center';
            div.style.justifyContent = el.align === 'center' ? 'center' : (el.align === 'right' ? 'flex-end' : 'flex-start');
            div.style.padding = '0 2px';

            const span = document.createElement('span');
            span.style.cssText = `
                font-size:${el.fontSize || 8}px;
                font-weight:${el.fontWeight || 'normal'};
                color:${el.color || '#000'};
                white-space:nowrap;
                transform:translateX(${el.scrollX || 0}px);
                display:inline-block;
                max-width:none;
            `;
            span.textContent = text;
            div.appendChild(span);
        },

        _renderImageEl(div, el) {
            // 'product_image' field: the current product's picture alone. A
            // template may hold the picture of the product it was made on.
            const src = (el.field === 'product_image')
                ? (this.options.productImageSrc || '')
                : (el.src || '');
            if (src) {
                const img = document.createElement('img');
                img.src = src;
                img.style.cssText = 'width:100%;height:100%;object-fit:contain;';
                div.appendChild(img);
            } else {
                div.style.cssText += 'border:1px dashed #aaa;display:flex;align-items:center;justify-content:center;';
                div.innerHTML = `<span style="font-size:9px;color:#aaa;">${fieldName(el.field) || typeName(el.type)}</span>`;
            }
        },

        _renderRectEl(div, el) {
            div.style.cursor = 'move';
            div.style.border = `${el.borderWidth || 1}px solid ${el.borderColor || '#000'}`;
            div.style.background = el.fill && el.fill !== 'none' ? el.fill : 'transparent';
            div.style.borderRadius = (el.borderRadius || 0) + 'px';
        },

        /* ── Element events ────────────────────────────────────────── */
        _bindElementEvents(div, el) {
            div.addEventListener('mousedown', (e) => {
                // Check if clicking resize handle
                if (e.target.classList.contains('pg-resize-handle')) {
                    e.stopPropagation();
                    this.resizing = {
                        id: el.id,
                        startX: e.clientX, startY: e.clientY,
                        origW: el.width, origH: el.height,
                        origX: el.x, origY: el.y
                    };
                    this.selected = el.id;
                    this.render();
                    this._renderPanel();
                    return;
                }
                e.stopPropagation();
                this.selected = el.id;
                this.dragging = {
                    id: el.id,
                    startX: e.clientX, startY: e.clientY,
                    origX: el.x, origY: el.y
                };
                this.render();
                this._renderPanel();
            });
        },

        _bindCanvasEvents() {
            // Deselect on canvas click
            this.canvas.addEventListener('mousedown', (e) => {
                if (e.target === this.canvas) {
                    this.selected = null;
                    this.render();
                    this._renderPanel();
                }
            });

            document.addEventListener('mousemove', (e) => {
                if (this.dragging) {
                    const dx = (e.clientX - this.dragging.startX) / this.PX_PER_MM;
                    const dy = (e.clientY - this.dragging.startY) / this.PX_PER_MM;
                    const elData = this._findEl(this.dragging.id);
                    if (elData) {
                        const rot = elData.rotation || 0;
                        const W = elData.width, H = elData.height;
                        const lw = this.template.label.width, lh = this.template.label.height;
                        let minX, maxX, minY, maxY;
                        if (rot === 90 || rot === 270) {
                            minX = (H - W) / 2; maxX = lw - (W + H) / 2;
                            minY = (W - H) / 2; maxY = lh - (H + W) / 2;
                        } else {
                            minX = 0; maxX = lw - W;
                            minY = 0; maxY = lh - H;
                        }
                        elData.x = Math.round(Math.max(minX, Math.min(maxX, this.dragging.origX + dx)) * 10) / 10;
                        elData.y = Math.round(Math.max(minY, Math.min(maxY, this.dragging.origY + dy)) * 10) / 10;
                        this.render();
                        this._updatePanelPosition(elData);
                    }
                }
                if (this.resizing) {
                    const dx = (e.clientX - this.resizing.startX) / this.PX_PER_MM;
                    const dy = (e.clientY - this.resizing.startY) / this.PX_PER_MM;
                    const elData = this._findEl(this.resizing.id);
                    if (elData) {
                        elData.width = Math.max(5, this.resizing.origW + dx);
                        elData.height = Math.max(3, this.resizing.origH + dy);
                        elData.width = Math.round(elData.width * 10) / 10;
                        elData.height = Math.round(elData.height * 10) / 10;
                        this.render();
                        this._updatePanelPosition(elData);
                    }
                }
            });

            document.addEventListener('mouseup', () => {
                if (this.dragging || this.resizing) {
                    this.dragging = null;
                    this.resizing = null;
                    this._fireChange();
                }
            });

            // Delete / Backspace key removes selected element
            document.addEventListener('keydown', (e) => {
                if (!this.selected) return;
                if (e.key !== 'Delete' && e.key !== 'Backspace') return;
                const active = document.activeElement;
                if (active && (active.tagName === 'INPUT' || active.tagName === 'TEXTAREA' || active.tagName === 'SELECT')) return;
                // Only for the editor in front: one that is shut, or drawn
                // again since, leaves the key alone.
                if (!active || !this.canvas.getClientRects().length || !(active.contains(this.canvas) || this.container.contains(active))) return;
                e.preventDefault();
                this._deleteEl(this.selected);
            });

            // Drop zone — field source chips drag onto canvas
            this.canvas.addEventListener('dragover', (e) => {
                if (e.dataTransfer.types.indexOf('pg-field') !== -1) {
                    e.preventDefault();
                    this.canvas.style.outline = '2px dashed #0d6efd';
                }
            });
            this.canvas.addEventListener('dragleave', () => {
                this.canvas.style.outline = '';
            });
            this.canvas.addEventListener('drop', (e) => {
                e.preventDefault();
                this.canvas.style.outline = '';
                const fieldType = e.dataTransfer.getData('pg-field');
                if (!fieldType) return;
                const rect = this.canvas.getBoundingClientRect();
                const x = Math.round(Math.max(0, (e.clientX - rect.left) / this.PX_PER_MM) * 10) / 10;
                const y = Math.round(Math.max(0, (e.clientY - rect.top) / this.PX_PER_MM) * 10) / 10;
                this._addFieldElement(fieldType, x, y);
            });
        },

        /* ── Properties panel ──────────────────────────────────────── */
        _renderPanel() {
            this.panel.innerHTML = '';

            const el = this.selected ? this._findEl(this.selected) : null;

            // Toolbar: Add element buttons
            const toolbar = document.createElement('div');
            toolbar.style.cssText = 'display:flex;flex-wrap:wrap;gap:4px;margin-bottom:8px;';

            const addBtn = (label, icon, action) => {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'btn btn-outline theme-secondary btn-sm';
                btn.innerHTML = `<i class="bi ${icon}"></i> ${label}`;
                btn.addEventListener('click', action);
                toolbar.appendChild(btn);
            };

            addBtn(pgLang('Add Text'), 'bi-fonts', () => this._addText());
            addBtn(pgLang('Add Rect'), 'bi-square', () => this._addRect());
            addBtn(pgLang('Add Image'), 'bi-image', () => this._addImage());

            if (el) {
                // Rotate 90° — only for text, image, rect
                if (el.type !== 'barcode') {
                    const rotBtn = document.createElement('button');
                    rotBtn.type = 'button';
                    rotBtn.className = 'btn btn-outline theme-secondary btn-sm';
                    rotBtn.innerHTML = '<i class="bi bi-arrow-clockwise"></i>';
                    rotBtn.title = pgLang('Rotate 90\u00b0');
                    rotBtn.addEventListener('click', () => {
                        el.rotation = ((el.rotation || 0) + 90) % 360;
                        this.render(); this._renderPanel(); this._fireChange();
                    });
                    toolbar.appendChild(rotBtn);
                }

                // Bring to front
                const frontBtn = document.createElement('button');
                frontBtn.type = 'button';
                frontBtn.className = 'btn btn-outline theme-secondary btn-sm';
                frontBtn.innerHTML = '<i class="bi bi-arrow-bar-up"></i>';
                frontBtn.title = pgLang('Bring to Front');
                frontBtn.addEventListener('click', () => this._bringToFront(el.id));
                toolbar.appendChild(frontBtn);

                // Send to back
                const backBtn = document.createElement('button');
                backBtn.type = 'button';
                backBtn.className = 'btn btn-outline theme-secondary btn-sm';
                backBtn.innerHTML = '<i class="bi bi-arrow-bar-down"></i>';
                backBtn.title = pgLang('Send to Back');
                backBtn.addEventListener('click', () => this._sendToBack(el.id));
                toolbar.appendChild(backBtn);

                // Delete
                const delBtn = document.createElement('button');
                delBtn.type = 'button';
                delBtn.className = 'btn btn-outline theme-danger btn-sm ms-auto';
                delBtn.innerHTML = '<i class="bi bi-trash"></i>';
                delBtn.title = pgLang('Delete');
                delBtn.addEventListener('click', () => this._deleteEl(el.id));
                toolbar.appendChild(delBtn);
            }

            this.panel.appendChild(toolbar);

            if (!el) {
                // Label size settings
                this.panel.appendChild(this._buildLabelSizePanel());
                return;
            }

            // Element-specific properties
            const props = document.createElement('div');
            props.style.cssText = 'background:var(--pg-bg-1);border:1px solid var(--pg-border-color);border-radius:6px;padding:10px;font-size:13px;';

            const title = document.createElement('div');
            title.style.cssText = 'font-weight:600;margin-bottom:8px;';
            title.textContent = [typeName(el.type), fieldName(el.field)].filter(Boolean).join(' \u2014 ');
            props.appendChild(title);

            // Position + size
            props.appendChild(this._fieldRow(pgLang('Left (mm)'), 'number', el.x, v => { el.x = +v; this.render(); this._fireChange(); }, 0.1));
            props.appendChild(this._fieldRow(pgLang('Top (mm)'), 'number', el.y, v => { el.y = +v; this.render(); this._fireChange(); }, 0.1));
            props.appendChild(this._fieldRow(pgLang('Width (mm)'), 'number', el.width, v => { el.width = +v; this.render(); this._fireChange(); }, 0.1));
            props.appendChild(this._fieldRow(pgLang('Height (mm)'), 'number', el.height, v => { el.height = +v; this.render(); this._fireChange(); }, 0.1));

            if (el.type === 'text') {
                props.appendChild(this._fieldRow(pgLang('Font size'), 'number', el.fontSize, v => { el.fontSize = +v; this.render(); this._fireChange(); }, 1));
                props.appendChild(this._fieldRow(pgLang('Color'), 'color', el.color, v => { el.color = v; this.render(); this._fireChange(); }));
                props.appendChild(this._selectRow(pgLang('Align'), ['left', 'center', 'right'], el.align, v => { el.align = v; this.render(); this._fireChange(); }, { left: pgLang('Left'), center: pgLang('Center'), right: pgLang('Right') }));
                props.appendChild(this._selectRow(pgLang('Weight'), ['normal', 'bold'], el.fontWeight, v => { el.fontWeight = v; this.render(); this._fireChange(); }, { normal: pgLang('Normal'), bold: pgLang('Bold') }));

                // Horizontal scroll slider for text
                const scrollWrap = document.createElement('div');
                scrollWrap.style.cssText = 'margin-top:6px;';
                scrollWrap.innerHTML = `<label style="font-size:12px">${pgLang('Scroll X')}</label>`;
                const range = document.createElement('div');
                range.className = 'form-range pg-range-bubble';
                const slider = document.createElement('input');
                slider.type = 'range'; slider.className = 'form-range-input';
                slider.min = -200; slider.max = 200; slider.value = el.scrollX || 0;
                slider.setAttribute('aria-label', pgLang('Scroll X'));
                slider.addEventListener('input', () => { el.scrollX = +slider.value; this.render(); this._fireChange(); });
                range.appendChild(slider);
                scrollWrap.appendChild(range);
                props.appendChild(scrollWrap);
                pgUI.range.bubble(range);

                if (el.field === 'custom') {
                    props.appendChild(this._fieldRow(pgLang('Text'), 'text', el.text || '', v => { el.text = v; this.render(); this._fireChange(); }));
                }
            }

            if (el.type === 'barcode') {
                props.appendChild(this._selectRow(pgLang('Format'), ['CODE128', 'EAN13', 'CODE39', 'UPC'], el.barcodeType, v => { el.barcodeType = v; this.render(); this._fireChange(); }));
                props.appendChild(this._checkRow(pgLang('Show text'), el.showText !== false, v => { el.showText = v; this.render(); this._fireChange(); }));
            }

            if (el.type === 'rect') {
                props.appendChild(this._fieldRow(pgLang('Border color'), 'color', el.borderColor || '#000000', v => { el.borderColor = v; this.render(); this._fireChange(); }));
                props.appendChild(this._fieldRow(pgLang('Fill color'), 'color', el.fill && el.fill !== 'none' ? el.fill : '#ffffff', v => { el.fill = v; this.render(); this._fireChange(); }));
                props.appendChild(this._fieldRow(pgLang('Border width'), 'number', el.borderWidth || 1, v => { el.borderWidth = +v; this.render(); this._fireChange(); }, 1));
                props.appendChild(this._fieldRow(pgLang('Radius'), 'number', el.borderRadius || 0, v => { el.borderRadius = +v; this.render(); this._fireChange(); }, 1));
            }

            if (el.type === 'image') {
                // Product image field: src is resolved dynamically per product — no URL editing
                if (el.field === 'product_image') {
                    const note = document.createElement('div');
                    note.style.cssText = 'margin-top:6px;font-size:12px;color:var(--pg-fg-2);padding:4px 0;';
                    note.innerHTML = `<i class="bi bi-image me-1"></i>${fieldName(el.field)} <span class="fg-secondary fst-italic">(${pgLang('Dynamic (changes per product)')})</span>`;
                    props.appendChild(note);
                    this.panel.appendChild(props);
                    return;
                }

                const imgRow = document.createElement('div');
                imgRow.style.cssText = 'margin-top:6px;';
                imgRow.innerHTML = `<label style="font-size:12px;display:block;">${pgLang('Image URL / path')}</label>`;
                const inp = document.createElement('input');
                inp.type = 'text'; inp.className = 'form-control form-control-sm';
                inp.value = el.src || '';
                inp.placeholder = pgLang('e.g. uploads/logo.png');
                inp.addEventListener('change', () => { el.src = inp.value; this.render(); this._fireChange(); });
                imgRow.appendChild(inp);

                // File picker button — uses Pinegrap system picker if available
                const pick = document.createElement('button');
                pick.type = 'button'; pick.className = 'btn btn-outline theme-secondary btn-sm mt-1';
                pick.innerHTML = `<i class="bi bi-folder2-open"></i> ${pgLang('Browse')}`;
                pick.addEventListener('click', () => {
                    const self = this;
                    if (window.pgEditorPicker && window.pgEditorPicker.usable()) {
                        // The picture picker: one picture of the site, or an
                        // Unsplash photo by its address.
                        window.pgEditorPicker.pictures({ multiple: false }).then(function (picks) {
                            if (!picks || !picks.length) return;
                            const imgPath = picks[0].url ? picks[0].url : picks[0].name;
                            el.src = picks[0].url ? imgPath : (typeof OUTPUT_PATH !== 'undefined' ? OUTPUT_PATH : '/') + imgPath;
                            inp.value = imgPath;
                            self.render();
                            self._fireChange();
                        });
                    } else {
                        // Fallback: local file reader (data URL, not saved to server)
                        const fileInput = document.createElement('input');
                        fileInput.type = 'file'; fileInput.accept = 'image/*';
                        fileInput.addEventListener('change', () => {
                            const file = fileInput.files[0];
                            if (!file) return;
                            const reader = new FileReader();
                            reader.onload = e2 => { el.src = e2.target.result; inp.value = '(embedded)'; self.render(); self._fireChange(); };
                            reader.readAsDataURL(file);
                        });
                        fileInput.click();
                    }
                });
                imgRow.appendChild(pick);
                props.appendChild(imgRow);
            }

            this.panel.appendChild(props);
        },

        _buildLabelSizePanel() {
            const lbl = this.template.label;
            const div = document.createElement('div');
            div.style.cssText = 'background:var(--pg-bg-1);border:1px solid var(--pg-border-color);border-radius:6px;padding:10px;font-size:13px;';
            div.innerHTML = `<div style="font-weight:600;margin-bottom:8px;">${pgLang('Label Size')}</div>`;
            div.appendChild(this._fieldRow(pgLang('Width (mm)'), 'number', lbl.width, v => { lbl.width = +v; this._applyCanvasSize(); this.render(); this._fireChange(); }, 1));
            div.appendChild(this._fieldRow(pgLang('Height (mm)'), 'number', lbl.height, v => { lbl.height = +v; this._applyCanvasSize(); this.render(); this._fireChange(); }, 1));
            div.appendChild(this._fieldRow(pgLang('Background'), 'color', lbl.background || '#ffffff', v => { lbl.background = v; this._applyCanvasSize(); this._fireChange(); }));
            return div;
        },

        _updatePanelPosition(el) {
            // Live-update x/y inputs in panel without full re-render
            const inputs = this.panel.querySelectorAll('input[type=number]');
            if (inputs.length >= 4) {
                inputs[0].value = el.x;
                inputs[1].value = el.y;
                inputs[2].value = el.width;
                inputs[3].value = el.height;
            }
        },

        /* ── Panel helpers ─────────────────────────────────────────── */
        _fieldRow(label, type, value, onChange, step) {
            const row = document.createElement('div');
            row.style.cssText = 'display:flex;align-items:center;justify-content:space-between;margin-bottom:5px;gap:6px;';
            const lbl = document.createElement('label');
            lbl.style.cssText = 'flex:0 0 90px;font-size:12px;';
            lbl.textContent = label;
            const inp = document.createElement('input');
            inp.type = type; inp.value = value;
            inp.style.cssText = 'flex:1;min-width:0;height:24px;border:1px solid var(--pg-border-color);border-radius:4px;padding:0 4px;font-size:12px;background:var(--pg-bg-body);color:var(--pg-fg-body);';
            if (step) inp.step = step;
            inp.addEventListener('input', () => onChange(inp.value));
            if (type === 'color') inp.addEventListener('change', () => onChange(inp.value));
            row.appendChild(lbl); row.appendChild(inp);
            return row;
        },

        /** `names` gives the text shown for a stored value; without it the value is its own name. */
        _selectRow(label, options, current, onChange, names) {
            const row = document.createElement('div');
            row.style.cssText = 'display:flex;align-items:center;justify-content:space-between;margin-bottom:5px;gap:6px;';
            const lbl = document.createElement('label');
            lbl.style.cssText = 'flex:0 0 90px;font-size:12px;';
            lbl.textContent = label;
            const sel = document.createElement('select');
            sel.style.cssText = 'flex:1;min-width:0;height:24px;border:1px solid var(--pg-border-color);border-radius:4px;padding:0 4px;font-size:12px;background:var(--pg-bg-body);color:var(--pg-fg-body);';
            options.forEach(o => {
                const opt = document.createElement('option');
                opt.value = o; opt.textContent = (names && names[o]) || o;
                if (o === current) opt.selected = true;
                sel.appendChild(opt);
            });
            sel.addEventListener('change', () => onChange(sel.value));
            row.appendChild(lbl); row.appendChild(sel);
            return row;
        },

        _checkRow(label, checked, onChange) {
            const row = document.createElement('div');
            row.style.cssText = 'display:flex;align-items:center;gap:6px;margin-bottom:5px;';
            const inp = document.createElement('input');
            inp.type = 'checkbox'; inp.checked = checked;
            inp.style.cursor = 'pointer';
            const lbl = document.createElement('label');
            lbl.style.cssText = 'font-size:12px;cursor:pointer;';
            lbl.textContent = label;
            inp.addEventListener('change', () => onChange(inp.checked));
            lbl.addEventListener('click', () => inp.click());
            row.appendChild(inp); row.appendChild(lbl);
            return row;
        },

        /* ── Add elements ──────────────────────────────────────────── */
        _addText() {
            const id = 'text_' + Date.now();
            this.template.elements.push({
                id, type: 'text', field: 'custom', text: pgLang('Text'),
                x: 5, y: 5, width: 30, height: 6,
                fontSize: 8, fontWeight: 'normal', align: 'left', color: '#000000', scrollX: 0
            });
            this.selected = id;
            this.render();
            this._renderPanel();
            this._fireChange();
        },

        _addRect() {
            const id = 'rect_' + Date.now();
            this.template.elements.push({
                id, type: 'rect',
                x: 2, y: 2, width: this.template.label.width - 4, height: this.template.label.height - 4,
                borderWidth: 1, borderColor: '#000000', fill: 'none', borderRadius: 0
            });
            this.selected = id;
            this.render();
            this._renderPanel();
            this._fireChange();
        },

        _addImage() {
            const id = 'img_' + Date.now();
            this.template.elements.push({
                id, type: 'image', src: '',
                x: 2, y: 2, width: 12, height: 10
            });
            this.selected = id;
            this.render();
            this._renderPanel();
            this._fireChange();
        },

        _deleteEl(id) {
            // Prevent deleting the primary barcode element
            const el = this._findEl(id);
            if (el && el.type === 'barcode' && id === 'barcode1') {
                (this.options.tell || alert)(pgLang('The primary barcode element cannot be deleted.'), 'warning');
                return;
            }
            this.template.elements = this.template.elements.filter(e => e.id !== id);
            this.selected = null;
            this.render();
            this._renderPanel();
            this._fireChange();
        },

        _bringToFront(id) {
            const idx = this.template.elements.findIndex(e => e.id === id);
            if (idx === -1 || idx === this.template.elements.length - 1) return;
            const [el] = this.template.elements.splice(idx, 1);
            this.template.elements.push(el);
            this.render();
            this._fireChange();
        },

        _sendToBack(id) {
            const idx = this.template.elements.findIndex(e => e.id === id);
            if (idx <= 0) return;
            const [el] = this.template.elements.splice(idx, 1);
            this.template.elements.unshift(el);
            this.render();
            this._fireChange();
        },

        /** Add an element by field type at position x,y (in mm) */
        _addFieldElement(fieldType, x, y) {
            const id = fieldType.replace(/[^a-z0-9]/gi, '_') + '_' + Date.now();
            let el;
            if (fieldType === 'product_image') {
                el = {
                    id, type: 'image', field: 'product_image',
                    x, y, width: 15, height: 12
                };
            } else {
                el = {
                    id, type: 'text', field: fieldType,
                    x, y, width: 30, height: 6,
                    fontSize: 8, fontWeight: 'normal', align: 'left', color: '#000000', scrollX: 0
                };
            }
            this.template.elements.push(el);
            this.selected = el.id;
            this.render();
            this._renderPanel();
            this._fireChange();
        },

        /* ── Helpers ───────────────────────────────────────────────── */
        _findEl(id) {
            return this.template.elements.find(e => e.id === id) || null;
        },

        _fireChange() {
            if (this.onchange) this.onchange(this.getTemplate());
        },

        /* ── Public API ────────────────────────────────────────────── */
        getTemplate() {
            return JSON.parse(JSON.stringify(this.template));
        },

        loadTemplate(json) {
            if (!json) {
                // Reset to built-in default
                this.template = JSON.parse(JSON.stringify(DEFAULT_TEMPLATE));
            } else {
                try {
                    const t = (typeof json === 'string') ? JSON.parse(json) : json;
                    if (t && t.label && t.elements) {
                        this.template = JSON.parse(JSON.stringify(t));
                    }
                } catch (e) { /* ignore bad JSON */ }
            }
            this._applyCanvasSize();
            this.render();
            this._renderPanel();
        },

        setFieldValues(values) {
            this.options.fieldValues = values;
            this.render();
        },

        setBarcodeValue(val) {
            this.options.barcodeValue = val;
            this.render();
        },

        /** Generate printable HTML for this label with real data */
        buildPrintHTML(data) {
            const lbl = this.template.label;
            const DPI = 96;
            const mmToPx = mm => mm * DPI / 25.4;
            // The template is stored JSON anyone with the product screens
            // may save, and the barcode a free text: every value below is
            // read as a number, a CSS value or escaped text before it goes
            // into the markup of the print window, which shares the panel's
            // origin.
            const num = (v, d) => this._num(v, d);
            const css = (v, d) => this._css(v, d);
            const W = mmToPx(num(lbl.width, 50));
            const H = mmToPx(num(lbl.height, 30));

            let elementsHTML = '';
            this.template.elements.forEach((el, elIdx) => {
                const l = mmToPx(num(el.x, 0));
                const t = mmToPx(num(el.y, 0));
                const w = mmToPx(num(el.width, 0));
                const h = mmToPx(num(el.height, 0));
                const rotation = num(el.rotation, 0);
                const rotStyle = rotation ? `transform:rotate(${rotation}deg);transform-origin:center center;` : '';
                const base = `position:absolute;left:${l}px;top:${t}px;width:${w}px;height:${h}px;overflow:hidden;box-sizing:border-box;z-index:${elIdx};${rotStyle}`;

                if (el.type === 'barcode') {
                    const BC_FONT = 10;
                    const bcH = Math.max(15, h - (el.showText !== false ? BC_FONT + 8 : 4));
                    const baseNoClip = `position:absolute;left:${l}px;top:${t}px;width:${w}px;height:${h}px;box-sizing:border-box;z-index:${elIdx};${rotStyle}`;
                    elementsHTML += `<div style="${baseNoClip}"><svg id="print-bc-${this._esc(el.id)}" style="display:block;" data-bc-type="${this._esc(el.barcodeType || 'CODE128')}" data-bc-show-text="${el.showText !== false}" data-bc-h="${bcH}" data-bc-fs="${BC_FONT}"></svg></div>`;
                } else if (el.type === 'text') {
                    let txt = '';
                    if (el.field === 'custom') txt = el.text || '';
                    else if (el.field === 'short_description') txt = data.short_description || '';
                    else if (el.field === 'sku') txt = data.sku || '';
                    else if (el.field === 'price') txt = data.price || '';
                    else if (el.field === 'attributes') txt = data.attributes || '';
                    else if (el.field === 'unit_price') txt = data.unit_price || '';
                    else if (el.field === 'content') txt = data.content || '';
                    // Without a text there is nothing to print.
                    if (txt === '') return;
                    const scrollX = num(el.scrollX, 0);
                    const transform = scrollX ? `transform:translateX(${scrollX}px);` : '';
                    elementsHTML += `<div style="${base}display:flex;align-items:center;justify-content:${el.align === 'center' ? 'center' : (el.align === 'right' ? 'flex-end' : 'flex-start')};padding:0 2px;">
                        <span dir="auto" style="font-size:${num(el.fontSize, 8) || 8}px;font-weight:${css(el.fontWeight, 'normal')};color:${css(el.color, '#000')};white-space:nowrap;${transform}">${this._esc(txt)}</span></div>`;
                } else if (el.type === 'image') {
                    const src = (el.field === 'product_image')
                        ? (data.productImageSrc || '')
                        : (el.src || '');
                    // Without a picture nothing is printed. The empty alt
                    // keeps the browser from drawing its broken picture mark
                    // for one that does not load.
                    if (src) {
                        elementsHTML += `<img src="${this._esc(src)}" alt="" style="${base}object-fit:contain;"/>`;
                    }
                } else if (el.type === 'rect') {
                    const fill = el.fill && el.fill !== 'none' ? css(el.fill, 'transparent') : 'transparent';
                    elementsHTML += `<div style="${base}border:${num(el.borderWidth, 1) || 1}px solid ${css(el.borderColor, '#000')};background:${fill};border-radius:${num(el.borderRadius, 0)}px;"></div>`;
                }
            });

            /* The date, the page title and the URL a browser prints around the
               page live in the @page margin. body{margin:0} does not remove
               them — only a zero @page margin does, and that is also what stops
               a 40mm label being centred on a sheet of A4.

               The title is left empty as well: a printer that has headers
               forced on would otherwise put the word "Label" on every sticker. */
            return `<!DOCTYPE html><html><head><meta charset="utf-8">
<title></title>
<script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"><\/script>
<style>
  @page { size: ${W}px ${H}px; margin: 0; }
  * { margin:0; padding:0; box-sizing:border-box; }
  html, body { background:#fff; margin:0; padding:0; }
  @media print {
    html, body { margin:0; padding:0; width:${W}px; height:${H}px; }
  }
  .label { position:relative; width:${W}px; height:${H}px; background:${css(lbl.background, '#fff')}; overflow:hidden; }
</style>
</head><body>
<div class="label">${elementsHTML}</div>
<script>
window.onload = function() {
  document.querySelectorAll('[id^="print-bc-"]').forEach(function(svg) {
    try {
      JsBarcode(svg, ${JSON.stringify(String(data.barcode || '0000000000')).replace(/</g, '\\u003c')}, {
        format: svg.dataset.bcType || 'CODE128',
        displayValue: svg.dataset.bcShowText !== 'false',
        margin: 2, lineColor: '#000', width: 1.5,
        fontSize: parseInt(svg.dataset.bcFs, 10) || 10,
        height: parseInt(svg.dataset.bcH, 10) || 30
      });
    } catch(e){}
  });
  setTimeout(function(){ window.print(); }, 400);
};
<\/script>
</body></html>`;
        },

        _esc(str) {
            return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
        },

        // A template number, or `fallback` when it is not a finite number.
        _num(value, fallback) {
            const n = parseFloat(value);
            return isFinite(n) ? n : fallback;
        },

        // A template CSS value (a colour, a weight): only the characters
        // such a value is written with, so it cannot end the declaration,
        // the attribute or the element; `fallback` otherwise.
        _css(value, fallback) {
            const s = String(value == null ? '' : value).trim();
            return /^[#a-zA-Z0-9.,%() -]+$/.test(s) ? s : fallback;
        }
    };

    /* ═══════════════════════════════════════════════════════════════════
       PRODUCT PAGE BARCODE MANAGER  (edit_product.php)
    ═══════════════════════════════════════════════════════════════════ */
    function initProductBarcode(opts) {
        const productId = opts.productId;

        const barcodeInput = document.getElementById('pg-barcode-input');
        const barcodeTypeEl = document.getElementById('pg-barcode-type');
        const svgPreview = document.getElementById('pg-barcode-svg');
        const statusMsg = document.getElementById('pg-barcode-status');
        const btnGenerate = document.getElementById('pg-btn-generate');
        const btnSave = document.getElementById('pg-btn-save-barcode');
        const btnPrint = document.getElementById('pg-btn-print-barcode');
        const barcodeCount = document.getElementById('pg-barcode-count');

        let currentBarcode = opts.barcodeValue || '';
        let currentType = opts.barcodeType || 'CODE128';

        function setStatus(msg, cls) {
            if (!statusMsg) return;
            statusMsg.textContent = msg;
            statusMsg.className = 'form-text ' + (cls || '');
        }

        function renderPreview(value, type) {
            if (!svgPreview) return;
            if (!value) { svgPreview.innerHTML = ''; return; }
            try {
                JsBarcode(svgPreview, value, {
                    format: type || 'CODE128', displayValue: true,
                    fontSize: 11, margin: 4, width: 1.5, height: 40, lineColor: '#000000',
                });
            } catch (e) {
                svgPreview.innerHTML = '<text x="5" y="20" fill="red" font-size="11">' + pgLang('Invalid barcode') + '</text>';
            }
        }

        function updateCount(n) {
            if (!barcodeCount) return;
            barcodeCount.textContent = n > 0 ? n : '';
            barcodeCount.style.display = n > 0 ? '' : 'none';
        }

        // Fetch initial count
        api('get_product_barcodes', { product_id: productId }).then(res => {
            if (res.status === 'success') updateCount(res.barcodes.length);
        });

        renderPreview(currentBarcode, currentType);

        if (barcodeInput) {
            barcodeInput.addEventListener('input', () => {
                renderPreview(barcodeInput.value, barcodeTypeEl ? barcodeTypeEl.value : currentType);
            });
        }
        if (barcodeTypeEl) {
            barcodeTypeEl.addEventListener('change', () => {
                renderPreview(barcodeInput ? barcodeInput.value : currentBarcode, barcodeTypeEl.value);
            });
        }

        // Shared save — always inserts a new barcode row
        function saveBarcode(barcode, type, triggerBtn) {
            if (!barcode) { setStatus(pgLang('Barcode value is required.'), 'fg-danger'); return; }
            if (triggerBtn) triggerBtn.disabled = true;
            setStatus(pgLang('Saving...'), 'fg-secondary');
            api('save_product_barcode', { product_id: productId, barcode, barcode_type: type })
                .then(res => {
                    setStatus(res.message || (res.status === 'success' ? pgLang('Barcode saved.') : pgLang('Error.')),
                        res.status === 'success' ? 'fg-success' : 'fg-danger');
                    if (res.status === 'success') {
                        currentBarcode = barcode;
                        currentType = type;
                        // Refresh count badge
                        api('get_product_barcodes', { product_id: productId }).then(r => {
                            if (r.status === 'success') updateCount(r.barcodes.length);
                        });
                    }
                }).catch(() => setStatus(pgLang('Network error.'), 'fg-danger'))
                .finally(() => { if (triggerBtn) triggerBtn.disabled = false; });
        }

        // Generate — auto-saves
        if (btnGenerate) {
            btnGenerate.addEventListener('click', () => {
                btnGenerate.disabled = true;
                setStatus(pgLang('Generating...'), 'fg-secondary');
                api('generate_product_barcode', {
                    product_id: productId,
                    barcode_type: barcodeTypeEl ? barcodeTypeEl.value : currentType
                }).then(res => {
                    if (res.status === 'success') {
                        if (barcodeInput) barcodeInput.value = res.barcode;
                        if (barcodeTypeEl) barcodeTypeEl.value = res.barcode_type;
                        renderPreview(res.barcode, res.barcode_type);
                        saveBarcode(res.barcode, res.barcode_type, null);
                    } else {
                        setStatus(res.message || pgLang('Error generating barcode.'), 'fg-danger');
                    }
                }).catch(() => setStatus(pgLang('Network error.'), 'fg-danger'))
                    .finally(() => { btnGenerate.disabled = false; });
            });
        }

        // Manual save
        if (btnSave) {
            btnSave.addEventListener('click', () => {
                saveBarcode(
                    barcodeInput ? barcodeInput.value.trim() : currentBarcode,
                    barcodeTypeEl ? barcodeTypeEl.value : currentType,
                    btnSave
                );
            });
        }

        if (barcodeInput) {
            barcodeInput.addEventListener('keydown', (e) => {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    saveBarcode(barcodeInput.value.trim(), barcodeTypeEl ? barcodeTypeEl.value : currentType, null);
                }
            });
        }

        // ── Barcodes list modal ──────────────────────────────────────────
        const BLIST_ID = 'pg-barcodes-list-modal';
        function openBarcodeListModal() {
            let $modal = $('#' + BLIST_ID);
            if (!$modal.length) {
                $('body').append(
                    '<dialog class="dialog" id="' + BLIST_ID + '" aria-labelledby="pg-barcodes-list-title">' +
                    '<div class="dialog-header py-3">' +
                    '<h6 class="dialog-title" id="pg-barcodes-list-title"><i class="bi bi-upc-scan me-3"></i>' + pgLang('Barcodes') + '</h6>' +
                    '<button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="' + h(pgLang('Close')) + '"></button>' +
                    '</div><div class="dialog-body" id="pg-blist-body"><div class="text-center py-5"><div class="spinner-border spinner-border-sm"></div></div></div>' +
                    '</dialog>'
                );
                $modal = $('#' + BLIST_ID);
            }
            pgUI.dialog.show(document.getElementById(BLIST_ID));
            loadBarcodeList();
        }

        function loadBarcodeList() {
            const body = document.getElementById('pg-blist-body');
            if (!body) return;
            api('get_product_barcodes', { product_id: productId }).then(res => {
                if (res.status !== 'success') { body.innerHTML = '<p class="fg-danger p-3">' + (res.message || pgLang('Error.')) + '</p>'; return; }
                if (!res.barcodes.length) {
                    body.innerHTML = '<p class="fg-secondary p-5 mb-0">' + pgLang('No barcodes assigned to this product.') + '</p>';
                    updateCount(0);
                    return;
                }
                updateCount(res.barcodes.length);
                let html = '<ul class="list-group list-group-flush">';
                res.barcodes.forEach(bc => {
                    html += '<li class="list-group-item d-flex align-items-center gap-3 py-3" data-bc-id="' + bc.id + '">' +
                        '<span class="font-monospace small flex-grow-1">' + h(bc.barcode) + '</span>' +
                        '<span class="badge theme-secondary">' + h(bc.barcode_type) + '</span>' +
                        '<button type="button" class="btn btn-sm btn-outline theme-success py-0 px-1 pg-bc-print" title="' + pgLang('Print') + '" data-bc="' + h(bc.barcode) + '" data-type="' + h(bc.barcode_type) + '"><i class="bi bi-printer"></i></button>' +
                        '<button type="button" class="btn btn-sm btn-outline theme-danger py-0 px-1 pg-bc-del" title="' + pgLang('Delete') + '" data-id="' + bc.id + '"><i class="bi bi-trash"></i></button>' +
                        '</li>';
                });
                html += '</ul>';
                body.innerHTML = html;

                // Bind delete buttons
                body.querySelectorAll('.pg-bc-del').forEach(btn => {
                    btn.addEventListener('click', () => {
                        if (!confirm(pgLang('Are you sure you want to delete the barcode for this product?'))) return;
                        btn.disabled = true;
                        api('delete_product_barcode', { id: +btn.dataset.id, product_id: productId })
                            .then(r => { if (r.status === 'success') loadBarcodeList(); else alert(r.message || pgLang('Error.')); })
                            .catch(() => alert(pgLang('Network error.')))
                            .finally(() => { btn.disabled = false; });
                    });
                });

                // Bind print buttons
                body.querySelectorAll('.pg-bc-print').forEach(btn => {
                    btn.addEventListener('click', () => printBarcode(btn.dataset.bc, btn.dataset.type));
                });
            }).catch(() => { if (body) body.innerHTML = '<p class="fg-danger p-3">' + pgLang('Network error.') + '</p>'; });
        }

        function h(str) { return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;'); }

        const btnListModal = document.getElementById('pg-btn-barcode-list');
        if (btnListModal) btnListModal.addEventListener('click', openBarcodeListModal);

        // Print helper (shared by card print btn and list modal)
        function printBarcode(barcode, type) {
            if (!barcode) { setStatus(pgLang('Save a barcode first before printing.'), 'fg-danger'); return; }
            const tmpWrap = document.createElement('div');
            tmpWrap.style.cssText = 'position:absolute;left:-9999px;top:-9999px;';
            document.body.appendChild(tmpWrap);
            const editor = new LabelEditor(tmpWrap, {
                barcodeValue: barcode,
                productImageSrc: opts.productImageSrc || '',
                fieldValues: {
                    short_description: opts.shortDescription || '',
                    sku: opts.sku || '', price: opts.price || '', attributes: opts.attributes || '',
                    unit_price: opts.unitPrice || '', content: opts.content || ''
                }
            });
            editor.loadTemplate(opts.labelTemplate || null);
            const html = editor.buildPrintHTML({
                barcode, short_description: opts.shortDescription || '',
                sku: opts.sku || '', price: opts.price || '',
                attributes: opts.attributes || '', unit_price: opts.unitPrice || '',
                content: opts.content || '', productImageSrc: opts.productImageSrc || ''
            });
            document.body.removeChild(tmpWrap);
            const win = window.open('', '_blank', 'width=600,height=400');
            if (win) { win.document.write(html); win.document.close(); }
        }

        // Print button in card
        if (btnPrint) {
            btnPrint.addEventListener('click', () => {
                const barcode = barcodeInput ? barcodeInput.value.trim() : currentBarcode;
                if (!barcode) { setStatus(pgLang('Save a barcode first before printing.'), 'fg-danger'); return; }
                printBarcode(barcode, barcodeTypeEl ? barcodeTypeEl.value : currentType);
            });
        }
    }

    /* ═══════════════════════════════════════════════════════════════════
       SETTINGS PAGE LABEL DESIGNER (settings.php)
    ═══════════════════════════════════════════════════════════════════ */
    function initLabelDesigner(containerId, templateInputId, opts) {
        const container = document.getElementById(containerId);
        const templateInput = document.getElementById(templateInputId);
        if (!container || !templateInput) return;

        const editor = new LabelEditor(container, {
            barcodeValue: opts.previewBarcode || '1234567890',
            fieldValues: {
                short_description: opts.previewName || '',
                sku: opts.previewSku || 'SKU-001',
                price: opts.previewPrice || '99.90',
                attributes: opts.previewAttrs || 'Size: M, Color: Red'
            },
            onchange: function (tpl) {
                templateInput.value = JSON.stringify(tpl);
            }
        });

        // Load saved template if any
        const saved = templateInput.value.trim();
        if (saved) { try { editor.loadTemplate(saved); } catch (e) { } }

        // Expose for external reset
        container._pgEditor = editor;
    }

    /* ═══════════════════════════════════════════════════════════════════
       EXPORTS
    ═══════════════════════════════════════════════════════════════════ */
    window.PgBarcode = {
        LabelEditor,
        fieldName,
        initProductBarcode,
        initLabelDesigner,
        api
    };

}(window));

/* ════════════════════════════════════════════════════════════════════════
   BACKGROUND CALL HELPERS
   The calls below run on every backend page.  They used to ask for "api.php"
   next to the current address, which only works for the pages that sit in the
   software directory itself.  The install screen is in a sub directory, so
   there they asked for install/api.php and answered 404 every time.
════════════════════════════════════════════════════════════════════════ */
function pg_api_url() {
    if ((typeof path !== 'undefined') && (typeof software_directory !== 'undefined')) {
        return path + software_directory + '/api.php';
    }
    return 'api.php';
}

// The install screen has no logged in backend user, so the background calls below have nothing
// to report and are skipped there.
function pg_background_calls_allowed() {
    if ((typeof software_backend_user !== 'undefined') && (software_backend_user === false)) {
        return false;
    }
    return true;
}

/**
 * A question asked again and again, one at a time: the function made here
 * calls ask, which answers a promise, and does nothing while the last one is
 * still out. On a server whose workers are all busy every round would
 * otherwise leave one more question in the queue, from every open tab, and
 * the browser's few connections would be taken from what the person presses.
 * One still out after two minutes, or after the milliseconds the call names,
 * is taken for lost.
 */
function pg_one_at_a_time(ask) {
    var out = null;

    return function (lost) {
        if (out && ((Date.now() - out.at) < (lost || 120000))) {
            return null;
        }

        var mine = { at: Date.now() };
        var asked = ask();

        function back() {
            if (out === mine) {
                out = null;
            }
        }

        if (asked && (typeof asked.then === 'function')) {
            out = mine;
            asked.then(back, back);
        }

        return asked;
    };
}

/**
 * Calls poll every ms milliseconds while the tab is visible, and never while
 * the promise of its last call is open (pg_one_at_a_time()). A hidden tab
 * sends nothing; when it comes back into sight poll runs once at once and
 * the interval starts again. The caller makes the first call on load.
 */
function pg_poll_while_visible(poll, ms) {
    var timer = null;
    var ask = pg_one_at_a_time(poll);

    function start() {
        if (timer === null) {
            timer = window.setInterval(function () { ask(); }, ms);
        }
    }

    function stop() {
        if (timer !== null) {
            window.clearInterval(timer);
            timer = null;
        }
    }

    document.addEventListener('visibilitychange', function () {
        if (document.hidden) {
            stop();
        } else if (timer === null) {
            // A question of before may have died with the connection while
            // the phone slept: one older than a round is asked again.
            ask(ms);
            start();
        }
    });

    if (!document.hidden) {
        start();
    }
}

/* ════════════════════════════════════════════════════════════════════════
   USER ONLINE HEARTBEAT (Runs on all backend pages)
════════════════════════════════════════════════════════════════════════ */
(function () {
    if (!pg_background_calls_allowed()) { return; }

    function sendHeartbeat() {
        // software_token is defined globally by the backend header script.
        var token = (typeof software_token !== 'undefined') ? software_token : '';

        if (!token) return;

        return pg_token_ajax({ action: "user_online_check" });
    }

    // First heartbeat on load, then every 50 seconds while the tab is in sight.
    sendHeartbeat();
    pg_poll_while_visible(sendHeartbeat, 50000);
})();

/* ════════════════════════════════════════════════════════════════════════
   SITEMAP CHECK ASYNC TRIGGER (Runs silently in the background)
════════════════════════════════════════════════════════════════════════ */
(function () {
    if (!pg_background_calls_allowed()) { return; }

    // software_token is defined globally by the backend header script; the
    // endpoint refuses the call without it, so there is nothing to send then.
    var token = (typeof software_token !== 'undefined') ? software_token : '';

    if (!token) { return; }

    setTimeout(function () {

        $.ajax({
            contentType: "application/json",
            url: pg_api_url(),
            data: JSON.stringify({
                action: "sitemap_check",
                token: token
            }),
            type: "POST"
        });
    }, 2000); // Wait 2 seconds after page load to not block UI thread

})();

/* ════════════════════════════════════════════════════════════════════════
   UPDATE CHECK ASYNC TRIGGER (Runs silently in the background)
════════════════════════════════════════════════════════════════════════ */
(function () {
    if (!pg_background_calls_allowed()) { return; }

    // Software Update Check ASYNC Trigger
    if (typeof software_update_check_needed !== 'undefined' && software_update_check_needed == true) {
        setTimeout(function () {

            $.ajax({
                contentType: "application/json",
                url: pg_api_url(),
                data: JSON.stringify({
                    action: "software_update_check",
                    token: (typeof software_token !== 'undefined' ? software_token : '')
                }),
                type: "POST"
            });
        }, 3000); // Wait 3 seconds after page load
    }
})();

/**
 * The button pgConfirm() focuses when shown: Cancel for the danger variant
 * (a delete that cannot be undone, and the default), so Return held a
 * moment too long on a list's Delete closes the question and deletes
 * nothing; the confirm button for primary, warning and success.
 *
 * @param {string} variant
 * @return {string} the data-pg-action of the button to focus
 */
function pgConfirmFocusAction(variant) {
    return (variant === 'primary' || variant === 'warning' || variant === 'success') ? 'confirm' : 'cancel';
}

/* ════════════════════════════════════════════════════════════════════════
   PG UI HELPERS — pgConfirm, pgToast, ARIA auto-injectors
   Additive: these replace window.confirm and ad-hoc alerts for new code.
   Older call sites still use the browser dialogs and are migrated as they
   are touched.
════════════════════════════════════════════════════════════════════════ */
(function (window) {
    "use strict";

    function escapeHtml(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function ensureToastContainer() {
        var c = document.getElementById('pg-toast-container');
        if (!c) {
            c = document.createElement('div');
            c.id = 'pg-toast-container';
            c.className = 'toast-container position-fixed top-0 end-0 p-5';
            c.setAttribute('aria-live', 'polite');
            c.setAttribute('aria-atomic', 'true');
            document.body.appendChild(c);
        }
        return c;
    }

    // On the body under the panel's top bar the container starts below the
    // bar and stays under its stacking level (1030), above sticky bars
    // (1020): a lasting toast would otherwise cover the bell and account
    // buttons, and the header menus open inside the bar's stacking context.
    // Inside a dialog (pgUI.hostLayer) or without a bar it keeps the top.
    function placeToastContainer(c) {
        var underBar = c.parentNode === document.body && !!document.querySelector('.software-navbar.fixed-top');
        c.style.top = underBar ? 'var(--pg-navbar-h)' : '';
        c.style.zIndex = underBar ? '1025' : '1090';
    }

    /**
     * pgToast({message, html, variant, delay, sticky, link, action, host, container, className})
     * variant: success | danger | warning | info | neutral (default: info)
     * html: optional markup shown instead of message (already escaped by the
     * caller: a server message, a designer sentence with <strong>)
     * link: optional {url, label} drawn after the text
     * action: optional {label, onClick} drawn as a button before Close
     * (Undo); the toast hides once it is pressed
     * host: optional element the toast is drawn in instead of the page's
     * toast stack (the Site Settings dialog's place for "saved")
     * container: optional stack of a screen's own (the Workspace's, the File
     * Manager's, the designer's corner); hosted in the top dialog like the
     * page's stack but left where its screen places it
     * delay: ms (default: 4000), success, info and neutral only: a danger or
     * warning toast stays until its Close button is used, so a keyboard or
     * magnifier user can still reach it.
     * sticky: true or false overrides that choice by variant.
     * apart: true keeps this toast a toast of its own (the caller listens on
     * its element). Otherwise one with the same variant and words that is
     * still shown is renewed instead of a second being put under it. A toast
     * with an action, a link or a button in its html is always its own.
     * Returns the Bootstrap Toast instance (null without one); pgToast.make()
     * takes the same options and returns {element, instance, hide}.
     */
    function pgToastMake(opts) {
        opts = opts || {};
        var message = opts.message != null ? String(opts.message) : '';
        var html = opts.html != null ? String(opts.html) : null;
        var variantWhitelist = { success: 1, danger: 1, warning: 1, info: 1, neutral: 1 };
        var variant = variantWhitelist[opts.variant] ? opts.variant : 'info';
        var delay = typeof opts.delay === 'number' ? opts.delay : 4000;
        var sticky = variant === 'danger' || variant === 'warning';
        if (typeof opts.sticky === 'boolean') {
            sticky = opts.sticky;
        }

        // Each variant is a tone of the look's icon tile, and has its own
        // glyph: the kind is never said by the colour alone.
        var looks = {
            success: ['teal', 'bi-check-lg'],
            danger: ['rose', 'bi-exclamation-octagon'],
            warning: ['amber', 'bi-exclamation-triangle'],
            info: ['blue', 'bi-info-lg'],
            neutral: ['gray', 'bi-bell']
        };

        var container = opts.host || opts.container || ensureToastContainer();
        // An open dialog's backdrop would cover a body-level toast: the
        // container goes into the top dialog until it hides.
        if (!opts.host) {
            if (window.pgUI && pgUI.hostLayer) {
                pgUI.hostLayer(container);
            }
            if (!opts.container) {
                placeToastContainer(container);
            }
        }
        var text = document.createElement('div');
        text.className = 'pg-toast-text';
        if (html !== null) {
            text.innerHTML = html;
        } else {
            text.textContent = message;
        }
        // An optional link after the text ({url, label}): a site path or http(s) only.
        if (opts.link && opts.link.url && opts.link.label && /^(https?:\/\/|\/(?!\/))/i.test(String(opts.link.url))) {
            var link = document.createElement('a');
            link.className = 'pg-toast-link';
            link.href = String(opts.link.url);
            link.textContent = String(opts.link.label);
            text.appendChild(document.createTextNode(' '));
            text.appendChild(link);
        }
        var action = (opts.action && opts.action.label && typeof opts.action.onClick === 'function') ? opts.action : null;

        // What can be pressed belongs to its own change: such a toast gets no
        // key, so it neither renews another nor is renewed.
        var key = (opts.apart || action || text.querySelector('a, button')) ? '' : variant + '\n' + (html !== null ? html : message);
        if (key) {
            for (var i = 0; i < container.children.length; i++) {
                var same = container.children[i];
                // Without the show class it is fading out already.
                if (same.pgToastRenew && same.getAttribute('data-pg-toast-key') === key && same.classList.contains('show')) {
                    return same.pgToastRenew(delay, sticky);
                }
            }
        }

        var el = document.createElement('div');
        if (key) {
            el.setAttribute('data-pg-toast-key', key);
        }
        el.className = 'toast pg-toast pg-toast-' + variant + (opts.className ? ' ' + opts.className : '');
        el.setAttribute('role', variant === 'danger' ? 'alert' : 'status');
        el.setAttribute('aria-live', variant === 'danger' ? 'assertive' : 'polite');
        el.setAttribute('aria-atomic', 'true');

        var icon = document.createElement('span');
        icon.className = 'pg-icon-tile pg-tone-' + looks[variant][0];
        icon.setAttribute('aria-hidden', 'true');
        icon.innerHTML = '<span class="bi ' + looks[variant][1] + '"></span>';
        el.appendChild(icon);

        el.appendChild(text);

        var instance = null;
        function hide() {
            if (instance) {
                instance.hide();
            } else {
                el.remove();
            }
        }

        if (action) {
            var act = document.createElement('button');
            act.type = 'button';
            act.className = 'pg-button pg-button-quiet pg-button-sm pg-toast-action';
            act.textContent = String(action.label);
            act.addEventListener('click', function (event) {
                event.stopPropagation();
                act.disabled = true;
                action.onClick();
                hide();
            });
            el.appendChild(act);
        }

        // Its own handler rather than data-bs-dismiss: a toast that is a
        // link as a whole (a designer note's route) must not take the
        // Close click as its own.
        var close = document.createElement('button');
        close.type = 'button';
        close.className = 'pg-icon-button pg-icon-button-sm pg-toast-close';
        close.setAttribute('aria-label', lang('Close'));
        close.innerHTML = '<span class="bi bi-x-lg" aria-hidden="true"></span>';
        close.addEventListener('click', function (event) {
            event.stopPropagation();
            hide();
        });
        el.appendChild(close);

        container.appendChild(el);

        // From show() to 'shown' the time has not begun: a second show() in
        // between would leave Bootstrap two timers and only one it can clear.
        var opening = false;
        var timer = null;
        var said = null;

        function show() {
            instance = window.pgUI ? pgUI.toast.get(el, { delay: delay, autohide: !sticky }) : null;
            if (!instance) {
                return false;
            }
            pgUI.toast.on(el, 'shown', function () { opening = false; });
            pgUI.toast.on(el, 'hidden', function () { el.remove(); });
            opening = true;
            instance.show();
            return true;
        }

        // The timer of a toast Bootstrap does not hold yet.
        function wait() {
            clearTimeout(timer);
            if (!sticky) {
                timer = setTimeout(function () { if (!instance) { el.remove(); } }, delay);
            }
        }

        // The same toast asked for again while it is shown: its whole time
        // starts once more, or on leaving when the pointer or the focus
        // holds it, and a screen reader hears it again.
        el.pgToastRenew = function (newDelay, newSticky) {
            delay = newDelay;
            sticky = sticky || newSticky;
            if (!instance) {
                wait();
            } else {
                // Not a new instance: that one would not know the pointer
                // or the focus is on the toast.
                if (instance._config) {
                    instance._config.delay = delay;
                    instance._config.autohide = !sticky;
                }
                if (!opening) {
                    opening = true;
                    instance.show();
                }
            }

            // A live region reads what is added to it: the text leaves the
            // accessibility tree for a moment and comes back. It holds
            // nothing that takes the focus, and nothing moves on the screen.
            clearTimeout(said);
            text.setAttribute('aria-hidden', 'true');
            said = setTimeout(function () { text.removeAttribute('aria-hidden'); }, 100);

            return { element: el, instance: instance, hide: hide };
        };

        if (!show()) {
            // Bootstrap 6 is a deferred module: a toast asked for while the
            // page is still parsed is shown by hand now and handed to
            // Bootstrap once its script has run.
            el.classList.add('show');
            wait();
            if (window.pgUI && pgUI.ready) {
                pgUI.ready(function () {
                    if (el.parentNode && !instance) {
                        el.classList.remove('show');
                        show();
                    }
                });
            }
        }

        return { element: el, instance: instance, hide: hide };
    }

    window.pgToast = function (opts) {
        return pgToastMake(opts).instance;
    };
    window.pgToast.make = pgToastMake;

    /**
     * pgConfirm({title, message, confirmText, cancelText, cancels, variant, link, look, afterClose}): Promise<bool>
     * cancels: true where a yes cancels something (an invoice, an order):
     * the closing button reads "Do Not Cancel", as "Cancel" beside "Cancel
     * the Document" reads as the yes
     * variant: danger (default) | primary | warning | success; a danger
     * confirm opens with the focus on Cancel (pgConfirmFocusAction())
     * link: optional {href, text}, a link after the message (a bulk
     * button's data-confirm-link-href and data-confirm-link-text)
     * look: 'a' draws look A's buttons: "Cancel" quiet, the main button
     * the soft rose one for danger, the filled one otherwise
     * links: optional list of [words, href]: where the message holds the
     * words they are a link, opened in a new tab so the question stays
     * check: optional {label, message, on}, a switch under a message, off
     * at the start unless on; message is what the line reads while it is
     * on, and
     * check.checked holds the answer once the dialog has closed
     * checks: optional list of {label, on, off}, further switches under it,
     * on at the start, each with its line while it is on and off; checked
     * holds each answer
     * refused: true says the message and offers Close alone; the answer is
     * always false
     * afterClose: true answers only once the dialog has closed; until then
     * the page is inert and a click() sent to it does nothing
     */
    window.pgConfirm = function (opts) {
        opts = opts || {};
        var title = opts.title != null ? String(opts.title) : lang('Confirm');
        var message = opts.message != null ? String(opts.message) : '';
        var confirmText = opts.confirmText != null ? String(opts.confirmText) : lang('OK');
        var refused = (opts.refused === true);
        var cancelText = opts.cancelText != null ? String(opts.cancelText) : (refused ? lang('Close') : (opts.cancels === true ? lang('Do Not Cancel') : lang('Cancel')));
        var variantWhitelist = { danger: 1, primary: 1, warning: 1, success: 1 };
        var variant = variantWhitelist[opts.variant] ? opts.variant : 'danger';
        var lookA = (opts.look === 'a');
        var cancelClass = lookA ? 'pg-button pg-button-quiet' : 'btn btn-solid theme-secondary';
        var confirmClass = lookA
            ? (variant === 'danger' ? 'pg-button pg-button-danger' : 'pg-button pg-button-fill')
            : 'btn btn-solid theme-' + variant;
        var linkHtml = (opts.link && opts.link.href && opts.link.text)
            ? ' <a href="' + escapeHtml(String(opts.link.href)) + '">' + escapeHtml(String(opts.link.text)) + '</a>'
            : '';

        var messageHtml = function (text) {
            return pgConfirmLinked(text, opts.links, escapeHtml);
        };

        var check = (opts.check && opts.check.label && (message !== '')) ? opts.check : null;
        var checkHtml = check
            ? '<label class="d-flex align-items-center gap-2 mt-3"><input class="pg-switch" type="checkbox" data-pg-confirm-check autocomplete="off"' + (check.on ? ' checked' : '') + '><span>' + escapeHtml(String(check.label)) + '</span></label>'
            : '';

        var checks = ((message !== '') && Array.isArray(opts.checks)) ? opts.checks : [];
        checks.forEach(function (extra) {
            extra.checked = true;
            checkHtml += '<label class="d-flex align-items-center gap-2 mt-3"><input class="pg-switch" type="checkbox" data-pg-confirm-extra autocomplete="off" checked><span>' + escapeHtml(String(extra.label)) + '</span></label>' +
                '<div class="pg-text-meta" aria-live="polite">' + escapeHtml(String(extra.on || '')) + '</div>';
        });

        return new Promise(function (resolve) {
            var modalEl = document.createElement('dialog');
            // A message taller than the screen scrolls in the body (the
            // panel's rule for every dialog that is not full screen), so the
            // buttons under it stay in reach.
            modalEl.className = 'dialog pg-dialog-centered pg-confirm';
            modalEl.tabIndex = -1;
            modalEl.setAttribute('aria-labelledby', 'pg-confirm-title');
            modalEl.setAttribute('aria-modal', 'true');
            modalEl.setAttribute('role', 'dialog');
            // The Assistant column waits behind it (pg_assistant_panel.js).
            modalEl.setAttribute('data-pg-question', '');
            modalEl.innerHTML =
                '<div class="dialog-header">' +
                            '<h5 class="dialog-title" id="pg-confirm-title">' + escapeHtml(title) + '</h5>' +
                            // Look A's confirm has no close button: Cancel and Esc close it.
                            (lookA ? '' : '<button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="' + escapeHtml(lang('Close')) + '"></button>') +
                        '</div>' +
                        // A question asked in its title alone ("You have
                        // unsaved changes.") draws no empty band under it.
                        ((message !== '' || linkHtml !== '') ? '<div class="dialog-body pg-confirm-body"><span data-pg-confirm-text>' + messageHtml((check && check.on && check.message) ? String(check.message) : message) + '</span>' + linkHtml + checkHtml + '</div>' : '') +
                        '<div class="dialog-footer">' +
                            '<button type="button" class="' + cancelClass + '" data-pg-action="cancel" data-bs-dismiss="dialog">' + escapeHtml(cancelText) + '</button>' +
                            '<button type="button" class="' + confirmClass + '" data-pg-action="confirm">' + escapeHtml(confirmText) + '</button>' +
                        '</div>';
            if (refused) {
                modalEl.querySelector('[data-pg-action="confirm"]').remove();
            }
            document.body.appendChild(modalEl);

            if (check) {
                check.checked = !!check.on;
                modalEl.querySelector('[data-pg-confirm-check]').addEventListener('change', function () {
                    check.checked = this.checked;
                    modalEl.querySelector('[data-pg-confirm-text]').innerHTML = messageHtml((this.checked && check.message) ? String(check.message) : message);
                });
            }

            Array.prototype.forEach.call(modalEl.querySelectorAll('[data-pg-confirm-extra]'), function (box, index) {
                box.addEventListener('change', function () {
                    checks[index].checked = box.checked;
                    box.closest('label').nextElementSibling.textContent = String((box.checked ? checks[index].on : checks[index].off) || '');
                });
            });

            var resolved = false;
            var chosen = false;
            function done(value) {
                if (resolved) return;
                resolved = true;
                resolve(value);
            }

            var modal = window.pgUI ? pgUI.dialog.get(modalEl, { backdrop: 'static', keyboard: true }) : null;

            if (!modal) {
                // Fallback: native confirm if Bootstrap not loaded
                modalEl.remove();
                if (refused) {
                    window.alert(message);
                    done(false);
                    return;
                }
                // A question asked in its title alone is still asked.
                done(window.confirm(message !== '' ? message : title));
                return;
            }

            // A hide asked for while the dialog is still opening is ignored
            // by Bootstrap, so it waits for the dialog to be shown.
            var shown = false;
            var hideWhenShown = false;
            function close() {
                if (shown) {
                    modal.hide();
                } else {
                    hideWhenShown = true;
                }
            }

            if (!refused) {
                modalEl.querySelector('[data-pg-action="confirm"]').addEventListener('click', function () {
                    chosen = true;
                    if (!opts.afterClose) {
                        done(true);
                    }
                    close();
                });
            }
            modalEl.querySelector('[data-pg-action="cancel"]').addEventListener('click', function () {
                chosen = false;
                close();
            });
            pgUI.dialog.on(modalEl, 'hidden', function () {
                done(chosen); // dismiss/cancel/escape -> false
                modalEl.remove();
            });
            modal.show();
            // Focus a button once shown, for keyboard users: Cancel in a
            // danger confirm, Close in a refusal, the confirm button otherwise.
            pgUI.dialog.on(modalEl, 'shown', function () {
                shown = true;
                if (hideWhenShown) {
                    modal.hide();
                    return;
                }
                var btn = modalEl.querySelector('[data-pg-action="' + pgConfirmFocusAction(variant) + '"]')
                    || modalEl.querySelector('[data-pg-action="cancel"]');
                if (btn) btn.focus();
            });
        });
    };

    // Wrappers that lay the field and its add-ons out in one row (no wrap): an
    // error message inside one squeezes the field to a sliver, so it goes
    // after the wrapper.
    // A look A field wrapper (a span or label .pg-input holding the input
    // and its end part) counts as one; a .pg-input that is the box itself
    // does not.
    var PG_FEEDBACK_WRAPPERS = '.input-group, .form-adorn, .chip-input, .switch, span.pg-input, label.pg-input';

    function pgIsFeedback(node) {
        return !!(node && node.classList && node.classList.contains('invalid-feedback'));
    }

    function pgIsControl(node) {
        return !!(node && /^(INPUT|SELECT|TEXTAREA)$/.test(node.tagName));
    }

    // The element a field names for its message (data-pg-feedback-in="<id>"):
    // a switch at the end of a list row, whose label and meta lines stand in
    // a text column before it; null for any other field.
    function pgFeedbackHost(el) {
        var id = el.getAttribute ? el.getAttribute('data-pg-feedback-in') : null;

        return id ? document.getElementById(id) : null;
    }

    // Right after the field, or after the row wrapper holding it (a switch
    // inside a .form-field: at the end of the .form-field). A chips field's
    // hidden store stands before its box (pg_fields.js): after the box, so
    // the message sits under it and `.tagin.is-invalid + .pg-chips` holds.
    // A field naming its message's element: at the end of that element.
    function pgPutFeedback(el, feedback) {
        var wrapper = el.closest ? el.closest(PG_FEEDBACK_WRAPPERS) : null;
        var field = (wrapper && wrapper.classList.contains('switch') && wrapper.closest) ? wrapper.closest('.form-field') : null;
        var host = pgFeedbackHost(el);

        if (host) {
            host.appendChild(feedback);
        } else if (el.pgChipsBox && el.pgChipsBox.parentNode) {
            el.pgChipsBox.insertAdjacentElement('afterend', feedback);
        } else if (field) {
            field.appendChild(feedback);
        } else if (wrapper) {
            wrapper.insertAdjacentElement('afterend', feedback);
        } else {
            el.insertAdjacentElement('afterend', feedback);
        }
    }

    // The message that belongs to a field: a later sibling before the next
    // control (Bootstrap's .is-invalid ~ .invalid-feedback), else the one
    // pgPutFeedback() places after its row wrapper; for a field naming its
    // message's element, the last child of that element.
    function pgFieldFeedback(el) {
        var wrapper = el.closest ? el.closest(PG_FEEDBACK_WRAPPERS) : null;
        var field = (wrapper && wrapper.classList.contains('switch') && wrapper.closest) ? wrapper.closest('.form-field') : null;
        var host = pgFeedbackHost(el);
        var node;

        if (host) {
            node = host.lastElementChild;
            return pgIsFeedback(node) ? node : null;
        }

        for (node = el.nextElementSibling; node; node = node.nextElementSibling) {
            if (pgIsFeedback(node)) return node;
            if (pgIsControl(node) || (node.querySelector && node.querySelector('input, select, textarea'))) break;
        }

        if (el.pgChipsBox && el.pgChipsBox.parentNode) {
            node = el.pgChipsBox.nextElementSibling;
        } else {
            node = field ? field.lastElementChild : (wrapper ? wrapper.nextElementSibling : null);
        }

        return pgIsFeedback(node) ? node : null;
    }

    // Adds or removes one id in aria-describedby, keeping the others.
    function pgDescribedBy(el, id, on) {
        var ids = (el.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean);
        var at = ids.indexOf(id);

        if (on && at === -1) ids.push(id);
        if (!on && at !== -1) ids.splice(at, 1);

        if (ids.length) {
            el.setAttribute('aria-describedby', ids.join(' '));
        } else {
            el.removeAttribute('aria-describedby');
        }
    }

    var PG_HELP_CONTROLS = 'input, select, textarea';
    var PG_HELP_SKIP_TYPES = /^(hidden|submit|button|reset|image)$/;
    var pgHelpSeq = 0;

    // The input, select or textarea a field help belongs to, when there is
    // exactly one in el; the chips box's typing input does not count.
    function pgHelpOneControl(el) {
        if (!el || !el.querySelectorAll) return null;

        var found = [];

        Array.prototype.forEach.call(el.querySelectorAll(PG_HELP_CONTROLS), function (c) {
            if (c.tagName === 'INPUT' && PG_HELP_SKIP_TYPES.test(c.type || '')) return;
            if (c.classList.contains('form-ghost')) return;
            found.push(c);
        });

        return found.length === 1 ? found[0] : null;
    }

    // Ties each panel field's visible .form-text help to its field through
    // aria-describedby, so a screen reader reads the help on focus, not the
    // label alone. The field is the one control in the help's parent, else
    // the one control (not a radio) of the element just before the help: a
    // switch in a .form-field with its help after it. Left alone: help inside
    // a label, help after a group of controls or a radio, help already bound
    // by hand, date and time hook fields, and fields with a popover title
    // (Bootstrap's Tooltip removes aria-describedby when it hides). Runs once
    // per help; a combobox toggle or chips box already drawn is linked too.
    function pgBindFieldHelp(root) {
        root = root || document;

        var referenced = {};

        Array.prototype.forEach.call(document.querySelectorAll('[aria-describedby]'), function (el) {
            el.getAttribute('aria-describedby').split(/\s+/).forEach(function (id) {
                if (id) referenced[id] = true;
            });
        });

        Array.prototype.forEach.call(root.querySelectorAll('.form-text'), function (helpEl) {
            if (helpEl.dataset.pgHelpBound === '1') return;
            helpEl.dataset.pgHelpBound = '1';

            if (helpEl.id && referenced[helpEl.id]) return;
            if (helpEl.closest('label')) return;

            var control = pgHelpOneControl(helpEl.parentElement);

            if (!control) {
                control = pgHelpOneControl(helpEl.previousElementSibling);
                if (control && control.type === 'radio') control = null;
            }

            if (!control || control.type === 'radio') return;
            if (control.hasAttribute('title') || control.hasAttribute('data-bs-original-title')) return;
            if (control.hasAttribute('data-pg-date') || control.hasAttribute('data-pg-datetime') || control.hasAttribute('data-pg-time')) return;
            if (control.closest('[data-pg-date-selects]')) return;

            var bound = (control.getAttribute('aria-describedby') || '').split(/\s+/).some(function (id) {
                var target = id ? document.getElementById(id) : null;

                return !!(target && target.classList.contains('form-text'));
            });

            if (bound) return;

            if (!helpEl.id) {
                var base = (control.id || 'pg-field') + '-help';
                var id = base;

                while (document.getElementById(id)) id = base + '-' + (++pgHelpSeq);
                helpEl.id = id;
            }

            pgDescribedBy(control, helpEl.id, true);

            if (control.pgComboboxToggle) pgDescribedBy(control.pgComboboxToggle, helpEl.id, true);

            var ghost = control.pgChipsBox ? control.pgChipsBox.querySelector('.form-ghost') : null;

            if (ghost) pgDescribedBy(ghost, helpEl.id, true);
        });
    }

    // Mirrors .is-invalid into aria-invalid and links the field's message
    // through aria-describedby while the field is invalid, so a screen reader
    // hears the error and its reason; both go when the class does. A message
    // hidden by CSS is still read through the link.
    function pgFieldAria(el) {
        var on = el.classList.contains('is-invalid');
        var feedback = pgFieldFeedback(el);

        if (on) {
            el.setAttribute('aria-invalid', 'true');
        } else if (el.getAttribute('aria-invalid') === 'true') {
            el.removeAttribute('aria-invalid');
        }

        if (!feedback) return;

        if (on && !feedback.id) {
            feedback.id = (el.id || ('pg-field-' + Math.random().toString(36).slice(2, 8))) + '-feedback';
        }

        if (feedback.id) pgDescribedBy(el, feedback.id, on);

        // A chips field is typed in the box's own input, so a screen reader
        // reads the message and the state there.
        var ghost = el.pgChipsBox ? el.pgChipsBox.querySelector('.form-ghost') : null;

        if (ghost && feedback.id) {
            pgDescribedBy(ghost, feedback.id, on);

            if (on) {
                ghost.setAttribute('aria-invalid', 'true');
            } else {
                ghost.removeAttribute('aria-invalid');
            }
        }
    }

    // Marks a field invalid or clears it, for a script that checks a field
    // after the page was drawn. With a message and none on the page for the
    // field, one is made where pgPutFeedback() puts it; clearing removes it.
    function pgFieldInvalid(el, on, message) {
        var feedback = pgFieldFeedback(el);
        var made = !!(feedback && feedback.hasAttribute('data-pg-made'));

        if (on && message) {
            if (!feedback) {
                feedback = document.createElement('div');
                feedback.className = 'invalid-feedback d-block pg-inline-feedback';
                feedback.setAttribute('data-pg-made', '');
                pgPutFeedback(el, feedback);
                made = true;
            }

            if (made) feedback.textContent = message;
        }

        el.classList.toggle('is-invalid', !!on);
        pgFieldAria(el);

        if (!on && made) feedback.remove();
    }

    // Puts an invalid field's error message where it can be read: right after
    // the field, or after the row wrapper holding it (a switch inside a
    // .form-field: at the end of the .form-field). A message liveform printed
    // after the field is moved there; one is made from errs (field name ->
    // text) when the page has none. Runs for the output_errors() inline call
    // and again on DOMContentLoaded, so a message already in place is kept
    // and never doubled.
    function pgPlaceInlineFeedback(el, errs) {
        if (el.dataset.pgFeedbackInjected === '1') return;

        var wrapper = el.closest ? el.closest(PG_FEEDBACK_WRAPPERS) : null;
        var field = (wrapper && wrapper.classList.contains('switch') && wrapper.closest) ? wrapper.closest('.form-field') : null;
        var host = pgFeedbackHost(el);
        var own = pgIsFeedback(el.nextElementSibling) ? el.nextElementSibling : null;
        var ownMovable = !!(own && own.classList.contains('pg-inline-feedback'));
        var placed = null;

        function put(feedback) {
            pgPutFeedback(el, feedback);
        }

        if (wrapper || host) {
            placed = host ? host.lastElementChild : (field ? field.lastElementChild : wrapper.nextElementSibling);
            if (!pgIsFeedback(placed) || placed === own) placed = null;
        }

        if (placed) {
            if (ownMovable) own.remove();
            el.dataset.pgFeedbackInjected = '1';
            return;
        }

        if (own) {
            // A static message of the page's own stays where the page put it.
            if ((wrapper || host) && ownMovable) put(own);
            el.dataset.pgFeedbackInjected = '1';
            return;
        }

        if (!errs) return;
        var name = el.getAttribute('name');
        if (!name) return;
        // Strip [] suffix used for array-valued inputs
        var key = name.replace(/\[\]$/, '');
        var msg = errs[name] || errs[key];
        if (!msg) return;

        var feedback = document.createElement('div');
        feedback.className = 'invalid-feedback d-block pg-inline-feedback';
        feedback.textContent = msg;
        var fid = el.id || ('pg-field-' + Math.random().toString(36).slice(2, 8));
        if (!el.id) el.id = fid;
        feedback.id = fid + '-feedback';
        if (!el.hasAttribute('aria-describedby')) {
            el.setAttribute('aria-describedby', feedback.id);
        }
        put(feedback);
        el.dataset.pgFeedbackInjected = '1';
    }

    // Auto-injectors: aria-invalid for .is-invalid fields and required-marker on labels.
    // Runs after DOM is ready and once on Bootstrap form re-renders aren't expected here.
    function pgInjectAriaAndRequiredMarkers(root) {
        root = root || document;

        // ARIA invalid for liveform / Bootstrap is-invalid fields
        var invalids = root.querySelectorAll(
            '.is-invalid, input[style*="border: red"], select[style*="border: red"], textarea[style*="border: red"]'
        );
        invalids.forEach(function (el) {
            if (!el.hasAttribute('aria-invalid')) el.setAttribute('aria-invalid', 'true');

            pgPlaceInlineFeedback(el, window.__pgFieldErrors);

            if (pgIsControl(el) && el.classList.contains('is-invalid')) pgFieldAria(el);
        });

        // Faz 4a: auto-bind <label> elements that have no `for` attribute to a
        // neighbouring input/select/textarea that has an `id`. Many legacy admin
        // pages render labels and fields side-by-side without explicit `for`, which
        // breaks click-to-focus and screen-reader announcement.
        var labelsWithoutFor = root.querySelectorAll('label:not([for])');
        labelsWithoutFor.forEach(function (label) {
            // If a child input/select/textarea already supplies the implicit association, leave it.
            if (label.querySelector('input, select, textarea')) return;
            // Find the nearest field after this label.
            var nextField = label.nextElementSibling;
            while (nextField) {
                var t = nextField.tagName;
                if (t === 'INPUT' || t === 'SELECT' || t === 'TEXTAREA') break;
                if (nextField.tagName === 'LABEL') { nextField = null; break; }
                nextField = nextField.nextElementSibling;
            }
            if (!nextField || !nextField.id) return;
            if (nextField.type === 'hidden' || nextField.type === 'submit') return;
            // Skip if another label already targets this field.
            if (document.querySelector('label[for="' + nextField.id.replace(/"/g, '\\"') + '"]')) return;
            label.setAttribute('for', nextField.id);
        });

        // Faz 3d: icon-only buttons/links get aria-label from their title attribute.
        // Many legacy admin action buttons (view_files action col, etc.) carry only a
        // BI/Material icon inside and rely on `title=""` for the affordance label.
        var iconOnlyCandidates = root.querySelectorAll(
            'button[title]:not([aria-label]), a[title]:not([aria-label])'
        );
        iconOnlyCandidates.forEach(function (el) {
            var visibleText = (el.textContent || '').replace(/\s+/g, '').length;
            if (visibleText > 0) return; // already has visible text
            var t = el.getAttribute('title');
            if (t && t.trim().length) el.setAttribute('aria-label', t.trim());
        });

        // Required marker on associated label
        // aria-required is for a box a form can hide: the server refuses it
        // blank, and a hidden required box would hold back the whole form.
        var requiredFields = root.querySelectorAll(
            'input[required], select[required], textarea[required], '
            + 'input[aria-required="true"], select[aria-required="true"], textarea[aria-required="true"]'
        );
        requiredFields.forEach(function (field) {
            // A radio's label names one option, not the question: a marker
            // there put a "*" in every option of a segmented scale.
            if (field.type === 'hidden' || field.type === 'submit' || field.type === 'radio') return;
            var label = null;
            if (field.id) label = document.querySelector('label[for="' + field.id.replace(/"/g, '\\"') + '"]');
            if (!label) {
                var p = field.parentElement;
                while (p && p.tagName !== 'LABEL' && p !== document.body) p = p.parentElement;
                if (p && p.tagName === 'LABEL') label = p;
            }
            // A label whose text already starts with "*" carries its own
            // marker: a second one would read "*Name *".
            if (label && !label.querySelector('.pg-required-marker') && !/^\s*\*/.test(label.textContent)) {
                var span = document.createElement('span');
                span.className = 'pg-required-marker fg-danger ms-1';
                span.setAttribute('aria-hidden', 'true');
                span.textContent = '*';
                label.appendChild(span);
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            pgInjectAriaAndRequiredMarkers();
            pgBindFieldHelp();
        });
    } else {
        pgInjectAriaAndRequiredMarkers();
        pgBindFieldHelp();
    }

    // Scripts mark fields after the page is drawn (a product code already in
    // use, a blank SKU on save, a quick-account field the server refused) and
    // clear them again, mostly by the class alone: the observer keeps
    // aria-invalid and the message link in step with it, whoever changes it.
    if (window.MutationObserver) {
        new MutationObserver(function (records) {
            records.forEach(function (record) {
                var el = record.target;

                if (!pgIsControl(el)) return;

                var was = /(^|\s)is-invalid(\s|$)/.test(record.oldValue || '');

                if (was !== el.classList.contains('is-invalid')) pgFieldAria(el);
            });
        }).observe(document.documentElement, { subtree: true, attributes: true, attributeFilter: ['class'], attributeOldValue: true });
    }

    // Expose for callers that render forms after initial load.
    window.pgInjectAriaAndRequiredMarkers = pgInjectAriaAndRequiredMarkers;
    window.pgFieldInvalid = pgFieldInvalid;
    window.pgBindFieldHelp = pgBindFieldHelp;
})(window);

/* ── User permission rows (add_user.php, edit_user.php) ────────────────────
   The rights groups are rows with a summary and an offcanvas panel; the panel
   holds the checkboxes that used to sit in the page. This keeps the two in
   step: the numbers on a row are counted from the boxes in its panel, never
   stored anywhere, so they cannot drift from what will be posted.

   Two kinds of gate. A group that owns a column (manage_calendars,
   manage_visitors, manage_ecommerce) posts its gate and the selections are left
   alone when it is switched off - the column already denies the right, and
   wiping the choices would lose them on the next save. A group that owns no
   column (folders, shared content, ads, private access) has nothing to post, so
   its gate means "there is a selection here": switching it off clears the
   panel, switching it back on puts back exactly what was cleared. Nothing is
   written until the form is saved either way. */
function initUserPermissionRows() {

    var block = document.getElementById('pg_permissions');

    if (!block) {
        return;
    }

    var rows = Array.prototype.slice.call(block.querySelectorAll('.pg-perm'));

    function panelOf(id) {
        return document.getElementById('pgperm_panel_' + id);
    }

    function boxesIn(scope, id) {
        var panel = panelOf(id);
        if (!panel) {
            return [];
        }
        var host = panel.querySelector('[data-pg-count="' + scope + '"]');
        return host ? Array.prototype.slice.call(host.querySelectorAll('input.multiselect-checkbox')) : [];
    }

    // Every checkbox in this group's panel, whichever list it belongs to.
    function allBoxes(id) {
        var panel = panelOf(id);
        return panel ? Array.prototype.slice.call(panel.querySelectorAll('input.multiselect-checkbox')) : [];
    }

    function countChecked(list) {
        var n = 0;
        for (var i = 0; i < list.length; i++) {
            if (list[i].checked && !list[i].disabled) {
                n++;
            }
        }
        return n;
    }

    function refreshRow(row) {

        var id    = row.getAttribute('data-pg-perm');
        var pills = Array.prototype.slice.call(row.querySelectorAll('.pg-perm-pill'));
        var parts = [];
        var total = 0;

        pills.forEach(function (pill) {

            var scope = pill.getAttribute('data-pg-count-for');
            var n     = countChecked(boxesIn(scope, id));
            var unit  = (n === 1) ? pill.getAttribute('data-pg-unit-one') : pill.getAttribute('data-pg-unit-many');

            total += n;

            if (n > 0) {
                pill.textContent = n + ' ' + unit;
                parts.push(pill.textContent);
            } else {
                pill.textContent = '';
            }
        });

        // The panel repeats the same numbers in its footer, so an operator deep
        // in a folder tree can see what they have without closing it.
        var footer = document.querySelector('[data-pg-panel-count="' + id + '"]');
        if (footer) {
            footer.textContent = parts.length ? parts.join(' · ') : (block.getAttribute('data-pg-empty') || '');
        }

        // A row with counters and nothing counted says so where the numbers go.
        var summary = row.querySelector('.pg-perm-summary');
        if (summary && pills.length) {
            var none = summary.querySelector('.pg-perm-none');
            if (total === 0 && !none) {
                none = document.createElement('span');
                none.className = 'pg-perm-none';
                none.textContent = block.getAttribute('data-pg-empty') || '';
                summary.appendChild(none);
            } else if (total > 0 && none) {
                none.parentNode.removeChild(none);
            }
        }

        return total;
    }

    function refreshTally() {

        // The tally lives in the card header, which is outside the rows box.
        var target = document.querySelector('[data-pg-tally]');
        if (!target) {
            return;
        }

        var on = 0;
        rows.forEach(function (row) {
            var gate = row.querySelector('.pg-perm-gate');
            if (gate && gate.checked) {
                on++;
            }
        });

        // The sentence comes from lang() with its placeholders left in, so the
        // word order stays the translator's.
        target.textContent = String(target.getAttribute('data-pg-tally'))
            .replace('{n}', on)
            .replace('{m}', rows.length);
    }

    // What a column-less gate switches: the fields it names, or the checkboxes
    // of the scope it names, or - when it names neither - everything in its
    // panel. Named rather than inferred because a group can carry a counter
    // that is not what grants the access: page types are counted on the content
    // row, but the folder list is the access.
    function gateTargets(row) {

        var gate   = row.querySelector('.pg-perm-gate');
        var id     = row.getAttribute('data-pg-perm');
        var panel  = panelOf(id);
        var fields = gate ? gate.getAttribute('data-pg-gate-fields') : null;

        if (fields && panel) {
            return fields.split(',').map(function (name) {
                return panel.querySelector('#' + name.trim());
            }).filter(function (el) {
                return !!el;
            });
        }

        var scope = gate ? gate.getAttribute('data-pg-gate-scope') : null;

        return scope ? boxesIn(scope, id) : allBoxes(id);
    }

    function applyGate(row, opening) {

        var gate = row.querySelector('.pg-perm-gate');
        if (!gate) {
            return;
        }

        var id = row.getAttribute('data-pg-perm');

        row.classList.toggle('is-off', !gate.checked);

        // Only a gate with no column of its own touches what is inside.
        if (gate.hasAttribute('data-pg-gate-ui')) {

            var targets = gateTargets(row);

            if (!gate.checked) {

                row.pgCleared = targets.filter(function (box) {
                    return box.checked && !box.disabled;
                });

                row.pgCleared.forEach(function (box) {
                    box.checked = false;
                    box.dispatchEvent(new Event('change', { bubbles: true }));
                });

            } else if (row.pgCleared && row.pgCleared.length) {

                row.pgCleared.forEach(function (box) {
                    box.checked = true;
                    box.dispatchEvent(new Event('change', { bubbles: true }));
                });
                row.pgCleared = null;

            } else if (opening) {

                // Switched on with nothing behind it. A gate over a pair of
                // fields turns the first one on, because an empty panel would
                // grant nothing and the switch would spring back; a gate over a
                // list opens the panel so the operator can pick.
                if (gate.getAttribute('data-pg-gate-fields')) {

                    if (countChecked(targets) === 0 && targets.length) {
                        targets[0].checked = true;
                        targets[0].dispatchEvent(new Event('change', { bubbles: true }));
                    }

                } else if (countChecked(targets) === 0) {

                    var panel = panelOf(id);
                    if (panel && window.pgUI) {
                        pgUI.drawer.show(panel);
                    }
                }
            }
        }

        refreshRow(row);
        refreshTally();
    }

    // The chat launcher is fixed at z-index 1080, above Bootstrap's offcanvas
    // (1045), so it sits on top of the panel's footer buttons. Marking the body
    // while a panel is open lets the stylesheet take it out of the way; raising
    // the panel instead would leave the launcher floating over the backdrop.
    document.querySelectorAll('.pg-perm-panel').forEach(function (panel) {
        pgUI.drawer.on(panel, 'show', function () {
            document.body.classList.add('pg-side-panel-open');
        });
        pgUI.drawer.on(panel, 'hidden', function () {
            document.body.classList.remove('pg-side-panel-open');
        });
    });

    function syncGate(row, gate) {

        var wanted = (countChecked(gateTargets(row)) > 0);

        if (gate.checked !== wanted) {
            gate.checked = wanted;
            refreshTally();
        }

        row.classList.toggle('is-off', !gate.checked);
    }

    rows.forEach(function (row) {

        var id    = row.getAttribute('data-pg-perm');
        var gate  = row.querySelector('.pg-perm-gate');
        var panel = panelOf(id);

        if (gate) {
            gate.addEventListener('change', function () {
                applyGate(row, gate.checked);
            });

            // The server sets the gate from the counts it knows; this settles
            // any disagreement from what is actually ticked, so the row and its
            // panel start out saying the same thing.
            if (gate.hasAttribute('data-pg-gate-ui')) {
                syncGate(row, gate);
            } else {
                row.classList.toggle('is-off', !gate.checked);
            }
        }

        if (panel) {
            // One listener per panel rather than per checkbox: the folder tree
            // is rebuilt by other code on this screen, and delegation survives
            // that. "Select all" fires change on each box, so this covers it.
            panel.addEventListener('change', function (event) {

                if (!event.target || event.target.type !== 'checkbox') {
                    return;
                }

                refreshRow(row);
                pgSyncAclExpiry(panel);
                pgSyncCheckboxLists(panel);

                // A UI gate follows what it drives: picking the first folder
                // turns the group on, clearing the last one turns it off.
                if (gate && gate.hasAttribute('data-pg-gate-ui')) {
                    syncGate(row, gate);
                }
            });
        }

        refreshRow(row);

        if (panel) {
            pgSyncAclExpiry(panel);
            pgSyncCheckboxLists(panel);

            // The two buttons inside an expiry box. Delegated because the
            // folder tree is rendered by PHP and never rebuilt here, but the
            // boxes come and go with the class that opens them.
            panel.addEventListener('click', function (event) {

                var add = event.target.closest ? event.target.closest('.pg-acl-expiry-add') : null;

                if (add) {
                    event.preventDefault();
                    pgOpenAclExpiry(add.closest('.pg-acl-expiry'), true);
                    return;
                }

                var clear = event.target.closest ? event.target.closest('.pg-acl-expiry-clear') : null;

                if (clear) {
                    event.preventDefault();
                    pgCloseAclExpiry(clear.closest('.pg-acl-expiry'));
                }
            });
        }
    });

    refreshTally();

    // The role picker decides whether these rows are shown at all. A disabled
    // picker posts through a hidden field, so both are consulted.
    var role = document.querySelector('.pg-roles input[name="role"]:checked')
        || document.querySelector('input[type="hidden"][name="role"]');

    if (role) {
        pgUserPermissionRole(role.value);
    }
}

/* Role decides whether the rows are shown at all: every role above "user"
   carries all rights, so the block is replaced by a notice naming them. The
   old markup (still used by import_users.php) is handled in change_user_role
   below; this is only the new one. */
function pgUserPermissionRole(role) {

    var block  = document.getElementById('pg_permissions_block');
    var notice = document.getElementById('pg_permissions_everything');

    if (!block || !notice) {
        return false;
    }

    var limited = (String(role) === '3');

    block.classList.toggle('d-none', !limited);
    notice.classList.toggle('d-none', limited);

    pgUserRightsSummary();

    // A designer and a manager carry every right in the areas listed; an
    // administrator every right (pg_user_permission_everything_title()).
    var title = notice.querySelector('[data-pg-title-all]');

    if (title) {
        var areas = (String(role) === '1') || (String(role) === '2');
        title.textContent = title.getAttribute(areas ? 'data-pg-title-areas' : 'data-pg-title-all');
    }

    return true;
}

/* The line under the role cards (pg_user_rights_summary()): what the chosen
   role and rights add up to, in words. A role above "user" says its own
   sentence; a user gets one sentence per switched-on row (data-pg-says), the
   ticked rights inside those rows' panels after "Also:", and "Nothing else".
   Read from the controls each time, so it cannot drift from what is posted. */
function pgUserRightsSummary() {

    var box = document.getElementById('pg_rights_summary');

    if (!box) {
        return;
    }

    var line = box.querySelector('[data-pg-summary-line]');
    var role = document.querySelector('.pg-roles input[name="role"]:checked')
        || document.querySelector('input[type="hidden"][name="role"]');
    var value = role ? String(role.value) : '3';

    if (value !== '3') {
        line.textContent = box.getAttribute('data-pg-role-' + value) || '';
        return;
    }

    var said = [];
    var also = [];

    document.querySelectorAll('#pg_permissions .pg-perm').forEach(function (row) {

        var gate = row.querySelector('.pg-perm-gate');

        if (!gate || !gate.checked) {
            return;
        }

        if (row.getAttribute('data-pg-says')) {
            said.push(row.getAttribute('data-pg-says'));
        }

        // The rights a row's switches add: those behind a gate that is its
        // column (card data, reports, the till) and the pair a contacts gate
        // stands for. The page switches of a folder row only narrow it.
        var panel = document.getElementById('pgperm_panel_' + row.getAttribute('data-pg-perm'));
        var adds  = !gate.hasAttribute('data-pg-gate-ui') || gate.hasAttribute('data-pg-gate-fields');

        if (panel && adds) {
            panel.querySelectorAll('.pg-perm-switch input[type="checkbox"]:checked').forEach(function (input) {
                var label = panel.querySelector('label[for="' + input.id + '"]');
                if (label) {
                    also.push(label.textContent.trim());
                }
            });
        }
    });

    if (!said.length) {
        line.textContent = box.getAttribute('data-pg-none') || '';
        return;
    }

    if (also.length) {
        said.push(String(box.getAttribute('data-pg-also')).replace('{list}', function () { return also.join(', '); }));
    }

    said.push(box.getAttribute('data-pg-rest') || '');
    line.textContent = said.join(' ');
}

document.addEventListener('change', function (event) {
    var target = event.target;

    if (target && target.closest && target.closest('#pg_permissions, .pg-perm-panel, .pg-roles')) {
        pgUserRightsSummary();
    }
});

// ── Site Settings: the hub ──────────────────────────────────────────────────
//
// The hub is a way in, so the field is the first thing on it and it filters
// what is already on screen rather than submitting anywhere: the answer to
// "where is that setting" is in the tiles and their section chips.
//
// Each tile and each related-screen row carries the words it can be found by in
// data-pgsearch, built on the server from the labels it prints plus the same
// keyword list the command palette uses, so a renamed section stays searchable
// without a second list to keep in step.
function initSettingsHubSearch() {

    var field = document.getElementById('pg_settings_hub_search');

    if (!field) {
        return;
    }

    var empty   = document.querySelector('.pg-hub-empty');
    var counter = document.getElementById('pg_settings_hub_count');
    var heading = document.getElementById('pg_settings_tools_heading');
    var targets = Array.prototype.slice.call(document.querySelectorAll('[data-pgsearch]'));

    function apply() {

        var needle = field.value.trim().toLowerCase();
        var tiles = 0;
        var rows = 0;

        targets.forEach(function (el) {

            var hit = (needle === '') || (el.getAttribute('data-pgsearch').indexOf(needle) !== -1);

            // The card is the grid item and a related-screen row is its own
            // box, so either way what is hidden is the element itself.
            el.classList.toggle('d-none', !hit);

            if (!hit) return;

            if (el.classList.contains('list-group-item')) rows++;
            else tiles++;
        });

        // A group whose every row was filtered out has nothing left to say.
        Array.prototype.slice.call(document.querySelectorAll('#pg_settings_hub_tools .card')).forEach(function (card) {
            card.classList.toggle('d-none', card.querySelectorAll('.list-group-item:not(.d-none)').length === 0);
        });

        // The heading over the related screens goes with them.
        if (heading) {
            heading.classList.toggle('d-none', rows === 0);
        }

        if (empty) {
            empty.classList.toggle('d-none', (tiles + rows) > 0);
        }

        // Said rather than only shown: on a filter that leaves one tile the
        // count is how the operator knows Enter will open the right thing.
        //
        // The wording comes off the element, translated by the server: lang()
        // in the browser only knows the keys the page preloaded, and a count
        // needs both its singular and its plural.
        if (counter) {
            var found = tiles + rows;
            var template = counter.getAttribute(found === 1 ? 'data-pgcount-one' : 'data-pgcount-many') || '%d';

            counter.textContent = (needle === '') ? '' : template.replace('%d', found);
        }
    }

    field.addEventListener('input', apply);

    field.addEventListener('keydown', function (e) {

        // Enter on a search that left one thing standing opens it: the field is
        // being used to get somewhere, not to read a list.
        if (e.key === 'Enter') {

            e.preventDefault();

            var hit = document.querySelector('#pg_settings_hub .pg-tile:not(.d-none) .pg-tile-head')
                   || document.querySelector('#pg_settings_hub_tools .list-group-item:not(.d-none)');

            if (hit) hit.click();
            return;
        }

        if (e.key === 'Escape') {
            field.value = '';
            apply();
        }
    });

    // "/" focuses the field from anywhere on the page, which is the shortcut
    // the hint in the field promises. Not while something else is being typed
    // into, and not when a modifier is held -- that is somebody using the
    // browser, not this page.
    document.addEventListener('keydown', function (e) {

        if (e.key !== '/' || e.ctrlKey || e.metaKey || e.altKey) return;

        var on = document.activeElement;

        if (on && (on.tagName === 'INPUT' || on.tagName === 'TEXTAREA' || on.tagName === 'SELECT' || on.isContentEditable)) {
            return;
        }

        e.preventDefault();
        field.focus();
        field.select();
    });

    initSettingsHubRecent();
}


// The three settings an operator opened last, offered back as chips.
//
// Per-viewer convenience, so it lives in localStorage rather than in the
// database: it is worth nothing to anybody else, and a browser that refuses
// storage (a private window, site data cleared) just shows no chips. Every
// read and write is guarded for that reason.
function initSettingsHubRecent() {

    var KEY = 'pg_settings_recent';
    var MAX = 4;
    var box = document.getElementById('pg_settings_recent');

    function read() {
        try {
            var raw = window.localStorage.getItem(KEY);
            var list = raw ? JSON.parse(raw) : [];
            return Array.isArray(list) ? list : [];
        } catch (err) {
            return [];
        }
    }

    function write(list) {
        try {
            window.localStorage.setItem(KEY, JSON.stringify(list));
        } catch (err) {
            /* storage refused; the chips are a convenience, not a feature */
        }
    }

    // Recorded on the way out, on the link itself, so a chip leads exactly
    // where the operator went.
    document.addEventListener('click', function (e) {

        var link = e.target && e.target.closest ? e.target.closest('[data-pgrecent]') : null;

        if (!link) return;

        var entry = { label: link.getAttribute('data-pgrecent'), url: link.getAttribute('href') };

        if (!entry.label || !entry.url) return;

        var list = read().filter(function (item) { return item && item.url !== entry.url; });

        list.unshift(entry);
        write(list.slice(0, MAX));
    });

    if (!box) return;

    var list = read();

    if (!list.length) return;

    list.forEach(function (item) {

        if (!item || !item.label || !item.url) return;

        // Built with the DOM rather than innerHTML: the label came out of
        // storage, and storage is not a place this page can vouch for.
        var chip = document.createElement('a');
        chip.className = 'chip';
        chip.href = item.url;
        chip.textContent = item.label;
        box.appendChild(chip);
    });

    box.classList.remove('d-none');
}


// ── Site Settings: filter the cards of one category ──────────────────────────
//
// Same idea one level down. The cards stay in the DOM either way, because the
// form posts every field on the screen whether it is on show or not -- hiding a
// card must not drop what it holds.
function initSettingsFilter() {

    var field = document.getElementById('pg_settings_filter');

    if (!field) {
        return;
    }

    // A card the server drew hidden (a part the site does not show, kept only
    // so a save still posts its fields) is left out: the filter would clear
    // its d-none on the first pass and show it.
    var cards = Array.prototype.slice.call(document.querySelectorAll('#pg_settings_sections > div')).filter(function (card) {
        return !card.classList.contains('d-none');
    });
    var status = document.getElementById('pg_settings_filter_status');

    // Read once: the text of a card does not change as it is typed over, and
    // reading it per keystroke on the commerce screen is a hundred kilobytes of
    // textContent per character.
    cards.forEach(function (card) {
        card.setAttribute('data-pgtext', window.pgFoldTR((card.textContent || '').replace(/\s+/g, ' ')));
    });

    // Only what a person typed filters. A password manager writes the saved
    // username into this box a moment after the page loads (it sits outside the
    // form, so it has no share of the form's autofill guard) and raises the same
    // trusted input event a keystroke does; acted on, it hid every card whose
    // text lacked the name. A fill lands in a box nobody is in, typing never
    // does, so a value that arrives without focus is wiped instead. The same
    // goes for a value already there when this runs.
    function apply() {

        if (document.activeElement !== field) {
            field.value = '';
        }

        var needle = window.pgFoldTR(field.value.trim());
        var shown = 0;

        cards.forEach(function (card) {
            var hide = (needle !== '') && (card.getAttribute('data-pgtext').indexOf(needle) === -1);

            card.classList.toggle('d-none', hide);

            if (!hide) {
                shown++;
            }
        });

        // How many cards are left is said politely; a word that matches none
        // also says so on screen, where it would otherwise leave a blank page.
        if (status) {
            var text = '';

            if (needle !== '') {
                text = shown
                    ? (status.getAttribute('data-pg-count') || '').replace('{var:1}', shown).replace('{var:2}', cards.length)
                    : (status.getAttribute('data-pg-empty') || '');
            }

            status.classList.toggle('visually-hidden', shown > 0);

            if (status.textContent !== text) {
                status.textContent = text;
            }
        }
    }

    field.addEventListener('input', apply);
    apply();
}


/* ────────────────────────────────────────────────────────────────────────────
   MARKUP THAT ARRIVED AFTER THE PAGE DID

   The handlers in the ready block above bind to the elements that existed when
   the page loaded. Anything fetched later -- a pane of the settings modal --
   has to be given the same treatment, so the parts that can be re-run over a
   scope live in these helpers and both callers use them: the ready block runs
   them over the document, the settings modal over its pane.

   What is NOT here: the code editors, the tag fields and the rest of the controls
   whose init sits in an inline <script> beside the control. jQuery's .html()
   runs the scripts it injects, so those start themselves -- which is why a
   pane is injected with .html() and never with innerHTML.
   ──────────────────────────────────────────────────────────────────────────── */

// Bootstrap binds ONE component instance per element. A dropdown, tab or
// button toggle owns its element's slot; a popover bound to it first takes the
// slot instead, the toggle's own instance is refused ("doesn't allow more than
// one instance per element") and the menu it opens can never be closed by the
// document click handler. Those toggles keep the native title tooltip.
var _pgNoTitlePopover = ':not([data-bs-toggle="menu"]):not([data-bs-toggle="tab"]):not([data-bs-toggle="pill"]):not([data-bs-toggle="button"]):not([data-bs-toggle="tooltip"]):not([data-bs-toggle="popover"])';


/**
 * The software's own tooltips, over one scope. A title alone is text (the
 * panel escapes it once, for the attribute); a title with data-bs-content is
 * a details card whose content is HTML.
 */
function pgBindTitlePopovers(scope) {

    var $scope = $(scope || document);

    // The image editor (.pgie-dialog, .pgie) has no Bootstrap layer: its
    // controls keep their native titles, whenever the editor was opened.
    function outsideEditor() {
        return !this.closest('.pgie-dialog, .pgie');
    }

    $scope.find('[title]:not(.popover-click):not(.no-popover)' + _pgNoTitlePopover).filter(outsideEditor).each(function () {
        pgUI.popover.get(this, {
            trigger: 'hover',
            placement: 'auto',
            html: this.hasAttribute('data-bs-content'),
            container: 'body'
        });
    });

    $scope.find('.popover-click[title]:not(.no-popover)' + _pgNoTitlePopover).filter(outsideEditor).each(function () {
        pgUI.popover.get(this, {
            trigger: 'click',
            placement: 'auto',
            html: this.hasAttribute('data-bs-content'),
            container: 'body'
        });
    });
}


/**
 * A touch screen has no pointer to leave a control with: a hover popover or
 * tooltip a tap opened (a list row's SEO score, a row button's name) stayed
 * over the screen until another one opened. A touch anywhere but on its
 * control or inside it hides it. One whose control was redrawn while it
 * showed (the SEO score once its analysis loads) has no control left to
 * hide it, with a mouse either: its box is removed.
 * A callout a switch folds out (.collapse.popover) is part of the form, not
 * a hint: no control describes it, and it stays.
 */
function pgTouchHidesTitlePopovers(event) {

    var target = event.target;
    var shown = document.querySelectorAll('.popover.show[id]:not(.collapse), .tooltip.show[id]');

    for (var i = 0; i < shown.length; i++) {
        var tip = shown[i];
        var control = document.querySelector('[aria-describedby~="' + tip.id + '"]');

        if (target && (tip.contains(target) || (control && control.contains(target)))) {
            continue;
        }

        if (!control) {
            tip.remove();
            continue;
        }

        if (tip.classList.contains('popover')) {
            pgUI.popover.hide(control);
        } else {
            pgUI.tooltip.hide(control);
        }
    }
}

document.addEventListener('touchstart', pgTouchHidesTitlePopovers, { capture: true, passive: true });


/**
 * A hover popover or tooltip whose control is redrawn or removed while it
 * shows has no control left for the pointer to leave: its box lost its
 * anchor, was placed at the top-left corner of the page and stayed there,
 * over the screen heading, until the next touch. A list row's SEO bar is
 * one: a click on it loads the analysis, whose fresh bar replaces the
 * hovered one. When a removed subtree holds the control of a shown one,
 * the control's instance is disposed, which removes the box with it; a box
 * left without an instance is removed by hand.
 */
function pgDropOrphanedTitlePopovers(records) {

    // Most changes happen while nothing shows: nothing to look at then.
    if (!document.querySelector('.popover.show[id], .tooltip.show[id]')) {
        return;
    }

    for (var r = 0; r < records.length; r++) {
        var removed = records[r].removedNodes;

        for (var n = 0; n < removed.length; n++) {
            var node = removed[n];

            // A node moved elsewhere is still in the page with its control.
            if ((node.nodeType !== 1) || node.isConnected) {
                continue;
            }

            var controls = Array.prototype.slice.call(node.querySelectorAll('[aria-describedby]'));

            if (node.hasAttribute('aria-describedby')) {
                controls.push(node);
            }

            for (var c = 0; c < controls.length; c++) {
                var ids = (controls[c].getAttribute('aria-describedby') || '').split(/\s+/);

                for (var i = 0; i < ids.length; i++) {
                    var tip = ids[i] ? document.getElementById(ids[i]) : null;
                    var kind = !tip ? '' : (tip.classList.contains('popover') ? 'popover' : (tip.classList.contains('tooltip') ? 'tooltip' : ''));

                    if (!kind) {
                        continue;
                    }

                    pgUI[kind].dispose(controls[c]);

                    if (tip.isConnected) {
                        tip.remove();
                    }
                }
            }
        }
    }
}

if (window.MutationObserver && window.pgUI) {
    new MutationObserver(pgDropOrphanedTitlePopovers).observe(document.documentElement, { childList: true, subtree: true });
}


/**
 * Set .show on a switcher's plain .collapse section together with its display.
 *
 * Bootstrap 6 hides `.collapse:not(.show)` with display:none and block-size:0
 * outside any layer, so an inline display alone leaves the section 0 px high.
 * A callout (.collapse.popover) keeps its own .show toggle.
 */
function pgCollapseSwitcherShow(target, shown) {
    $(target).filter('.collapse:not(.popover)').toggleClass('show', !!shown);
}


/**
 * Draw every collapse pair in the state its own control is in.
 *
 * The controls themselves are driven by two delegated listeners in the ready
 * block, so this is only about the first paint.
 */
function pgSyncCollapseSwitchers(scope) {

    var $scope = $(scope || document);

    $scope.find('input.collapse-switcher').each(function () {

        var target = $(this).attr('data-bs-target');
        var returned;

        if ($(target).hasClass('show-reverse')) {
            returned = !this.checked;
        } else {
            returned = this.checked;
        }

        $(target).toggle(returned);
        pgCollapseSwitcherShow(target, returned);

        if ($(target).hasClass('popover')) {
            $(target).toggleClass('show');
        }
    });

    $scope.find('select.collapse-if-selected, input.collapse-if-selected').each(function () {

        var target = $(this).attr('data-bs-target');
        var hide = ($(this).val() === '');

        $(target).each(function () {
            var section = this;

            pgUI.ready(function () {
                pgUI[hide ? 'hide' : 'show']('collapse', section);
            });
        });
    });
}


/**
 * Everything a freshly injected piece of the panel still needs.
 */
// Bootstrap 6 Ranges marked data-pg-range, with the value bubble. The
// attribute is the translated wording with {var:1} for the value
// (lang('{var:1}%'), "%{var:1}" in Turkish); a value without {var:1} is a
// unit appended after the number.
function pgBindRanges(scope) {
    $(scope).find('.form-range[data-pg-range]').each(function () {
        var tpl = this.getAttribute('data-pg-range') || '';
        if (tpl.indexOf('{var:1}') === -1) {
            tpl = '{var:1}' + tpl;
        }
        pgUI.range.bubble(this, function (value) { return tpl.replace('{var:1}', value); });
    });
}

// A text area marked .pg-fit-text opens tall enough for the text it holds,
// up to a third of the window, then scrolls. It only ever grows past the
// height its rows give it, so an empty field or one whose text fits keeps
// its rows, and a height the person dragged it to is never taken back.
// A field in a hidden part has no height to measure: it is fitted when it
// takes the focus, and again as its text grows while typing.
function pgFitTextArea(el) {
    if (!el.value || !el.offsetParent) {
        return;
    }

    var style = window.getComputedStyle(el);
    var frame = (parseFloat(style.borderTopWidth) || 0) + (parseFloat(style.borderBottomWidth) || 0);
    var wanted = el.scrollHeight + frame;
    var now = el.offsetHeight;

    if (wanted <= now) {
        return;
    }

    var cap = Math.round(window.innerHeight / 3);

    if (now >= cap) {
        return;
    }

    el.style.height = Math.min(wanted, cap) + 'px';
}

function pgFitTextAreas(scope) {
    $(scope).find('textarea.pg-fit-text').each(function () {
        pgFitTextArea(this);
    });
}

$(document).on('focus input', 'textarea.pg-fit-text', function () {
    pgFitTextArea(this);
});

// A figure card's value (.pg-figure-value, a report's .pg-report-fig-value)
// wider than its box is drawn smaller until it fits: a total cut off with an
// ellipsis is an amount nobody can read on a phone. A value that fits keeps the
// stylesheet's size, and none goes below FIGURE_LEAST pixels.
var FIGURE_LEAST = 12;

// The size a value takes: `size` where it fits, else as much smaller as its
// `wide` pixels must shrink to stand in `room`, to a tenth of a pixel. Pure.
function pgFigureSize(size, wide, room) {
    if (!(room > 0) || (wide <= room)) {
        return size;
    }

    return Math.min(size, Math.max(FIGURE_LEAST, Math.floor(size * room / wide * 10) / 10));
}

function pgFitFigure(el) {
    // The unit beside the number (a currency sign) has a size of its own.
    var units = $(el).children('small').get();

    $([el].concat(units)).css({ fontSize: '', lineHeight: '' });

    var room = el.getBoundingClientRect().width;
    var text = document.createRange();
    text.selectNodeContents(el);
    var wide = text.getBoundingClientRect().width;

    if (!room || (wide <= room)) {
        return;
    }

    var style = window.getComputedStyle(el);
    var full = parseFloat(style.fontSize);
    // The line keeps its height, so the notes of a row of cards stay level.
    var line = style.lineHeight;
    var unitSizes = units.map(function (unit) {
        return parseFloat(window.getComputedStyle(unit).fontSize);
    });
    var size = full;

    // The letters do not shrink exactly with the size: measured again.
    for (var turn = 0; (turn < 4) && (wide > room) && (size > FIGURE_LEAST); turn++) {
        size = Math.min(pgFigureSize(size, wide, room), Math.max(FIGURE_LEAST, size - 0.1));
        el.style.fontSize = size + 'px';
        units.forEach(function (unit, index) {
            unit.style.fontSize = Math.min(unitSizes[index], Math.max(FIGURE_LEAST - 2, unitSizes[index] * size / full)) + 'px';
        });
        wide = text.getBoundingClientRect().width;
    }

    el.style.lineHeight = line;
    $(units).css('lineHeight', '1');
}

// Fits the figures of a part of the page, now and whenever the box around one
// changes its width: the window, a sheet that opens, the menu that folds. The
// value itself can be only as wide as its text, so its parent is watched.
function pgFitFigures(scope) {
    $(scope).find('.pg-figure-value, .pg-report-fig-value').each(function () {
        var el = this;
        var box = el.parentElement;

        pgFitFigure(el);

        if (el.pgFigureWatched || !box || (typeof window.ResizeObserver !== 'function')) {
            return;
        }

        var last = box.getBoundingClientRect().width;
        el.pgFigureWatched = true;

        new window.ResizeObserver(function () {
            var now = box.getBoundingClientRect().width;

            if (now !== last) {
                last = now;
                pgFitFigure(el);
            }
        }).observe(box);
    });
}

// The panel's letters arrive after the page and are wider or narrower than the
// ones the figures were first measured with.
if (document.fonts && document.fonts.ready) {
    document.fonts.ready.then(function () {
        pgFitFigures(document);
    });
}

function pgInitInjected(scope) {

    var $scope = $(scope);

    if (!$scope.length) {
        return;
    }

    pgBindTitlePopovers($scope);
    pgSyncCollapseSwitchers($scope);
    pgBindRanges($scope);
    pgFitTextAreas($scope);
    pgFitFigures($scope);

    if ($.fn.inputmask) {
        $scope.find('.input-mask-key-code').inputmask(pgLicenseKeyMask());
    }

    // Field help read with its field; before pgFields.init, so a combobox
    // toggle copies the link when it is drawn.
    if (window.pgBindFieldHelp) {
        window.pgBindFieldHelp($scope[0]);
    }

    // Chips, combobox, date and time fields marked with a data-pg-* hook; a
    // card whose library arrives with its markup prints pg_fields_script().
    if (window.pgFields) {
        pgFields.init($scope[0]);
    }

    // Site Settings > Maintenance scan arriving while a scan runs.
    if (window.pgMaintenanceScanResume) {
        window.pgMaintenanceScanResume($scope[0]);
    }
}


/* ────────────────────────────────────────────────────────────────────────────
   WHO WROTE INTO A SETTINGS FIELD
   ────────────────────────────────────────────────────────────────────────────
   The part of the autofill defence the Settings dialog (pgSettingsModal) and a
   settings page (settings_<key>.php, form pg_settings_page_form) share: which
   control a gesture landed on, which fields are held shut until a person
   reaches for them, and whose a change is. Every control of the form counts,
   wherever it is drawn -- a card, a drawer, a sheet -- because both read
   form.elements, which holds a drawer's form= fields too.
   ──────────────────────────────────────────────────────────────────────────── */
var pgSettingsFill = (function () {

    var WINDOW = 1200;  // ms a gesture covers a change it did not land on

    // Input types a fill cannot reach or that a person never types into.
    var UNTYPED = '|checkbox|radio|file|color|range|button|submit|reset|image|hidden|';


    /**
     * The form control a gesture landed on, if it landed on one. A click on a
     * label or on the arrow inside a field is a click on the field.
     */
    function controlOf(target) {

        if (!target || !target.closest) {
            return null;
        }

        var control = target.closest('input, select, textarea');

        if (control) {
            return control;
        }

        var label = target.closest('label');

        return (label && label.control) ? label.control : null;
    }


    /**
     * A field a person types into (and a password manager writes into).
     */
    function textField(control) {

        if (!control || !control.tagName) {
            return false;
        }

        if (control.tagName === 'TEXTAREA') {
            return true;
        }

        return (control.tagName === 'INPUT')
            && (UNTYPED.indexOf('|' + String(control.type || 'text').toLowerCase() + '|') < 0);
    }


    /**
     * Does a gesture that landed here write into other fields? A button, a
     * card, a picker, a select, a box to tick, or no control at all ("Generate",
     * the image picker, a ways card) may; a text field only writes itself.
     * A press or a Tab in a text field is the operator reaching for THAT field:
     * a password manager fills when a field takes the focus, and writes its
     * neighbours in the same moment.
     */
    function writes(landed) {

        return !textField(landed);
    }


    /**
     * Does this key only carry the focus on? A Tab on a button, a link or a
     * box to tick (and the Shift that comes before it) writes nothing, and the field it leads to is where a
     * password manager fills. It neither starts nor ends the time a press or
     * another key on such a widget covers. An open widget may take its choice
     * on Tab, and a Tab with Ctrl, Alt or Meta is somebody's shortcut.
     */
    function passes(event) {

        if ((event.type !== 'keydown') || ((event.key !== 'Tab') && (event.key !== 'Shift')) || event.ctrlKey || event.altKey || event.metaKey
            || !event.target || !event.target.closest) {
            return false;
        }

        var widget = event.target.closest('button, a[href], input[type="checkbox"], input[type="radio"], input[type="button"], input[type="submit"]');

        return !!widget && (widget.getAttribute('role') !== 'combobox') && (widget.getAttribute('aria-expanded') !== 'true');
    }


    /**
     * Whose is a change? The pure rule both guards ask, field by field.
     *
     * @param {Element} control the control whose value changed
     * @param {{age: number, landed: ?Element, writer: boolean, typed: boolean}} hand
     *     age: ms since the last trusted gesture that did not only carry the
     *     focus on, passes() (Infinity for none);
     *     landed: the control the last gesture landed on while it keeps the focus;
     *     writer: whether the gesture of age landed on a widget that writes fields;
     *     typed: a trusted beforeinput (typing, paste, drop, an input method)
     *     reached this control since its value was last held
     * @return {boolean} true: the operator's, adopt it; false: put it back
     */
    function owns(control, hand) {

        if (hand.typed) {
            return true;
        }

        // The control the gesture landed on is the operator's however long
        // they take: a native select browsed for seconds sends nothing between
        // the press that opened it and the change that closes it.
        if (hand.landed && (hand.landed === control)) {
            return true;
        }

        return hand.writer && (hand.age < WINDOW);
    }


    /**
     * Hold a text field shut until somebody reaches for it: autofill and the
     * password managers skip a read-only field. Set from the script and never
     * from the server, so a broken script leaves the field open, not locked.
     * A field the screen itself made read-only keeps it: the mark says who
     * shut it.
     */
    function latch(control) {

        if (!textField(control) || control.readOnly || control.matches(':disabled')) {
            return;
        }

        control.readOnly = true;
        control.setAttribute('data-pgro', '');
    }


    /**
     * And open it, at the first sign of a person.
     */
    function unlatch(target) {

        var control = (target && target.closest) ? target.closest('[data-pgro]') : null;

        if (!control) {
            return;
        }

        control.readOnly = false;
        control.removeAttribute('data-pgro');
    }


    /**
     * A chips box shows the value its hidden input was put back to, or the
     * chip a fill made stands there and is never stored.
     */
    function redraw(control) {

        if (control.pgChipsBox && window.pgFields) {
            window.pgFields.refresh(control);
        }
    }


    /**
     * The name the operator reads beside a control, for the notice that names
     * what was put back.
     */
    function label(control) {

        var text = '';

        if (control.labels && control.labels.length) {
            text = control.labels[0].textContent;
        }

        text = String(text || control.getAttribute('aria-label') || control.getAttribute('placeholder') || control.name || '');

        return text.replace(/\s+/g, ' ').replace(/[\s*:]+$/, '').trim();
    }


    /**
     * "Put back: Hostname, Username." from the server's sentence.
     */
    function named(sentence, names) {

        return (sentence && names.length) ? String(sentence).replace('{var:1}', names.join(', ')) : '';
    }


    return {
        WINDOW: WINDOW,
        controlOf: controlOf,
        textField: textField,
        writes: writes,
        passes: passes,
        owns: owns,
        latch: latch,
        unlatch: unlatch,
        redraw: redraw,
        label: label,
        named: named
    };
})();


/* ────────────────────────────────────────────────────────────────────────────
   THE SETTINGS MODAL

   Site Settings is not a page any more. The gear in the header opens it over
   whatever screen the operator is on, each category's cards arrive from
   settings_pane.php, and saving stays inside the dialog: a setting is nearly
   always something wanted in the middle of another job, and going to a page
   for it means losing the job.

   Openable from anywhere in the panel:

       window.pgOpenSettings()                          the pane last used
       window.pgOpenSettings('security')                a category
       window.pgOpenSettings('firewall', 'pgset-waf')   and a card in it

   In markup the address is the hook, so a breadcrumb, a toolbar button and a
   dashboard widget open it with the link they already had:

       <a href="settings_firewall.php#pgset-waf">...</a>
       <a href="#settings">...</a>                  the category last used
       <a href="#settings/firewall/pgset-waf">...</a>

   The href stays a real address on purpose: it is what the link does on a
   screen where this dialog is not printed, on a middle click and in a new tab.
   A control with no address of its own says the same thing with
   data-pg-settings / data-pg-settings-section instead.
   ──────────────────────────────────────────────────────────────────────────── */
var pgSettingsModal = (function () {

    var STORE = 'pg_settings_last_pane';
    var KEPT = 'pg_settings_kept';   // what a lead to Connections kept (sessionStorage)

    var el = null;              // the dialog
    var modal = null;           // its bootstrap instance
    var form = null;            // the pane's form, which is also its scroller
    var endpoint = '';
    var anchors = {};
    var moved = {};             // old category key => 'category|tab section'
    var away = {};              // old card anchor => its page of Connections
    var helps = {};             // category => its section of the documentation

    var pane = '';              // the category on screen
    var dirty = false;
    var baseline = '';          // the whole pane, as it arrived
    var arrived = null;         // the answer it was drawn from
    var opened = [];            // and its fields once its scripts had run
    var held = null;            // the same, control by control
    var heldSet = null;         // and the membership question, asked often
    var gesture = 0;            // when a person last did something in here
    var gestureControl = null;  // and which control they did it to
    var gestureLeft = null;     // the control a press just moved on from, until it loses the focus
    var gestureKey = false;     // and whether it was a key rather than a press
    var gestureWriter = false;  // and whether it landed on a widget that writes fields
    var gestureWrote = 0;       // when, a key that only carries the focus on left out
    var typed = new Set();      // controls a trusted beforeinput reached (typing, paste)
    var filled = [];            // the names of the fields put back on this pane
    var touched = false;        // and whether that ever changed anything
    var warned = false;         // a fill has been reported on this pane
    var reviewing = 0;

    // The card button that started the save, remembered from its click because
    // nothing else carries it that far.
    var pressed = null;          // the pending comparison
    var patrolling = 0;         // the timer that watches for silent writes
    var busy = 0;               // requests in flight
    var seq = 0;                // the pane request that is allowed to paint
    var leaving = false;        // a close the operator has already agreed to
    var parted = 0;             // when a link that leaves the page was let through
    var answered = null;        // the link pressed again after the leave question
    var pending = '';           // a card to scroll to once the pane is in
    var address = null;         // the page's own fragment while the dialog holds the address

    function byId(id) { return document.getElementById(id); }

    function working() { return busy > 0; }

    // For the page's leave question (assets/js/pg_form_keeper.js).
    // Not on the way out through a link that was asked about here, or whose
    // fields are kept: the browser would ask a second time. For a moment
    // only, as the link may have turned out to be a download.
    function unsaved() { return dirty && ((Date.now() - parted) > 5000); }

    // .dialog.pg-sm -- the box the sidebar, the pane and the drawer
    // state all live on: the <dialog> itself. querySelector() looks at
    // descendants only, so asking the dialog for .pg-sm found nothing.
    function shell() { return el; }

    // Every word the operator reads comes from the server, on the dialog.
    function say(name) { return el ? (el.getAttribute('data-pg' + name) || '') : ''; }


    function ready() {

        el = byId('pg_settings_modal');

        if (!el) {
            return false;
        }

        if (modal) {
            return true;
        }

        form = byId('pg_settings_modal_form');
        endpoint = el.getAttribute('data-pgurl') || '';

        try {
            anchors = JSON.parse(el.getAttribute('data-pganchors') || '{}');
        } catch (error) {
            anchors = {};
        }

        try {
            moved = JSON.parse(el.getAttribute('data-pgmoved') || '{}');
        } catch (error) {
            moved = {};
        }

        try {
            away = JSON.parse(el.getAttribute('data-pgaway') || '{}');
        } catch (error) {
            away = {};
        }

        try {
            helps = JSON.parse(el.getAttribute('data-pghelp') || '{}');
        } catch (error) {
            helps = {};
        }

        modal = pgUI.dialog.get(el);

        wire();

        return true;
    }


    /**
     * The input masks of a pane's boxes. The library binds what a page or an
     * answer of HTML brings; a pane arrives inside JSON, so its number and
     * e-mail boxes are given theirs here, by the same call
     * (bindings/inputmask.binding.js).
     */
    function maskBoxes($scope) {

        if (!window.Inputmask) {
            return;
        }

        $scope.find('[data-inputmask], [data-inputmask-mask], [data-inputmask-alias], [data-inputmask-regex]').each(function () {
            if (this.inputmask === undefined) {
                window.Inputmask().mask(this);
            }
        });
    }


    /**
     * The option list, on a phone.
     *
     * Below 576px there is no room for the list and a settings form side by
     * side, so the list slides in over the pane. It is the same list in the
     * same place; only its width is borrowed.
     */
    function drawer(open) {

        var box = shell();

        if (!box) {
            return;
        }

        box.classList.toggle('is-nav-open', !!open);

        var button = byId('pg_settings_modal_menu');

        if (button) {
            button.setAttribute('aria-expanded', open ? 'true' : 'false');
        }

        if (open) {

            var row = el.querySelector('.pg-sm-link.is-active') || el.querySelector('.pg-sm-link[data-pane]');

            if (row) {
                row.focus({ preventScroll: true });
            }
        } else if (button && window.matchMedia && window.matchMedia('(max-width: 575.98px)').matches) {

            // The shut list turns visibility:hidden, which would drop the
            // focus of a row inside it; at wider widths the list stays in
            // view and the chosen row keeps the focus.
            var side = byId('pg_settings_modal_side');

            if (side && side.contains(document.activeElement)) {
                button.focus({ preventScroll: true });
            }
        }
    }


    function drawerOpen() {

        var box = shell();

        return !!box && box.classList.contains('is-nav-open');
    }


    /**
     * A card's drawer.
     *
     * A card that needs more room than a card has (a list of examples, a
     * long form) carries a panel of its own, which slides in from the
     * dialog's right edge over the pane (includes/settings/drawer.php). It
     * is moved into the dialog's own host when the pane arrives, so it is a
     * part of this dialog and never a second layer above it.
     *
     * The pane under it is only covered: its values, its unsaved mark and
     * its scroll stay as they were. While the drawer is open the list and
     * the pane are inert, so Tab stays inside the drawer; Escape and Close
     * shut it and hand the focus back to the button that opened it.
     */
    var opener = null;

    // The drawers a drawer was opened from (a mailbox's drawer under its
    // set-up steps), each with its own opener: closing goes back to them.
    var below = [];


    function cardDrawer() {
        return el ? el.querySelector('#pg_settings_modal_drawers > .pg-sm-drawer.is-open') : null;
    }


    function underCardDrawer(state) {

        state = !!state;

        el.classList.toggle('is-drawer-open', state);

        [byId('pg_settings_modal_side'), byId('pg_settings_modal_scrim'), el.querySelector('.pg-sm-main')].forEach(function (node) {
            if (node) {
                node.toggleAttribute('inert', state);
            }
        });
    }


    function openCardDrawer(target, button) {

        if (!target || !target.parentNode || (target.parentNode.id !== 'pg_settings_modal_drawers')) {
            return;
        }

        var open = cardDrawer();

        if (open && (open !== target)) {
            if (button && open.contains(button)) {
                below.push({ drawer: open, opener: opener });
            } else {
                below = [];
            }

            open.classList.remove('is-open');
        }

        // The phone list and a card's drawer never stand open together.
        drawer(false);

        if (button) {
            button.setAttribute('aria-expanded', 'true');
        }

        opener = button || null;

        target.classList.add('is-open');
        underCardDrawer(true);
        target.focus({ preventScroll: true });

        // For a drawer that draws its content when it opens.
        target.dispatchEvent(new CustomEvent('pg:drawer-open', { bubbles: true }));
    }


    function closeCardDrawer(giveBack) {

        var open = cardDrawer();

        if (open) {
            open.classList.remove('is-open');
        }

        var back = opener;
        var under = (giveBack !== false) ? below.pop() : null;

        // Opened from another drawer: that one comes back, with the focus
        // on the button that opened this one.
        if (under && document.contains(under.drawer)) {
            opener = under.opener;
            under.drawer.classList.add('is-open');

            if (back) {
                back.setAttribute('aria-expanded', 'false');
            }

            (back && under.drawer.contains(back) ? back : under.drawer).focus({ preventScroll: true });
            return;
        }

        below = [];
        underCardDrawer(false);

        opener = null;

        if (back) {
            back.setAttribute('aria-expanded', 'false');
        }

        // Not when the pane is being thrown away: the button goes with it.
        if ((giveBack !== false) && back && document.contains(back)) {
            back.focus({ preventScroll: true });
        }
    }


    function wire() {

        // The chat launcher is fixed at a higher z-index than any modal, so it
        // would sit on top of the save bar. Same class the designer's side
        // panel uses -- one rule for it, not two.
        pgUI.dialog.on(el, 'show', function () {

            document.body.classList.add('pg-side-panel-open');

            window.clearInterval(patrolling);
            patrolling = window.setInterval(patrol, 600);
        });

        pgUI.dialog.on(el, 'hidden', function () {

            document.body.classList.remove('pg-side-panel-open');

            window.clearInterval(patrolling);
            patrolling = 0;

            // The pane stays in the document with its editors in it, hidden.
            // Hidden is exactly the state the refresh addon waits out forever.
            window.pgReleaseEditors(byId('pg_settings_modal'));
            window.pgReleaseFields(byId('pg_settings_modal'));

            clearExtras();
            drawer(false);
            unlocate();
            $('#pg_settings_modal_saved').empty();

            // The next opening asks for the pane again rather than showing
            // values that may have been changed by the work done in between.
            pane = '';
            leaving = false;
            touched = false;
            warned = false;
            filled = [];
            baseline = '';
            held = null;
            heldSet = null;
            setDirty(false);
        });

        // Which card button asked for this save, if it was a card button at
        // all. Delegated because the cards arrive by AJAX. The dialog's own
        // Save is type="button" and never lands here, which is what keeps a
        // plain save plain; Return presses the form's first, nameless submit
        // button (modal.php), which clears it. A click whose default was
        // cancelled -- an inline confirm() answered with Cancel -- submits
        // nothing, so it is not remembered for the next save either.
        // A button in a card's drawer joins the form by its form attribute
        // (the drawer sits outside it) and counts the same.
        $(el).on('click', '#pg_settings_modal_form [type="submit"], #pg_settings_modal_drawers [type="submit"][form="pg_settings_modal_form"]', function (event) {

            pressed = (!event.isDefaultPrevented() && this.name && !this.disabled)
                ? { name: this.name, value: this.value }
                : null;
        });

        // A link that leaves in the same tab. A lead to a service's page of
        // Connections names the drawer it sat in, and what the pane holds
        // unsaved and the drawers open are kept for the trip. Any other one
        // would drop unsaved fields, so it is asked about first, and pressed
        // again after a yes for the handlers that wait for its click. A click
        // that opens another tab leaves this one as it is.
        el.addEventListener('click', function (event) {

            var link = (event.target && event.target.closest) ? event.target.closest('a[href]') : null;

            if (!link || !pane || event.defaultPrevented || (event.button !== 0)
                || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey
                || (link.getAttribute('target') || '') === '_blank') {
                return;
            }

            var open = cardDrawer();
            var lead = window.pgSettingsLead(link.getAttribute('href'), (open && open.contains(link)) ? open.id : '');

            if (link !== answered) {

                // What was typed a moment ago counts too.
                look();

                if (dirty && (lead ? leavesBehind() : drops(link))) {
                    event.preventDefault();
                    event.stopPropagation();

                    askAway().then(function (agreed) {
                        if (agreed) {
                            answered = link;
                            link.click();
                            answered = null;
                        }
                    });

                    return;
                }
            }

            if (lead) {
                link.setAttribute('href', lead.href);

                if (keepForLead(lead)) {
                    parted = Date.now();
                }
            }
        });

        // Closing with unsaved changes is the one thing worth interrupting for.
        pgUI.dialog.on(el, 'hide', function (event) {

            if (!dirty || leaving) {
                return;
            }

            event.preventDefault();

            ask().then(function (agreed) {
                if (agreed) {
                    leaving = true;
                    modal.hide();
                }
            });
        });

        // The sidebar. A category row loads a pane; the rows under them are
        // links and leave, which the arrow on them says.
        $(el).on('click', '.pg-sm-link[data-pane]', function () {
            choose(this.getAttribute('data-pane'));
        });

        $(el).on('click', '#pg_settings_modal_menu', function () {
            drawer(!drawerOpen());
        });

        $(el).on('click', '#pg_settings_modal_scrim', function () {
            drawer(false);
        });

        // On a phone the list is a drawer over the pane: Tab past its last
        // row would land on the covered list button and the fields under the
        // scrim. Focus leaving the list shuts it. A focus with no
        // relatedTarget (a click on a blank spot, a frame) is read on the
        // next turn, once it has settled.
        function sideLostFocus(next) {

            var side = byId('pg_settings_modal_side');

            if (!side || !drawerOpen() || !window.matchMedia || !window.matchMedia('(max-width: 575.98px)').matches) {
                return;
            }

            if (next && (next !== document.body) && !side.contains(next)) {
                drawer(false);
            }
        }

        el.addEventListener('focusout', function (event) {

            var side = byId('pg_settings_modal_side');

            if (!side || !side.contains(event.target)) {
                return;
            }

            if (event.relatedTarget) {
                sideLostFocus(event.relatedTarget);
            } else {
                window.setTimeout(function () {
                    sideLostFocus(document.activeElement);
                }, 0);
            }
        });

        // Escape closes a card's drawer, then the phone list, before it
        // closes the dialog. Bound to the document in the capture phase
        // because Bootstrap's own Escape handler sits on the dialog element
        // and was registered first.
        document.addEventListener('keydown', function (event) {

            if ((event.key !== 'Escape') || !pgUI.dialog.isOpen(el)) {
                return;
            }

            // An Escape meant for another dialog in front of this one (a
            // confirmation, the file picker) is that dialog's.
            var layer = (event.target && event.target.closest) ? event.target.closest('dialog[open]') : null;

            if (layer && (layer !== el)) {
                return;
            }

            if (cardDrawer()) {

                // A native <dialog> closes on Escape as the key's default
                // action, which stopping the event alone does not cancel.
                event.preventDefault();
                event.stopPropagation();
                closeCardDrawer();
                return;
            }

            if (!drawerOpen()) {
                return;
            }

            event.preventDefault();
            event.stopPropagation();
            drawer(false);

        }, true);

        // A card's drawer slides in over the pane. Bootstrap's own data-api
        // would open it in the top layer and hide the settings, and cannot be
        // headed off -- its delegated listeners sit on the document in the
        // capture phase -- so the server hands us the trigger under a name of
        // our own; see pg_settings_own_dialog_triggers().
        $(el).on('click', '#pg_settings_modal_pane [data-pgdrawer="open"], #pg_settings_modal_drawers [data-pgdrawer="open"]', function (event) {

            var target = byId((this.getAttribute('data-bs-target') || '').replace(/^#/, ''));

            if (!target) {
                return;
            }

            event.preventDefault();

            openCardDrawer(target, this);
        });

        $(el).on('click', '[data-pgdrawer-close], #pg_settings_modal_dscrim', function () {
            closeCardDrawer();
        });

        $(el).on('click', '#pg_settings_modal_save', function () {
            save();
        });

        // When a person last did something. Bound to the document and in the
        // capture phase, not to the dialog: the file picker a card opens sits
        // outside it -- a press there is still the operator working on this
        // pane.
        //
        // The time is all that is kept. Which control was pressed says nothing
        // useful: the operator presses "Generate" and the value appears in a
        // field they never touched. review() decides what the change was worth
        // by comparing the pane against what it arrived with.
        //
        // And a gesture asks for a review of its own, because a script that
        // writes into a field raises no event -- without this the generated key
        // would leave Save disabled, and the next review would put it back as
        // though nobody had asked for it.
        //
        // Only a trusted event is a person. A password manager can focus a
        // field and then dispatch a keydown of its own before it writes the
        // saved user name; a script's event carries isTrusted false, and
        // counting it handed the fill the operator's ownership.
        //
        // What changed before the hand moves on is judged by where it was:
        // an input mask (the subscription key) writes the typed characters
        // itself and stops the key, so no beforeinput tells of them, and a
        // box left sooner than review() runs lost its last ones. It also
        // keeps a fill from passing for the next key's or press's work.
        var land = function (control, event) {
            if (control !== gestureControl) {
                patrol();
                gestureLeft = gestureControl;
            }
            gesture = Date.now();
            gestureControl = control;
            gestureKey = (event.type === 'keydown');
            if (!pgSettingsFill.passes(event)) {
                gestureWrote = gesture;
                gestureWriter = pgSettingsFill.writes(control);
            }
        };

        document.addEventListener('pointerdown', function (event) {
            if (!event.isTrusted) {
                return;
            }
            unlatch(event.target);
            land(controlOf(event.target), event);
            review();
        }, true);

        document.addEventListener('keydown', function (event) {
            if (!event.isTrusted) {
                return;
            }
            unlatch(event.target);
            land(controlOf(event.target), event);

            // Enter, Tab and the editor's own keys change a code field with
            // no beforeinput: the key itself marks the pane (review() still
            // asks whether anything changed).
            if (event.isTrusted && inCodeField(event.target)) {
                touched = true;
            }

            review();
        }, true);

        // A button that adds an example line to a text field of the pane
        // (data-pg-add-line, data-pg-add-to: the field's id). A line that
        // stands there already is not added again.
        document.addEventListener('click', function (event) {
            var button = (event.target && event.target.closest) ? event.target.closest('[data-pg-add-line]') : null;
            var field = button ? document.getElementById(button.getAttribute('data-pg-add-to')) : null;

            if (!field) {
                return;
            }

            var line = button.getAttribute('data-pg-add-line');

            if (field.value.split('\n').indexOf(line) < 0) {
                field.value = field.value.replace(/\s+$/, '') + (field.value.trim() ? '\n' : '') + line;
                window.pgSettingsAdopt([field]);
            }

            field.focus();
        });

        // The browser announces a person's own edit of a field -- a key, a
        // paste, a drop, an input method -- with a trusted beforeinput that
        // names its inputType; a fill raises none. That field's next change
        // is the operator's, whatever the clock says.
        document.addEventListener('beforeinput', function (event) {
            var control = event.isTrusted ? controlOf(event.target) : null;

            if (control) {
                typed.add(control);
            }

            // A code field's editor is no control: its edit is the pane's.
            if (event.isTrusted && inCodeField(event.target)) {
                touched = true;
                review();
            }

            // Nor does keep() hold a text area shut as the pane was painted
            // (a folded row, a drawer): a person's edit there is the pane's too.
            if (control && (control.tagName === 'TEXTAREA') && form && (control.form === form) && heldSet && !heldSet.has(control)) {
                touched = true;
            }
        }, true);

        // Reaching a field with the keyboard is reaching for it too, and the
        // release has to happen before the plugins that bind on focus -- the
        // input masks and the time picker -- get a look at it.
        //
        // But a focus is no gesture by itself: element.focus() from a script
        // raises a trusted focusin all the same. The focus is a person's when
        // a trusted key or press came just before it -- Tab moves it on from
        // the field the key landed in; a press lands on the field, on its
        // label, or on a widget of no form control that opens one (a tag
        // field, a select2 box). A focus nobody led leaves the field shut and
        // unclaimed, so sweep() puts back what is written into it.
        document.addEventListener('focusin', function (event) {
            var control = controlOf(event.target);
            var led = ((Date.now() - gesture) < 1200)
                && (gestureKey || !gestureControl || (gestureControl === control));

            // A led focus opens the field; it does not make what lands in it
            // the operator's. A password manager fills the field that takes
            // the focus: a key or a press ON it, or a trusted beforeinput,
            // does that (sweep()).
            if (led) {
                unlatch(event.target);
            }

            // Leaving a control ends the operator's claim on it. The claim
            // exists so that a field being worked in is not overruled while
            // its dropdown is open; once they are somewhere else, that field
            // is as unattended as any other and goes back under guard.
            if (control !== gestureControl) {
                gestureControl = null;
            }
        }, true);

        // Before the next field takes the focus, and before a password
        // manager hears that it did. A mask tidies its box as it is left,
        // after the press that moved on.
        document.addEventListener('focusout', function (event) {
            var control = controlOf(event.target);

            if (control && ((control === gestureControl) || (control === gestureLeft))) {
                patrol(control);
            }

            gestureLeft = null;
        }, true);

        $(el).on('paste drop', function (event) {
            if (!event.originalEvent || !event.originalEvent.isTrusted) {
                return;
            }
            gesture = Date.now();
            gestureControl = controlOf(document.activeElement);
            gestureKey = false;
            gestureWriter = false;
            review();
        });

        // Something in the pane or in a card's drawer changed. Whether that
        // counts is review()'s question; a code field raises input on its
        // textarea the same way.
        $('#pg_settings_modal_pane, #pg_settings_modal_drawers').on('change input', review);

        // A field a refused save marked loses the mark once it is edited.
        $('#pg_settings_modal_pane, #pg_settings_modal_drawers').on('change input', '[data-pg-sm-marked]', function () {
            this.removeAttribute('data-pg-sm-marked');
            window.pgFieldInvalid(this, false);
        });

        // Return in a text field submits a form. There is nowhere for this one
        // to go, so it saves instead. Only a submit carries the card button
        // that started it: the button is taken here and handed over, so a
        // remembered button never rides along with a later Save or Ctrl+S.
        $(form).on('submit', function (event) {
            event.preventDefault();

            var button = pressed;

            pressed = null;
            save(button);
        });

        el.addEventListener('keydown', function (event) {

            if ((event.ctrlKey || event.metaKey) && ((event.key === 's') || (event.key === 'S'))) {
                event.preventDefault();
                save();
            }
        });

        wireSearch();
    }


    /* ── the search box ──────────────────────────────────────────────────── */

    // The index arrives once per page (settings_pane.php?search=1): every
    // card the reader may open, with its keywords and the labels it draws.
    var index = null;           // the rows, once in
    var indexing = null;        // the request on its way
    var seek = null;            // {card, field} of the hit clicked last, for jump()

    // Case and Turkish letters folded, so "ŞİFRE", "sifre" and "şifre" meet.
    function fold(text) {

        text = String(text || '').replace(/İ/g, 'i').replace(/I/g, 'i').replace(/ı/g, 'i').toLowerCase();

        return text.normalize ? text.normalize('NFD').replace(/[̀-ͯ]/g, '') : text;
    }

    // Does any word of the text start with the query?
    function wordStarts(text, q) {

        text = fold(text);

        return (text.indexOf(q) === 0) || (text.indexOf(' ' + q) !== -1) || (text.indexOf('-' + q) !== -1);
    }

    /**
     * How well one row answers the query, best first: 0 its name, 1 a
     * keyword that starts with the query, 2 a field label, 3 a keyword the
     * query starts with ("zaman" for "zaman damgasi sunucu"), 4 every word
     * somewhere, 5 the name of an outside service the place holds; -1 not
     * at all. A keyword that holds only the query's first
     * word ranks under a field label that holds all of it, so typing a
     * setting's full name brings its own card first.
     *
     * fit orders hits of one rank: 1 when the text is the query itself, and
     * for rank 3 the length of the keyword, so the one that covers more of
     * the query comes first. field is the label that matched, shown under
     * the name.
     */
    function score(row, q) {

        var i;
        var keys = row.keys || [];
        var fields = row.fields || [];

        if (wordStarts(row.title, q)) {
            return { rank: 0, field: '', fit: (fold(row.title) === q) ? 1 : 0 };
        }

        var best = null;

        for (i = 0; i < keys.length; i++) {
            var key = fold(keys[i]);

            if (key.indexOf(q) === 0) {
                return { rank: 1, field: '', fit: (key === q) ? 1 : 0 };
            }

            if ((key.length > 2) && (q.indexOf(key) === 0) && ((!best) || (key.length > best.fit))) {
                best = { rank: 3, field: '', fit: key.length };
            }
        }

        var label = null;

        for (i = 0; i < fields.length; i++) {
            var text = fold(fields[i]);

            if (wordStarts(text, q) || ((q.length > 3) && (text.indexOf(q) !== -1))) {

                if (text === q) {
                    return { rank: 2, field: fields[i], fit: 1 };
                }

                if (!label) {
                    label = { rank: 2, field: fields[i], fit: 0 };
                }
            }
        }

        if (label) {
            return label;
        }

        if (best) {
            return best;
        }

        var words = q.split(' ');

        if (words.length > 1) {

            var all = fold([row.title, row.place].concat(keys, fields).join(' '));
            var every = true;

            for (i = 0; i < words.length; i++) {
                if (words[i] && (all.indexOf(words[i]) === -1)) {
                    every = false;
                    break;
                }
            }

            if (every) {
                return { rank: 4, field: '', fit: 0 };
            }
        }

        // Last, the names of the outside services the place holds: they
        // only add hits after every other one, so none they bring pushes
        // an earlier hit out of the list.
        var services = row.services || [];

        for (i = 0; i < services.length; i++) {
            if (wordStarts(services[i], q)) {
                return { rank: 5, field: '', fit: (fold(services[i]) === q) ? 1 : 0 };
            }
        }

        return { rank: -1, field: '', fit: 0 };
    }

    // A label's text as pg_settings_card_labels() keeps it: spaces folded,
    // no trailing colon or star; then case and Turkish letters folded.
    function labelText(text) {

        return fold(String(text || '').replace(/\s+/g, ' ').trim().replace(/[\s:*]+$/, ''));
    }

    // Which of a card's label texts is the field a hit named: its place in
    // the list, -1 for none.
    function labelAt(texts, field) {

        var want = labelText(field);

        if (want === '') {
            return -1;
        }

        for (var i = 0; i < texts.length; i++) {
            if (labelText(texts[i]) === want) {
                return i;
            }
        }

        return -1;
    }

    // The label, legend or heading inside a card that a hit named, or null.
    function fieldIn(card, field) {

        var nodes = card.querySelectorAll('label, legend, h2, h3, h4, h5, h6');
        var at = labelAt(Array.prototype.map.call(nodes, function (node) { return node.textContent; }), field);

        return (at < 0) ? null : nodes[at];
    }

    // What shows the found field: the label, or for a label only a screen
    // reader reads (a code field's), the head of its sub-fold or the field.
    function markOf(spot) {

        if (!spot.classList.contains('visually-hidden')) {
            return spot;
        }

        var fold = spot.closest('details');
        var head = fold ? fold.querySelector(':scope > summary') : null;

        if (head) {
            return head;
        }

        return (spot.control && spot.control.getClientRects().length) ? spot.control : spot;
    }

    // The rows that answer the query, best first: by rank, then by fit, then
    // in the order of the list.
    function rankHits(rows, q) {

        var found = [];

        rows.forEach(function (row, order) {
            var s = score(row, q);

            if (s.rank >= 0) {
                found.push({ row: row, rank: s.rank, field: s.field, fit: s.fit, order: order });
            }
        });

        found.sort(function (a, b) { return (a.rank - b.rank) || (b.fit - a.fit) || (a.order - b.order); });

        return found;
    }

    function escapeText(text) {

        return String(text).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    // The list of hits in place of the category list; an empty query brings
    // the list back.
    function showHits(query) {

        var hits = byId('pg_settings_modal_hits');
        var nav = byId('pg_settings_modal_nav');
        var q = fold(query).replace(/\s+/g, ' ').trim();

        if (!hits || !nav) {
            return;
        }

        if (q.length < 2) {
            hits.hidden = true;
            hits.innerHTML = '';
            nav.hidden = false;
            return;
        }

        nav.hidden = true;
        hits.hidden = false;

        if (!index) {
            hits.innerHTML = '<p class="pg-sm-hits-empty">' + escapeText(say('searching')) + '</p>';
            return;
        }

        var found = rankHits(index, q);

        if (!found.length) {
            hits.innerHTML = '<p class="pg-sm-hits-empty">' + escapeText(say('nohits')) + '</p>';
            return;
        }

        hits.innerHTML = found.slice(0, 30).map(function (hit) {

            var where = [hit.row.place, hit.field].filter(Boolean).join(' › ');
            var text = '<span class="pg-sm-hit-text"><span>' + escapeText(hit.row.title) + '</span>'
                + (where ? '<small>' + escapeText(where) + '</small>' : '') + '</span>';

            // A system tool is a screen of its own: its hit is a link that
            // leaves the dialog, like the System tools row it stands for.
            if (hit.row.url) {
                return '<a class="pg-sm-link pg-sm-away pg-sm-hit" href="' + escapeText(hit.row.url) + '"'
                    + (hit.row.target ? ' target="' + escapeText(hit.row.target) + '" rel="noopener"' : '') + '>'
                    + '<i class="bi ' + escapeText(hit.row.icon || 'bi-tools') + '" aria-hidden="true"></i>'
                    + text + '<i class="bi bi-chevron-right pg-sm-out" aria-hidden="true"></i></a>';
            }

            return '<button type="button" class="pg-sm-link pg-sm-hit"'
                + ' data-hit-pane="' + escapeText(hit.row.pane) + '" data-hit-card="' + escapeText(hit.row.card) + '"'
                + (hit.field ? ' data-hit-field="' + escapeText(hit.field) + '"' : '') + '>'
                + '<i class="bi ' + (hit.row.card ? 'bi-card-heading' : 'bi-folder2') + '" aria-hidden="true"></i>'
                + text + '</button>';
        }).join('');
    }

    // Asked for on the box's first use, so a dialog nobody searches in costs
    // nothing. A failed request is asked again on the next keystroke.
    function loadIndex() {

        if (index || indexing) {
            return;
        }

        indexing = $.ajax({ url: endpoint, data: { search: 1 }, dataType: 'json' })
            .done(function (response) {
                if (response && $.isArray(response.index)) {
                    index = response.index;
                }
            })
            .always(function () {
                indexing = null;
                var box = byId('pg_settings_modal_search');

                if (box && index) {
                    showHits(box.value);
                } else if (!index) {
                    var hits = byId('pg_settings_modal_hits');

                    if (hits && !hits.hidden) {
                        hits.innerHTML = '<p class="pg-sm-hits-empty">' + escapeText(say('failed')) + '</p>';
                    }
                }
            });
    }

    function wireSearch() {

        var box = byId('pg_settings_modal_search');

        if (!box) {
            return;
        }

        box.addEventListener('focus', loadIndex);

        box.addEventListener('input', function () {
            loadIndex();
            showHits(box.value);
        });

        box.addEventListener('keydown', function (event) {

            // Escape empties the box first; the next one closes as before.
            if ((event.key === 'Escape') && (box.value !== '')) {
                event.preventDefault();
                event.stopPropagation();
                box.value = '';
                showHits('');
                return;
            }

            // Down or Return goes to the first hit.
            if ((event.key === 'ArrowDown') || (event.key === 'Enter')) {
                var first = el.querySelector('#pg_settings_modal_hits .pg-sm-hit');

                if (first) {
                    event.preventDefault();

                    if (event.key === 'Enter') {
                        first.click();
                    } else {
                        first.focus();
                    }
                }
            }
        });

        // Up and down move between the hits, as in a menu.
        $(el).on('keydown', '.pg-sm-hit', function (event) {

            var next = null;

            if (event.key === 'ArrowDown') {
                next = this.nextElementSibling;
            } else if (event.key === 'ArrowUp') {
                next = this.previousElementSibling || box;
            }

            if (next) {
                event.preventDefault();
                next.focus();
            }
        });

        // A hit opens its category and scrolls to its card, as a
        // #settings/<category>/<card> link does; the hits stay up, so the
        // next one is a click away. A tool's hit is a plain link and is
        // followed as one.
        // A hit found by a field's label brings that field into view.
        $(el).on('click', 'button.pg-sm-hit', function () {
            var card = this.getAttribute('data-hit-card') || '';

            seek = card ? { card: card, field: this.getAttribute('data-hit-field') || '' } : null;
            drawer(false);
            open(this.getAttribute('data-hit-pane'), card);
        });
    }


    /**
     * The unsaved-changes question, asked the way the software asks questions.
     * Switching to another category keeps the window open, so it is asked in
     * its own words there instead of the closing ones.
     *
     * @param {boolean} [switching] true when another category is about to load
     * @param {boolean} [parting] true when another screen is
     */
    function ask(switching, parting) {

        var message = say(parting ? 'part' : (switching ? 'switch' : 'leave'));

        if (typeof window.pgConfirm === 'function') {

            return window.pgConfirm({
                title: say('leavetitle'),
                message: message,
                confirmText: say(parting ? 'partdiscard' : (switching ? 'switchdiscard' : 'discard')),
                cancelText: say('stay'),
                variant: 'warning'
            });
        }

        return Promise.resolve(window.confirm(message));
    }


    /**
     * The same question before a link takes the page to another screen. A yes
     * also answers the browser's own question (unsaved()).
     */
    function askAway() {

        return ask(false, true).then(function (agreed) {

            if (agreed) {
                parted = Date.now();
            }

            return agreed;
        });
    }


    /**
     * Would this link drop what the pane holds? Not one the dialog answers
     * itself, which asks in choose(), and not a file. The Ecommerce pane sends
     * its own leads to a new address even from the page they lead to.
     */
    function drops(link) {

        if (link.hasAttribute('download') || asked(link)) {
            return false;
        }

        return link.hasAttribute('data-pg-commerce-lead')
            || window.pgSettingsLinkLeaves(link.getAttribute('href'), window.location.href);
    }


    function setDirty(state) {

        dirty = !!state;

        var button = byId('pg_settings_modal_save');

        if (button) {
            button.disabled = !dirty || working();
        }
    }


    /**
     * The pane's whole value as one string. A code field writes every edit
     * into its textarea, so the form holds it.
     */
    function snapshot() {

        if (!form) {
            return '';
        }

        return $(form).serialize();
    }


    /**
     * One control's value, whatever kind of control it is.
     */
    function valueOf(control) {

        if ((control.type === 'checkbox') || (control.type === 'radio')) {
            return control.checked ? '1' : '';
        }

        return String(control.value);
    }


    /**
     * The pane control by control, so a single field can be put back.
     *
     * Only what a fill can reach: a control that is not on screen cannot be
     * filled by anything but us. That leaves out the tokens, the tag fields'
     * hidden inputs and the textarea a code editor writes into -- all three are
     * written by this software after the reading below, and putting them back
     * would be fighting ourselves.
     */
    /**
     * The form control a gesture landed on, if it landed on one. A click on a
     * label or on the arrow inside a field is a click on the field.
     */
    function controlOf(target) {

        return pgSettingsFill.controlOf(target);
    }


    function hold() {

        held = [];
        heldSet = new Set();

        if (!form) {
            return;
        }

        controls().forEach(keep);
    }


    /**
     * Values the pane's own script wrote with nobody's hand on the page --
     * Add a mailbox's sheet filling what its test found, after the save's
     * answer -- are the pane's, not a fill: they are kept and count as a
     * change the operator has not saved yet. Without this sweep() put them
     * back and the sheet's Details came up empty in the dialog.
     */
    window.pgSettingsAdopt = function (list) {

        if (!held) {
            return;
        }

        Array.prototype.forEach.call(list || [], function (control) {
            for (var i = 0; i < held.length; i++) {
                if (held[i][0] === control) {
                    held[i][1] = valueOf(control);
                    touched = true;
                }
            }

            // A control of the pane nothing holds -- the textarea under a
            // code field's editor, which SEO's "Block All Search Engines"
            // writes -- is a change of the pane all the same.
            if (control && (control.form === form)) {
                touched = true;
            }
        });

        review();
    };


    /**
     * Whether an event landed in the editor a code field puts over its
     * hidden textarea (pg_code_editor_attach(), class pg-code-field) inside
     * the pane. The textarea is no control on screen, so the guard holds it
     * not, and a person's edit there must mark the pane touched itself, or
     * Save stays disabled when a code field is the only change.
     */
    function inCodeField(target) {

        return !!(form && target && target.closest && target.closest('.pg-code-field') && form.contains(target));
    }


    /**
     * The form's controls: form.elements, not the form's descendants, as a
     * card's drawer (a target language, a department) sits outside the form
     * and joins its fields to it by their form attribute.
     */
    function controls() {

        return form ? Array.prototype.slice.call(form.elements) : [];
    }


    /**
     * Take one control under watch, at whatever it is showing now.
     *
     * Called again on every review for the controls that come on screen later
     * -- inside a block the operator has since opened.
     *
     * A shut block used to be left out of this on the grounds that nothing
     * could reach it. That is not true of a password manager: it fills by
     * markup and pays no attention to what is on screen, and every credential
     * in the settings sits inside a block that starts shut -- the payment
     * gateways, the couriers, the accounting connections. Filled while shut,
     * the value was then adopted as the one to keep the moment the operator
     * opened the block, and saved from there. (Reported as an e-document
     * provider's user name coming back reading "admin", which is the
     * operator's own panel login: the pair of boxes looked like a login form.)
     *
     * So a shut INPUT or SELECT is watched and latched from the moment the
     * pane arrives, which is the only moment its value is still the server's.
     * A shut TEXTAREA is still left alone: nothing fills one, and the code
     * fields are written into by the editor this software puts over them --
     * watching those would be fighting ourselves.
     *
     * An <output> (a slider's bubble) is in form.elements too. Only a script
     * writes one, and putting it back replaces the elements inside it.
     */
    function keep(control) {

        if (!held || (control.type === 'hidden') || (control.type === 'output') || heldSet.has(control)) {
            return;
        }

        if ((control.offsetParent === null) && (control.tagName === 'TEXTAREA')) {
            return;
        }

        heldSet.add(control);
        held.push([control, valueOf(control)]);

        latch(control);
    }


    /**
     * Hold a text field shut until somebody reaches for it.
     *
     * Autofill and every password manager worth the name skip a read-only
     * field, and there is nothing in the settings that anyone should ever have
     * filled in for them -- no name, no address, no card, no password of the
     * operator's own. This is the half of the defence that stops the value
     * appearing at all; sweep() is the half that catches what gets through.
     *
     * Set from here and never from the server: if this script does not run, the
     * field was never shut and the operator can type in it as always. The other
     * way round -- shut in the markup, opened by script -- would lock the form
     * the day the script breaks.
     *
     * Only the kinds a fill can reach. A checkbox, a radio or a select ignores
     * readonly anyway, and a field the screen itself put in that state keeps
     * it: the mark says who shut it.
     */
    function latch(control) {

        pgSettingsFill.latch(control);
    }


    /**
     * And open it, at the first sign of a person.
     */
    function unlatch(target) {

        pgSettingsFill.unlatch(target);
    }


    /**
     * Is there anything here the operator would mind losing?
     *
     * Two answers have to agree, because one is not enough. A browser's
     * autofill and a password manager both write into the pane shortly after
     * it is painted, and both raise the same TRUSTED input and change events a
     * keystroke raises -- the event cannot say who caused it. Listening to the
     * event alone brought the pane up already unsaved, so choosing another
     * category or closing the dialog asked a question nobody had caused.
     *
     * So the pane is asked instead: has a person touched this dialog, and does
     * it still hold what it arrived with? A fill nobody asked for fails the
     * first; something typed and then taken back fails the second.
     *
     * Debounced because the comparison serialises the whole form, and a code
     * field can hold a lot of text.
     */
    /**
     * Put one control back to the value it is being held at.
     */
    function putBack(entry) {

        if ((entry[0].type === 'checkbox') || (entry[0].type === 'radio')) {
            entry[0].checked = (entry[1] === '1');
        } else {
            entry[0].value = entry[1];
            pgSettingsFill.redraw(entry[0]);
        }
    }


    /**
     * Walk the pane once: adopt what the operator did, put back what they did
     * not.
     *
     * Did a person cause this? Nothing in the change itself says so, but where
     * the last gesture landed and how old it is do: a fill arrives on its own,
     * after the pane was painted or the moment a field takes the focus. A fill
     * the operator asked for -- clicking the manager's own icon inside the
     * field -- lands on that field and counts as theirs, which is right: they
     * asked for it. So do the buttons a card publishes ("Generate", the image
     * picker), which write into a field a moment after the click that ran
     * them.
     *
     * @param {Element} [on] the control judged as the one the hand is on;
     *     none: the one the last gesture landed on
     * @return number how many were put back
     */
    function sweep(on) {

        if (!held) {
            return 0;
        }

        var hand = {
            age: gestureWrote ? (Date.now() - gestureWrote) : Infinity,
            landed: on || gestureControl,
            writer: gestureWriter,
            typed: false
        };
        var putback = 0;

        for (var i = 0; i < held.length; i++) {

            var control = held[i][0];

            if (!control.form || (valueOf(control) === held[i][1])) {
                continue;
            }

            // Whose the change is: pgSettingsFill.owns(). The field a key, a
            // press or a person's own input landed on is theirs however long
            // they take (a native select browsed for seconds sends nothing
            // until it closes). Another field is theirs only while a gesture
            // that writes fields is fresh -- "Generate", a picker, a ways card
            // -- not after a press or a Tab into a text field: a password
            // manager fills the field taking the focus and its neighbours in
            // the same moment (Hostname and Username of the system e-mail
            // drawer read "admin", #13020).
            hand.typed = typed.has(control);

            if (pgSettingsFill.owns(control, hand)) {
                held[i][1] = valueOf(control);
                typed.delete(control);
                touched = true;
                continue;
            }

            // Every time, however many times. Giving up after a few goes was
            // tried and it reads as the fault itself: the operator watches the
            // wrong value settle into the field and stay there. A manager
            // stubborn enough to write it back every second is a manager the
            // operator needs to see being refused.
            held[i][2] = (held[i][2] || 0) + 1;

            putBack(held[i]);
            putback++;

            var name = pgSettingsFill.label(control);

            if (name && (filled.indexOf(name) < 0)) {
                filled.push(name);
                warned = false;
            }
        }

        return putback;
    }


    /**
     * Is there anything here the operator would mind losing?
     *
     * Two answers have to agree, because one is not enough. A browser's
     * autofill and a password manager both write into the pane shortly after
     * it is painted, and both raise the same TRUSTED input and change events a
     * keystroke raises -- the event cannot say who caused it. Listening to the
     * event alone brought the pane up already unsaved, so choosing another
     * category or closing the dialog asked a question nobody had caused.
     *
     * So the pane is asked instead: has a person touched this dialog, and does
     * it still hold what it arrived with? A fill nobody asked for fails the
     * first; something typed and then taken back fails the second.
     *
     * Debounced because the comparison serialises the whole form, and a code
     * field can hold a lot of text.
     */
    function review() {

        window.clearTimeout(reviewing);

        reviewing = window.setTimeout(look, 120);
    }


    function look() {

        window.clearTimeout(reviewing);

        if (!held) {
            return;
        }

        if (sweep() && !warned) {
            warned = true;
            notice(filledSentence(), true);
        }

        controls().forEach(keep);

        setDirty(touched && (snapshot() !== baseline));
    }


    /**
     * Watch the pane on a timer, because the worst offender is silent.
     *
     * Kaspersky's password manager writes the value straight onto the control
     * and raises nothing at all -- no input, no change -- so every listener in
     * here sleeps through it. That was the whole of the reported fault: the
     * support address came back reading "admin" and the dialog never knew.
     *
     * Cheap on purpose: the roll call is a string compare per visible control,
     * and the expensive half (pushing the code fields down and serialising the
     * form) only runs on the tick that actually found something. While the
     * operator is working the timer stands down -- their own events are already
     * driving review().
     */
    /**
     * The notice of a fill put back, naming the fields: "… so it has been put
     * back. Put back: Hostname, Username."
     */
    function filledSentence() {

        var list = pgSettingsFill.named(say('filledlist'), filled);

        return say('filled') + (list ? ' ' + list : '');
    }


    function patrol(on) {

        // Not standing down while a gesture is fresh: a "Generate" that
        // writes a moment after its click raises no event, and only this
        // tick sees it while the gesture still covers it (sweep()).
        if (!held) {
            return;
        }

        if (!sweep(on)) {
            return;
        }

        if (!warned) {
            warned = true;
            notice(filledSentence(), true);
        }

        setDirty(touched && (snapshot() !== baseline));
    }


    /**
     * Let go of what the pane on screen brought with it: its drawer and the
     * hidden forms beside the dialog.
     */
    function clearExtras() {

        // A card's drawer goes with the pane that brought it, and so do its
        // code fields (the cron commands). The focus is not handed back: the
        // button that opened it is on its way out too.
        closeCardDrawer(false);

        window.pgReleaseEditors(byId('pg_settings_modal_drawers'));
        window.pgReleaseFields(byId('pg_settings_modal_drawers'));

        $('#pg_settings_modal_drawers').empty();

        $('#pg_settings_modal_extras').empty();
    }


    function notice(said, bad, caution) {

        var box = byId('pg_settings_modal_notice');

        if (!box) {
            return;
        }

        $(box).empty();

        // What a save module could not do (add_warning()) has its own tone and
        // comes first: a refused authorisation code or a feed that was not
        // built must not read as part of the green "saved".
        if (caution) {
            $(box).append(alertBox(caution, 'theme-warning'));
        }

        if (said) {
            $(box).append(alertBox(said, bad ? 'theme-danger' : 'theme-success'));
        }
    }


    function alertBox(text, tone) {
        return window.pgSettingsAlert(text, tone, say('close'));
    }


    /**
     * Says in the open drawer why its save was refused: the pane's notice lies
     * behind it. '' takes the last refusal away.
     */
    function sayInside(text) {
        window.pgSettingsDrawerSays(cardDrawer(), text, say('close'));
    }


    function words(list) {
        return (list && list.length) ? list.join('\n') : '';
    }


    /**
     * The control a refused save named: by its name, as a list field
     * (name[]), or the first control of a nested list (languages[tr][prefix]
     * for languages). A hidden twin of a checkbox is never the one marked.
     */
    function markable(name) {

        if (!el || !name) {
            return null;
        }

        // The pane, then a card's drawer: a drawer's fields join the form too.
        var esc = (window.CSS && CSS.escape) ? CSS.escape : function (text) { return String(text).replace(/["\\]/g, '\\$&'); };
        var found = el.querySelectorAll(['#pg_settings_modal_pane', '#pg_settings_modal_drawers'].map(function (box) {
            return box + ' [name="' + esc(name) + '"], ' + box + ' [name="' + esc(name + '[]') + '"], ' + box + ' [name^="' + esc(name + '[') + '"]';
        }).join(', '));

        for (var i = 0; i < found.length; i++) {

            if (found[i].type !== 'hidden') {
                return found[i];
            }
        }

        return null;
    }


    /**
     * The id of the card's drawer to show a refused save in: the open one
     * when it holds a field the save named, else the one holding the first
     * such field; null when that field is in the pane or is not found.
     */
    function refusedDrawer(fields) {

        var names = Object.keys(fields || {});
        var open = cardDrawer();

        if (open && names.some(function (name) { return open.contains(markable(name)); })) {
            return open.id;
        }

        for (var i = 0; i < names.length; i++) {

            var control = markable(names[i]);

            if (control) {
                var holder = control.closest('#pg_settings_modal_drawers > .pg-sm-drawer');

                return (holder && holder.id) ? holder.id : null;
            }
        }

        return null;
    }


    /**
     * Takes back the marks of the last refused save.
     */
    function unmark() {

        $('#pg_settings_modal_pane [data-pg-sm-marked], #pg_settings_modal_drawers [data-pg-sm-marked]').each(function () {
            this.removeAttribute('data-pg-sm-marked');
            window.pgFieldInvalid(this, false);
        });
    }


    /**
     * A save the server refused names the fields it marked, each with its
     * sentence. They are marked here with the sentence under them, the notice
     * at the top of the scrolling form comes into view -- the footer Save is
     * pressed from anywhere in the pane -- and the first marked field that
     * can take focus gets it, so the operator lands on what to fix. Focus
     * opens a latched field the way a click does. A save that names the
     * drawer holding a marked field (pg_settings_drawer_refused()) opens it,
     * and its first marked field takes the focus: a shut drawer's field can
     * be neither seen nor fixed.
     *
     * @return {string[]} the names whose sentence is seen in the open drawer
     */
    function refused(fields, drawer) {

        var first = null;
        var seen = [];

        // A save module that names no drawer still has its first refused
        // field shown where it was typed: the drawer holding it opens.
        drawer = drawer || refusedDrawer(fields);

        var holder = drawer ? byId(drawer) : null;

        unmark();

        if (holder && !holder.classList.contains('is-open')) {
            reopen({ drawer: drawer, drawerScroll: 0 });
        }

        Object.keys(fields).forEach(function (name) {

            var control = markable(name);

            if (!control) {
                return;
            }

            control.setAttribute('data-pg-sm-marked', '');
            window.pgFieldInvalid(control, true, fields[name]);

            // A field folded under a heading in the drawer (a language's
            // number and date format) is unfolded.
            if (holder && holder.contains(control)) {
                window.pgSettingsUnfold(control, holder);

                if (window.pgSettingsFieldShown(control)) {
                    seen.push(name);
                }
            }

            if (!first && !control.disabled) {
                // The first marked field's folded row opens, so the field
                // can be seen and take focus.
                window.pgSettingsFoldReveal(control);

                if (control.getClientRects().length) {
                    first = control;
                }
            }
        });

        form.scrollTop = 0;

        var inside = holder ? holder.querySelector('[data-pg-sm-marked]:not(:disabled)') : null;

        // In the drawer, which may still be sliding in: a plain focus would
        // scroll the dialog sideways to reach it, so the drawer's own body is
        // scrolled to the field instead.
        if (inside) {
            inside.focus({ preventScroll: true });
            window.pgSettingsDrawerField(holder, inside);
        } else if (first) {
            first.focus();
        }

        return seen;
    }


    /**
     * What went wrong, in the operator's language where the server said so.
     */
    function complaint(xhr) {

        if (xhr && xhr.responseJSON && xhr.responseJSON.message) {
            return xhr.responseJSON.message;
        }

        return say('failed');
    }


    /**
     * Scroll one card into view inside the pane.
     *
     * By arithmetic on the scroller rather than scrollIntoView(): that also
     * scrolls every ancestor, and the ancestor here is the page behind the
     * dialog.
     */
    function jump(section) {

        if (!section || !form) {
            return;
        }

        // After the frame the pane was injected in: a code field or an image
        // inside a card changes its own height as it starts, and an offset
        // measured before that lands somewhere else.
        window.requestAnimationFrame(function () {

            // An old card id whose card moved inside this pane (Courses and
            // Tickets onto the Modules board) lands where it went.
            var moved = anchors[section] ? String(anchors[section]).split('|') : null;

            if (jumpDrawer(section)) {
                return;
            }

            var card = byId(section) || ((moved && (moved[0] === pane) && moved[1]) ? byId(moved[1]) : null);

            if (!card) {
                return;
            }

            // A card in a folded row is opened first: a folded one has no
            // place to scroll to.
            window.pgSettingsFoldReveal(card);

            // A field named by its own id comes with its label, which stands
            // above it on a phone.
            var head = (card.matches('input, select, textarea') && card.closest('[class*="pg-f-"], [class*="col-"]')) || card;

            form.scrollTop += head.getBoundingClientRect().top - form.getBoundingClientRect().top - 8;

            // A search hit that named a field: the field, out of a shut
            // sub-fold, scrolled to and marked, as a long card would leave
            // it below the pane. A field a switch keeps hidden stays at the
            // card's top.
            var spot = (seek && (seek.card === section) && seek.field) ? fieldIn(card, seek.field) : null;

            seek = null;

            if (spot) {
                window.pgSettingsUnfold(spot, card);

                if (spot.getClientRects().length) {
                    var box = form.getBoundingClientRect();

                    // Moved only when it is not in view below the card's top.
                    if (spot.getBoundingClientRect().bottom > box.bottom - 16) {
                        form.scrollTop += spot.getBoundingClientRect().top - box.top - 48;
                    }

                    var mark = markOf(spot);

                    mark.classList.remove('pg-sm-found');
                    void mark.offsetWidth;
                    mark.classList.add('pg-sm-found');
                    window.setTimeout(function () { mark.classList.remove('pg-sm-found'); }, 2000);
                }
            }
        });
    }


    /**
     * An address that names an agent's drawer opens it: pgset-ws-agent-5, or
     * pgset-ws-agent-0-openai for Add an agent with the provider after the
     * number chosen (assistant_setup.php). A provider the form does not
     * offer leaves the drawer as it is.
     */
    function jumpDrawer(section) {

        var hit = String(section).match(/^(pgset-ws-agent-\d+)(?:-([a-z]+))?$/);
        var sheet = hit ? byId(hit[1]) : null;

        if (!sheet) {
            return false;
        }

        reopen({ drawer: hit[1], drawerScroll: 0 });

        var provider = hit[2] ? sheet.querySelector('select[data-ws-agent-field="provider"]') : null;

        if (provider && provider.querySelector('option[value="' + hit[2] + '"]')) {
            var kind = sheet.querySelector('select[data-ws-agent-field="kind"]');

            if (kind) {
                kind.value = 'model';
            }

            provider.value = hit[2];

            // The address chose these two, not a password manager's fill:
            // sweep() holds them as they are now.
            (held || []).forEach(function (entry) {
                if ((entry[0] === kind) || (entry[0] === provider)) {
                    entry[1] = valueOf(entry[0]);
                }
            });

            [kind, provider].forEach(function (control) {
                if (control) {
                    control.dispatchEvent(new Event('change', { bubbles: true }));
                }
            });
        }

        return true;
    }


    /* ── loading a pane ──────────────────────────────────────────────────── */

    function choose(key) {

        if (!key || (key === pane)) {
            drawer(false);
            return;
        }

        if (!dirty) {
            drawer(false);
            load(key);
            return;
        }

        ask(true).then(function (agreed) {
            if (agreed) {
                drawer(false);
                load(key);
            }
        });
    }


    /**
     * @param {string} key the pane
     * @param {?{scroll: number, drawer: string, drawerScroll: number}} [place]
     *     where the operator was when a save asked for the pane again (send())
     */
    function load(key, place, after) {

        if (window.pgFormKeeper) {
            window.pgFormKeeper.know();
        }

        // Tapping a second category before the first arrives is a normal
        // thing to do on a slow link. Both requests run, but only the newest
        // one is allowed to paint -- otherwise the pane can end up showing a
        // category the sidebar is no longer pointing at.
        var mine = ++seq;
        var later = false;

        // The caller's callback runs once, whether this read painted, failed
        // or lost to a newer one: refresh() hands it a job's answer to write.
        var finish = function () {
            if (typeof after === 'function') {
                var then = after;
                after = null;
                then();
            }
        };

        var settle = function () {
            $(form).removeClass('is-loading');
            $(shell()).removeClass('is-busy');
            setDirty(false);
        };

        busy++;
        touched = false;
        warned = false;
        baseline = '';
        held = null;
        heldSet = null;
        window.clearTimeout(reviewing);
        setDirty(false);
        $(form).addClass('is-loading');
        $(shell()).addClass('is-busy');

        return $.ajax({
            url: endpoint,
            data: { pane: key },
            dataType: 'json'

        }).done(function (response) {

            if (mine !== seq) {
                return;
            }

            if (!response || (response.status !== 'success')) {
                notice((response && response.message) ? response.message : say('failed'), true);
                return;
            }

            // A pane with a code field is painted once the code editor has
            // loaded; the dialog stays busy until then.
            later = window.pgCodeEditorReady(String(response.html || '') + String(response.modals || '') + String(response.scripts || ''), function () {

                if (mine !== seq) {
                    finish();
                    return;
                }

                paint(key, response, place || null);

                if (later) {
                    settle();
                    finish();
                }
            });

        }).fail(function (xhr) {

            if (mine !== seq) {
                return;
            }

            notice(complaint(xhr), true);
            expired(xhr);

        }).always(function () {

            busy--;

            if ((mine === seq) && !later) {
                settle();
            }

            if (!later || (mine !== seq)) {
                finish();
            }
        });
    }


    /**
     * Reads the pane on screen again, kept where the person is (the form's
     * scroll, the open folded rows, an open card drawer), so a row a job has
     * changed shows what the server sees now: the Tools row's CA bundle facts,
     * a Fix that is no longer needed. Only while nothing would be lost: with
     * an unsaved change, a request in flight or the dialog closed it reads
     * nothing and answers false. after() runs either way, once; after a read
     * it is given tell(text), which shows a sentence in the toast under the
     * pane's head (in view at any scroll), for an answer whose line the fresh
     * pane no longer draws.
     */
    function refresh(after) {

        if (!el || !pane || !pgUI.dialog.isOpen(el) || dirty || working()) {
            if (typeof after === 'function') {
                after();
            }

            return false;
        }

        load(pane, spot(null), function () {
            if (typeof after === 'function') {
                after(function (text) {
                    confirmSave([text]);
                });
            }
        });

        return true;
    }


// Lets go of the code editors inside a region that is about to be thrown
// away (window.pgCodeEditors, filled by pg_code_editor_attach() and the screens
// that build their own). An editor view keeps listeners on the document and an
// observer on its box until it is told to go, so markup that owns one cannot
// simply be dropped -- the same rule as for Chart.js.
window.pgReleaseEditors = function (scope) {

    var root = scope || document;

    if (!root || !root.contains) {
        return;
    }

    var editors = window.pgCodeEditors || {};

    Object.keys(editors).forEach(function (id) {

        var instance = editors[id];

        if (!instance || !instance.host || ((root !== document) && !root.contains(instance.host))) {
            return;
        }

        try { instance.destroy(); } catch (e) {}

        delete editors[id];
    });
};

// Lets go of the date and time fields inside a region that is about to be
// thrown away. Their dropdown calendar lives in the dialog's overlay host,
// outside the region, with listeners on window; replacing the region's
// markup leaves both behind, and every new pane adds another calendar.
window.pgReleaseFields = function (scope) {

    var root = scope || document;

    if (!root || !root.querySelectorAll || !window.pgFields) {
        return;
    }

    Array.prototype.forEach.call(root.querySelectorAll('[data-pg-date], [data-pg-datetime], [data-pg-time]'), function (el) {
        try { window.pgFields.destroy(el); } catch (e) {}
    });
};

// Runs `run` once the code editor facade (assets/js/pg_code_editor.js,
// window.PgCodeEditor) is on the page, fetching it the first time.
//
// The panel header names the facade and its engine in window.pgCodeEditorConfig
// (output_control_panel_header_includes()); a screen that draws a code field
// adds the engine's translated texts to it (pg_code_editor_includes()). The
// facade itself is a small script, but most screens never draw a code field,
// so it is not in the head: pg_code_editor_attach() asks for it here, and so
// does markup that arrives later, such as a pane of the settings dialog.
//
// `run` also runs when the script cannot be fetched; it checks for
// PgCodeEditor itself and leaves the plain textarea in place.
window.pgCodeEditorUse = (function () {

    var waiting = null;     // callbacks while the facade loads; null otherwise

    var configure = function () {
        if (window.PgCodeEditor && window.pgCodeEditorConfig) {
            window.PgCodeEditor.configure(window.pgCodeEditorConfig);
        }
    };

    return function (run) {

        var config = window.pgCodeEditorConfig || {};

        if (window.PgCodeEditor || !config.facade) {
            configure();
            run();
            return;
        }

        if (waiting) {
            waiting.push(run);
            return;
        }

        waiting = [run];

        var script = document.createElement('script');

        script.src = config.facade;
        script.onload = script.onerror = function () {
            var callbacks = waiting;

            waiting = null;
            configure();
            callbacks.forEach(function (callback) {
                try { callback(); } catch (e) {}
            });
        };

        document.head.appendChild(script);
    };
})();

// Makes sure the code editor is on the page before markup that draws a code
// field is put into it, then calls done.
//
// Markup that arrives later -- a pane of the settings dialog, whose inline
// scripts call pgCodeEditorUse() as .html() runs them -- waits here for the
// facade and its engine, so the pane is painted with its editors rather than
// with plain boxes that turn into editors a moment later. Anywhere else done
// runs at once, before this returns.
//
// Returns true when done will run later. A file that fails to load still ends
// in done: the textarea stays a plain field.
window.pgCodeEditorReady = function (markup, done) {

    if ((String(markup || '').indexOf('pgCodeEditorUse') === -1)
        || (window.PgCodeEditor && window.PgCodeEditor.isLoaded())) {
        done();
        return false;
    }

    window.pgCodeEditorUse(function () {
        if (window.PgCodeEditor) {
            window.PgCodeEditor.load().then(done, done);
        } else {
            done();
        }
    });

    return true;
};
    /**
     * @param {string} key the pane
     * @param {Object} response the endpoint's answer
     * @param {?Object} [place] as load(): the scroll and drawer a save left
     */
    function paint(key, response, place) {

        pane = key;

        byId('pg_settings_modal_title').textContent = response.title || '';
        byId('pg_settings_modal_desc').textContent = response.description || '';

        // The help in the header follows the category: each one is a section
        // of the Site Settings page of the documentation.
        var help = byId('pg_settings_modal_help');

        if (help) {
            if (helps[key]) {
                help.href = helps[key];
                help.classList.remove('d-none');
            } else {
                help.classList.add('d-none');
            }
        }
        // innerHTML: the helper returns markup -- a <time> element carrying the
        // exact moment as its title, and the operator's name, which it escapes.
        byId('pg_settings_modal_meta').innerHTML = response.meta || '';
        byId('pg_settings_modal_key').value = key;
        byId('pg_settings_modal_token').value = response.token || '';

        // What a tool left behind on its way here: the cache purge, the
        // clean-up and the updater all finish on a screen of their own and
        // send the operator back with something to read. The endpoint hands it
        // over once, on the first pane the dialog asks for.
        if (response.errors && response.errors.length) {
            notice(response.errors.join('\n'), true, words(response.warnings));
        } else {
            notice(words(response.notices), false, words(response.warnings));
        }

        // A dialog the last pane brought with it goes when the pane does.
        clearExtras();

        var $pane = $('#pg_settings_modal_pane');

        // The editors the last pane started go before its markup does; the
        // addon that keeps them refreshed outlives the element otherwise.
        window.pgReleaseEditors($pane[0]);
        window.pgReleaseFields($pane[0]);

        // .html(), not innerHTML: the cards carry inline scripts that start
        // the code editors and the tag fields, and .html() runs them.
        $pane.html(response.html || '');

        // What a card hands over beside its markup: hidden Connect forms stay
        // in the box after the dialog, outside the settings form.
        if (response.modals) {
            $('#pg_settings_modal_extras').html(response.modals);

            // A card's drawer is the other way round: it belongs inside the
            // dialog, over the pane, and is moved into the dialog's host
            // once its scripts have run (includes/settings/drawer.php).
            $('#pg_settings_modal_extras').children('.pg-sm-drawer').appendTo('#pg_settings_modal_drawers');

            maskBoxes($('#pg_settings_modal_drawers'));
            pgInitInjected($('#pg_settings_modal_drawers'));
        }

        // The scripts a card publishes separately. Appended into the pane, not
        // into a detached element: jQuery only runs an injected script once the
        // node it lives in is in the document.
        if (response.scripts) {
            $pane.append(response.scripts);
        }

        maskBoxes($pane);
        pgInitInjected($pane);

        // The Tools row of Updates and maintenance carries "Notifications on
        // this device", drawn hidden. The push script reveals every
        // .pg-push-row when it paints, and its paint ran at page load, before
        // this pane existed; without a fresh one the line stayed hidden until
        // the tab was left and came back to.
        if ($pane.find('.pg-push-row').length && (typeof pg_push_refresh === 'function')) {
            pg_push_refresh();
        }

        // What the pane arrived holding, whole and control by control. Read
        // here and not a frame later: a fill that lands in between would become
        // the baseline, and then the next save would store it without anybody
        // having chosen it.
        touched = false;
        warned = false;
        arrived = { html: response.html, modals: response.modals };
        opened = $(form).serializeArray();
        baseline = snapshot();
        hold();
        setDirty(false);

        // The press that asked for this pane was made on another one: a fill
        // landing a moment after the paint must not borrow it.
        gesture = 0;
        gestureControl = null;
        gestureLeft = null;
        gestureKey = false;
        gestureWriter = false;
        gestureWrote = 0;
        typed.clear();
        filled = [];

        $(el).find('.pg-sm-link[data-pane]').each(function () {
            this.classList.toggle('is-active', this.getAttribute('data-pane') === key);
        });

        try {
            window.localStorage.setItem(STORE, key);
        } catch (error) {
            // A private window has no store; the dialog then opens on the
            // first category, which is not worth reporting.
        }

        locate(key);

        // The folded row open before a save stays open, in each list of rows
        // (a tab has its own); the pane read first keeps the row the server
        // chose (the first part that needs attention). reopen() below may
        // open the row of its drawer instead.
        if (place) {
            $pane.find('.pg-set-fold').each(function () {
                var keys = $(this).children('.pg-set-fold-item').map(function () {
                    return this.getAttribute('data-pg-fold');
                }).get();

                window.pgSettingsFoldOpenKey(this, window.pgSettingsFoldPick(keys, place.folds));
            });
        }

        if (place) {
            // Read back after a save: the operator stays where they were. Once
            // more after the frame, for a code field or an image that changes
            // its card's height as it starts.
            form.scrollTop = place.scroll;
            window.requestAnimationFrame(function () {
                form.scrollTop = place.scroll;
            });
            pending = '';
        } else if (pending) {
            land(pending);
            pending = '';
        } else {
            form.scrollTop = 0;
        }

        if (place && place.drawer) {
            reopen(place);
        }

        // Back from a lead to Connections: what the pane held is put back.
        if (!place) {
            putBackKept(key);
        }

        // The pane the operator was reading has just been replaced, so focus
        // is on an element that no longer exists and has fallen to the body.
        // Putting it on the new pane is where a reader has to start anyway.
        var box = byId('pg_settings_modal_pane');

        if (box && el.contains(document.activeElement) === false) {
            box.focus({ preventScroll: true });
        }
    }


    /* ── saving ──────────────────────────────────────────────────────────── */

    /**
     * Everything that has to be true of the form before it goes to the server.
     * Shared by the save and by a card's action button, which posts the same
     * fields -- an action usually acts on what is typed in them.
     */
    function harden() {

        // Anything a password manager kept writing back after being put back
        // three times is still on screen, and this is the last moment it can be
        // stopped: it is not the operator's value and it must not become the
        // site's. Their own edits were adopted as they were made, so they are
        // what is being held by now and nothing here touches them; the box
        // they are still in may be ahead of review() (Enter, Ctrl+S).
        if (held) {

            for (var g = 0; g < held.length; g++) {

                if (held[g][2] && held[g][0].form && (valueOf(held[g][0]) !== held[g][1])
                    && !pgSettingsFill.owns(held[g][0], { age: Infinity, landed: gestureControl, writer: false, typed: typed.has(held[g][0]) })) {
                    putBack(held[g]);
                }
            }
        }
    }


    /**
     * @param {?{name: string, value: string}} [button] the card button that
     *     submitted the form (the submit handler); none for the dialog's Save
     *     and Ctrl+S
     */
    function save(button) {

        if (!pane || working()) {
            return;
        }

        sayInside('');

        // A ticked box that deletes something (Remove on a language) asks
        // first; Cancel leaves the dialog as it is, nothing posted.
        var asking = window.pgConfirmTicked ? window.pgConfirmTicked(form) : null;

        if (asking) {
            asking.then(function (yes) {
                if (yes) {
                    sendSignedIn(button);
                }
            });
            return;
        }

        sendSignedIn(button);
    }


    /**
     * Sends the pane once the person is known to be signed in still, with
     * the form token of the sign-in in force. Signed out, or cut off, the
     * pane stays as it is and a dialog says why.
     */
    function sendSignedIn(button) {

        if (!window.pgFormKeeper || working()) {
            send(button);
            return;
        }

        busy++;
        setDirty(dirty);

        window.pgFormKeeper.maySend(function () { save(button); }, sayInside).then(function (yes) {
            busy--;
            setDirty(dirty);

            if (yes) {
                send(button);
            }
        });
    }


    /**
     * The fields a pane's answer draws, before any script runs over them, for
     * window.pgSettingsKeepOthers(). Built in a document of its own, where no
     * script runs and nothing is fetched. A drawer's fields name their form
     * (form="…"), so this one has the id of the dialog's: without it they would
     * belong to no form and be left out.
     */
    function drawnFields(answer) {

        var sheet = document.implementation.createHTMLDocument('');
        var box = sheet.body.appendChild(sheet.createElement('form'));
        var cards = box.appendChild(sheet.createElement('div'));
        var extras = sheet.body.appendChild(sheet.createElement('div'));

        box.id = form.id;
        cards.innerHTML = answer.html || '';
        extras.innerHTML = answer.modals || '';
        $(extras).children('.pg-sm-drawer').appendTo(box);

        return {
            fields: $(box).serializeArray(),
            names: Array.from(new Set(Array.from(box.elements, function (control) { return control.name; }).filter(Boolean)))
        };
    }


    /**
     * @param {?{name: string, value: string}} [button] as save()
     */
    function send(button) {

        if (!pane || working()) {
            return;
        }

        harden();

        // The card button that started this, by name. A serializer never
        // includes a submit button -- one is only a successful control when it
        // submitted the form, and by then serialize() is looking at the form,
        // not at the click -- so the name is remembered on the way in and put
        // back here. Without it "Update Bot IP Lists" saved the firewall
        // settings and fetched nothing, and said "saved" as though it had:
        // the save module asks for post_value('waf_refresh_ranges') and it was
        // never in the body. On a page the browser had always sent it.
        button = button || null;

        // Where the operator is, to come back to once the pane is read again.
        var place = spot(button);

        busy++;
        setDirty(dirty);
        $(shell()).addClass('is-busy');

        // The pane as it would be drawn now: what changed elsewhere while this
        // one stood open is not written back. Without that answer the form is
        // posted as it stands.
        $.ajax({
            url: endpoint,
            data: { pane: pane, again: 1 },
            dataType: 'json'

        }).then(null, function () {
            return $.Deferred().resolve(null);

        }).then(function (answer) {

            var fields = $(form).serializeArray();

            if (answer && (answer.status === 'success') && arrived) {
                fields = window.pgSettingsKeepOthers(drawnFields(arrived), opened, fields, drawnFields(answer));
            }

            return $.ajax({
                url: endpoint,
                method: 'POST',
                data: $.param(fields.concat(button ? [button] : [])),
                dataType: 'json'
            });

        }).done(function (response) {

            // Refused, not broken: the save marked a field rather than writing
            // it. Nothing was stored, so the dialog stays dirty and the pane
            // stays exactly as the operator left it -- what they typed is what
            // they need in front of them to fix it.
            if (response && (response.status === 'invalid')) {

                byId('pg_settings_modal_token').value = response.token || '';

                notice((response.errors && response.errors.length)
                    ? response.errors.join(' ')
                    : say('failed'), true);

                var seen = refused(response.fields || {}, response.drawer || '');

                sayInside(window.pgSettingsUnsaid(response.errors, response.fields, seen).join('\n') || (seen.length ? '' : say('failed')));

                return;
            }

            if (!response || (response.status !== 'success')) {
                notice((response && response.message) ? response.message : say('failed'), true);
                sayInside((response && response.message) ? response.message : say('failed'));
                return;
            }

            byId('pg_settings_modal_token').value = response.token || '';

            // Secure Mode was turned on by this save: the panel is at another
            // scheme now and every later request from this page would go to
            // the old one.
            if (response.reload) {
                dirty = false;
                window.location.href = response.reload;
                return;
            }

            // The panel language changed: the page behind the dialog and the
            // dialog's own frame were drawn in the old one. The page is loaded
            // again at this pane, which opens the dialog from the hash and is
            // handed the confirmation there. replaceState rather than a hash
            // assignment, whose hashchange would load the pane before the
            // reload.
            if (response.relocalize) {
                dirty = false;
                history.replaceState(history.state, '', '#settings/' + pane);
                window.location.reload();
                return;
            }

            var said = words(response.notices);
            var caution = words(response.warnings);

            setDirty(false);

            // Read the pane back rather than trust the form: a save normalises
            // what it was given -- a list becomes comma separated, a limit of
            // zero becomes one -- and the operator should see what was stored.
            // A warning is read at the top of the pane, with the confirmation
            // under it; the folded row the save came from stays open below.
            if (caution) {
                load(pane, { scroll: 0, folds: place.folds, drawer: '', drawerScroll: 0 }).always(function () {
                    notice(said, false, caution);
                });
                return;
            }

            // Otherwise the pane comes back where it was, with the drawer the
            // save came from, and "saved" is one toast in the dialog: a notice
            // at the top of the form would be out of sight.
            // The read itself can have something to say: E-mail sending's
            // "Save and send a test" sends from the pane read after the save,
            // whose constants hold the saved settings. A warning or an error
            // there stays at the top of the pane; a notice joins the toast.
            load(pane, place).done(function (answer) {
                if (answer && (answer.status === 'success')) {

                    var later = ((answer.errors || []).join('\n') + '\n' + words(answer.warnings)).trim();

                    if (later) {
                        notice(said, false, later);
                        return;
                    }

                    confirmSave((answer.notices || []).concat(response.notices || []));
                }
            });

        }).fail(function (xhr) {

            // What was typed is only in this pane: the page is not loaded
            // again over it.
            notice(complaint(xhr), true);
            sayInside(complaint(xhr));

        }).always(function () {

            busy--;
            $(shell()).removeClass('is-busy');
            setDirty(dirty);
        });
    }


    /**
     * The form's scroll and the card drawer a save is made from, to be put
     * back on the pane read after it (paint()). The drawer is left out after
     * a button that removes its record and on an add form
     * (pgSettingsKeepDrawer()).
     */
    function spot(button) {

        var from = cardDrawer();
        var body = from ? from.querySelector('.pg-sm-drawer-body') : null;
        var keep = !!(from && window.pgSettingsKeepDrawer(from.id, button));

        return {
            scroll: form.scrollTop,
            folds: window.pgSettingsFoldOpenKeys(form),
            drawer: keep ? from.id : '',
            drawerScroll: (keep && body) ? body.scrollTop : 0
        };
    }


    /**
     * A field's value when it differs from the one the pane arrived with
     * (the markup's own), null when it does not: a select's as the list of
     * its chosen values, a box's as '1' or ''.
     */
    function keptValue(control) {

        if ((control.type === 'checkbox') || (control.type === 'radio')) {
            return (control.checked !== control.defaultChecked) ? (control.checked ? '1' : '') : null;
        }

        if (control.tagName === 'SELECT') {
            var now = [];
            var changed = false;

            Array.prototype.forEach.call(control.options, function (option) {
                if (option.selected) {
                    now.push(option.value);
                }

                changed = changed || (option.selected !== option.defaultSelected);
            });

            return changed ? now : null;
        }

        return (control.value !== control.defaultValue) ? control.value : null;
    }


    /**
     * The pane's fields, the drawers' with them (form="…"), each with a
     * name and its place among the fields of that name.
     */
    function eachField(visit) {

        var seen = {};

        Array.prototype.forEach.call(form ? form.elements : [], function (control) {

            var name = control.name || '';

            seen[name] = (seen[name] === undefined) ? 0 : seen[name] + 1;
            visit(control, name, seen[name]);
        });
    }


    /**
     * Whether a lead to Connections may keep this field: a button, a password,
     * a key or a token never, nor a code field, whose text the editor holds,
     * not the hidden textarea.
     */
    function mayKeep(control, name) {

        return !(control.disabled || /^(submit|button|reset|image)$/.test(control.type)
            || window.pgSettingsKeptSecret(name, control.type, control.getAttribute('autocomplete'))
            || ((control.tagName === 'TEXTAREA') && (control.style.display === 'none')));
    }


    /**
     * Does the pane hold a changed field a lead to Connections cannot keep?
     * One without a name (a picker's own box) is never saved, so not counted.
     */
    function leavesBehind() {

        var some = false;

        eachField(function (control, name) {
            some = some || ((name !== '') && !control.disabled && !/^(submit|button|reset|image)$/.test(control.type)
                && !mayKeep(control, name) && (keptValue(control) !== null));
        });

        return some;
    }


    /**
     * Keep what the pane holds unsaved, and the drawers open, while a lead
     * takes the operator to a service's page of Connections; paint() puts it
     * back when the pane comes again (putBackKept()). Never a password, a key
     * or a token (pgSettingsKeptSecret()), and in sessionStorage only: it
     * goes with the tab.
     *
     * @return {boolean} false when the browser would not store it
     */
    function keepForLead(lead) {

        var fields = [];
        var drawers = below.map(function (under) { return under.drawer.id; });
        var open = cardDrawer();

        if (open) {
            drawers.push(open.id);
        }

        eachField(function (control, name, index) {

            if (!mayKeep(control, name)) {
                return;
            }

            var value = keptValue(control);

            if (value !== null) {
                fields.push({ name: name, index: index, value: value });
            }
        });

        try {
            if (fields.length || drawers.length) {
                window.sessionStorage.setItem(KEPT, JSON.stringify({ pane: pane, card: lead.card, drawers: drawers, fields: fields, at: Date.now() }));
            } else {
                window.sessionStorage.removeItem(KEPT);
            }
        } catch (error) {
            // No store (a private window): the pane comes back as saved.
            return false;
        }

        return true;
    }


    /**
     * The pane a lead left comes again: the fields it kept are put back and
     * the pane is marked as changed, the drawers open again. Read once.
     */
    function putBackKept(key) {

        var record = null;

        try {
            record = JSON.parse(window.sessionStorage.getItem(KEPT) || 'null');
        } catch (error) {
            return;
        }

        if (!window.pgSettingsKeptDue(record, key, Date.now())) {
            return;
        }

        try {
            window.sessionStorage.removeItem(KEPT);
        } catch (error) {
            // Read once all the same: nothing below reads it again.
        }

        var wanted = {};
        var put = [];

        (Array.isArray(record.fields) ? record.fields : []).forEach(function (field) {
            if (field && (typeof field.name === 'string')) {
                wanted[field.name + '\n' + field.index] = field.value;
            }
        });

        eachField(function (control, name, index) {

            var value = wanted[name + '\n' + index];

            if ((value === undefined) || control.disabled || window.pgSettingsKeptSecret(name, control.type, control.getAttribute('autocomplete'))) {
                return;
            }

            if ((control.type === 'checkbox') || (control.type === 'radio')) {
                control.checked = (value === '1');
            } else if (control.tagName === 'SELECT') {
                var chosen = [].concat(value).map(String);

                Array.prototype.forEach.call(control.options, function (option) {
                    option.selected = (chosen.indexOf(option.value) !== -1);
                });
            } else {
                control.value = String(value);
            }

            put.push(control);
        });

        if (put.length) {
            // What is held against a password manager's fill is what the
            // operator chose, so sweep() leaves it.
            if (held) {
                for (var i = 0; i < held.length; i++) {
                    held[i][1] = valueOf(held[i][0]);
                }
            }

            // The card's own scripts follow (a gateway's connection shown).
            put.forEach(function (control) {
                control.dispatchEvent(new Event('input', { bubbles: true }));
                control.dispatchEvent(new Event('change', { bubbles: true }));
            });

            window.pgSettingsFoldReveal(put[0]);

            touched = true;
            setDirty(snapshot() !== baseline);
        }

        (Array.isArray(record.drawers) ? record.drawers : []).forEach(function (id) {
            if ((typeof id === 'string') && byId(id)) {
                reopen({ drawer: id, drawerScroll: 0 });
            }
        });
    }


    /**
     * Where an address goes on the pane on screen: one that names a card's
     * drawer, by its id or an old one, opens it, with its button's row open
     * behind it; anything else is a card or a field to scroll to.
     */
    function land(section) {

        var old = anchors[section] ? String(anchors[section]).split('|') : null;
        var target = byId(section) || ((old && (old[0] === pane) && old[1]) ? byId(old[1]) : null);

        if (target && target.classList.contains('pg-sm-drawer')) {
            reopen({ drawer: target.id, drawerScroll: 0 });
        } else {
            jump(section);
        }
    }


    /**
     * Opens the drawer a save came from again, on the pane read back, with the
     * button that opens it as the one focus returns to. Gone (the record is no
     * longer there): nothing opens.
     */
    function reopen(place) {

        var again = byId(place.drawer);

        if (!again) {
            return;
        }

        var trigger = null;
        var over = cardDrawer();

        // A drawer opened from another drawer has its button there: the
        // button in the drawer open now wins, so closing goes back to it.
        $('#pg_settings_modal_pane [data-pgdrawer="open"], #pg_settings_modal_drawers [data-pgdrawer="open"]').each(function () {
            if (((this.getAttribute('data-bs-target') || '') === '#' + place.drawer)
                && (!trigger || (over && over.contains(this) && !over.contains(trigger)))) {
                trigger = this;
            }
        });

        // The drawer's button is the focus to come back to: its folded row
        // opens, whichever row was open before.
        if (trigger && !(over && over.contains(trigger))) {
            window.pgSettingsFoldReveal(trigger);
        }

        openCardDrawer(again, trigger);

        var body = again.querySelector('.pg-sm-drawer-body');

        if (body) {
            body.scrollTop = place.drawerScroll;
        }
    }


    /**
     * One toast in the dialog says the save went through: under the head of
     * the pane, or of the drawer the save came from, where the operator is
     * looking. The endpoint ends every save that stored something with the
     * general confirmation; a card that said something of its own ("The
     * agent was saved.") is heard instead of it. A post that only tested
     * (Add a mailbox's Test connection) has no general line, and its own
     * sentences are all kept. A toast still up from the last save
     * goes first, so there is never more than one. A long confirmation (an
     * address to note) stays until it is closed.
     */
    function confirmSave(notices) {

        var host = byId('pg_settings_modal_saved');
        var list = (notices && notices.length) ? notices.slice() : [];

        if ((list.length > 1) && (list[list.length - 1] === say('saved'))) {
            list.pop();
        }

        var said = list.join(' ') || say('saved');

        notice('');

        if (!host) {
            return;
        }

        $(host).empty();

        // Just under the head of the drawer or of the pane, never over the
        // buttons at their foot: on a phone the drawer's Save sits there.
        var open = cardDrawer();
        var head = open ? open.querySelector('.pg-sm-drawer-head') : el.querySelector('.pg-sm-head');

        if (head) {
            host.style.top = Math.round(head.getBoundingClientRect().bottom - el.getBoundingClientRect().top + 12) + 'px';
        }

        if (typeof window.pgToast === 'function') {
            window.pgToast({ message: said, variant: 'success', delay: (said.length > 80) ? 600000 : 5000, host: host });
        }
    }


    /**
     * The session is gone: nothing here can be saved until the operator signs
     * in again, and the screen behind the dialog is just as stale. The message
     * is left up long enough to be read.
     */
    function expired(xhr) {

        if (xhr && xhr.responseJSON && xhr.responseJSON.expired) {
            window.setTimeout(function () { window.location.reload(); }, 3000);
        }
    }


    /* ── opening ─────────────────────────────────────────────────────────── */

    function open(key, section) {

        if (!ready()) {
            return;
        }

        // A card that left for a page of Connections opens that page.
        if (section && away[String(section)]) {

            if (dirty) {
                askAway().then(function (agreed) {
                    if (agreed) {
                        window.location.assign(away[String(section)]);
                    }
                });
            } else {
                window.location.assign(away[String(section)]);
            }

            return;
        }

        // A category that became a tab of another opens that one on it.
        var shift = moved[String(key || '')] ? String(moved[String(key)]).split('|') : null;

        if (shift) {
            key = shift[0];
            section = section || shift[1] || '';
        }

        // A card or a field that moved to another category opens there, for a
        // reader who may open that one. A field keeps its own id, so jump()
        // lands on it, or on the card when the field itself is gone.
        var gone = (section && anchors[String(section)]) ? String(anchors[String(section)]).split('|') : null;

        if (gone && (gone[0] !== String(key || '')) && known(gone[0])) {
            key = gone[0];
            section = /^(?:pg(?:set|sub)|ws)-/.test(String(section)) ? (gone[1] || '') : section;
        }

        if (section) {
            pending = section;
        }

        key = String(key || '');

        if (!/^[a-z_]+$/.test(key)) {
            key = '';
        }

        if (!key) {

            try {
                key = String(window.localStorage.getItem(STORE) || '');
            } catch (error) {
                key = '';
            }

            // A remembered category that is no longer in the sidebar (renamed,
            // or not visible to this role) must not be asked for.
            if (!/^[a-z_]+$/.test(key) || !el.querySelector('.pg-sm-link[data-pane="' + key + '"]')) {
                key = '';
            }
        }

        if (!key) {
            var first = el.querySelector('.pg-sm-link[data-pane]');
            key = first ? first.getAttribute('data-pane') : '';
        }

        // The fragment the page had before the dialog took the address over,
        // given back when it closes (unlocate()).
        if (address === null) {
            address = String(window.location.hash || '');
        }

        modal.show();

        if (key && (key !== pane)) {
            choose(key);

        } else if (pending) {
            land(pending);
            pending = '';
        }
    }


    /**
     * Is this a category the sidebar actually offers?
     *
     * Every category read out of an address is checked here, so a file whose
     * name only looks like a settings screen leaves its link alone instead of
     * opening an empty dialog.
     */
    function known(key) {

        return !!key
            && /^[a-z_]+$/.test(key)
            && !!el
            && !!el.querySelector('.pg-sm-link[data-pane="' + key + '"]');
    }


    /**
     * What an address is asking for.
     *
     * Breadcrumbs, toolbars and dashboard widgets are drawn by helpers that
     * emit a plain <a href> and pass no attributes through, so the address
     * itself has to be the hook. The href stays a real address: on a screen
     * where the dialog is not printed, and on a middle click, the link still
     * goes somewhere that works.
     *
     * The #pgset- fragment is answered before the file name, because a card
     * that moved to another category has left its old file behind in every
     * link written before the move.
     *
     * @return object|null {pane, section}; an empty pane means the one last used
     */
    function fromUrl(href) {

        if (!ready()) {
            return null;
        }

        href = String(href || '');

        var hit;

        // #settings, #settings/<category>, #settings/<category>/<card>
        hit = href.match(/^#settings(?:\/([a-z_]+)(?:\/([a-z0-9_-]+))?)?$/i);

        if (hit) {
            return { pane: (hit[1] || '').toLowerCase(), section: (hit[2] || '').toLowerCase() };
        }

        // Somebody else's settings.php is somebody else's screen. Only an
        // address with a scheme is asked: everything the panel writes is
        // relative or carries OUTPUT_PATH, which is this origin.
        if (/^[a-z][a-z0-9+.-]*:|^\/\//i.test(href)) {

            var here = String(window.location.origin || '');

            if ((!here) || (href.indexOf(here + '/') !== 0)) {
                return null;
            }
        }

        // SMTP Settings is the E-mail category's Sending tab now; its card
        // anchors are in the map.
        hit = href.match(/(?:^|\/)smtp_settings\.php(?:\?[^#]*)?(?:#([a-z0-9_-]+))?$/i);

        if (hit) {

            if (hit[1] && away[hit[1].toLowerCase()]) {
                return { pane: '', section: hit[1].toLowerCase() };
            }

            var mailCard = (hit[1] && anchors[hit[1].toLowerCase()]) ? String(anchors[hit[1].toLowerCase()]).split('|') : String(moved.mail_sending || 'email|').split('|');

            return known(mailCard[0]) ? { pane: mailCard[0], section: mailCard[1] || '' } : null;
        }

        // A settings screen, the hub, or the single screen they replace. Every
        // spelling of an old fragment: the map carries pgset- cards, pgsub-
        // sub-sections and the old Workspace Settings screen's ws- cards.
        hit = href.match(/(?:^|\/)settings(?:2|_([a-z_]+))?\.php(?:\?[^#]*)?(?:#((?:pg(?:set|sub)|ws)-[a-z0-9_-]+))?$/i);

        if (!hit) {
            return null;
        }

        var file = hit[1] ? hit[1].toLowerCase() : '';
        var card = hit[2] ? hit[2].toLowerCase() : '';

        // Named apart from the moved map: a var here would shadow it for the
        // whole function, and the tab lookup below would read undefined.
        if (card && anchors[card]) {

            var cardAt = String(anchors[card]).split('|');

            return { pane: cardAt[0], section: cardAt[1] || '' };
        }

        // The page of a category that became a tab opens that tab.
        if (file && moved[file]) {

            var tab = String(moved[file]).split('|');

            return known(tab[0]) ? { pane: tab[0], section: card || tab[1] || '' } : null;
        }

        if (file) {
            return known(file) ? { pane: file, section: card } : null;
        }

        return { pane: '', section: card };
    }


    /**
     * What a link is asking for.
     *
     * The attributes come first for a control that has no address of its own;
     * everything else is read out of the href.
     *
     * @return object|null {pane, section}; an empty pane means the one last used
     */
    function asked(link) {

        // A link carrying data-pg-settings-page asks for the settings page
        // itself, not the dialog.
        if (link.hasAttribute('data-pg-settings-page')) {
            return null;
        }

        var key = link.getAttribute('data-pg-settings');

        if (key && ready()) {
            return { pane: key, section: link.getAttribute('data-pg-settings-section') || '' };
        }

        return fromUrl(link.getAttribute('href') || '');
    }


    /**
     * A card on the settings page itself is that page's own section, reached
     * from its section links (the main menu's Site Settings entries among
     * them); only an anchor no card on the page answers is an old link meant
     * for the dialog.
     */
    function ownAnchor(hash) {

        var own = document.getElementById(hash);
        var dialog = document.getElementById('pg_settings_modal');

        return !!own && !(dialog && dialog.contains(own));
    }


    /**
     * The address names the category on screen while the dialog is open, so a
     * reload or a copied link lands where the operator is looking.
     * replaceState(): no history entry of its own and no hashchange, which
     * would load the pane a second time. A #settings/<key>/<card> address of
     * the same category is left as it is.
     */
    function locate(key) {

        // Null once the dialog has closed: a pane that arrives after that
        // must not put the address back.
        if (!key || (address === null) || !window.history || !history.replaceState) {
            return;
        }

        var now = String(window.location.hash || '');

        if ((now === '#settings/' + key) || (now.indexOf('#settings/' + key + '/') === 0)) {
            return;
        }

        history.replaceState(history.state, '', location.pathname + location.search + '#settings/' + key);
    }


    /**
     * The dialog closed: the page gets back the fragment it had before, or
     * none when a #settings address opened the dialog. Otherwise Back to this
     * page or a reload opens a dialog the operator has closed.
     */
    function unlocate() {

        if ((address === null) || !window.history || !history.replaceState) {
            address = null;
            return;
        }

        if (String(window.location.hash || '') !== address) {
            history.replaceState(history.state, '', location.pathname + location.search + address);
        }

        address = null;
    }


    /**
     * An address that asks for the settings.
     *
     * #settings/<category>[/<card>] is what this dialog answers to; a bare
     * #pgset- fragment is a link written when the settings were one long page,
     * and the map on the dialog says which category holds it now.
     */
    function fromHash(hash) {

        if (!ready()) {
            return false;
        }

        hash = String(hash || '').replace(/^#/, '');

        if (!hash) {
            return false;
        }

        // Every branch below that opens the dialog was asked by this
        // fragment: it is the dialog's, not the page's, and goes on close.
        // A card that left for a page of Connections: that page opens.
        if (away[hash] && !ownAnchor(hash)) {
            window.location.assign(away[hash]);

            return true;
        }

        if ((address === null) && ((hash === 'settings') || (hash.indexOf('settings/') === 0)
            || (anchors[hash] && !ownAnchor(hash)))) {
            address = '';
        }

        if (hash === 'settings') {

            open('');

            return true;
        }

        if (hash.indexOf('settings/') === 0) {

            var parts = hash.slice(9).split('/');

            open(parts[0], parts[1] || '');

            return true;
        }

        if (anchors[hash]) {

            if (ownAnchor(hash)) {
                return false;
            }

            var target = String(anchors[hash]).split('|');

            open(target[0], target[1] || '');

            return true;
        }

        return false;
    }


    return { ready: ready, open: open, fromHash: fromHash, asked: asked, fromUrl: fromUrl, refresh: refresh, unsaved: unsaved };
})();


window.pgOpenSettings = function (pane, section) {
    pgSettingsModal.open(pane, section);
};


/**
 * Go to an address -- unless the settings answer it, in which case they open
 * over this screen and nothing is navigated to at all.
 *
 * For the controls that are not links and so are never seen by the delegated
 * handler below: the back button in the header is a <button> carrying an
 * onclick, and a screen whose cancel points at the settings should open them
 * rather than walk to a page.
 */
window.pgSettingsGo = function (url) {

    var want = pgSettingsModal.fromUrl(url);

    if (want) {
        pgSettingsModal.open(want.pane, want.section);
        return;
    }

    window.location = url;
};


$(function () {

    var button = document.getElementById('pg_settings_open');

    if (button) {
        button.addEventListener('click', function () { pgSettingsModal.open(); });
    }

    if (!document.getElementById('pg_settings_modal')) {
        return;
    }

    // A link that points at a settings screen opens the dialog instead. The
    // address is the hook, so a breadcrumb, a toolbar button and a dashboard
    // widget all open it without carrying anything of ours; their href is left
    // alone so that they still go somewhere on a screen where the dialog is not
    // printed, and on a middle click or a new tab.
    $(document).on('click', 'a[href], [data-pg-settings]', function (event) {

        if ((event.which === 2) || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
            return;
        }

        if (this.target && (this.target !== '_self')) {
            return;
        }

        var want = pgSettingsModal.asked(this);

        if (!want) {
            return;
        }

        event.preventDefault();

        pgSettingsModal.open(want.pane, want.section);
    });

    pgSettingsModal.fromHash(window.location.hash);

    $(window).on('hashchange', function () {
        pgSettingsModal.fromHash(window.location.hash);
    });
});


/**
 * The question a ticked box asks before its form is sent.
 *
 * A checkbox carrying data-pg-confirm-ticked holds the sentence to ask while it
 * is ticked (Remove on a target language, which deletes its translations);
 * data-pg-confirm-title and data-pg-confirm-ok give the dialog's title and
 * button. Several ticked boxes are asked about in one dialog.
 *
 * @param {HTMLFormElement} form
 * @return {?Promise<boolean>} null when nothing ticked asks anything
 */
window.pgConfirmTicked = function (form) {

    var ticked = form ? form.querySelectorAll('input[type="checkbox"][data-pg-confirm-ticked]:checked:not(:disabled)') : [];

    if (!ticked.length) {
        return null;
    }

    var sentences = [];

    for (var i = 0; i < ticked.length; i++) {
        sentences.push(ticked[i].getAttribute('data-pg-confirm-ticked'));
    }

    if (typeof window.pgConfirm === 'function') {
        return window.pgConfirm({
            title: ticked[0].getAttribute('data-pg-confirm-title') || null,
            message: sentences.join(' '),
            confirmText: ticked[0].getAttribute('data-pg-confirm-ok') || null,
            variant: 'danger'
        });
    }

    return Promise.resolve(window.confirm(sentences.join(' ')));
};


/**
 * The question a form asks before it is sent.
 *
 * A form carrying data-pg-confirm holds the sentence (Void on a customer's
 * store credit card); data-pg-confirm-title and data-pg-confirm-ok give the
 * dialog's title and button. It is asked on submit, so the browser has
 * checked the form's fields first: a required reason left empty is pointed
 * at before anything is asked. A button's data-confirm-content is asked on
 * click, before that check.
 *
 * @param {HTMLFormElement} form
 * @return {?Promise<boolean>} null when the form asks nothing
 */
window.pgConfirmForm = function (form) {

    var sentence = (form && form.getAttribute) ? (form.getAttribute('data-pg-confirm') || '') : '';

    if (sentence === '') {
        return null;
    }

    if (typeof window.pgConfirm === 'function') {
        return window.pgConfirm({
            title: form.getAttribute('data-pg-confirm-title') || null,
            message: sentence,
            confirmText: form.getAttribute('data-pg-confirm-ok') || null,
            variant: 'danger'
        });
    }

    return Promise.resolve(window.confirm(sentence));
};


/**
 * The main button's label in a control's question: the pressed control's own
 * words (its text, an input's value, its aria-label), never "OK".
 *
 * @param {string} text
 * @param {string} value
 * @param {string} aria
 * @return {string} '' when the control has no words
 */
function pgConfirmButtonLabel(text, value, aria) {

    var words = [text, value, aria];

    for (var i = 0; i < words.length; i++) {
        var w = String(words[i] == null ? '' : words[i]).replace(/\s+/g, ' ').trim();

        if (w !== '') {
            return w;
        }
    }

    return '';
}

/**
 * A control's words as a reader hears them: its text without an icon. A
 * Material Icons glyph is written as a word ("delete") the font draws as a
 * picture, so textContent read "deleteDelete"; an icon marked aria-hidden
 * is left out the same way.
 *
 * @param {Node} node
 * @return {string}
 */
function pgConfirmControlText(node) {

    var out = '';
    var kids = (node && node.childNodes) || [];

    for (var i = 0; i < kids.length; i++) {
        var kid = kids[i];

        if (kid.nodeType === 3) {
            out += kid.nodeValue;
        } else if ((kid.nodeType === 1)
            && !(kid.getAttribute && (kid.getAttribute('aria-hidden') === 'true'))
            && !/(^|\s)material-(icons|symbols)[\w-]*(\s|$)/.test(String(kid.className || ''))) {
            out += pgConfirmControlText(kid);
        }
    }

    return out;
}

/**
 * Whether a control's act deletes: the danger tone on it, or a name or value
 * that names a delete (submit_delete, "Delete"). A delete is asked with the
 * soft rose button, anything else with the filled one.
 *
 * @param {string} className
 * @param {string} name
 * @param {string} value
 * @return {boolean}
 */
function pgConfirmButtonDeletes(className, name, value) {

    if (/(^|\s)(theme-danger|pg-button-danger|btn-danger)(\s|$)/.test(String(className || ''))) {
        return true;
    }

    return /delete|remove|purge|erase|destroy/i.test(String(name || '') + ' ' + String(value || ''));
}

/**
 * Where a control's question goes in the dialog: a short first sentence
 * ending in a question mark is the title and the rest the line under it;
 * otherwise the control's label is the title and the question the line.
 *
 * @param {string} question
 * @param {string} label
 * @return {{title: string, message: string}}
 */
function pgConfirmQuestionParts(question, label) {

    var q = String(question || '').trim();
    var at = q.indexOf('?');

    if ((at > 0) && (at < 90)) {
        return { title: q.substring(0, at + 1), message: q.substring(at + 1).trim() };
    }

    return { title: String(label || ''), message: q };
}

/**
 * A question's message as markup, the words that lead somewhere as links.
 * Each stands once; words the message does not hold are left out.
 *
 * @param {string} message plain text
 * @param {?Array<Array<string>>} links [words, href] pairs
 * @param {function(string): string} escape
 * @return {string}
 */
function pgConfirmLinked(message, links, escape) {

    var html = '';
    var rest = String(message);

    (Array.isArray(links) ? links : []).map(function (link) {
        return { words: String(link[0]), href: String(link[1]), at: rest.indexOf(String(link[0])) };
    }).filter(function (link) {
        return (link.at !== -1) && (link.words !== '');
    }).sort(function (a, b) {
        return a.at - b.at;
    }).forEach(function (link) {
        var at = rest.indexOf(link.words);

        if (at === -1) {
            return;
        }

        html += escape(rest.substring(0, at)) + '<a href="' + escape(link.href) + '" target="_blank" rel="noopener">' + escape(link.words) + '</a>';
        rest = rest.substring(at + link.words.length);
    });

    return html + escape(rest);
}

/**
 * The pairs in a button's data-confirm-links, none when it has no list.
 *
 * @param {Element} el
 * @return {Array<Array<string>>}
 */
function pgConfirmLinks(el) {

    try {
        return JSON.parse(el.getAttribute('data-confirm-links') || '[]');
    } catch (error) {
        return [];
    }
}

/**
 * Whether this click is the one a yes in pgConfirmClick() sent again. The
 * mark lasts for that one click: every handler it reaches sees it, then it is
 * gone, so nothing stays answered for a later Return or Ctrl+S.
 *
 * @param {Element} el
 * @return {boolean}
 */
window.pgConfirmAnswered = function (el) {
    return !!(el && el.pgConfirmAnswered);
};

/**
 * Leaves the answer of a question's switch in the form: a hidden field with
 * the value 1 when it is on, none when it is off.
 *
 * @param {HTMLFormElement} form
 * @param {string} name
 * @param {boolean} on
 */
function pgConfirmCheckField(form, name, on) {

    Array.prototype.slice.call(form.querySelectorAll('input[data-pg-confirm-field]')).forEach(function (field) {
        if (field.name === name) {
            field.remove();
        }
    });

    if (on) {
        var field = document.createElement('input');
        field.type = 'hidden';
        field.name = name;
        field.value = '1';
        field.setAttribute('data-pg-confirm-field', '');
        form.appendChild(field);
    }
}

/**
 * A control's data-confirm-content question, asked when it is clicked (before
 * the browser checks the form's fields, as it always was) in the panel's own
 * dialog. The click is stopped while it asks; after a yes it is sent again
 * once the dialog has closed, so a submit button goes out with its name and
 * value and every other handler of the control runs as for a press. After a
 * no nothing happens. Without the panel's dialog the browser's box answers
 * at once and a no cancels the click.
 *
 * data-confirm-check-name and -label add a switch to the question, off at the
 * start unless data-confirm-check-on is set, and -content is the question while it is on; after a yes with the
 * switch on, the button's form carries that name with the value 1.
 *
 * data-confirm-cancels marks a control whose act is a cancellation: the
 * question then closes with "Do Not Cancel" (pgConfirm()'s cancels).
 *
 * @param {Element} el
 * @param {Event|jQuery.Event} event
 * @return {boolean} true when the click goes on now
 */
window.pgConfirmClick = function (el, event) {

    var question = el.getAttribute('data-confirm-content') || '';

    if ((question === '') || window.pgConfirmAnswered(el)) {
        return true;
    }

    if (typeof window.pgConfirm !== 'function') {
        if (window.confirm(question)) {
            return true;
        }
        event.preventDefault();
        return false;
    }

    event.preventDefault();
    event.stopImmediatePropagation();

    var label = pgConfirmButtonLabel(pgConfirmControlText(el), el.tagName === 'INPUT' ? el.value : '', el.getAttribute('aria-label') || el.getAttribute('title'));
    var parts = pgConfirmQuestionParts(question, label || lang('Confirm'));
    var linkHref = el.getAttribute('data-confirm-link-href');
    var checkName = el.form ? (el.getAttribute('data-confirm-check-name') || '') : '';
    var check = (checkName !== '') ? {
        label: el.getAttribute('data-confirm-check-label') || '',
        on: el.hasAttribute('data-confirm-check-on'),
        message: pgConfirmQuestionParts(el.getAttribute('data-confirm-check-content') || question, label).message
    } : null;

    window.pgConfirm({
        title: parts.title,
        message: parts.message,
        link: linkHref ? { href: linkHref, text: el.getAttribute('data-confirm-link-text') || '' } : null,
        links: pgConfirmLinks(el),
        check: check,
        confirmText: label || lang('Confirm'),
        cancels: el.hasAttribute('data-confirm-cancels'),
        variant: pgConfirmButtonDeletes(el.className, el.getAttribute('name'), el.getAttribute('value')) ? 'danger' : 'primary',
        look: 'a',
        afterClose: true
    }).then(function (ok) {
        if (!ok || !el.isConnected) {
            return;
        }
        if (check) {
            pgConfirmCheckField(el.form, checkName, check.checked === true);
        }
        el.pgConfirmAnswered = true;
        try {
            el.click();
        } finally {
            window.setTimeout(function () {
                el.pgConfirmAnswered = false;
            }, 0);
        }
    });

    return false;
};


/* ---------------------------------------------------------------------------
 * A save refused from a settings drawer.
 *
 * The drawer stays open with what was chosen in it and says why inside it, in
 * the settings dialog and on a settings page alike: a sentence that belongs to
 * a field stands under the field, any other at the top of the drawer's body.
 * -------------------------------------------------------------------------- */

/**
 * The settings' alert box.
 *
 * No py-* here. .alert-dismissible parks the close button absolutely at the
 * top right with a padding of its own, so a shortened alert cannot contain it
 * and the button hangs out of the box.
 *
 * @param {string} text one sentence a line
 * @param {string} tone theme-danger, theme-warning or theme-success
 * @param {string} close the close button's label
 * @return {jQuery}
 */
window.pgSettingsAlert = function (text, tone, close) {

    var alert = $('<div class="alert pg-alert-dismissible show mb-5" role="alert"></div>')
        .addClass(tone);

    // A save can say several things: each stands on its own line, not in one
    // run of text.
    String(text).split('\n').forEach(function (line, index) {
        $('<div></div>').addClass(index ? 'mt-2' : '').text(line).appendTo(alert);
    });

    $('<button type="button" class="btn-close no-popover" data-bs-dismiss="alert"></button>')
        .attr('aria-label', close)
        .appendTo(alert);

    return alert;
};


/**
 * Scrolls a drawer's body to a field, its label on top: focus alone brings
 * the field in at the lower edge, with the sentence under it out of view.
 */
window.pgSettingsDrawerField = function (drawer, control) {

    var body = drawer.querySelector('.pg-sm-drawer-body, .drawer-body');
    var top = (control.labels && control.labels.length) ? control.labels[0] : control;

    if (body) {
        body.scrollTop += top.getBoundingClientRect().top - body.getBoundingClientRect().top - 16;
    }
};


/**
 * Puts the reason of a refused save at the top of a drawer's body, in view and
 * in place of the last one; '' only takes the last one away. role="alert"
 * reads it out. The focus stays on the pressed button, or on the field the
 * refusal marked; when neither is in the drawer it goes to the reason.
 *
 * @param {?Element} drawer
 * @param {string} text one sentence a line
 * @param {string} close the close button's label
 */
window.pgSettingsDrawerSays = function (drawer, text, close) {

    var body = drawer ? drawer.querySelector('.pg-sm-drawer-body, .drawer-body') : null;

    if (!body) {
        return;
    }

    $(body).children('[data-pg-drawer-refusal]').remove();

    if (!text) {
        return;
    }

    var box = window.pgSettingsAlert(text, 'theme-danger', close).attr({ 'data-pg-drawer-refusal': '', tabindex: '-1' });
    var at = document.activeElement;

    $(body).prepend(box);

    // A marked field has been scrolled to; the reason comes into view as far
    // as the field stays there with it, the sentence under it (up to four
    // lines) included.
    var last = (at && body.contains(at) && at.classList.contains('is-invalid')) ? at : null;
    var held = body.scrollTop;

    body.scrollTop = 0;

    if (last && (last.getBoundingClientRect().bottom + 80 > body.getBoundingClientRect().bottom)) {
        body.scrollTop = held;
    }

    if (!at || (at === drawer) || !drawer.contains(at)) {
        box[0].focus({ preventScroll: true });
    }
};


/**
 * The sentences of a refused save that no field in view says. Pure.
 *
 * @param {string[]} errors every sentence of the refusal
 * @param {Object<string, string>} fields the marked fields' sentences by name
 * @param {string[]} seen the names whose sentence is in view
 * @return {string[]}
 */
window.pgSettingsUnsaid = function (errors, fields, seen) {

    var said = (seen || []).map(function (name) { return (fields || {})[name]; });

    return (errors || []).filter(function (sentence, index, all) {
        return sentence && (said.indexOf(sentence) === -1) && (all.indexOf(sentence) === index);
    });
};


/**
 * Whether a field, or the box drawn in its place (chips, a picked list), is
 * drawn: one in a hidden tab or step is not, nor is its sentence.
 */
window.pgSettingsFieldShown = function (control) {
    return [control, control.pgChipsBox, control.pgComboboxToggle].some(function (part) {
        return !!part && (part.getClientRects().length > 0);
    });
};


/**
 * A settings page after a save the server refused: what was typed is put back
 * over the cards, which were drawn from storage, and the refused fields are
 * marked with their sentence, the first one focused, its drawer opened when
 * it sits in one. A save sent from an open drawer is answered without a new
 * page and shown by this too, with no values: what was typed is still there.
 *
 * @param {HTMLFormElement} form
 * @param {{values: ?Object<string, string[]>, fields: Object<string, string>, errors: string[], drawer: string}} data
 *     values by control name (pg_settings_typed_values()), null when the
 *     typed values are gone or still there, and the marks alone are shown;
 *     errors: every sentence, those no field says stand in the drawer;
 *     drawer: the id of the drawer the save was made from or the save named
 */
window.pgSettingsRestore = function (form, data) {

    if (!form || !data) {
        return;
    }

    var values = data.values || null;
    var has = function (object, key) { return Object.prototype.hasOwnProperty.call(object, key); };
    var changed = [];

    if (values) {

        Array.prototype.forEach.call(form.elements, function (control) {

            var name = control.name;
            var type = String(control.type || '').toLowerCase();

            // The mark of what a form was drawn with goes back with what was
            // typed: over the fields drawn now it would hide what somebody
            // else changed.
            if ((type === 'hidden') && name && control.hasAttribute('data-pg-mark') && has(values, name)) {
                control.value = values[name][0];
                return;
            }

            if (!name || control.disabled || (control.tagName === 'BUTTON') || (control.tagName === 'FIELDSET')
                || /^(hidden|password|file|submit|button|reset|image)$/.test(type)) {
                return;
            }

            var posted = has(values, name) ? values[name] : null;

            // An unticked box is not posted at all: its absence is its value.
            if ((type === 'checkbox') || (type === 'radio')) {

                var on = !!posted && (posted.indexOf(control.value) !== -1);

                if (control.checked !== on) {
                    control.checked = on;
                    changed.push(control);
                }

                return;
            }

            if (posted === null) {
                return;
            }

            if (control.tagName === 'SELECT') {

                var moved = false;

                Array.prototype.forEach.call(control.options, function (option) {

                    var chosen = control.multiple
                        ? (posted.indexOf(option.value) !== -1)
                        : (option.value === posted[0]);

                    if (option.selected !== chosen) {
                        option.selected = chosen;
                        moved = true;
                    }
                });

                if (moved) {
                    changed.push(control);
                }

                return;
            }

            // Several controls of one name take the posted values in order.
            if (!posted.length) {
                return;
            }

            var value = posted.shift();

            if (control.value !== value) {
                control.value = value;
            }
        });

        // A box or a list that opens part of a card does so on change. A
        // native event: jQuery's trigger('change') reaches only handlers
        // bound through jQuery, and a card listening with addEventListener
        // (the Backups card's destination) kept the wrong fields shown.
        changed.forEach(function (control) {
            control.dispatchEvent(new Event('change', { bubbles: true }));
        });
    }

    var fields = data.fields || {};
    var first = null;
    var marked = [];
    var named = data.drawer ? document.getElementById(data.drawer) : null;

    // form.elements, not the form's descendants: a card's drawer (a mailbox,
    // a department) sits outside the form and joins its fields to it by
    // their form attribute, so a search inside the form never found them.
    var controls = Array.prototype.filter.call(form.elements, function (control) {
        return control.name && /^(INPUT|SELECT|TEXTAREA)$/.test(control.tagName) && (control.type !== 'hidden');
    });

    // The shut drawer a control sits in; null when it is in none or in an
    // open one.
    var shutDrawer = function (control) {
        var drawer = control.closest ? control.closest('dialog.drawer') : null;

        return (drawer && !drawer.open) ? drawer : null;
    };

    controls.forEach(function (control) {
        if (control.hasAttribute('data-pg-set-marked')) {
            control.removeAttribute('data-pg-set-marked');
            window.pgFieldInvalid(control, false);
        }
    });

    Object.keys(fields).forEach(function (name) {

        for (var i = 0; i < controls.length; i++) {

            var own = controls[i].name;

            if ((own !== name) && (own !== name + '[]') && (own.indexOf(name + '[') !== 0)) {
                continue;
            }

            controls[i].setAttribute('data-pg-set-marked', '');

            if (typeof window.pgFieldInvalid === 'function') {
                window.pgFieldInvalid(controls[i], true, fields[name]);
            }

            marked.push({ name: name, control: controls[i] });

            // One in a drawer has its fold in the drawer opened, the drawer
            // itself below.
            window.pgSettingsUnfold(controls[i], controls[i].closest('dialog.drawer'));

            if (!first && !controls[i].disabled) {
                // A field in the pane opens its folded row.
                if (!shutDrawer(controls[i])) {
                    window.pgSettingsFoldReveal(controls[i]);
                }

                if (controls[i].getClientRects().length || shutDrawer(controls[i])) {
                    first = controls[i];
                }
            }

            break;
        }
    });

    // A marked field loses the mark once it is edited; listened for on the
    // document, as a drawer's field is outside the form.
    $(document).off('change input', '[data-pg-set-marked]');
    $(document).on('change input', '[data-pg-set-marked]', function () {
        this.removeAttribute('data-pg-set-marked');
        window.pgFieldInvalid(this, false);
    });

    // The page loads with every drawer shut: one holding the refused field
    // opens again, so the mark and its sentence are seen where it was typed.
    // The drawer the save was made from comes before the others.
    marked.forEach(function (mark) {
        if (named && named.contains(mark.control) && !mark.control.disabled && !(first && named.contains(first))) {
            first = mark.control;
        }
    });

    var drawer = first ? shutDrawer(first) : null;

    if (!drawer && named && !named.open) {
        drawer = named;
    }

    // Focuses the field and says in its drawer what no field there says.
    var land = function (box) {

        if (first && box && box.contains(first)) {
            first.focus({ preventScroll: true });
            window.pgSettingsDrawerField(box, first);
        } else if (first) {
            first.focus();
        }

        if (!box) {
            return;
        }

        var seen = marked.filter(function (mark) {
            return box.contains(mark.control) && window.pgSettingsFieldShown(mark.control);
        }).map(function (mark) { return mark.name; });
        var left = window.pgSettingsUnsaid(data.errors, fields, seen).join('\n');

        window.pgSettingsDrawerSays(box, left || (seen.length ? '' : form.getAttribute('data-pgfailed')), form.getAttribute('data-pgclose'));
    };

    if (drawer && window.pgUI && window.pgUI.drawer) {
        window.pgUI.ready(function () {
            window.pgUI.drawer.show(drawer).then(function () {
                land(drawer);
            });
        });
    } else {
        land((first && first.closest('dialog.drawer')) || named);
    }
};


/* ---------------------------------------------------------------------------
 * A settings page's save from an open drawer.
 *
 * settings_<key>.php posts its form natively and is drawn again, every drawer
 * shut: a refused save threw away the drawer and the secrets typed in it. So
 * a save pressed while a drawer is open goes to the settings dialog's
 * endpoint (settings_pane.php), and the page moves on only once it is saved.
 * Any other save of the page is still posted by the browser.
 *
 * Listened for on window: every handler of the screen (a question before a
 * removal, the password manager's guard) has run by then, and it stands before
 * the double-press guard and the form keeper, which leave it alone.
 * -------------------------------------------------------------------------- */
(function () {

    var sending = false;

    window.addEventListener('pageshow', function () { sending = false; });

    // The open drawer the save was pressed in; the last one when it was
    // pressed in none (Ctrl+S).
    function openDrawer(button) {
        var open = document.querySelectorAll('dialog.drawer[open]');
        var own = (button && button.closest) ? button.closest('dialog.drawer[open]') : null;

        return own || open[open.length - 1] || null;
    }

    // As the browser would post it: a file by its name, lines ending in CRLF.
    function bodyOf(form, button) {
        var body = new URLSearchParams();

        new FormData(form).forEach(function (value, name) {
            body.append(name, (typeof value === 'string') ? value.replace(/\r?\n/g, '\r\n') : value.name);
        });

        if (button && button.name) {
            body.append(button.name, button.value);
        }

        return body;
    }

    window.addEventListener('submit', function (event) {

        var form = event.target;
        var button = event.submitter || null;

        if (event.defaultPrevented || !form || !form.getAttribute || (form.getAttribute('id') !== 'pg_settings_page_form')
            || !form.getAttribute('data-pgsave') || (button && (button.hasAttribute('formaction') || button.hasAttribute('formtarget')))) {
            return;
        }

        var drawer = openDrawer(button);

        if (sending) {
            event.preventDefault();
            return;
        }

        if (!drawer) {
            return;
        }

        event.preventDefault();

        var keeper = window.pgFormKeeper;
        var says = function (text) {
            window.pgSettingsDrawerSays(drawer, text, form.getAttribute('data-pgclose'));
        };

        // Nothing was stored: what is in the form is still unsaved work.
        var back = function () {
            sending = false;
            drawer.removeAttribute('aria-busy');

            if (keeper) {
                keeper.refused(form);
            }
        };

        var refuse = function (answer) {

            back();

            if (answer && (answer.status === 'invalid')) {
                window.pgSettingsRestore(form, {
                    values: null,
                    fields: answer.fields || {},
                    errors: answer.errors || [],
                    drawer: answer.drawer || drawer.id
                });
                return;
            }

            var why = (answer && answer.message) ? answer.message : form.getAttribute('data-pgfailed');

            if (!drawer.open && window.pgUI && window.pgUI.drawer) {
                window.pgUI.drawer.show(drawer).then(function () { says(why); });
            } else {
                says(why);
            }
        };

        sending = true;
        says('');
        drawer.setAttribute('aria-busy', 'true');

        (keeper ? keeper.maySend(function () { window.pgSubmitConfirmed(form, button); }, says) : Promise.resolve(true)).then(function (yes) {

            if (!yes) {
                back();
                return;
            }

            window.fetch(form.getAttribute('data-pgsave'), {
                method: 'POST',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { 'Accept': 'application/json' },
                body: bodyOf(form, button)
            }).then(function (response) {
                // A page in place of the answer (a server error, a sign-in
                // screen) is no answer.
                return response.json().catch(function () { return null; });
            }, function () {
                return null;
            }).then(function (answer) {

                var token = form.querySelector('input[type="hidden"][name="token"]');

                if (token && answer && answer.token) {
                    token.value = answer.token;
                }

                if (!answer || (answer.status !== 'success') || !answer.go) {
                    refuse(answer);
                    return;
                }

                if (keeper) {
                    keeper.leaving(form);
                }

                var here = window.location.href.split('#')[0];

                window.location.assign(answer.go);

                // An address with a # of this very page only scrolls it.
                if ((answer.go.indexOf('#') !== -1) && (new URL(answer.go, here).href.split('#')[0] === here)) {
                    window.location.reload();
                }
            });
        });
    });
}());


/* ---------------------------------------------------------------------------
 * A settings page's guard against a password manager's fill.
 *
 * settings_<key>.php draws the same cards and drawers as the Settings dialog
 * and posts them natively (form pg_settings_page_form). A manager that took a
 * drawer's Hostname, Username and Password for a sign-in form wrote the saved
 * user name ("admin") into Hostname and Username, and the next Save of the
 * screen stored it (#13020). The page gets the dialog's defence: every text
 * field of the form -- card, drawer or sheet, all in form.elements -- is held
 * shut until a person reaches for it, and a change nobody made is put back
 * and named in a notice. Whose a change is: pgSettingsFill.owns().
 * ------------------------------------------------------------------------- */
(function () {

    var form = null;
    var held = null;            // [control, value, times put back]
    var heldSet = null;
    var gesture = 0;            // when a person last did something
    var landed = null;          // the control it landed on, while it keeps the focus
    var left = null;            // the control a press just moved on from, until it loses the focus
    var writer = false;         // whether it landed on a widget that writes fields
    var wrote = 0;              // when, a key that only carries the focus on left out
    var typed = new Set();      // controls a trusted beforeinput reached
    var filled = [];            // the names of the fields put back
    var reviewing = 0;

    function valueOf(control) {

        if ((control.type === 'checkbox') || (control.type === 'radio')) {
            return control.checked ? '1' : '';
        }

        return String(control.value);
    }

    function putBack(entry) {

        if ((entry[0].type === 'checkbox') || (entry[0].type === 'radio')) {
            entry[0].checked = (entry[1] === '1');
        } else {
            entry[0].value = entry[1];
            pgSettingsFill.redraw(entry[0]);
        }
    }

    // As the dialog's keep(): a hidden control, an <output> and a shut
    // textarea are written by this software (tokens, tag fields, a slider's
    // bubble, code editors).
    function keep(control) {

        if (!held || (control.type === 'hidden') || (control.type === 'output') || heldSet.has(control)) {
            return;
        }

        if ((control.offsetParent === null) && (control.tagName === 'TEXTAREA')) {
            return;
        }

        heldSet.add(control);
        held.push([control, valueOf(control)]);
        pgSettingsFill.latch(control);
    }

    function controls() {

        return form ? Array.prototype.slice.call(form.elements) : [];
    }

    function mine(target) {

        return !!(form && target && (target.form === form));
    }

    // The control judged as the one the hand is on: the one given, else the
    // one the last gesture landed on.
    function sweep(on) {

        if (!held) {
            return 0;
        }

        var hand = { age: wrote ? (Date.now() - wrote) : Infinity, landed: on || landed, writer: writer, typed: false };
        var putback = 0;

        for (var i = 0; i < held.length; i++) {

            var control = held[i][0];

            if (!control.form || (valueOf(control) === held[i][1])) {
                continue;
            }

            hand.typed = typed.has(control);

            if (pgSettingsFill.owns(control, hand)) {
                held[i][1] = valueOf(control);
                typed.delete(control);
                continue;
            }

            held[i][2] = (held[i][2] || 0) + 1;
            putBack(held[i]);
            putback++;

            var name = pgSettingsFill.label(control);

            if (name && (filled.indexOf(name) < 0)) {
                filled.push(name);
            }
        }

        if (putback) {
            say();
        }

        return putback;
    }

    // One warning toast, naming every field put back so far; the toast stack
    // keeps a single copy of the same text.
    function say() {

        if (typeof window.pgToast !== 'function') {
            return;
        }

        var list = pgSettingsFill.named(form.getAttribute('data-pgfilledlist'), filled);

        window.pgToast({
            message: (form.getAttribute('data-pgfilled') || '') + (list ? ' ' + list : ''),
            variant: 'warning'
        });
    }

    function review() {

        window.clearTimeout(reviewing);
        reviewing = window.setTimeout(function () {
            sweep();
            controls().forEach(keep);
        }, 120);
    }

    function hold() {

        held = [];
        heldSet = new Set();
        controls().forEach(keep);
    }

    function start() {

        form = document.getElementById('pg_settings_page_form');

        if (!form) {
            return;
        }

        // Shut at once, held once the page's ready handlers have run: a
        // refused save's typed values (pgSettingsRestore) and a card's own
        // set-up are the page's, not a fill.
        controls().forEach(pgSettingsFill.latch);
        window.setTimeout(hold, 0);

        // Only a trusted event is a person: a manager focuses a field and
        // dispatches a keydown of its own before it writes.
        var gestureKey = false;
        var hand = function (event, key) {

            if (!event.isTrusted) {
                return;
            }

            pgSettingsFill.unlatch(event.target);

            // What changed before the hand moves on is judged by where it
            // was. An input mask writes the typed characters itself and stops
            // the key, so no beforeinput tells of them, and a box left sooner
            // than review() runs lost its last ones (2500 stored as 25). It
            // also keeps a fill from passing for the next key's work.
            var control = pgSettingsFill.controlOf(event.target);

            if (control !== landed) {
                sweep();
                left = landed;
            }

            gesture = Date.now();
            landed = control;
            if (!pgSettingsFill.passes(event)) {
                wrote = gesture;
                writer = pgSettingsFill.writes(landed);
            }
            gestureKey = key;
            review();
        };

        document.addEventListener('pointerdown', function (event) { hand(event, false); }, true);
        document.addEventListener('keydown', function (event) { hand(event, true); }, true);

        // A focus opens a shut field only right after a person's key, or a
        // press on that field or on no field (a tag box, a select2 box).
        // Leaving the control the gesture landed on ends its claim.
        document.addEventListener('focusin', function (event) {

            var control = pgSettingsFill.controlOf(event.target);

            if (((Date.now() - gesture) < pgSettingsFill.WINDOW)
                && (gestureKey || !landed || (landed === control))) {
                pgSettingsFill.unlatch(event.target);
            }

            if (control !== landed) {
                landed = null;
            }
        }, true);

        // Before the next field takes the focus, and before a password
        // manager hears that it did. A mask tidies its box as it is left
        // ("12." becomes 12), after the press that moved on.
        document.addEventListener('focusout', function (event) {

            var control = pgSettingsFill.controlOf(event.target);

            if (control && ((control === landed) || (control === left))) {
                sweep(control);
            }

            left = null;
        }, true);

        document.addEventListener('beforeinput', function (event) {

            var control = event.isTrusted ? pgSettingsFill.controlOf(event.target) : null;

            if (control && mine(control)) {
                typed.add(control);
            }
        }, true);

        document.addEventListener('paste', function (event) {
            if (event.isTrusted && mine(document.activeElement)) {
                gesture = Date.now();
                landed = document.activeElement;
                writer = false;
                gestureKey = false;
            }
        }, true);

        document.addEventListener('input', function (event) { if (mine(event.target)) { review(); } }, true);
        document.addEventListener('change', function (event) { if (mine(event.target)) { review(); } }, true);

        // Kaspersky writes the value onto the control and raises nothing.
        // Also while a gesture is fresh: a "Generate" that writes a moment
        // after its click raises no event, and only this tick sees it.
        window.setInterval(function () {
            if (held) {
                sweep();
            }
        }, 600);

        // The last moment: a value a manager wrote back after being put back
        // is not posted. The operator's own edits were adopted as made, but
        // for the box they are still in: Enter sends the form before review().
        form.addEventListener('submit', function () {

            if (!held) {
                return;
            }

            for (var g = 0; g < held.length; g++) {
                if (held[g][2] && (valueOf(held[g][0]) !== held[g][1])
                    && !pgSettingsFill.owns(held[g][0], { age: Infinity, landed: landed, writer: false, typed: typed.has(held[g][0]) })) {
                    putBack(held[g]);
                }
            }
        }, true);

        // A card's script that writes a field with nobody's hand on the page
        // says so, as in the dialog.
        var dialogAdopt = window.pgSettingsAdopt;

        window.pgSettingsAdopt = function (list) {

            if (typeof dialogAdopt === 'function') {
                dialogAdopt(list);
            }

            if (!held) {
                return;
            }

            Array.prototype.forEach.call(list || [], function (control) {
                for (var i = 0; i < held.length; i++) {
                    if (held[i][0] === control) {
                        held[i][1] = valueOf(control);
                    }
                }
            });
        };
    }

    $(start);
})();


// A settings page's own check before it posts (a pattern, a number's range):
// the browser cannot point at a field in a shut drawer or a folded row, so
// Save did nothing at all. The first such field of a submit has its drawer or
// row opened and the browser's sentence shown on it.
(function () {

    var pointed = false;

    document.addEventListener('invalid', function (event) {

        var control = event.target;
        var form = control ? control.form : null;

        if (pointed || !form || (form.id !== 'pg_settings_page_form')) {
            return;
        }

        // A shut drawer keeps its box off screen, so a box says nothing there.
        var drawer = control.closest('dialog.drawer');

        if (drawer ? drawer.open : control.getClientRects().length) {
            return;
        }

        pointed = true;
        window.setTimeout(function () { pointed = false; }, 0);
        var show = function () {
            window.pgSettingsUnfold(control, drawer);
            control.focus();
            control.reportValidity();
        };

        if (!drawer) {
            window.pgSettingsFoldReveal(control);
            show();
        } else if (!window.pgUI || !window.pgUI.drawer) {
            show();
        } else {
            window.pgUI.drawer.show(drawer).then(show);
        }
    }, true);
})();


// A settings page posts its form natively; a ticked box that asks first, or a
// form that asks itself (data-pg-confirm), holds the submit until the answer.
// The settings dialog asks in its own save().
$(document).on('submit', 'form', function (event) {

    var form = this;

    if (form.closest('#pg_settings_modal') || form.hasAttribute('data-pg-confirmed')) {
        form.removeAttribute('data-pg-confirmed');
        return;
    }

    var asking = window.pgConfirmTicked(form) || window.pgConfirmForm(form);

    if (!asking) {
        return;
    }

    event.preventDefault();

    var submitter = (event.originalEvent && event.originalEvent.submitter) || null;

    asking.then(function (yes) {

        if (!yes) {
            return;
        }

        window.pgSubmitConfirmed(form, submitter);
    });
});

/**
 * Sends a form again after a yes, as the pressed button would have. With
 * requestSubmit() the submit event runs once more and the handler above lets
 * it through (data-pg-confirmed). A browser without it (Safari before 16)
 * gets submit(), which fires no submit event and sends no button: the
 * button's name and value go along in a hidden field, and the mark is taken
 * off at once, or a form whose answer leaves the page where it is (a
 * download) would skip the question the next time.
 *
 * @param {HTMLFormElement} form
 * @param {?Element} submitter the button that submitted it
 */
window.pgSubmitConfirmed = function (form, submitter) {

    var by = (submitter && (submitter.form === form)) ? submitter : null;

    if (typeof form.requestSubmit === 'function') {
        form.setAttribute('data-pg-confirmed', '');
        form.requestSubmit(by || undefined);
        return;
    }

    var held = null;

    if (by && by.name) {
        held = form.ownerDocument.createElement('input');
        held.type = 'hidden';
        held.name = by.name;
        held.value = by.value || '';
        form.appendChild(held);
    }

    form.submit();

    // The page usually leaves; one that stays (a download) sends the next
    // press with its own button only.
    if (held && held.parentNode) {
        window.setTimeout(function () {
            if (held.parentNode) {
                held.parentNode.removeChild(held);
            }
        }, 0);
    }
};

/* ---------------------------------------------------------------------------
 * A field that keeps only what the person writes in it.
 *
 * A text field carrying data-pg-own-value (a user's Username on Create User
 * and Edit User) is never filled in for the person: a password manager that
 * takes it for a sign-in name writes the saved one ("admin") into it, over
 * what was typed or into an account that was only opened and saved.
 *
 * The browser announces the person's own edits (typing, paste, drop, undo,
 * an input method) with a trusted beforeinput event; a fill comes without
 * one, whether it raises an input event (the browser's autofill, an
 * extension) or none at all. A value that arrives without one is taken back
 * to the field's last own value, on input, on change and, for a fill that
 * raised nothing, when the form is sent. The value the page brought is the
 * first own value.
 * ------------------------------------------------------------------------- */
(function () {

    var OWN = 'input[data-pg-own-value], textarea[data-pg-own-value]';

    function own(target) {

        if (!target || !target.matches || !target.matches(OWN)) {
            return null;
        }

        if (target.pgOwnValue === undefined) {
            target.pgOwnValue = target.defaultValue;
        }

        return target;
    }

    function takeBack(field) {

        if (field.value !== field.pgOwnValue) {
            field.value = field.pgOwnValue;
        }
    }

    document.addEventListener('beforeinput', function (event) {

        var field = own(event.target);

        if (field && event.isTrusted) {
            field.pgOwnWriting = true;
        }
    }, true);

    document.addEventListener('input', function (event) {

        var field = own(event.target);

        if (!field) {
            return;
        }

        if (field.pgOwnWriting) {
            field.pgOwnWriting = false;
            field.pgOwnValue = field.value;
            return;
        }

        takeBack(field);
    }, true);

    document.addEventListener('change', function (event) {

        var field = own(event.target);

        if (field) {
            takeBack(field);
        }
    }, true);

    document.addEventListener('submit', function (event) {

        var form = event.target;

        if (!form || !form.querySelectorAll) {
            return;
        }

        Array.prototype.forEach.call(form.querySelectorAll(OWN), function (field) {
            takeBack(own(field));
        });
    }, true);
}());

/* ---------------------------------------------------------------------------
 * Sortable tables.
 *
 * A table that carries data-pg-sort gets buttons in its column headings: a
 * click sorts the body by that column, the second click reverses it and the
 * third puts the rows back in the order the server sent them.
 *
 * Shift+click sorts by more than one column: it adds the column as the next
 * level, ascending, and on a column already sorted by turns ascending into
 * descending and descending into gone, leaving the other levels as they
 * are. Each level orders the rows the one before it leaves equal, and once
 * there is more than one, every sorted heading shows its number.
 *
 * A cell sorts by its data-sort value when it has one (a date as Ymd, an
 * amount in minor units), else by data-order, else by its text. A column whose
 * values are all numbers sorts as numbers, anything else as text in the page's
 * language; empty cells go last either way. A heading marked
 * data-pg-sort="none", an empty heading and one that spans columns stay plain.
 *
 * A row marked data-pg-sort-fixed ("nothing here yet", a subtotal) stays at
 * the end - at the top with data-pg-sort-fixed="top", for an opening balance
 * - and a row marked data-pg-sort-with-prev moves with the row above it. The
 * last choice is remembered per page and table for this viewer when the
 * browser lets the page keep it.
 *
 * Lists the server sorts (pg_list_sort_heading()) take Shift+click the same
 * way; their headings are links, and the one Shift+click follows is in
 * data-pg-sort-add.
 * ------------------------------------------------------------------------- */
(function () {
    'use strict';

    var collator = (window.Intl && window.Intl.Collator)
        ? new window.Intl.Collator(document.documentElement.lang || undefined, { numeric: true, sensitivity: 'base' })
        : null;

    function say(key) {
        return (typeof window.pgLang === 'function') ? window.pgLang(key) : key;
    }

    function addStyle() {
        if (document.getElementById('pg_sort_style')) {
            return;
        }

        var style = document.createElement('style');
        style.id = 'pg_sort_style';
        style.textContent = '.pg-sort-btn{background:none;border:0;padding:0;margin:0;color:inherit;font:inherit;'
            + 'text-transform:inherit;letter-spacing:inherit;text-align:inherit;display:inline-flex;align-items:center;'
            + 'gap:.3em;cursor:pointer;white-space:nowrap}'
            + '.pg-sort-btn:focus-visible{outline:2px solid var(--pg-primary-ink);outline-offset:2px;border-radius:2px}'
            + '.pg-sort-btn .pg-sort-icon{opacity:.35;font-size:.8em}'
            + '.pg-sort-btn .pg-sort-rank{font-size:.8em}'
            + 'th[data-pg-sort-level] .pg-sort-btn .pg-sort-icon{opacity:1}'
            + '@media print{.pg-sort-btn .pg-sort-icon,.pg-sort-btn .pg-sort-rank{display:none}}';
        document.head.appendChild(style);
    }

    function storageKey(table) {
        var tables = document.querySelectorAll('table[data-pg-sort]');
        var position = Array.prototype.indexOf.call(tables, table);

        return 'pgSort:' + window.location.pathname + ':' + (table.id || ('t' + position));
    }

    // Levels as text, "3:desc,1:asc": what the table carries in
    // data-pg-sort-state and what is remembered. A single "3:asc" kept
    // before there were levels reads as one level.
    function serialize(levels) {
        return levels.map(function (level) {
            return level.column + ':' + level.direction;
        }).join(',');
    }

    function parse(text) {
        var levels = [];
        var seen = {};

        String(text || '').split(',').forEach(function (pair) {
            var parts = pair.split(':');

            if ((parts.length === 2) && /^\d+$/.test(parts[0]) && ((parts[1] === 'asc') || (parts[1] === 'desc')) && !seen[parts[0]]) {
                seen[parts[0]] = true;
                levels.push({ column: parseInt(parts[0], 10), direction: parts[1] });
            }
        });

        return levels;
    }

    function rankOf(levels, column) {
        for (var i = 0; i < levels.length; i++) {
            if (levels[i].column === column) {
                return i;
            }
        }

        return -1;
    }

    function remember(table, levels) {
        try {
            if (levels.length) {
                window.localStorage.setItem(storageKey(table), serialize(levels));
            } else {
                window.localStorage.removeItem(storageKey(table));
            }
        } catch (error) {
            // Storage refused (private window, blocked site data): the sort
            // still works, it is just not remembered.
        }
    }

    function recalled(table) {
        try {
            return parse(window.localStorage.getItem(storageKey(table)));
        } catch (error) {
            // Nothing kept, or nothing can be.
        }

        return [];
    }

    // The cell under a column, counting the columns a wider cell spans.
    function cellAt(row, column) {
        var position = 0;

        for (var i = 0; i < row.cells.length; i++) {
            var span = row.cells[i].colSpan || 1;

            if ((column >= position) && (column < position + span)) {
                return row.cells[i];
            }

            position += span;
        }

        return null;
    }

    function rawValue(cell) {
        if (!cell) {
            return '';
        }

        if (cell.hasAttribute('data-sort')) {
            return cell.getAttribute('data-sort');
        }

        if (cell.hasAttribute('data-order')) {
            return cell.getAttribute('data-order');
        }

        return (cell.textContent || '').replace(/\s+/g, ' ').trim();
    }

    // The body split into what moves together: a row and the rows riding
    // with it. Fixed rows are set apart and put back at the end.
    function groupsOf(body) {
        var groups = [];
        var fixed = [];
        var top = [];

        Array.prototype.forEach.call(body.rows, function (row) {
            if (row.getAttribute('data-pg-sort-fixed') === 'top') {
                top.push(row);
            } else if (row.hasAttribute('data-pg-sort-fixed')) {
                fixed.push(row);
            } else if (row.hasAttribute('data-pg-sort-with-prev') && groups.length) {
                groups[groups.length - 1].rows.push(row);
            } else {
                groups.push({ lead: row, rows: [row] });
            }
        });

        return { groups: groups, fixed: fixed, top: top };
    }

    // No levels puts the rows back in the order the server sent them.
    function sortBody(body, levels) {
        var split = groupsOf(body);
        var numeric = levels.map(function () {
            return true;
        });

        split.groups.forEach(function (group) {
            group.order = parseInt(group.lead.getAttribute('data-pg-sort-index') || '0', 10);
            group.values = levels.map(function (level, index) {
                var value = rawValue(cellAt(group.lead, level.column));

                if ((value !== '') && !isFinite(Number(value))) {
                    numeric[index] = false;
                }

                return value;
            });
        });

        function compare(a, b, index) {
            var x = a.values[index];
            var y = b.values[index];

            if ((x === '') !== (y === '')) {
                return (x === '') ? 1 : -1;
            }

            var result;

            if (numeric[index]) {
                result = Number(x) - Number(y);
            } else if (collator) {
                result = collator.compare(x, y);
            } else {
                result = (x < y) ? -1 : ((x > y) ? 1 : 0);
            }

            return (levels[index].direction === 'desc') ? -result : result;
        }

        split.groups.sort(function (a, b) {
            for (var i = 0; i < levels.length; i++) {
                var result = compare(a, b, i);

                if (result !== 0) {
                    return result;
                }
            }

            return a.order - b.order;
        });

        var fragment = document.createDocumentFragment();

        split.top.forEach(function (row) {
            fragment.appendChild(row);
        });
        split.groups.forEach(function (group) {
            group.rows.forEach(function (row) {
                fragment.appendChild(row);
            });
        });
        split.fixed.forEach(function (row) {
            fragment.appendChild(row);
        });

        body.appendChild(fragment);
    }

    function show(table, levels) {
        Array.prototype.forEach.call(table.querySelectorAll('th[data-pg-sort-column]'), function (heading) {
            var rank = rankOf(levels, parseInt(heading.getAttribute('data-pg-sort-column'), 10));
            var direction = (rank >= 0) ? levels[rank].direction : '';
            var icon = heading.querySelector('.pg-sort-icon');
            var number = heading.querySelector('.pg-sort-rank');
            var button = heading.querySelector('.pg-sort-btn');

            // aria-sort goes on one heading at a time: the leading level's.
            if (rank === 0) {
                heading.setAttribute('aria-sort', (direction === 'asc') ? 'ascending' : 'descending');
            } else {
                heading.removeAttribute('aria-sort');
            }

            if (direction) {
                heading.setAttribute('data-pg-sort-level', String(rank + 1));
            } else {
                heading.removeAttribute('data-pg-sort-level');
            }

            if (icon) {
                icon.className = 'pg-sort-icon bi ' + (direction ? ((direction === 'asc') ? 'bi-caret-up-fill' : 'bi-caret-down-fill') : 'bi-arrow-down-up');
            }

            if (number) {
                number.className = 'pg-sort-rank bi ' + (((levels.length > 1) && (rank >= 0) && (rank < 9)) ? ('bi-' + (rank + 1) + '-circle-fill') : 'd-none');
            }

            if (button) {
                button.title = direction ? say((direction === 'asc') ? 'Ascending' : 'Descending') : say('Sort (Shift+click adds a level)');
            }
        });
    }

    function apply(table, levels) {
        Array.prototype.forEach.call(table.tBodies, function (body) {
            sortBody(body, levels);
        });

        table.setAttribute('data-pg-sort-state', serialize(levels));
        show(table, levels);
    }

    function prepare(table) {
        if (table.hasAttribute('data-pg-sort-ready') || table.classList.contains('chart') || !table.tHead) {
            return;
        }

        table.setAttribute('data-pg-sort-ready', '1');
        addStyle();

        // The order the server sent, to come back to on the third click.
        Array.prototype.forEach.call(table.tBodies, function (body) {
            groupsOf(body).groups.forEach(function (group, index) {
                group.lead.setAttribute('data-pg-sort-index', String(index));
            });
        });

        var rows = table.tHead.rows;
        var headingRow = rows.length ? rows[rows.length - 1] : null;

        if (!headingRow) {
            return;
        }

        var position = 0;

        Array.prototype.forEach.call(headingRow.cells, function (heading) {
            var column = position;
            var span = heading.colSpan || 1;

            position += span;

            if ((span !== 1) || (heading.getAttribute('data-pg-sort') === 'none')
                || ((heading.textContent || '').trim() === '') || heading.querySelector('input, select, button')) {
                return;
            }

            var button = document.createElement('button');
            var icon = document.createElement('i');
            var number = document.createElement('i');

            button.type = 'button';
            button.className = 'pg-sort-btn';
            button.title = say('Sort (Shift+click adds a level)');

            while (heading.firstChild) {
                button.appendChild(heading.firstChild);
            }

            icon.className = 'pg-sort-icon bi bi-arrow-down-up';
            icon.setAttribute('aria-hidden', 'true');
            number.className = 'pg-sort-rank bi d-none';
            number.setAttribute('aria-hidden', 'true');
            button.appendChild(icon);
            button.appendChild(number);
            heading.appendChild(button);
            heading.setAttribute('data-pg-sort-column', String(column));

            button.addEventListener('click', function (event) {
                var levels = parse(table.getAttribute('data-pg-sort-state'));
                var rank = rankOf(levels, column);

                if (event.shiftKey) {
                    if (rank < 0) {
                        levels.push({ column: column, direction: 'asc' });
                    } else if (levels[rank].direction === 'asc') {
                        levels[rank].direction = 'desc';
                    } else {
                        levels.splice(rank, 1);
                    }
                } else {
                    var current = (rank === 0) ? levels[0].direction : '';
                    var next = (current === 'asc') ? 'desc' : ((current === 'desc') ? '' : 'asc');

                    levels = next ? [{ column: column, direction: next }] : [];
                }

                apply(table, levels);
                remember(table, levels);
            });
        });

        var kept = recalled(table).filter(function (level) {
            return table.querySelector('th[data-pg-sort-column="' + level.column + '"]');
        });

        if (kept.length) {
            apply(table, kept);
        }
    }

    // Shift+click on a heading of a list the server sorts follows the
    // address that keeps the other levels. One listener on the document
    // covers the headings of every list on the page.
    document.addEventListener('click', function (event) {
        var link = (event.shiftKey && event.target.closest) ? event.target.closest('a[data-pg-sort-add]') : null;

        if (link) {
            event.preventDefault();
            window.location.href = link.getAttribute('data-pg-sort-add');
        }
    });

    // Shift+mousedown would otherwise select the heading's text.
    document.addEventListener('mousedown', function (event) {
        if (event.shiftKey && event.target.closest && event.target.closest('a[data-pg-sort-add], .pg-sort-btn')) {
            event.preventDefault();
        }
    });

    window.pgSortTables = function (root) {
        Array.prototype.forEach.call((root || document).querySelectorAll('table[data-pg-sort]'), prepare);
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            window.pgSortTables(document);
        });
    } else {
        window.pgSortTables(document);
    }
})();

/* -------------------------------------------------------------------------
 * Quick edit on list tables: a cell changed in place, without leaving the
 * list (pg_list_edit_table() and pg_list_edit_cell() in
 * includes/fn/output.php).
 *
 * A cell marked data-pg-edit opens an input on a click, a tap, Enter or F2.
 * Enter or leaving the input saves, Escape puts the cell back as it was, Tab
 * saves and opens the same column on the next row (Shift+Tab: the row
 * before). A choice list saves as soon as something is picked with the
 * pointer or in its opened list; an arrow key on the closed list only moves
 * the choice, which Enter, Tab or leaving the list saves. The value
 * goes to the table's data-pg-edit-url with the session token; the answer
 * redraws the cell from what was stored, and the other cells of the row it
 * names. A refusal, or a request that never got an answer, puts the cell back
 * and says why.
 *
 * Ctrl, Cmd or Shift with the click belongs to the row selection
 * (multiselectCheckbox) and opens nothing, and so does a click that ends a
 * text selection. The input has no name, so it never travels with the form
 * the table sits in, and its keys stay with it: Enter does not submit that
 * form and Ctrl+S saves the cell rather than the page's form.
 * ------------------------------------------------------------------------- */
(function () {
    'use strict';

    function say(key) {
        return (typeof window.pgLang === 'function') ? window.pgLang(key) : key;
    }

    function addStyle() {
        if (document.getElementById('pg_list_edit_style')) {
            return;
        }

        // Only the cells this editor opens: those of a table carrying
        // data-pg-edit-url (open() below). The list table driver's cells carry
        // data-pg-edit too, for its own quick edit mode (pg_list_table_edit.js),
        // and a click there selects the row: the pencil promised an editor
        // that never opened, and in the mode it stood after the block-level
        // field on a line of its own, so the field sat at the top of a taller
        // row while the text cells stayed centred.
        var style = document.createElement('style');
        style.id = 'pg_list_edit_style';
        style.textContent = 'table[data-pg-edit-url] td[data-pg-edit]{cursor:pointer}'
            + 'table[data-pg-edit-url] td[data-pg-edit]:focus-visible{outline:2px solid var(--pg-primary-ink);outline-offset:-2px}'
            + 'table[data-pg-edit-url] td[data-pg-edit]:not([data-pg-editing]):not([data-pg-edit-busy])::after{content:"\\f4cb";font-family:bootstrap-icons;'
            + 'font-style:normal;font-weight:400;font-size:.75rem;line-height:1;margin-inline-start:.35em;vertical-align:.05em;'
            + 'color:var(--pg-fg-2);opacity:0}'
            + 'table[data-pg-edit-url] td[data-pg-edit]:hover::after,table[data-pg-edit-url] td[data-pg-edit]:focus::after{opacity:.9}'
            + '@media (hover:none){table[data-pg-edit-url] td[data-pg-edit]:not([data-pg-editing])::after{opacity:.55}}'
            + 'table[data-pg-edit-url] td[data-pg-editing]{cursor:auto}'
            + 'table[data-pg-edit-url] td[data-pg-editing] .form-control,table[data-pg-edit-url] td[data-pg-editing] select.form-control{min-width:7rem}'
            + 'table[data-pg-edit-url] td.pg-edit-saved{animation:pgEditSaved 1.2s ease-out}'
            + 'table[data-pg-edit-url] td.pg-edit-failed{animation:pgEditFailed 1.6s ease-out}'
            + '@keyframes pgEditSaved{from{background-color:color-mix(in srgb, var(--pg-success) 30%, transparent)}to{background-color:transparent}}'
            + '@keyframes pgEditFailed{from{background-color:color-mix(in srgb, var(--pg-danger) 30%, transparent)}to{background-color:transparent}}'
            + '@media (prefers-reduced-motion:reduce){table[data-pg-edit-url] td.pg-edit-saved,table[data-pg-edit-url] td.pg-edit-failed{animation:none}}'
            + '@media print{table[data-pg-edit-url] td[data-pg-edit]::after{display:none}}';
        document.head.appendChild(style);
    }

    function quote(name) {
        return (window.CSS && window.CSS.escape) ? window.CSS.escape(name) : String(name).replace(/[^\w-]/g, '');
    }

    function columnsOf(table) {
        if (!table.pgEditColumns) {
            try {
                table.pgEditColumns = JSON.parse(table.getAttribute('data-pg-edit-columns') || '{}') || {};
            } catch (error) {
                table.pgEditColumns = {};
            }
        }

        return table.pgEditColumns;
    }

    function tokenFor(table) {
        if (typeof window.software_token === 'string' && window.software_token !== '') {
            return window.software_token;
        }

        var form = table.closest('form');
        var field = (form || document).querySelector('input[name="token"]');

        return field ? field.value : '';
    }

    // The new look of a cell from the answer: content, classes, tip and the
    // value a table sorted in the browser orders it by. An editable cell
    // keeps its hint when the answer has no tip of its own.
    function paint(cell, view) {
        if (typeof view.html === 'string') {
            cell.innerHTML = view.html;
        }

        if (typeof view['class'] === 'string') {
            cell.className = view['class'];
        }

        if (typeof view.title === 'string') {
            if (view.title !== '') {
                cell.setAttribute('title', view.title);
            } else if (!cell.hasAttribute('data-pg-edit')) {
                cell.removeAttribute('title');
            }
        }

        if ((view.sort !== undefined) && (view.sort !== null)) {
            cell.setAttribute('data-sort', String(view.sort));
        }
    }

    function flash(cell, name) {
        cell.classList.remove('pg-edit-saved', 'pg-edit-failed');
        void cell.offsetWidth;
        cell.classList.add(name);

        window.setTimeout(function () {
            cell.classList.remove(name);
        }, 1700);
    }

    // The same column on the next row (or the one before) that can change;
    // false when there is none (Tab on the last row, Shift+Tab on the first).
    function step(cell, direction) {
        var field = cell.getAttribute('data-pg-edit');
        var row = cell.closest('tr');

        while (row) {
            row = (direction > 0) ? row.nextElementSibling : row.previousElementSibling;

            var next = row ? row.querySelector('td[data-pg-edit="' + quote(field) + '"]') : null;

            if (next && !next.hasAttribute('data-pg-edit-busy')) {
                open(next);
                return true;
            }
        }

        return false;
    }

    function close(state) {
        state.cell.removeAttribute('data-pg-editing');
        state.cell.removeAttribute('data-pg-edit-busy');
        state.cell.removeAttribute('aria-busy');
    }

    function failed(state, message) {
        close(state);
        state.cell.innerHTML = state.html;
        flash(state.cell, 'pg-edit-failed');

        message = message || say('The change could not be saved. Check the connection and try again.');

        if (typeof window.pgToast === 'function') {
            window.pgToast({ message: message, variant: 'danger', delay: 6000 });
        } else {
            window.alert(message);
        }
    }

    function saved(state, data) {
        var cell = state.cell;
        var row = cell.closest('tr');

        close(state);
        paint(cell, data);

        if ((data.value !== undefined) && (data.value !== null)) {
            cell.setAttribute('data-pg-edit-value', String(data.value));
        }

        if (row && data.cells && (typeof data.cells === 'object')) {
            Object.keys(data.cells).forEach(function (name) {
                var other = row.querySelector('[data-pg-cell="' + quote(name) + '"], td[data-pg-edit="' + quote(name) + '"]');

                if (other && (other !== cell)) {
                    paint(other, data.cells[name]);
                }
            });
        }

        flash(cell, 'pg-edit-saved');

        // A screen whose row holds more than its cells (filter data, a
        // button's name) follows the saved answer from here.
        if (typeof window.CustomEvent === 'function') {
            cell.dispatchEvent(new window.CustomEvent('pg:list-edit-saved', { bubbles: true, detail: data }));
        }
    }

    function send(state, value, shown) {
        var cell = state.cell;
        var body = new FormData();
        var spinner = document.createElement('span');

        // What was typed stays on screen, with a spinner, until the answer.
        cell.removeAttribute('data-pg-editing');
        cell.setAttribute('data-pg-edit-busy', '');
        cell.setAttribute('aria-busy', 'true');
        cell.textContent = shown;
        spinner.className = 'spinner-border spinner-border-sm ms-3';
        spinner.setAttribute('aria-hidden', 'true');
        cell.appendChild(spinner);

        body.append('pg_list_edit', '1');
        body.append('field', cell.getAttribute('data-pg-edit'));
        body.append('id', cell.getAttribute('data-pg-edit-id') || '');
        body.append('value', value);

        window.pgPanelToken.ask(function () {
            body.set('token', tokenFor(state.table));

            return window.fetch(state.table.getAttribute('data-pg-edit-url'), {
                method: 'POST',
                body: body,
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' }
            }).then(function (response) {
                return response.json().then(function (data) {
                    return data;
                }, function () {
                    return null;
                });
            });
        }).then(function (data) {
            if (data && data.ok) {
                saved(state, data);
            } else {
                failed(state, (data && data.message) ? String(data.message) : '');
            }
        }, function () {
            failed(state, '');
        });
    }

    // direction: 1 or -1 opens the same column on the next or the previous
    // row; refocus puts the keyboard back on the cell (Enter, Ctrl+S), which
    // a click elsewhere must not do.
    function commit(state, direction, refocus) {
        if (state.done) {
            return;
        }

        state.done = true;

        var control = state.control;
        var value = (control.tagName === 'SELECT') ? control.value : control.value.trim();

        if (value === state.value) {
            close(state);
            state.cell.innerHTML = state.html;
        } else {
            send(state, value, (control.tagName === 'SELECT') ? control.options[control.selectedIndex].text : value);
        }

        // With no row to go on to, the cell keeps the focus: its input has
        // just left the page, which would drop the focus to <body>.
        if (direction) {
            if (!step(state.cell, direction)) {
                state.cell.focus();
            }
        } else if (refocus) {
            state.cell.focus();
        }
    }

    function cancel(state) {
        if (state.done) {
            return;
        }

        state.done = true;
        close(state);
        state.cell.innerHTML = state.html;
        state.cell.focus();
    }

    function open(cell) {
        var table = cell.closest('table[data-pg-edit-url]');
        var column = table ? columnsOf(table)[cell.getAttribute('data-pg-edit')] : null;

        if (!column || cell.hasAttribute('data-pg-editing') || cell.hasAttribute('data-pg-edit-busy')) {
            return;
        }

        var value = cell.getAttribute('data-pg-edit-value') || '';
        var control;

        if (column.type === 'select') {
            control = document.createElement('select');
            control.className = 'form-control form-control-sm';

            (column.options || []).forEach(function (pair) {
                var option = document.createElement('option');

                option.value = String(pair[0]);
                option.textContent = String(pair[1]);
                option.selected = (option.value === value);
                control.appendChild(option);
            });
        } else {
            control = document.createElement('input');
            control.type = 'text';
            control.className = 'form-control form-control-sm' + ((column.type === 'text') ? '' : ' text-end');
            control.value = value;
            control.autocomplete = 'off';
            control.setAttribute('enterkeyhint', 'done');

            if (column.type === 'integer') {
                control.inputMode = 'numeric';
            } else if (column.type === 'money') {
                control.inputMode = 'decimal';
            } else if (column.max) {
                control.maxLength = column.max;
            }
        }

        control.setAttribute('aria-label', String(column.label || ''));

        var state = { cell: cell, table: table, control: control, value: value, html: cell.innerHTML, done: false, keyed: false };

        cell.setAttribute('data-pg-editing', '');
        cell.innerHTML = '';
        cell.appendChild(control);
        control.focus();

        if (control.tagName === 'INPUT') {
            control.select();
        } else if (typeof control.showPicker === 'function') {
            try {
                control.showPicker();
            } catch (error) {
                // Not allowed here; the list opens on the next click.
            }
        }

        control.addEventListener('keydown', function (event) {
            // The panel's own shortcuts listen on the document; what is typed
            // here is for this input.
            event.stopPropagation();

            // An arrow key on a closed choice list changes its value at once;
            // that change waits for Enter, Tab, Ctrl+S or leaving the list.
            // The keys that open the list let a pick there save at once.
            if (!event.altKey && (['ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight', 'Home', 'End', 'PageUp', 'PageDown'].indexOf(event.key) !== -1)) {
                state.keyed = true;
            } else if (event.altKey || (event.key === 'F4') || (event.key === ' ')) {
                state.keyed = false;
            }

            if (event.key === 'Enter') {
                event.preventDefault();
                commit(state, 0, true);
            } else if (event.key === 'Escape') {
                event.preventDefault();
                cancel(state);
            } else if (event.key === 'Tab') {
                event.preventDefault();
                commit(state, event.shiftKey ? -1 : 1);
            } else if ((event.ctrlKey || event.metaKey) && ((event.key === 's') || (event.key === 'S'))) {
                event.preventDefault();
                commit(state, 0, true);
            }
        });

        control.addEventListener('blur', function () {
            commit(state);
        });

        if (control.tagName === 'SELECT') {
            control.addEventListener('pointerdown', function () {
                state.keyed = false;
            });

            control.addEventListener('change', function () {
                if (!state.keyed) {
                    commit(state);
                }
            });
        }
    }

    document.addEventListener('click', function (event) {
        if ((event.button !== 0) || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || !event.target.closest) {
            return;
        }

        var cell = event.target.closest('td[data-pg-edit]');

        // A list of the table driver edits in its own quick edit mode
        // (pg_list_table_edit.js); a click there selects the row.
        if (!cell || cell.closest('.pg-list-table') || event.target.closest('a, button, input, select, textarea, label')) {
            return;
        }

        if (window.getSelection && (String(window.getSelection()) !== '')) {
            return;
        }

        open(cell);
    });

    document.addEventListener('keydown', function (event) {
        var cell = event.target;

        if (cell && cell.matches && cell.matches('td[data-pg-edit]') && !cell.closest('.pg-list-table') && ((event.key === 'Enter') || (event.key === 'F2'))) {
            event.preventDefault();
            open(cell);
        }
    });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', addStyle);
    } else {
        addStyle();
    }
})();

// The mascot in the panel's logo (pg_logo_markup()) plays as a short muted
// loop. Reduced motion, a data saver or a small device keep its still poster,
// and so does a browser that refuses to play it: the video is only fetched
// once play() is called.
(function () {
    function pgLogoVideos() {
        var still = true;

        try {
            var connection = navigator.connection;

            still = (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches)
                || !!(connection && connection.saveData)
                || !!(navigator.deviceMemory && (navigator.deviceMemory < 2));
        } catch (e) {
            still = true;
        }

        if (still) {
            return;
        }

        Array.prototype.forEach.call(document.querySelectorAll('video[data-pg-logo-video]'), function (video) {
            var playing = video.play ? video.play() : null;

            if (playing && playing.catch) {
                playing.catch(function () {});
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', pgLogoVideos);
    } else {
        pgLogoVideos();
    }
})();

// The panel's copy buttons (pg_copy_button(), Design examples "Copy
// button"): one delegated listener copies a button's data-pg-copy. The
// button keeps its name; for about 1.5 s its icon turns to a check and its
// tooltip reads "Copied", and the polite status beside it says so. The
// clipboard API only exists in a secure context; elsewhere, or when it
// refuses, a hidden field and execCommand("copy") decide. A refused copy is
// said in the status and the text the screen shows is selected, if the
// button names it (data-pg-copy-source). With data-pg-copy-field the text is
// the value of that field at the press.
(function () {
    function say(button, key) {
        var status = button.nextElementSibling;

        if (status && status.getAttribute('role') === 'status') {
            status.textContent = '';
            // A fresh text is read again on a second press.
            window.setTimeout(function () {
                status.textContent = status.getAttribute(key) || '';
            }, 50);
        }

        return status;
    }

    function done(button) {
        var status = say(button, 'data-copied');
        var icon = button.querySelector('.bi');
        var title = button.getAttribute('title');

        if (icon) {
            icon.classList.remove('bi-copy');
            icon.classList.add('bi-check2');
        }

        if (status && status.getAttribute('data-copied')) {
            button.setAttribute('title', status.getAttribute('data-copied'));
        }

        window.clearTimeout(button.pgCopyTimer);
        button.pgCopyTimer = window.setTimeout(function () {
            if (icon) {
                icon.classList.remove('bi-check2');
                icon.classList.add('bi-copy');
            }

            if (title !== null) {
                button.setAttribute('title', title);
            }
        }, 1500);
    }

    function refused(button) {
        var source = document.getElementById(button.getAttribute('data-pg-copy-source') || '');

        say(button, 'data-refused');

        // A field's text is selected through the field itself:
        // selectAllChildren() reaches no text inside an input or a textarea.
        if (source && /^(INPUT|TEXTAREA)$/.test(source.tagName)) {
            source.focus();
            source.select();
        } else if (source && window.getSelection) {
            window.getSelection().selectAllChildren(source);
        }
    }

    function fallback(button, text) {
        var field = document.createElement('textarea');
        var copied = false;

        field.value = text;
        field.setAttribute('readonly', '');
        field.style.position = 'fixed';
        field.style.opacity = '0';
        button.parentNode.appendChild(field);
        field.focus();
        field.select();

        try {
            copied = document.execCommand("copy");
        } catch (e) {
            copied = false;
        }

        field.remove();
        button.focus();

        if (copied) {
            done(button);
        } else {
            refused(button);
        }
    }

    document.addEventListener('click', function (event) {
        var button = event.target.closest ? event.target.closest('[data-pg-copy]') : null;

        if (!button) {
            return;
        }

        // A button made with $from_field copies the value its field holds now.
        var field = document.getElementById(button.getAttribute('data-pg-copy-source') || '');
        var text = (field && button.hasAttribute('data-pg-copy-field')) ? field.value : (button.getAttribute('data-pg-copy') || '');

        event.preventDefault();

        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(function () {
                done(button);
            }, function () {
                fallback(button, text);
            });
        } else {
            fallback(button, text);
        }
    });
})();


/**
 * Site Settings > Maintenance scan (includes/fn/maintenance_scan_pane.php).
 * Scan now asks api.php for a few seconds of the joined scan at a time until
 * the answer says done, and draws the head and the rows from each answer; a
 * pane that arrives while a scan runs goes on asking. The filter shows the
 * lines of one severity; a grouped line opens to its findings. A finding's
 * Quarantine, Restore, Ignore, Reopen and Turn it off each send one request
 * and draw the pane again from the answer; Ignore first shows its note
 * field. Listeners sit on document, since the pane arrives in the settings
 * dialog. The words come from the markup, already translated.
 */
(function () {

    function api(body) {
        return window.pgTokenFetch(body);
    }

    function failed() {
        var now = document.getElementById('pg_mscan_now');

        return now ? (now.getAttribute('data-pg-scan-failed') || '') : '';
    }

    function say(message, ok) {
        if (!message) {
            return;
        }

        if (typeof window.pgToast === 'function') {
            window.pgToast({ message: message, variant: ok ? 'success' : 'danger' });
        } else {
            window.alert(message);
        }
    }

    // A row's closed face from the answer: its line, its pill, its tile.
    function face(key, part) {
        var row = document.getElementById('pg-fold-' + key);

        if (!row || !part) {
            return;
        }

        var head = row.querySelector('.pg-set-fold-head');
        var line = row.querySelector('.pg-set-fold-line');
        var tile = head ? head.querySelector('.pg-icon-tile') : null;
        var pill = head ? head.querySelector(':scope > .pg-pill') : null;

        if (line) {
            line.textContent = part.line || '';
        }

        if (tile && part.tone) {
            tile.className = tile.className.replace(/\bpg-tone-[a-z-]+/g, '').trim() + ' ' + part.tone;
        }

        if (pill) {
            pill.remove();
        }

        if (head && part.pill) {
            var made = document.createElement('span');

            made.className = 'pg-pill ' + part.pill[1];
            made.textContent = part.pill[0];
            head.insertBefore(made, head.querySelector('.pg-set-fold-chevron'));
        }

        if (part.attention) {
            row.setAttribute('data-pg-fold-attention', '');
        } else {
            row.removeAttribute('data-pg-fold-attention');
        }
    }

    // The head, the rows and their faces from an answer; all server markup.
    function draw(answer) {
        var head = document.getElementById('pg_mscan_head');
        var problems = document.getElementById('pg_mscan_problems');
        var list = document.getElementById('pg_scan_list');

        if (head && (typeof answer.head === 'string')) {
            head.outerHTML = answer.head;
        }

        if (problems && (typeof answer.problems === 'string')) {
            // A redraw after a scan keeps the person's own ticks for the
            // lines still there; a new line comes with its own default.
            var ticks = {};

            Array.prototype.forEach.call(problems.querySelectorAll('[data-pg-mscan-tick]'), function (box) {
                ticks[box.getAttribute('data-pg-mscan-tick')] = box.checked;
            });

            problems.innerHTML = answer.problems;

            Array.prototype.forEach.call(problems.querySelectorAll('[data-pg-mscan-tick]'), function (box) {
                var id = box.getAttribute('data-pg-mscan-tick');

                if (Object.prototype.hasOwnProperty.call(ticks, id)) {
                    box.checked = ticks[id];
                }
            });

            selected();
        }

        if (list && (typeof answer.list === 'string')) {
            list.innerHTML = answer.list;
        }

        if (answer.faces) {
            Object.keys(answer.faces).forEach(function (key) {
                face(key, answer.faces[key]);
            });
        }
    }

    function idle() {
        var now = document.getElementById('pg_mscan_now');

        if (now) {
            now.disabled = false;
            now.querySelector('.pg-btn-label').textContent = now.getAttribute('data-pg-idle-label') || '';
        }
    }

    var stepping = false;

    function step() {
        stepping = true;

        api({ action: 'maintenance_scan_step' }).then(function (answer) {
            if (!answer || (answer.status !== 'success')) {
                stepping = false;
                idle();
                say((answer && answer.message) || failed(), false);
                return;
            }

            // The pane was closed or left: stop asking.
            if (!document.getElementById('pg_mscan_head')) {
                stepping = false;
                return;
            }

            draw(answer);

            if (answer.done) {
                stepping = false;
                return;
            }

            // Busy: the scheduled task holds the scan; ask again shortly.
            window.setTimeout(step, answer.busy ? 3000 : 0);
        }, function () {
            stepping = false;
            idle();
            say(failed(), false);
        });
    }

    // ── Fix the selected ──

    function boxes(ticked) {
        var rows = document.getElementById('pg_mscan_rows');

        return Array.prototype.filter.call(rows ? rows.querySelectorAll('[data-pg-mscan-tick]') : [], function (box) {
            return !box.disabled && (!ticked || box.checked);
        });
    }

    function word(name) {
        var bar = document.getElementById('pg_mscan_bar');

        return bar ? (bar.getAttribute('data-pg-' + name) || '') : '';
    }

    function counted(text, count) {
        return text.replace('{var:1}', String(count));
    }

    // The count and the button follow every change; at 0 the button is off.
    function selected() {
        var count = boxes(true).length;
        var label = document.getElementById('pg_mscan_count');
        var fix = document.getElementById('pg_mscan_fix');

        if (label) {
            label.textContent = counted(word('count-text'), count);
        }

        if (fix) {
            fix.disabled = fixing || (count === 0);
            fix.querySelector('.pg-btn-label').textContent = word(count === 1 ? 'fix-one' : 'fix-many');
        }
    }

    // A row's sentence while it is fixed, then its result in the same place.
    function says(id, kind, message) {
        var box = document.querySelector('[data-pg-mscan-tick="' + CSS.escape(id) + '"]');
        var row = box ? box.closest('[data-pg-mscan-line]') : null;
        var place = row ? row.querySelector('[data-pg-mscan-says]') : null;

        if (!place) {
            return;
        }

        place.textContent = '';

        if (kind === 'fixing') {
            var spin = document.createElement('span');

            spin.className = 'spinner-border spinner-sm me-2';
            spin.setAttribute('aria-hidden', 'true');
            place.appendChild(spin);
            place.appendChild(document.createTextNode(word('word-fixing')));
            box.disabled = true;
            return;
        }

        var head = document.createElement('span');

        head.className = (kind === 'fixed') ? 'fg-success fw-semibold' : ((kind === 'settled') ? 'fg-secondary' : 'fg-danger fw-semibold');
        head.textContent = (kind === 'fixed') ? word('word-fixed') : ((kind === 'settled') ? message : word('word-failed'));
        place.appendChild(head);

        if ((kind !== 'fixed') && (kind !== 'settled') && message) {
            place.appendChild(document.createElement('br'));
            place.appendChild(document.createTextNode(message));
        }

        // A fixed or settled line leaves the list at the next draw; one that
        // failed or was refused keeps its box.
        box.checked = false;
        box.disabled = (kind === 'fixed') || (kind === 'settled');
    }

    var fixing = false;

    function fixRun(ids, note, totals) {
        api({ action: 'maintenance_scan_fix', ids: ids, note: note, before: totals }).then(function (answer) {
            if (!answer || (answer.status !== 'success')) {
                ids.forEach(function (id) {
                    says(id, 'failed', (answer && answer.message) || failed());
                });
                fixDone(totals, null);
                return;
            }

            // A scan holds the list: ask again shortly.
            if (answer.busy) {
                window.setTimeout(function () {
                    fixRun(ids, note, totals);
                }, 3000);
                return;
            }

            var later = [];

            Object.keys(answer.results || {}).forEach(function (id) {
                var result = answer.results[id];

                if (result.state === 'later') {
                    later.push(id);
                    return;
                }

                if (Object.prototype.hasOwnProperty.call(totals, result.state)) {
                    totals[result.state]++;
                }
                says(id, result.state, result.message);
            });

            var unchecked = (typeof answer.unchecked === 'string' && answer.unchecked !== '') ? document.getElementById(answer.unchecked) : null;

            if (unchecked) {
                unchecked.checked = false;
            }

            // The head and the rows' faces follow at once; the list itself
            // keeps the results in place until the next draw.
            draw({ head: answer.head, list: answer.list, faces: answer.faces });

            // What the time budget did not reach is sent again.
            if (later.length) {
                fixRun(later, note, totals);
                return;
            }

            fixDone(totals, answer.summary);
        }, function () {
            ids.forEach(function (id) {
                says(id, 'failed', failed());
            });
            fixDone(totals, null);
        });
    }

    function fixDone(totals, summary) {
        var place = document.getElementById('pg_mscan_result');

        fixing = false;
        selected();

        if (place && summary) {
            place.innerHTML = summary;
        }
    }

    function fixStart(ids, note) {
        var place = document.getElementById('pg_mscan_result');

        if (place) {
            place.innerHTML = '';
        }

        fixing = true;
        ids.forEach(function (id) {
            says(id, 'fixing', '');
        });
        selected();
        fixRun(ids, note, { fixed: 0, failed: 0, refused: 0 });
    }

    // The confirm opens only when a ticked line asks: a red line for each
    // file it moves, green for the safe fixes, blue for Restore, the note
    // for an Ignore. Only safe lines ticked: no confirm.
    function fixAsk() {
        var ticked = boxes(true);
        var ids = ticked.map(function (box) {
            return box.getAttribute('data-pg-mscan-tick');
        });
        var asks = ticked.filter(function (box) {
            return box.getAttribute('data-pg-mscan-kind') === 'asks';
        });
        var dialog = document.getElementById('pg_mscan_confirm');

        if (!ids.length) {
            return;
        }

        if (!asks.length || !dialog || !window.pgUI) {
            fixStart(ids, '');
            return;
        }

        var list = dialog.querySelector('#pg_mscan_effects');
        var go = dialog.querySelector('#pg_mscan_effect_go');
        var keep = dialog.querySelector('[data-pg-mscan-effect="keep"]');
        var info = dialog.querySelector('[data-pg-mscan-effect="info"]');
        var noteBox = dialog.querySelector('#pg_mscan_note_box');
        var note = dialog.querySelector('#pg_mscan_note');
        var button = dialog.querySelector('[data-pg-mscan-go]');
        var ignores = asks.some(function (box) {
            return box.hasAttribute('data-pg-mscan-ignore');
        });

        list.innerHTML = '';

        // The first red lines by name, the rest counted: a confirm never
        // lists the whole selection.
        var reds = [];
        var room = parseInt(dialog.getAttribute('data-pg-lines'), 10) || 10;

        asks.forEach(function (box) {
            JSON.parse(box.getAttribute('data-pg-mscan-effects') || '[]').forEach(function (text) {
                reds.push(text);
            });
        });

        reds.slice(0, room).forEach(function (text) {
            var line = go.content.firstElementChild.cloneNode(true);

            line.querySelector('div').textContent = text;
            list.appendChild(line);
        });

        if (reds.length > room) {
            var more = document.createElement('li');
            var dots = document.createElement('i');
            var words = document.createElement('div');

            more.className = 'pg-effect fg-2';
            more.setAttribute('data-pg-mscan-effect', 'more');
            dots.className = 'bi bi-three-dots';
            dots.setAttribute('aria-hidden', 'true');
            words.textContent = counted(dialog.getAttribute('data-pg-more'), reds.length - room);
            more.appendChild(dots);
            more.appendChild(words);
            list.appendChild(more);
        }

        if (ticked.length > asks.length) {
            list.appendChild(keep.cloneNode(true));
        }

        if (asks.some(function (box) { return box.hasAttribute('data-pg-mscan-moves'); })) {
            list.appendChild(info.cloneNode(true));
        }

        list.hidden = !list.children.length;
        dialog.querySelector('#pg_mscan_confirm_title').textContent = (ids.length === 1) ? dialog.getAttribute('data-pg-title-one') : counted(dialog.getAttribute('data-pg-title-many'), ids.length);
        button.textContent = (ids.length === 1) ? dialog.getAttribute('data-pg-button-one') : counted(dialog.getAttribute('data-pg-button-many'), ids.length);
        noteBox.hidden = !ignores;
        note.value = '';

        // Without a note nothing is ignored.
        var check = function () {
            button.disabled = ignores && (note.value.trim() === '');
        };

        note.oninput = check;
        check();

        var chosen = false;

        button.onclick = function () {
            chosen = true;
            pgUI.dialog.hide(dialog);
        };
        dialog.querySelector('[data-pg-mscan-cancel]').onclick = function () {
            pgUI.dialog.hide(dialog);
        };

        // The dialog is drawn again with the list, so its listeners are
        // bound once per drawing; the run waits for it to close.
        dialog.pgMscanClosed = function () {
            if (chosen) {
                fixStart(ids, note.value);
                return;
            }

            var fix = document.getElementById('pg_mscan_fix');

            if (fix) {
                fix.focus();
            }
        };

        if (!dialog.pgMscanBound) {
            dialog.pgMscanBound = true;
            pgUI.dialog.on(dialog, 'hidden', function () {
                dialog.pgMscanClosed();
            });
            pgUI.dialog.on(dialog, 'shown', function () {
                (dialog.querySelector('#pg_mscan_note_box').hidden ? dialog.querySelector('[data-pg-mscan-cancel]') : dialog.querySelector('#pg_mscan_note')).focus();
            });
        }

        pgUI.dialog.get(dialog, { backdrop: 'static', keyboard: true }).show();
    }

    document.addEventListener('change', function (event) {
        if (event.target.closest && event.target.closest('[data-pg-mscan-tick]')) {
            selected();
        }
    });

    document.addEventListener('click', function (event) {
        var target = event.target.closest ? event.target : null;
        var select = target ? target.closest('[data-pg-mscan-select]') : null;

        // Select all ticks only the lines that have a box; Select none
        // clears them.
        if (select) {
            event.preventDefault();

            var all = select.getAttribute('data-pg-mscan-select') === 'all';

            boxes(false).forEach(function (box) {
                box.checked = all;
            });
            selected();
            return;
        }

        if (target && target.closest('#pg_mscan_fix')) {
            event.preventDefault();

            if (!fixing) {
                fixAsk();
            }
        }
    });

    // The Tools row of a pane drawn without the status checks' cache
    // (data-pg-later): its lines come in a request of their own, so the
    // pane does not wait seconds for the checks.
    function tools(box) {
        var words = box.querySelector('[data-pg-tools-failed]');
        var fail = words ? words.getAttribute('data-pg-tools-failed') : '';
        var retry = words ? words.getAttribute('data-pg-tools-retry') : '';

        box.setAttribute('aria-busy', 'true');

        api({ action: 'maintenance_tools_row' }).then(function (answer) {
            if (!answer || (answer.status !== 'success') || (typeof answer.html !== 'string')) {
                throw new Error('tools');
            }

            // The pane was closed or replaced meanwhile.
            if (!document.body.contains(box)) {
                return;
            }

            box.innerHTML = answer.html;
            box.removeAttribute('data-pg-later');
            box.removeAttribute('aria-busy');
            face('tools', answer.face);

            if (box.querySelector('.pg-push-row') && (typeof pg_push_refresh === 'function')) {
                pg_push_refresh();
            }
        })['catch'](function () {
            if (!document.body.contains(box)) {
                return;
            }

            var line = document.createElement('p');
            var again = document.createElement('button');
            var label = document.createElement('span');

            line.className = 'pg-text-2 mb-2';
            line.textContent = fail;
            line.setAttribute('data-pg-tools-failed', fail);
            line.setAttribute('data-pg-tools-retry', retry);

            again.type = 'button';
            again.className = 'pg-button pg-button-quiet pg-button-sm no-submit';
            again.setAttribute('data-pg-tools-again', '');
            label.className = 'pg-btn-label';
            label.textContent = retry;
            again.appendChild(label);

            box.innerHTML = '';
            box.appendChild(line);
            box.appendChild(again);
            box.removeAttribute('aria-busy');
        });
    }

    $(document).on('click', '[data-pg-tools-again]', function () {
        var box = this.closest('#pg_mscan_tools');

        if (box) {
            tools(box);
        }
    });

    // A pane that arrives while a scan runs (its button off) goes on; one
    // drawn without the status checks' cache asks for its Tools row.
    window.pgMaintenanceScanResume = function (scope) {
        var now = scope && scope.querySelector ? scope.querySelector('#pg_mscan_now') : null;
        var later = scope && scope.querySelector ? scope.querySelector('#pg_mscan_tools[data-pg-later]') : null;

        if (now && now.disabled && !stepping) {
            step();
        }

        if (later) {
            tools(later);
        }
    };

    function act(button) {
        var id = button.getAttribute('data-pg-scan-id');
        var name = button.getAttribute('data-pg-scan-act');
        var note = document.getElementById('pg_scan_note_' + id);

        button.disabled = true;

        api({ action: 'security_scan_act', id: Number(id), act: name, note: note ? note.value : '' }).then(function (answer) {
            button.disabled = false;
            say(answer && answer.message, answer && (answer.status === 'success'));

            // Turn it off changed a switch of the form around the list: untick
            // it, or saving the form would turn it on again.
            var unchecked = (answer && (typeof answer.unchecked === 'string')) ? document.getElementById(answer.unchecked) : null;

            if (unchecked) {
                unchecked.checked = false;
            }

            if (answer) {
                draw(answer);
            }
        }, function () {
            button.disabled = false;
            say(failed(), false);
        });
    }

    document.addEventListener('click', function (event) {
        var target = event.target.closest ? event.target : null;
        var now = target ? target.closest('#pg_mscan_now') : null;

        if (now) {
            event.preventDefault();

            if (!stepping) {
                now.disabled = true;
                now.querySelector('.pg-btn-label').textContent = now.getAttribute('data-pg-busy-label') || '';
                step();
            }
            return;
        }

        // The filter: the lines of one severity, or all of them.
        var filter = target ? target.closest('[data-pg-mscan-filter]') : null;

        if (filter) {
            event.preventDefault();

            var want = filter.getAttribute('data-pg-mscan-filter');
            var box = filter.closest('#pg_mscan_problems');

            Array.prototype.forEach.call(box ? box.querySelectorAll('[data-pg-mscan-filter]') : [], function (item) {
                item.setAttribute('aria-pressed', item === filter ? 'true' : 'false');
            });

            Array.prototype.forEach.call(box ? box.querySelectorAll('[data-pg-mscan-line]') : [], function (row) {
                row.hidden = (want !== '') && (row.getAttribute('data-pg-mscan-severity') !== want);
            });
            return;
        }

        // A grouped line opens to its findings.
        var group = target ? target.closest('[data-pg-mscan-group]') : null;

        if (group) {
            event.preventDefault();

            var under = document.getElementById(group.getAttribute('data-pg-mscan-group'));
            var open = group.getAttribute('aria-expanded') !== 'true';

            if (under) {
                under.hidden = !open;
            }

            group.setAttribute('aria-expanded', open ? 'true' : 'false');
            group.querySelector('.pg-btn-label').textContent = group.getAttribute(open ? 'data-pg-close-label' : 'data-pg-open-label') || '';
            return;
        }

        var button = target ? target.closest('[data-pg-scan-act]') : null;

        if (!button) {
            return;
        }

        event.preventDefault();

        var name = button.getAttribute('data-pg-scan-act');

        // Ignore shows the note field first; its own button sends.
        if ((name === 'ignore') && !button.hasAttribute('data-pg-scan-send')) {
            var box = document.querySelector('[data-pg-scan-note="' + button.getAttribute('data-pg-scan-id') + '"]');

            if (box) {
                box.hidden = !box.hidden;

                if (!box.hidden) {
                    box.querySelector('input').focus();
                }

                return;
            }
        }

        var sentence = button.getAttribute('data-pg-scan-confirm') || '';

        if ((sentence !== '') && (typeof window.pgConfirm === 'function')) {
            var label = button.textContent.trim();

            window.pgConfirm({ title: label, message: sentence, confirmText: label, variant: 'warning' }).then(function (ok) {
                if (ok) {
                    act(button);
                }
            });
            return;
        }

        act(button);
    });

    // Clean Up in place (includes/fn/clean_up_tool.php): two doors, the Tools
    // row's line and the Problems row's line, open the same list in the box
    // under them. The list is read on the click, never with the pane; a
    // failed read says so and the door offers "Try again". Another list opens
    // and runs the same way with its own actions (data-pg-list-action on the
    // door, data-pg-run-action on the button) and its name on its boxes.
    function cleanUpLabel(door, name) {
        door.querySelector('.pg-btn-label').textContent = door.getAttribute(name) || '';
    }

    function cleanUpOpen(door) {
        var box = document.getElementById(door.getAttribute('data-pg-clean-up-open'));

        if (!box) {
            return;
        }

        if (door.getAttribute('aria-expanded') === 'true') {
            box.hidden = true;
            door.setAttribute('aria-expanded', 'false');
            cleanUpLabel(door, 'data-pg-open-label');
            return;
        }

        door.disabled = true;
        cleanUpLabel(door, 'data-pg-reading');

        api({ action: door.getAttribute('data-pg-list-action') || 'clean_up_list' }).then(function (answer) {
            if (!answer || (answer.status !== 'success') || (typeof answer.html !== 'string')) {
                throw new Error('clean_up_list');
            }

            box.innerHTML = answer.html;
            box.hidden = false;
            door.setAttribute('aria-expanded', 'true');
            cleanUpLabel(door, 'data-pg-close-label');
        }).catch(function () {
            var said = document.createElement('p');

            said.className = 'pg-text-2 fg-danger mt-3 mb-0';
            said.setAttribute('role', 'alert');
            said.textContent = door.getAttribute('data-pg-read-failed') || '';
            box.textContent = '';
            box.appendChild(said);
            box.hidden = false;
            door.setAttribute('aria-expanded', 'false');
            cleanUpLabel(door, 'data-pg-try-again');
        }).then(function () {
            door.disabled = false;
        });
    }

    // What a delete said, under the list it was run from: the counts, and in
    // rose the paths that stay. Server words, printed as text.
    function cleanUpSaid(box, answer) {
        var place = box ? box.querySelector('[data-pg-clean-up-said]') : null;

        if (!place) {
            say(answer.warning || answer.message, !answer.warning);
            return;
        }

        place.textContent = '';

        [[answer.message, ''], [answer.warning, 'fg-danger']].forEach(function (part) {
            if (part[0]) {
                var line = document.createElement('div');

                line.className = part[1];
                line.textContent = part[0];
                place.appendChild(line);
            }
        });

        place.hidden = !place.firstChild;
    }

    function cleanUpRun(button) {
        var from = button.closest('[data-pg-clean-up-box]');
        var fromId = from ? from.id : '';
        var list = from ? from.getAttribute('data-pg-clean-up-box') : '';

        button.disabled = true;

        // The key of the list shown: the server deletes nothing when the list
        // changed since and answers the new one.
        api({ action: button.getAttribute('data-pg-run-action') || 'clean_up_run', key: button.getAttribute('data-pg-clean-up-key') || '' }).then(function (answer) {
            if (!answer || (answer.status !== 'success')) {
                throw new Error('clean_up_run');
            }

            if (answer.busy) {
                button.disabled = false;
                say(answer.message, false);
                return;
            }

            // The head, the Problems row and the rows' faces first: the
            // Problems door's box is drawn again with its row.
            draw(answer);

            Array.prototype.forEach.call(document.querySelectorAll('[data-pg-clean-up-box]'), function (box) {
                var door = document.querySelector('[data-pg-clean-up-open="' + CSS.escape(box.id) + '"]');

                if ((box.getAttribute('data-pg-clean-up-box') !== list) || ((box.id !== fromId) && box.hidden)) {
                    return;
                }

                box.innerHTML = answer.html;
                box.hidden = false;

                if (door) {
                    door.setAttribute('aria-expanded', 'true');
                    cleanUpLabel(door, 'data-pg-close-label');
                }
            });

            cleanUpSaid(fromId ? document.getElementById(fromId) : null, answer);
        }).catch(function () {
            button.disabled = false;
            say(failed(), false);
        });
    }

    document.addEventListener('click', function (event) {
        var target = event.target.closest ? event.target : null;
        var door = target ? target.closest('[data-pg-clean-up-open]') : null;

        if (door) {
            event.preventDefault();
            cleanUpOpen(door);
            return;
        }

        var run = target ? target.closest('[data-pg-clean-up-run]') : null;

        if (!run || run.disabled) {
            return;
        }

        event.preventDefault();

        var label = run.textContent.trim();

        if (typeof window.pgConfirm !== 'function') {
            if (window.confirm(run.getAttribute('data-confirm-content') || label)) {
                cleanUpRun(run);
            }
            return;
        }

        window.pgConfirm({ title: label, message: run.getAttribute('data-confirm-content') || '', confirmText: label, variant: 'danger', look: 'a' }).then(function (ok) {
            if (ok) {
                cleanUpRun(run);
            }
        });
    });

    // Return in the note field sends the note instead of the settings form.
    document.addEventListener('keydown', function (event) {
        var box = (event.key === 'Enter') && event.target.closest ? event.target.closest('[data-pg-scan-note]') : null;

        if (box) {
            event.preventDefault();
            box.querySelector('[data-pg-scan-send]').click();
        }
    });
})();
