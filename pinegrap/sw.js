/**
 * Pinegrap - Enterprise Website Platform
 *
 * Panel service worker.
 *
 * Registered by backend.src.js from a page inside the software directory, so
 * its scope is that directory and every address it builds is relative to it.
 *
 * No panel page is cached. The panel is a signed-in application whose pages
 * are generated per request and per permission; a worker serving one from a
 * cache would show one operator another operator's screen. The one file kept
 * is offline.html, a fixed notice answered when a page cannot be reached
 * because the network is gone.
 *
 * The visible strings are handed over in the registration URL rather than
 * written here, so that they stay in lang() on the PHP side. The English source
 * string is the last-resort default, which is how lang() itself falls back.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

'use strict';

var PG_TEXT = (function () {

    var text = {
        title: 'Notification',
        body: 'There is something new in your panel.',
        lang: 'en',
        offline_title: 'You are offline',
        offline_body: 'The panel cannot be reached right now. Check the connection and try again.',
        offline_retry: 'Retry'
    };

    try {
        var given = JSON.parse(new URL(self.location.href).searchParams.get('strings') || '{}');

        if (given && typeof given === 'object') {
            Object.keys(text).forEach(function (key) {
                if (typeof given[key] === 'string' && given[key] !== '') { text[key] = given[key]; }
            });
        }
    } catch (error) {
        // A malformed query string leaves the English defaults in place.
    }

    return text;
}());

// One cache per worker version, holding offline.html alone. The version is
// the registration address's v (sw.js's own modification time), so a changed
// worker fetches the notice again and the activate step drops the old copy.
var PG_OFFLINE_CACHE = 'pg-offline-' + (new URL(self.location.href).searchParams.get('v') || '0');
var PG_OFFLINE_URL = 'offline.html';

self.addEventListener('install', function (event) {
    // Take over as soon as the file changes. A notice that could not be
    // fetched does not stop the install: push must not depend on it, and a
    // failed page then shows the browser's own error, as before.
    event.waitUntil(caches.open(PG_OFFLINE_CACHE).then(function (cache) {
        return cache.add(new Request(PG_OFFLINE_URL, {cache: 'reload'}));
    }).catch(function () {
        return null;
    }).then(function () {
        return self.skipWaiting();
    }));
});

self.addEventListener('activate', function (event) {
    event.waitUntil(caches.keys().then(function (names) {
        return Promise.all(names.filter(function (name) {
            return (name.indexOf('pg-offline-') === 0) && (name !== PG_OFFLINE_CACHE);
        }).map(function (name) {
            return caches.delete(name);
        }));
    }).then(function () {
        // Lets a page load start on the network while the worker wakes up.
        if (self.registration.navigationPreload) {
            return self.registration.navigationPreload.enable();
        }
        return null;
    }).catch(function () {
        return null;
    }).then(function () {
        return self.clients.claim();
    }));
});

// Only a page load that reads (GET) is answered: everything else, form posts
// included, goes to the network untouched. The page always comes from the
// network; the notice only when that fails, which is a network error and
// never an error status from the server.
self.addEventListener('fetch', function (event) {
    var request = event.request;

    if ((request.mode !== 'navigate') || (request.method !== 'GET')) {
        return;
    }

    event.respondWith(Promise.resolve(event.preloadResponse).then(function (preloaded) {
        return preloaded || fetch(request);
    }).catch(function () {
        return offlineResponse();
    }));
});

function escapeHtml(value) {
    return String(value).replace(/[&<>"']/g, function (character) {
        return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[character];
    });
}

function offlineResponse() {
    return caches.open(PG_OFFLINE_CACHE).then(function (cache) {
        return cache.match(PG_OFFLINE_URL);
    }).then(function (cached) {
        if (!cached) {
            return Response.error();
        }

        return cached.text().then(function (html) {
            var fill = {
                lang: PG_TEXT.lang,
                title: PG_TEXT.offline_title,
                body: PG_TEXT.offline_body,
                retry: PG_TEXT.offline_retry,
                state: new URL('session_state.php', self.registration.scope).pathname
            };

            return new Response(html.replace(/\{\{(lang|title|body|retry|state)\}\}/g, function (mark, key) {
                return escapeHtml(fill[key]);
            }), {
                status: 503,
                headers: {'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store'}
            });
        });
    });
}

// Every push must end in a visible notification. Safari retires a subscription
// that receives one and shows nothing, so each path below - payload, fetched,
// or neither - finishes by showing something.
self.addEventListener('push', function (event) {
    event.waitUntil(handlePush(event));
});

function handlePush(event) {

    var payload = null;

    if (event.data) {
        try {
            payload = event.data.json();
        } catch (error) {
            payload = null;
        }
    }

    if (payload && payload.title) {
        return showNotifications([payload]);
    }

    // No body: the push was only a signal to look. Asking the panel keeps the
    // text off the push service's servers entirely, which is the reason to
    // prefer this shape.
    return fetchPending()
        .then(function (items) {
            tellCallRings(items);

            if (!items || !items.length) {
                return showNotifications([defaultItem()]);
            }

            return seenBanners().then(function (seen) {
                return showNotifications(pickBanners(items, seen)).then(function () {
                    return rememberBanners(items, seen);
                });
            });
        })
        .catch(function () {
            return showNotifications([defaultItem()]);
        });
}

// The banners this device has drawn, so that each piece of news comes once: a
// wake-up says only "look", and the panel names everything still unread, news
// swiped away an hour ago included. One entry a banner, its tag and its time;
// a line sent again carries a later time and is drawn again.
var PG_SEEN_CACHE = 'pg-banners';
var PG_SEEN_URL = 'pg-banners-seen';
var PG_SEEN_MAX = 200;

function bannerKey(item) {
    return String(item.tag || item.id || '') + '|' + String(item.timestamp || 0);
}

function seenBanners() {
    return caches.open(PG_SEEN_CACHE).then(function (cache) {
        return cache.match(PG_SEEN_URL);
    }).then(function (kept) {
        return kept ? kept.json() : [];
    }).then(function (seen) {
        return Array.isArray(seen) ? seen : [];
    }).catch(function () {
        // Without storage every waiting row counts as new.
        return [];
    });
}

// Everything named counts as seen, drawn or not: the rest of a burst stays in
// the bell and does not trickle out with the next news.
function rememberBanners(items, seen) {
    var keys = items.map(bannerKey);

    var kept = keys.concat(seen.filter(function (key) {
        return keys.indexOf(key) === -1;
    })).slice(0, PG_SEEN_MAX);

    return caches.open(PG_SEEN_CACHE).then(function (cache) {
        return cache.put(PG_SEEN_URL, new Response(JSON.stringify(kept)));
    }).catch(function () {
        return null;
    });
}

// The items not drawn before; with none, the newest, since every push must
// show something.
function pickBanners(items, seen) {
    var fresh = items.filter(function (item) {
        return seen.indexOf(bannerKey(item)) === -1;
    });

    return fresh.length ? fresh : items.slice(0, 1);
}

function defaultItem() {
    return {
        title: PG_TEXT.title,
        body: PG_TEXT.body,
        url: 'welcome.php',
        icon: 'assets/images/notification-general.png',
        badge: 'assets/images/notification-general-badge.png'
    };
}

function fetchPending() {

    // A push handler is given a budget and a panel that never answers must not
    // spend all of it, so there is a deadline - but it is a last resort, not a
    // target. A worker woken from cold on a mobile connection has to open a TLS
    // connection and wait for PHP to start before a single byte comes back;
    // five seconds turned out to be inside that, and every notification arrived
    // with the generic wording instead of the order it was about. Twelve is
    // comfortably past the slow case and comfortably inside what the browser
    // allows.
    var deadline = new Promise(function (resolve) {
        setTimeout(function () { resolve([]); }, 12000);
    });

    var asked = fetch('api.php', {
        method: 'POST',
        credentials: 'include',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'push_pending' })
    })
        .then(function (response) {
            return response.ok ? response.json() : null;
        })
        .then(function (data) {
            return (data && data.status === 'success' && data.data) ? data.data : [];
        });

    return Promise.race([asked, deadline]);
}

// A Workspace call ringing the person: the open panel pages look at once
// (assets/js/pg_call_ring.js) and show its card, rather than at their next
// 20 s look. Nothing is sent but the word to look.
function tellCallRings(items) {
    var ringing = (items || []).some(function (item) {
        return !!(item && item.call);
    });

    if (!ringing) {
        return;
    }

    self.clients.matchAll({ type: 'window' }).then(function (clients) {
        clients.forEach(function (client) {
            client.postMessage({ pg: 'call-ring' });
        });
    }).catch(function () {});
}

function showNotifications(items) {

    // At most a handful: a phone that has been asleep for a day should not be
    // handed fifty separate banners. The tag collapses repeats of the same row.
    var shown = items.slice(0, 3).map(function (item) {

        // Three pictures, three jobs. Android draws the installed application's
        // own icon - the one chosen in Settings - at the start of the row,
        // which answers "which site". `icon` fills the slot at the other end
        // and answers "what happened": an order, a form, a comment, a
        // conversation. `badge` is the mark in the status bar.
        //
        // The two are different files on purpose. A badge is flattened to its
        // transparency and painted in one colour, so a picture with a solid
        // background becomes a solid white block - which is exactly what the
        // status bar showed while both names pointed at the same file. The
        // badge artwork is the glyph alone on transparency; the icon keeps its
        // coloured tile.
        //
        // Both come from the server, so changing what a notification looks like
        // never means shipping a new worker.
        var options = {
            body: item.body || '',
            tag: item.tag || ('pg-' + (item.id || 'panel')),
            renotify: true,
            timestamp: item.timestamp ? (item.timestamp * 1000) : Date.now(),
            data: { url: item.url || 'welcome.php', id: item.id }
        };

        if (item.icon) {
            options.icon = item.icon;
        }

        if (item.badge) {
            options.badge = item.badge;
        }

        return self.registration.showNotification(item.title || PG_TEXT.title, options);
    });

    return Promise.all(shown);
}

// The person of this device left the panel, or another one came: what was
// shown was theirs. This registration shows the panel's notifications only.
self.addEventListener('message', function (event) {
    if (!event.data || (event.data.pg !== 'person-left')) {
        return;
    }

    event.waitUntil(self.registration.getNotifications().then(function (shown) {
        shown.forEach(function (notification) {
            notification.close();
        });
    }).catch(function () {
        return null;
    }));
});

// Clicking one raises a panel window that is already open on the way to the
// address, rather than leaving a second copy of the application running.
self.addEventListener('notificationclick', function (event) {

    event.notification.close();

    var target = safeTarget(event.notification.data && event.notification.data.url);

    // Beside the opening, which must not wait: the browser lets a tap open a
    // window for a moment only.
    event.waitUntil(readRow(event.notification.data && event.notification.data.id));

    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (clients) {

            for (var i = 0; i < clients.length; i++) {
                if (clients[i].url.indexOf(self.registration.scope) === 0 && 'focus' in clients[i]) {
                    return clients[i].navigate ? clients[i].navigate(target).then(function (client) {
                        return client ? client.focus() : null;
                    }) : clients[i].focus();
                }
            }

            return self.clients.openWindow(target);
        })
    );
});

// A tapped banner is its bell row opened, so the row is read, as from the
// bell; no other device then goes on counting it. A conversation of the chat
// ("chat-5") is read by its own screen, the fixed notice names no row.
function readRow(id) {
    if (!/^[1-9][0-9]*$/.test(String(id))) {
        return Promise.resolve(null);
    }

    return writePanel({ action: 'edit_notifications', do_action: 'mark_read', id: Number(id) }).catch(function () {
        return null;
    });
}

// The address a notification carries comes from the server, but it travels
// through the push service, so it is treated as untrusted here: anything that
// resolves outside this worker's own scope is replaced by the panel's home.
function safeTarget(url) {

    var fallback = new URL('welcome.php', self.registration.scope).href;

    if (typeof url !== 'string' || url === '') {
        return fallback;
    }

    try {
        var resolved = new URL(url, self.registration.scope).href;

        return (resolved.indexOf(self.registration.scope) === 0) ? resolved : fallback;
    } catch (error) {
        return fallback;
    }
}

// One question to the panel, answered as an object or null. A question that
// writes needs the session's form token; the worker has no page to have been
// handed one, so it asks for it first (session_token), as a page whose token
// went stale does. Signed out there is none, and nothing is sent.
function askPanel(body) {
    return fetch('api.php', {
        method: 'POST',
        credentials: 'include',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(body)
    }).then(function (response) {
        return response.ok ? response.json() : null;
    });
}

function writePanel(body) {
    return askPanel({ action: 'session_token' }).then(function (answer) {
        var token = (answer && answer.status === 'success' && answer.data) ? answer.data.token : '';

        if (!token) {
            return null;
        }

        body.token = token;

        return askPanel(body);
    });
}

// The panel hands over a fresh subscription when the browser rotates one behind
// its back, which happens without any page being open. Some browsers bring the
// new one, some only end the old one: then one is made with the old one's key.
self.addEventListener('pushsubscriptionchange', function (event) {

    var old = event.oldSubscription || null;
    var key = (old && old.options) ? old.options.applicationServerKey : null;
    var manager = self.registration.pushManager;

    var renewed = event.newSubscription ? Promise.resolve(event.newSubscription)
        : manager.getSubscription().then(function (subscription) {
            if (subscription || !key) {
                return subscription;
            }

            return manager.subscribe({ userVisibleOnly: true, applicationServerKey: key });
        });

    event.waitUntil(
        renewed.then(function (subscription) {

            if (!subscription) {
                return null;
            }

            return writePanel({
                action: 'push_subscribe',
                subscription: subscription.toJSON(),
                old_endpoint: (old ? old.endpoint : '')
            });
        }).catch(function () {
            // Out of reach: the bell's switch then reads off on the next visit.
            return null;
        })
    );
});
