/**
 * Pinegrap - Enterprise Website Platform
 *
 * The card of a Workspace call that rings the person, on every panel screen
 * and on the Workspace's own: "{name} is calling you", "Voice call" or
 * "Video call", Decline and Accept, with two short tones every two seconds
 * while the person's sound switch is on. Fixed at the top right under the
 * top bar, above a drawer, a dialog and the Assistant column (moved into the
 * top open dialog or drawer with pgUI.hostLayer()); full width at the top on
 * a phone. It takes no focus, and Escape does not decline.
 *
 * Two looks hand it the rings (includes/workspace/calls.php,
 * ws_call_rings_for()): the channel screen's 4 s look (ws_sync, through
 * PGWsCalls.rings() in assets/js/workspace_calls.js), and every panel page's
 * 20 s bell look (check_unread_notifications in backend.src.js,
 * ws_call_frame_look()), which looks every 5 s while a call is live on the
 * site and at once when the panel's worker (sw.js) says a pushed line is a
 * call. The channel's look speaks for the screen while it runs.
 *
 * A group's new call (a ring with group true) brings a silent card: "{name}
 * started a voice call", the channel's name, a close cross and Join, which
 * works as Accept does; no tones and no Decline. It shows once a call in
 * this browser (the call is kept under SEEN_KEY), not on the channel screen
 * of that channel, whose head has its own Join, and goes when closed, when
 * the person joins, when the call ends or is full, and after the 45 s.
 *
 * Decline asks the site (ws_call_decline) from any screen. Accept is the
 * Workspace's where its script took the card (PGCallRing.attach(): it joins
 * in place); on any other screen it opens the Workspace in a new tab, so the
 * screen's work stays, and leaves a mark for that call in the browser's own
 * storage, which the Workspace reads once (PGCallRing.claim()) and joins:
 * good for a minute. No address accepts a call by being opened.
 *
 * Served inside assets/js/backend.min.js (includes/asset_lists/js/
 * backend.txt); after editing run `php tools/build_js.php`.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    // The browser's key of the mark Accept leaves for the Workspace's new
    // tab, and how long the mark is good (milliseconds).
    var MARK_KEY = 'pg_call_accept';
    var MARK_FOR = 60000;

    // How long the channel screen's look speaks for the screen after it
    // last did (milliseconds): the bell's look, slower, is not heard then.
    var CHANNEL_HOLDS = 10000;

    // How often a page looks while a call is live on the site
    // (milliseconds).
    var LIVE_EVERY = 5000;

    // The longest a call rings (WS_CALL_RING, milliseconds).
    var RING_FOR = 45000;

    // The browser's key of the group calls whose card was shown, and how
    // long one is remembered (milliseconds): longer than its card lives.
    var SEEN_KEY = 'pg_call_seen';
    var SEEN_FOR = 600000;

    // The cards shown (call id => node), the calls answered here, the
    // Workspace's part when its script is on the page, the time the channel
    // screen's look last spoke, the tone.
    var shown = {};
    var groups = {};
    var ends = {};
    var answered = {};
    var host = null;
    var channelAt = 0;
    var soundKey = '';
    var tone = { ctx: null, timer: null, back: null, waking: false };

    // ── Pure parts (tests/call_ring_card_test.php) ──

    // The rings of a look still to be shown: not shown already, not
    // answered here, not the call this screen is in.
    function toShow(rings, seen, done, current) {
        return (rings || []).filter(function (ring) {
            return ring && !seen[ring.call_id] && !done[ring.call_id] && (ring.call_id !== current);
        });
    }

    // The shown rings no longer in the look: the caller gave up, it was
    // answered or declined on another device, or the ring ended.
    function gone(rings, seen) {
        var still = (rings || []).map(function (ring) { return ring.call_id; });

        return Object.keys(seen).map(Number).filter(function (id) {
            return still.indexOf(id) < 0;
        });
    }

    // Is a look's answer heard? The channel screen's always; the bell's
    // only while the channel screen's has not spoken for CHANNEL_HOLDS,
    // so the two never pull one card two ways.
    function heeds(source, lastChannel, now) {
        return (source === 'channel') || ((now - lastChannel) > CHANNEL_HOLDS);
    }

    // The next look's wait: every LIVE_EVERY while a call is live, else
    // none of its own (the bell's 20 s look goes on).
    function nextLook(live) {
        return live ? LIVE_EVERY : 0;
    }

    // How long a card may stay (milliseconds): until its ring ends, as the
    // server counted it, and never past the 45 s ring. A card goes by
    // itself then, where no look runs to take it away (a hidden tab, a
    // screen whose look stopped).
    function ringLasts(ring) {
        var left = parseInt(ring && ring.ends_in, 10);

        if (isNaN(left)) {
            return RING_FOR;
        }

        return Math.min(RING_FOR, Math.max(0, left * 1000));
    }

    // The mark Accept (or a group card's Join) leaves for the Workspace's
    // tab.
    function markWrite(ring, now) {
        return JSON.stringify({
            call_id: parseInt(ring.call_id, 10) || 0,
            channel_id: parseInt(ring.channel_id, 10) || 0,
            kind: (ring.kind === 'video') ? 'video' : 'voice',
            caller: String(ring.caller || ''),
            group: !!ring.group,
            channel: String(ring.channel || ''),
            at: now
        });
    }

    // The group calls whose card this browser showed, still remembered
    // (call id => true): kept SEEN_FOR, unreadable kept as none.
    function seenRead(raw, now) {
        var list = null;
        var seen = {};

        try {
            list = JSON.parse(String(raw || ''));
        } catch (error) {
            return seen;
        }

        if (!Array.isArray(list)) {
            return seen;
        }

        list.forEach(function (item) {
            var id = item ? parseInt(item.id, 10) : 0;
            var age = now - (item ? parseInt(item.at, 10) || 0 : 0);

            if ((id > 0) && (age >= 0) && (age <= SEEN_FOR)) {
                seen[id] = true;
            }
        });

        return seen;
    }

    // The list with one more call shown, the ones past SEEN_FOR left out,
    // at most twenty.
    function seenWrite(raw, callId, now) {
        var list = [];

        try {
            list = JSON.parse(String(raw || ''));
        } catch (error) {
            list = [];
        }

        if (!Array.isArray(list)) {
            list = [];
        }

        list = list.filter(function (item) {
            var age = now - (item ? parseInt(item.at, 10) || 0 : 0);

            return item && (parseInt(item.id, 10) > 0) && (parseInt(item.id, 10) !== callId) && (age >= 0) && (age <= SEEN_FOR);
        });
        list.push({ id: parseInt(callId, 10) || 0, at: now });

        return JSON.stringify(list.slice(-20));
    }

    // Was this group call's card shown in this browser already?
    function seenHere(callId) {
        try {
            return !!seenRead(window.localStorage.getItem(SEEN_KEY), Date.now())[callId];
        } catch (error) {
            return false;
        }
    }

    function seenKeep(callId) {
        try {
            window.localStorage.setItem(SEEN_KEY, seenWrite(window.localStorage.getItem(SEEN_KEY), callId, Date.now()));
        } catch (error) {
            // Not kept: the card may show again on the next screen.
        }
    }

    // The ring a mark hands over, or null: a mark unreadable, of no call,
    // older than MARK_FOR or from the future is nothing.
    function markRead(raw, now) {
        var mark = null;

        try {
            mark = JSON.parse(String(raw || ''));
        } catch (error) {
            return null;
        }

        if (!mark || (typeof mark !== 'object') || !(mark.call_id > 0) || !(mark.channel_id > 0)) {
            return null;
        }

        var age = now - (parseInt(mark.at, 10) || 0);

        if ((age < 0) || (age > MARK_FOR)) {
            return null;
        }

        return {
            call_id: parseInt(mark.call_id, 10),
            channel_id: parseInt(mark.channel_id, 10),
            kind: (mark.kind === 'video') ? 'video' : 'voice',
            caller: String(mark.caller || ''),
            group: mark.group === true,
            channel: String(mark.channel || '')
        };
    }

    // The Workspace's address of a conversation, from the panel's own
    // folder (where every panel page sits).
    function workspaceUrl(channelId) {
        return 'workspace.php?channel=' + (parseInt(channelId, 10) || 0);
    }

    // ── The card ──

    function el(tag, className, text) {
        var node = document.createElement(tag);

        if (className) {
            node.className = className;
        }

        if (text !== undefined) {
            node.textContent = text;
        }

        return node;
    }

    function icon(name) {
        var node = el('i', 'bi ' + name);

        node.setAttribute('aria-hidden', 'true');

        return node;
    }

    function lang(key) {
        return (typeof window.pgLang === 'function') ? window.pgLang(key) : key;
    }

    function button(className, label, iconName) {
        var node = el('button', className);

        node.type = 'button';
        node.appendChild(icon(iconName));
        node.appendChild(el('span', 'pg-btn-label', label));

        return node;
    }

    // The person's sound switch: the Workspace's own where its script is
    // here, else the same key in this browser (on unless set off).
    function soundOn() {
        if (host && host.soundOn) {
            return host.soundOn();
        }

        try {
            return !soundKey || (window.localStorage.getItem(soundKey) !== 'off');
        } catch (error) {
            return true;
        }
    }

    // The tone's sound context, resumed: a context made before the
    // person's first click on the page starts suspended and stays so, so it
    // is resumed on every ring and, while still suspended, on the page's
    // next click or key.
    function toneContext() {
        var Context = window.AudioContext || window.webkitAudioContext;

        if (!Context) {
            return null;
        }

        tone.ctx = tone.ctx || new Context();

        var ctx = tone.ctx;

        if ((ctx.state === 'suspended') && ctx.resume) {
            ctx.resume().catch(function () {});

            if (!tone.waking) {
                var wake = function () {
                    document.removeEventListener('pointerdown', wake, true);
                    document.removeEventListener('keydown', wake, true);
                    tone.waking = false;

                    if (tone.ctx && (tone.ctx.state === 'suspended')) {
                        tone.ctx.resume().catch(function () {});
                    }
                };

                tone.waking = true;
                document.addEventListener('pointerdown', wake, true);
                document.addEventListener('keydown', wake, true);
            }
        }

        return ctx;
    }

    // Two short tones every two seconds while a card rings.
    function toneStart() {
        if (tone.timer || !soundOn() || !(window.AudioContext || window.webkitAudioContext)) {
            return;
        }

        var beep = function () {
            try {
                var ctx = toneContext();

                [[523, 0], [659, 0.25]].forEach(function (note) {
                    var osc = ctx.createOscillator();
                    var gain = ctx.createGain();
                    var at = ctx.currentTime + note[1];

                    osc.frequency.value = note[0];
                    gain.gain.setValueAtTime(0.0001, at);
                    gain.gain.exponentialRampToValueAtTime(0.12, at + 0.03);
                    gain.gain.exponentialRampToValueAtTime(0.0001, at + 0.22);
                    osc.connect(gain);
                    gain.connect(ctx.destination);
                    osc.start(at);
                    osc.stop(at + 0.25);
                });
            } catch (error) {
                // A context the browser would not make: the card still shows.
            }
        };

        beep();
        tone.timer = setInterval(beep, 2000);
    }

    function toneStop() {
        clearInterval(tone.timer);
        tone.timer = null;
    }

    // The caller's ringback while a call of two rings: a soft two-pitch
    // tone, 1.5 s every 4.5 s, made here as the ring's tones are, under the
    // same sound switch (assets/js/workspace_calls.js turns it on and off).
    function ringback(on) {
        if (!on) {
            clearInterval(tone.back);
            tone.back = null;
            return;
        }

        if (tone.back || !soundOn() || !(window.AudioContext || window.webkitAudioContext)) {
            return;
        }

        var play = function () {
            try {
                var ctx = toneContext();
                var at = ctx.currentTime;

                [440, 480].forEach(function (pitch) {
                    var osc = ctx.createOscillator();
                    var gain = ctx.createGain();

                    osc.frequency.value = pitch;
                    gain.gain.setValueAtTime(0.0001, at);
                    gain.gain.exponentialRampToValueAtTime(0.04, at + 0.05);
                    gain.gain.setValueAtTime(0.04, at + 1.4);
                    gain.gain.exponentialRampToValueAtTime(0.0001, at + 1.5);
                    osc.connect(gain);
                    gain.connect(ctx.destination);
                    osc.start(at);
                    osc.stop(at + 1.55);
                });
            } catch (error) {
                // A context the browser would not make: the call goes on.
            }
        };

        play();
        tone.back = setInterval(play, 4500);
    }

    // The cards' place: on the body, or inside the top open dialog or
    // drawer, above its backdrop (asked again with every card).
    function place() {
        var stack = document.querySelector('.pg-call-rings');

        if (!stack) {
            stack = el('div', 'pg-call-rings');
            stack.setAttribute('aria-live', 'assertive');
            document.body.appendChild(stack);
        }

        if (window.pgUI && window.pgUI.hostLayer) {
            window.pgUI.hostLayer(stack);
        }

        return stack;
    }

    function drop(callId) {
        var node = shown[callId];

        delete shown[callId];
        delete groups[callId];
        clearTimeout(ends[callId]);
        delete ends[callId];

        if (node && node.parentNode) {
            node.remove();
        }

        // A group's card is silent: the tone stops with the last ringing card.
        if (!Object.keys(shown).some(function (id) { return !groups[id]; })) {
            toneStop();
        }
    }

    function decline(ring) {
        if (host && host.api) {
            host.api('ws_call_decline', { call_id: ring.call_id }).catch(function () {});
            return;
        }

        if (!window.fetch) {
            return;
        }

        fetch('api.php', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'ws_call_decline',
                call_id: ring.call_id,
                token: (typeof software_token !== 'undefined') ? software_token : ''
            })
        }).catch(function () {});
    }

    function accept(ring) {
        if (host && host.accept) {
            host.accept(ring);
            return;
        }

        try {
            window.localStorage.setItem(MARK_KEY, markWrite(ring, Date.now()));
        } catch (error) {
            // Nothing kept: the Workspace opens on the conversation, whose
            // card still rings there.
        }

        window.open(workspaceUrl(ring.channel_id), '_blank', 'noopener');
    }

    // A group's new call: who started it, the channel, a close cross and
    // Join; silent, no Decline.
    function groupCard(ring) {
        var node = el('div', 'pg-card pg-call-ring');
        var head = el('div', 'pg-call-ring-head');
        var words = el('div', 'pg-call-ring-words');
        var title = String(ring.title || ring.caller || '');
        var body = String(ring.body || '');
        var tile = el('span', 'pg-icon-tile pg-tone-teal');
        var close = el('button', 'pg-icon-button pg-icon-button-sm pg-call-ring-close');

        node.setAttribute('role', 'dialog');
        node.setAttribute('aria-label', title + (body ? ', ' + body : ''));
        tile.appendChild(icon(ring.kind === 'video' ? 'bi-camera-video' : 'bi-telephone'));
        head.appendChild(tile);
        words.appendChild(el('div', 'pg-title-status', title));
        words.appendChild(el('div', 'pg-text-meta', body));
        head.appendChild(words);
        close.type = 'button';
        close.setAttribute('aria-label', lang('Close'));
        close.title = lang('Close');
        close.appendChild(icon('bi-x-lg'));
        head.appendChild(close);
        node.appendChild(head);

        var tools = el('div', 'pg-call-ring-tools');
        var join = button('pg-button pg-button-fill pg-button-sm', lang('Join'), ring.kind === 'video' ? 'bi-camera-video' : 'bi-telephone');

        close.addEventListener('click', function () {
            answered[ring.call_id] = true;
            drop(ring.call_id);
        });

        join.addEventListener('click', function () {
            answered[ring.call_id] = true;
            drop(ring.call_id);
            accept(ring);
        });

        tools.appendChild(join);
        node.appendChild(tools);

        return node;
    }

    function card(ring) {
        if (ring.group) {
            return groupCard(ring);
        }

        var node = el('div', 'pg-card pg-call-ring');
        var head = el('div', 'pg-call-ring-head');
        var words = el('div', 'pg-call-ring-words');
        var title = String(ring.title || ring.caller || '');
        var body = String(ring.body || '');

        node.setAttribute('role', 'alertdialog');
        node.setAttribute('aria-label', title + (body ? ', ' + body : ''));
        var tile = el('span', 'pg-icon-tile pg-tone-teal');

        tile.appendChild(icon(ring.kind === 'video' ? 'bi-camera-video' : 'bi-telephone'));
        head.appendChild(tile);
        words.appendChild(el('div', 'pg-title-status', title));
        words.appendChild(el('div', 'pg-text-meta', body));
        head.appendChild(words);
        node.appendChild(head);

        var tools = el('div', 'pg-call-ring-tools');
        var no = button('pg-button pg-button-danger pg-button-sm', lang('Decline'), 'bi-telephone-x');
        var yes = button('pg-button pg-button-fill pg-button-sm', lang('Accept'), 'bi-telephone');

        no.addEventListener('click', function () {
            answered[ring.call_id] = true;
            drop(ring.call_id);
            decline(ring);
        });

        yes.addEventListener('click', function () {
            answered[ring.call_id] = true;
            drop(ring.call_id);
            accept(ring);
        });

        tools.appendChild(no);
        tools.appendChild(yes);
        node.appendChild(tools);

        return node;
    }

    // A look's rings: source 'channel' (the channel screen's) or 'frame'
    // (the bell's).
    function take(list, source) {
        var now = Date.now();

        if (source === 'channel') {
            channelAt = now;
        } else if (!heeds(source, channelAt, now)) {
            return;
        }

        // A browser that cannot call (no WebRTC, or not a secure page)
        // shows no card: Accept could not join.
        if (!(window.RTCPeerConnection && navigator.mediaDevices && navigator.mediaDevices.getUserMedia)) {
            list = [];
        }

        gone(list, shown).forEach(drop);

        var busy = !!(host && host.busy && host.busy());

        toShow(list, shown, answered, host && host.current ? host.current() : 0).forEach(function (ring) {
            // In a call already: this one is not shown; the caller reads
            // that it was not answered.
            if (busy) {
                return;
            }

            // A group's card shows once a call in this browser, and not on
            // the channel screen of its channel, whose head has Join.
            if (ring.group) {
                if (seenHere(ring.call_id) || (host && host.showing && host.showing(ring.channel_id))) {
                    return;
                }

                seenKeep(ring.call_id);
                groups[ring.call_id] = true;
            }

            shown[ring.call_id] = card(ring);
            ends[ring.call_id] = setTimeout(function () {
                drop(ring.call_id);
            }, ringLasts(ring));
            place().appendChild(shown[ring.call_id]);

            if (!ring.group) {
                toneStart();
            }
        });
    }

    // The bell's look again, out of its 20 s turn; never in a hidden tab,
    // where the device's banner is what reaches the person.
    var lookTimer = null;

    function lookNow() {
        clearTimeout(lookTimer);
        lookTimer = null;

        if (!document.hidden && (typeof window.check_unread_notifications === 'function')) {
            window.check_unread_notifications('call_check');
        }
    }

    // The bell's look answered (check_unread_notifications): its calls
    // part, or none. While a call is live the next look comes in 5 s.
    function frame(calls) {
        if (calls && calls.sound) {
            soundKey = String(calls.sound);
        }

        take((calls && calls.rings) || [], 'frame');

        var wait = nextLook(!!(calls && calls.live));

        clearTimeout(lookTimer);
        lookTimer = wait ? setTimeout(lookNow, wait) : null;
    }

    // The panel's worker says a pushed line is a call ringing the person
    // (sw.js): the page looks at once.
    if (window.navigator && navigator.serviceWorker && navigator.serviceWorker.addEventListener) {
        navigator.serviceWorker.addEventListener('message', function (event) {
            if (event && event.data && (event.data.pg === 'call-ring')) {
                lookNow();
            }
        });
    }

    // The Workspace's script takes Accept, Decline's request, whether a
    // call is on and the sound switch (workspace_calls.js).
    function attach(given) {
        host = given || null;
    }

    // The ring the mark hands over, read once: the mark goes either way.
    function claim() {
        var raw = null;

        try {
            raw = window.localStorage.getItem(MARK_KEY);
            window.localStorage.removeItem(MARK_KEY);
        } catch (error) {
            return null;
        }

        return markRead(raw, Date.now());
    }

    window.PGCallRing = {
        take: take,
        frame: frame,
        ringback: ringback,
        attach: attach,
        claim: claim,
        // The pure parts, for the tests.
        toShow: toShow,
        gone: gone,
        heeds: heeds,
        nextLook: nextLook,
        markWrite: markWrite,
        markRead: markRead,
        seenRead: seenRead,
        seenWrite: seenWrite,
        ringLasts: ringLasts,
        workspaceUrl: workspaceUrl
    };
})();
