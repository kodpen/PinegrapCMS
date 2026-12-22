/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - calls, the browser's side: the voice and video buttons in a
 * channel's head (and its Join button while a call is on there), Accept
 * and Decline of the card that rings the other person of a conversation of
 * two (drawn on every panel screen by assets/js/pg_call_ring.js), and the
 * call window that stays at the bottom of the screen while the
 * person moves between channels: a grid of up to four, the one speaking
 * marked; mute, the camera, sharing one's screen (several members at once,
 * one share each), the microphone, camera and speaker in use (remembered
 * in this browser for the next call, with whether the person was muted or
 * had the camera off), blurring or removing one's own background
 * (assets/js/workspace_call_background.js), raising a hand, hang up. A tile shows a raised hand,
 * a weak connection, a muted microphone and a camera turned off; a voice
 * call may turn a camera on. The person speaking while muted is told so.
 * Another member's shared screen is shown large in the same window (the
 * stage), the tiles beside it, or under it on a narrow screen, the other
 * shares among them as tiles a click puts on the stage. A click on a tile
 * pins it large the same way (one's own too). The window's head can make
 * it larger or smaller at any time (remembered with the choices) or full
 * screen; its menu hides one's own picture on this screen.
 *
 * Sound and picture go from browser to browser (WebRTC). The site carries
 * only who is in the call and the browsers' connection messages
 * (includes/workspace/calls.php): the window reads them with ws_call_sync
 * every second and sends its own with ws_call_signal. Every two members
 * hold one connection (a mesh); of each pair the one who joined later (the
 * higher member id) makes the offer, so both never offer at once. Every
 * connection carries a line for a shared screen from its first offer, so a
 * share only puts the screen's track on it and needs no new offer; the
 * server says who shares (the call part's sharers). assets/js/workspace.js
 * draws the head and hands the rings of its look (ws_sync's rings) in here
 * with its own helpers, which go on to the card. The guest page (assets/js/workspace_guest.js) shows
 * its room's running call with a Join button only (joinButton()): a guest
 * never starts a call.
 *
 * Served minified inside assets/js/workspace.min.js and
 * assets/js/workspace_guest.min.js (pg_js_bundles(), includes/fn/output.php);
 * after editing run `php tools/build_js.php`.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    // How often the window reads its call (milliseconds), how often it says
    // it is still there (the server ends a call silent for 2 minutes), and
    // how long a broken connection may last before the call is given up.
    var LOOK_EVERY = 1000;
    var PING_EVERY = 30000;
    var LOST_AFTER = 30000;

    // A connection broken this long (or failed) is restarted by its offerer
    // (an ICE restart finds a new route, as after a phone moves from Wi-Fi to
    // its mobile network), again at most every RESTART_EVERY while it stays
    // broken (milliseconds).
    var RESTART_AFTER = 2000;
    var RESTART_EVERY = 5000;

    // How long the call's reads may fail on the network (offline, a network
    // being changed) before the call is given up here (milliseconds); the
    // server keeps a member for 90 seconds without a word from it.
    var READ_LOST_AFTER = 45000;

    // How long a new share's own reads may still say nobody shares, read
    // before it was written (milliseconds).
    var SHARE_SETTLE = 5000;

    // A group's call stays while the person waits alone in it, for others
    // to come or come back, up to this long (milliseconds).
    var ALONE_FOR = 300000;

    // How often the voices are measured, how loud is speaking (0-1), and
    // how long the mark stays after the voice drops (milliseconds).
    var LEVEL_EVERY = 150;
    var SPEAKING_LEVEL = 0.04;
    var SPEAKING_HOLD = 600;

    // The browser's own key for the person's last choices: the microphone,
    // camera and speaker, and whether they were muted or had the camera
    // off. Device ids mean something only in this browser, so they are
    // never sent to the site.
    var CHOICES_KEY = 'pg_ws_call_choices';

    // How often each connection's received packets are counted (getStats),
    // and the share of them lost that marks its tile as weak (0-1).
    var STATS_EVERY = 2000;
    var WEAK_LOSS = 0.05;

    // How long a connected pair may go without a packet arriving on any of
    // its incoming lines before the window says nothing comes through
    // (milliseconds). A muted microphone and a camera turned off still send
    // (silence, dark frames), so only a blocked or broken route reaches it.
    var NO_MEDIA_AFTER = 10000;

    // How long "You are muted" stays after the muted voice drops
    // (milliseconds).
    var MUTED_HINT_HOLD = 3000;

    // How long "{name} called you" stays in the window of a person busy in
    // this call (milliseconds).
    var CALLED_HINT_HOLD = 10000;

    // How long "Your microphone was disconnected." stays once another
    // microphone took its place (milliseconds).
    var MIC_LOST_HOLD = 8000;

    // The one call of this screen and the Workspace's helpers.
    var call = null;
    var hooks = null;

    // The open channel's head: its Join button, shown while a call is on.
    var head = null;

    // A call asked from outside the conversation's head (Call back, a
    // person's card, People, the Direct messages list): started by the
    // head once that conversation opens, within PENDING_HOLD.
    var pending = null;
    var PENDING_HOLD = 30000;

    // ── Pure parts (tests/workspace_calls_screen_test.php) ──

    // Calls need a secure context (getUserMedia) and WebRTC.
    function supported() {
        return !!(window.RTCPeerConnection && navigator.mediaDevices && navigator.mediaDevices.getUserMedia);
    }

    // Does a channel's head carry the call buttons? A channel of two people
    // or more the viewer is a member of, open in its current version; a
    // guest room with one of the team in it too, as its guest joins from
    // the guest page.
    function callable(channel, view) {
        if (!channel || !view || !view.calls || view.era || view.thread) {
            return false;
        }

        if (!channel.joined || channel.archived || (['mailbox', 'thread'].indexOf(channel.kind) >= 0)) {
            return false;
        }

        return (channel.members || []).length >= ((channel.kind === 'guest') ? 1 : 2);
    }

    // Does the head offer Voice call and Video call? Where it carries the
    // call buttons and the person may write in the conversation: who may
    // not (a direct message whose other person left the team) joins a call
    // there but does not start one, as the server holds
    // (ws_call_party_check()).
    function startsCalls(channel, view) {
        return callable(channel, view) && !!view.post;
    }

    // Does a person's card, their row on People or their direct message's
    // row offer Voice call and Video call? Where the head would: calls on,
    // the person on the team, not oneself, not an agent or a guest, and a
    // direct message the reader may write in.
    function personCalls(person, me, on) {
        if (!on || !person || !(person.id > 0) || (person.id === me)) {
            return false;
        }

        return !person.guest && !person.gone && !person.agent && !person.app && !person.read_only;
    }

    // Is the call asked (ask()) this conversation's to start now?
    function pendingFor(asked, channelId, now) {
        return !!asked && (asked.channelId === channelId) && (now <= asked.until);
    }

    // Is a channel's call a group's? More than two members, or a guest
    // room (its guest is not among the members and is never rung): nobody
    // is rung, the call is joined from the channel's head or the guest
    // page, and it stays while one waits alone.
    function isGroup(channel) {
        return !!channel && ((channel.kind === 'guest') || ((channel.members || []).length > 2));
    }

    // The head's Join button against the open channel's call (the look's
    // call part): hidden without a call or in the window that is in it; full
    // at max members. A person in the call in another window gets Join here
    // (here), which takes that window's place over: one person is one
    // member, never two.
    function joinState(part, current, max) {
        var live = part && part.call;

        if (!live || (live.id === current)) {
            return { show: false, full: false, here: false, count: 0, callId: 0, kind: '' };
        }

        var count = (live.members || []).length;
        var here = !!part.member_id;

        return { show: true, full: !here && (count >= (max || 4)), here: here, count: count, callId: live.id, kind: live.kind };
    }

    // Is a connection's ICE restart due? Only its offerer restarts it (one
    // offer a pair): failed, or disconnected for RESTART_AFTER, or any
    // connection once the device's network changed (network), spaced by
    // RESTART_EVERY.
    function restartDue(state, offerer, lostAt, lastRestart, now, network) {
        if (!offerer || (lastRestart && ((now - lastRestart) < RESTART_EVERY))) {
            return false;
        }

        if (network || (state === 'failed')) {
            return true;
        }

        return (state === 'disconnected') && !!lostAt && ((now - lostAt) >= RESTART_AFTER);
    }

    // What a window's read says of its place in the call: '' it goes on;
    // another window of the person took the place (call_moved); the server
    // took it out as unheard while the call goes on (call_lost); the call is
    // over (call_ended, or call_unanswered when nobody ever came).
    function placeOutcome(part, callId, memberId, ever) {
        if (part && part.call && (part.call.id === callId)) {
            if (part.member_id === memberId) {
                return '';
            }

            return part.member_id ? 'call_moved' : 'call_lost';
        }

        return ever ? 'call_ended' : 'call_unanswered';
    }

    // Does a failed read end the call here? A refusal from the server (the
    // call ended, or is no longer readable) at once; a read lost on the
    // network (fetch's TypeError) only after READ_LOST_AFTER without one
    // read through.
    function readGiveUp(error, lastRead, now) {
        if (!error || (error.name !== 'TypeError')) {
            return true;
        }

        return (now - lastRead) > READ_LOST_AFTER;
    }

    // The expiry (seconds) of the relay credentials an ICE server list
    // holds: the TURN REST username starts with it ("<expiry>:<user>"). 0
    // when the list has no relay with credentials; the earliest of several.
    function iceUntil(servers) {
        var until = 0;

        (servers || []).forEach(function (server) {
            var match = /^(\d+):/.exec((server && (typeof server.username === 'string')) ? server.username : '');
            var at = match ? parseInt(match[1], 10) : 0;

            if ((at > 0) && (!until || (at < until))) {
                until = at;
            }
        });

        return until;
    }

    // What becomes of a call left with nobody else in it: a conversation of
    // two ends once the other one was there; a group's waits, up to
    // ALONE_FOR; nobody coming while a call of two rings ends it unanswered.
    function aloneOutcome(group, ever, aloneSince, now, ring) {
        if (group) {
            return ((now - aloneSince) > ALONE_FOR) ? 'call_ended' : '';
        }

        if (ever) {
            return 'call_ended';
        }

        return ((now - aloneSince) > ring * 1000) ? 'call_unanswered' : '';
    }

    // The caller's words for a call of two nobody came into: ended on the
    // other side while it still rang, the person declined it (the window
    // rings out itself, so only they end it then); rung out, they did not
    // answer. Every other ending keeps its words; one's own Hang up says
    // nothing.
    function endKey(outcome, outgoing, group, ever, ringOver) {
        if ((outcome !== 'call_unanswered') || !outgoing || group || ever) {
            return outcome;
        }

        return ringOver ? 'call_no_answer' : 'call_declined';
    }

    // Does the caller hear the ringback? While the call of two it started
    // rings: its start answered, nobody else came yet.
    function ringbackOn(state) {
        return !!state.id && !!state.outgoing && !state.group && !state.ever && !state.peers;
    }

    // The window's quiet line: a call missed while in this one (busy), for
    // a while; one's microphone unplugged, until another one is taken (and
    // a while after); a group's connection that could not be made; else,
    // while a call of two rings, that the person is not at the Workspace
    // now.
    function hintKey(state) {
        if (state.calledUntil > state.now) {
            return 'call_called_you';
        }

        if ((state.micLostUntil || 0) > state.now) {
            return 'call_mic_lost';
        }

        if (state.unmade) {
            return 'call_unmade';
        }

        if (state.silent) {
            return 'call_no_media';
        }

        return (state.ringing && state.away) ? 'call_away' : '';
    }

    // A voice's loudness, 0-1: the root mean square of an analyser's
    // time-domain bytes (128 is silence).
    function level(bytes) {
        var sum = 0;

        if (!bytes || !bytes.length) {
            return 0;
        }

        for (var i = 0; i < bytes.length; i++) {
            var value = (bytes[i] - 128) / 128;

            sum += value * value;
        }

        return Math.sqrt(sum / bytes.length);
    }

    // Is this one speaking? Loud now, or loud a moment ago, so the mark
    // does not flicker between words.
    function speaking(loudness, loudAt, now) {
        return (loudness >= SPEAKING_LEVEL) || (!!loudAt && ((now - loudAt) < SPEAKING_HOLD));
    }

    // The marks the keep-alive sends: a share, a raised hand, a muted
    // microphone and a camera mark (cameraRenew()) are renewed with it (the
    // server lets them lapse otherwise), a plain ping when none is on.
    function keepAlive(sharing, hand, muted, camera) {
        var kinds = [];

        if (sharing) {
            kinds.push('share');
        }

        if (hand) {
            kinds.push('hand');
        }

        if (muted) {
            kinds.push('mute');
        }

        if (camera) {
            kinds.push(camera);
        }

        return kinds.length ? kinds : ['ping'];
    }

    // The camera mark this member keeps renewing: only the state that is
    // not the call's own, a camera turned off in a video call (camoff) or
    // turned on in a voice call (camon); '' for none.
    function cameraRenew(kind, off) {
        if (kind === 'video') {
            return off ? 'camoff' : '';
        }

        return off ? '' : 'camon';
    }

    // Another member's tile against the call part's marks: muted, the
    // struck camera (a video call's camera turned off) and whether its
    // picture shows (a voice call's only once its camera is on).
    function tileState(kind, id, states) {
        var has = function (list) { return ((states && states[list]) || []).map(Number).indexOf(Number(id)) >= 0; };
        var off = (kind === 'video') && has('cameras_off');

        return { muted: has('muted'), cameraOff: off, picture: (kind === 'video') ? !off : has('cameras_on') };
    }

    // The hand button's label and icon, raised or not.
    function handState(on) {
        return on ? { label: 'call_hand_lower', icon: 'bi-hand-index-fill', pressed: 'true' }
            : { label: 'call_hand_raise', icon: 'bi-hand-index', pressed: 'false' };
    }

    // A connection's received and lost packets, summed over its incoming
    // lines, from the entries of a getStats() report.
    function inbound(entries) {
        var counts = { received: 0, lost: 0 };

        (entries || []).forEach(function (entry) {
            if (entry && (entry.type === 'inbound-rtp')) {
                counts.received += Number(entry.packetsReceived) || 0;
                counts.lost += Number(entry.packetsLost) || 0;
            }
        });

        return counts;
    }

    // The share of packets lost between two counts (0-1); 0 when there is
    // no earlier count or nothing came.
    function lossRatio(before, after) {
        if (!before || !after) {
            return 0;
        }

        var lost = Math.max(0, after.lost - before.lost);
        var received = Math.max(0, after.received - before.received);

        return (lost + received) ? lost / (lost + received) : 0;
    }

    // Is a connection weak: broken while its route is restarted, or losing
    // WEAK_LOSS of its packets or more?
    function weak(state, ratio) {
        return (state === 'disconnected') || (state === 'failed') || (ratio >= WEAK_LOSS);
    }

    // Is "You are muted" shown: muted, and the voice heard a moment ago.
    function mutedHint(muted, talkAt, now) {
        return !!muted && !!talkAt && ((now - talkAt) < MUTED_HINT_HOLD);
    }

    // Does this member make the offer to that one? The later joiner does.
    function offers(mine, theirs) {
        return mine > theirs;
    }

    // The call's other members against the connections held: who came,
    // who went.
    function peersDiff(members, me, known) {
        var now = [];

        (members || []).forEach(function (member) {
            if (member.member_id !== me) {
                now.push(member.member_id);
            }
        });

        return {
            add: now.filter(function (id) { return known.indexOf(id) < 0; }),
            remove: known.filter(function (id) { return now.indexOf(id) < 0; })
        };
    }

    // The Workspace's own sentence for a device that failed to start
    // (getUserMedia's rejection), never the browser's text: refused, not
    // found (named by missingDevice()), busy in another program, or failed.
    function deviceErrorKey(error) {
        var name = error ? String(error.name || '') : '';

        if ((name === 'NotAllowedError') || (name === 'SecurityError') || (name === 'PermissionDeniedError')) {
            return 'call_denied';
        }

        if ((name === 'NotFoundError') || (name === 'OverconstrainedError') || (name === 'DevicesNotFoundError')) {
            return 'call_no_device';
        }

        if ((name === 'NotReadableError') || (name === 'AbortError') || (name === 'TrackStartError')) {
            return 'call_device_busy';
        }

        return 'call_device_failed';
    }

    // Which device a call found missing, from the browser's list of them
    // (enumerateDevices()): the microphone, or a video call's camera; the
    // general sentence when both are there or the list could not be read.
    function missingDevice(kind, devices) {
        if (!devices || (typeof devices.length !== 'number')) {
            return 'call_no_device';
        }

        var has = function (what) {
            return devices.some(function (device) { return device && (device.kind === what); });
        };

        if (!has('audioinput')) {
            return 'call_no_microphone';
        }

        if ((kind === 'video') && !has('videoinput')) {
            return 'call_no_camera';
        }

        return 'call_no_device';
    }

    // What a failed ask of the devices leads to (devicesGet()), from its
    // deviceErrorKey() and, for a device not found, missingDevice(): a
    // video call whose camera is missing or refused joins with the voice
    // alone (voice, with its sentence), tried once; a refused or missing
    // microphone opens the dialog that asks again (ask: denied or
    // missing); anything else is a toast with its sentence.
    function deviceOutcome(kind, key, missing, voiceTried) {
        if (key === 'call_no_device') {
            key = missing || key;
        }

        if ((kind === 'video') && !voiceTried) {
            if (key === 'call_denied') {
                return { action: 'voice', key: 'call_voice_camera_denied' };
            }

            if (key === 'call_no_camera') {
                return { action: 'voice', key: 'call_voice_no_camera' };
            }
        }

        if (key === 'call_denied') {
            return { action: 'ask', key: 'denied' };
        }

        if (key === 'call_no_microphone') {
            return { action: 'ask', key: 'missing' };
        }

        return { action: 'toast', key: key };
    }

    // The microphone dialog's words (askDraw()): refused, it says where the
    // browser allows it again; missing, to plug one in.
    function micAskWords(which) {
        return (which === 'denied')
            ? { title: 'call_mic_denied', text: 'call_mic_denied_how' }
            : { title: 'call_no_microphone', text: 'call_mic_missing_how' };
    }

    // A connection that is connected yet carries nothing: no packet came on
    // its incoming lines for NO_MEDIA_AFTER since it was last connected
    // (upAt) or since the last packet counted (flowAt).
    function pairSilent(connected, upAt, flowAt, now) {
        return !!connected && !!upAt && ((now - Math.max(upAt, flowAt || 0)) > NO_MEDIA_AFTER);
    }

    // One connection of the call: unmade, never connected LOST_AFTER after
    // it began (one of the two networks blocks a direct connection); lost,
    // broken for longer than LOST_AFTER after it was made; '' it holds or
    // may still come.
    function pairState(since, madeAt, lostAt, now) {
        if (!madeAt) {
            return ((now - since) > LOST_AFTER) ? 'unmade' : '';
        }

        return (lostAt && ((now - lostAt) > LOST_AFTER)) ? 'lost' : '';
    }

    // What the connections' states say of the call: every one gone, it
    // ends, with the sentence of a connection that could not be made when
    // one of them never was (call_unmade), else call_lost; '' it goes on.
    function pairsOutcome(states) {
        var gone = (states || []).filter(function (state) { return (state === 'unmade') || (state === 'lost'); });

        if (!gone.length || (gone.length !== states.length)) {
            return '';
        }

        return (gone.indexOf('unmade') >= 0) ? 'call_unmade' : 'call_lost';
    }

    // A call that ends (call_ended) without one connection ever made,
    // after more than half of LOST_AFTER of trying: the other side gave up
    // on the same blocked connection a moment earlier, so it reads as one
    // that could not be made too.
    function unmadeKey(key, connected, tryingFor) {
        return ((key === 'call_ended') && !connected && (tryingFor > (LOST_AFTER / 2))) ? 'call_unmade' : key;
    }

    // Was a member's sound held back by the browser until the person
    // touches the page (play()'s rejection)? Then "Tap to hear" shows.
    function soundHeldBack(error) {
        return !!error && (error.name === 'NotAllowedError');
    }

    // A call's length: m:ss, or h:mm:ss past an hour.
    function clock(seconds) {
        seconds = Math.max(0, Math.floor(seconds));

        var hours = Math.floor(seconds / 3600);
        var minutes = Math.floor((seconds % 3600) / 60);
        var rest = seconds % 60;
        var pad = function (n) { return (n < 10 ? '0' : '') + n; };

        return hours ? hours + ':' + pad(minutes) + ':' + pad(rest) : minutes + ':' + pad(rest);
    }

    // What is asked of the devices: the chosen ones where there is a choice.
    // A remembered device (soft) is only preferred, so one no longer there
    // gives way to the browser's default instead of failing the call; a
    // device picked in the window is asked for exactly.
    function mediaAsk(kind, devices, soft) {
        var audio = { echoCancellation: true, noiseSuppression: true, autoGainControl: true };
        var pick = function (id) { return soft ? { ideal: id } : { exact: id }; };

        if (devices && devices.audio) {
            audio.deviceId = pick(devices.audio);
        }

        var video = false;

        if (kind === 'video') {
            video = { width: { ideal: 1280 }, height: { ideal: 720 } };

            if (devices && devices.video) {
                video.deviceId = pick(devices.video);
            }
        }

        return { audio: audio, video: video };
    }

    // The remembered choices from their stored text: anything missing,
    // broken or of the wrong type reads as no choice.
    function choicesRead(text) {
        var read = null;
        var out = { audio: '', video: '', speaker: '', muted: false, cameraOff: false, size: '', background: '' };

        try {
            read = JSON.parse(text || 'null');
        } catch (error) {
            read = null;
        }

        if (!read || (typeof read !== 'object')) {
            return out;
        }

        ['audio', 'video', 'speaker'].forEach(function (name) {
            if ((typeof read[name] === 'string') && (read[name].length <= 512)) {
                out[name] = read[name];
            }
        });
        out.muted = read.muted === true;
        out.cameraOff = read.cameraOff === true;
        // The window's size: made larger or smaller, else '' (large only
        // while something is on its stage).
        out.size = ((read.size === 'large') || (read.size === 'small')) ? read.size : '';
        out.background = ((read.background === 'blur') || (read.background === 'remove')) ? read.background : '';

        return out;
    }

    // The choices with one change made (only the known names are taken).
    function choicesWith(choices, change) {
        var out = choicesRead(JSON.stringify(choices || {}));

        Object.keys(change || {}).forEach(function (name) {
            if (!Object.prototype.hasOwnProperty.call(out, name)) {
                return;
            }

            out[name] = (typeof out[name] === 'boolean') ? (change[name] === true) : String(change[name] || '');
        });

        // Read again, so a changed value is checked as a stored one is (an
        // unknown size or background reads as none).
        return choicesRead(JSON.stringify(out));
    }

    // The speaker to show as chosen among the outputs: the remembered one
    // while it is there, else the browser's default ('').
    function speakerOf(outputs, chosen) {
        return (chosen && (outputs || []).some(function (device) { return device.deviceId === chosen; })) ? chosen : '';
    }

    // The mid of a connection's screen line, among its video lines' mids:
    // the camera's line comes first (a voice call keeps one for a camera
    // turned on later), so the screen's is the second; -1 before it is
    // there.
    function screenSlot(mids) {
        var sorted = (mids || []).map(Number).sort(function (a, b) { return a - b; });

        return (sorted.length > 1) ? sorted[1] : -1;
    }

    // The mid of a connection's camera line: its first video line; -1
    // before it is there.
    function cameraSlot(mids) {
        var sorted = (mids || []).map(Number).sort(function (a, b) { return a - b; });

        return sorted.length ? sorted[0] : -1;
    }

    // Where another member's track plays: 'sound' (the tile's own sound
    // element), 'picture' (the tile's picture) or 'screen' (the stage). line
    // is the video line it came on ('camera', 'screen', '' for neither);
    // hasStream says it came with a stream of the member's. The sound shares
    // no element with a picture: a voice call's camera line is there from the
    // first offer with no frame on it, and an element holding such a track
    // plays nothing, its sound included.
    function trackPlace(kind, line, hasStream) {
        if (kind === 'audio') {
            return 'sound';
        }

        return ((line === 'camera') || ((line !== 'screen') && hasStream)) ? 'picture' : 'screen';
    }

    // The share button against the call's sharers: shown where the browser
    // can share a screen, pressed while this member shares; others' shares
    // never hold it (several at once, one each).
    function shareState(sharers, me, can) {
        if (!can) {
            return { show: false, on: false };
        }

        return { show: true, on: (sharers || []).indexOf(me) >= 0 };
    }

    // What the window shows: on its stage the share the viewer chose
    // (chosen), else the first other one, or a member's tile pinned large
    // (view.pin: 0 one's own, a member id, -1 none; a pin of a member no
    // longer there, or of one's own hidden picture, is none), which puts
    // every share on the rail; the notice while this member shares; and
    // the labels of the head's size and full screen buttons. size is the
    // window's chosen size ('large', 'small', or '': large while something
    // is on the stage); full screen is always large. One's own share is on
    // neither stage nor rail. view: { pin, tiles (the other members' ids),
    // selfHidden }.
    function stageState(sharers, me, size, can, full, chosen, view) {
        var see = view || {};
        var tiles = (see.tiles || []).map(Number);
        var pin = (typeof see.pin === 'number') ? see.pin : -1;

        if (((pin === 0) && see.selfHidden) || ((pin > 0) && (tiles.indexOf(pin) < 0))) {
            pin = -1;
        }

        var others = (sharers || []).filter(function (id) { return id !== me; });
        var main = (pin >= 0) ? 0 : ((others.indexOf(chosen) >= 0) ? chosen : (others[0] || 0));
        var showing = !!main || (pin >= 0);
        var chosenLarge = (size === 'large') || ((size !== 'small') && showing);
        var share = shareState(sharers, me, can);

        return {
            classes: { 'is-showing': showing, 'is-stage': chosenLarge || !!full, 'is-pinned': pin >= 0, 'is-self-sharing': share.on },
            share: share,
            main: main,
            pin: pin,
            rail: others.filter(function (id) { return id !== main; }),
            size: chosenLarge ? { label: 'call_smaller', icon: 'bi-arrows-angle-contract', next: 'small' } : { label: 'call_larger', icon: 'bi-arrows-angle-expand', next: 'large' },
            full: full ? { label: 'call_full_exit', icon: 'bi-fullscreen-exit' } : { label: 'call_full_screen', icon: 'bi-fullscreen' }
        };
    }

    // Pop out: offered where the browser has Document Picture-in-Picture
    // and the call is not already in its small window; the small window's
    // size (CSS pixels) for the call's kind and its people, one's own tile
    // counted: a voice call shows names and tools, a group's video a grid.
    function popState(can, popped, kind, count) {
        var video = kind === 'video';
        var many = count > 2;

        return {
            show: !!can && !popped,
            width: video ? (many ? 480 : 360) : 320,
            height: video ? (many ? 420 : 320) : 180
        };
    }

    // Whether a click on a link would take this page elsewhere and so end
    // the call: a link to another address of the site or outside it, in
    // this tab. A hash on the same address, a script or mail link, a
    // download and a link already aimed at another tab or window stay.
    // link: { raw (the attribute), href (resolved), target, download };
    // here: { origin, pathname, search }.
    function leavesPage(link, here) {
        var raw = String((link && link.raw) || '').trim();
        var target = String((link && link.target) || '').toLowerCase();
        var url;

        if (!raw || (raw.charAt(0) === '#') || /^(javascript|mailto|tel|sms|data|blob):/i.test(raw)) {
            return false;
        }

        if (link.download || (target && (target !== '_self') && (target !== '_top') && (target !== '_parent'))) {
            return false;
        }

        try {
            url = new URL(String(link.href || ''));
        } catch (error) {
            return false;
        }

        if ((url.protocol !== 'http:') && (url.protocol !== 'https:')) {
            return false;
        }

        return !((url.origin === here.origin) && (url.pathname === here.pathname) && (url.search === here.search));
    }

    // ── The ring ──

    function h() {
        return hooks.helpers;
    }

    function t() {
        return h().t.apply(null, arguments);
    }

    function makeButton(className, label, iconName, title) {
        return hooks.helpers.button(className, label, iconName, title);
    }

    // The remembered choices; a browser that keeps nothing (a private
    // window, site data blocked) remembers nothing and the call goes on.
    function choicesLoad() {
        try {
            return choicesRead(window.localStorage.getItem(CHOICES_KEY));
        } catch (error) {
            return choicesRead('');
        }
    }

    function choicesSave(change) {
        try {
            window.localStorage.setItem(CHOICES_KEY, JSON.stringify(choicesWith(choicesLoad(), change)));
        } catch (error) {
            // Nothing kept: the next call starts with the browser's defaults.
        }
    }

    // Whether the browser can play a member's sound on a chosen speaker.
    function sinkSupported() {
        return (typeof HTMLMediaElement !== 'undefined') && ('setSinkId' in HTMLMediaElement.prototype);
    }

    // Plays the element's sound on the speaker ('' the browser's default);
    // a speaker no longer there leaves it on the one it had.
    function sinkSet(media, speaker) {
        if (media && media.setSinkId) {
            media.setSinkId(speaker || '').catch(function () {});
        }
    }

    // The card that rings the person is the panel's, on every screen
    // (assets/js/pg_call_ring.js, PGCallRing): this script takes its Accept
    // and a group card's Join (joined here, the conversation opened where
    // the channel screen is), sends its Decline, says whether a call is on
    // and whether a channel is the one open (a group card is not shown
    // there: the head has Join).
    function ringPart() {
        return {
            accept: function (ring) {
                if (hooks.opensHere && hooks.opensHere(ring.channel_id) && hooks.openChannel) {
                    hooks.openChannel(ring.channel_id);
                }

                ringJoin(ring);
            },
            showing: function (channelId) {
                return !!(hooks.showing && hooks.showing(channelId));
            },
            api: function (action, data) {
                return h().api(action, data);
            },
            busy: function () {
                return !!call;
            },
            current: function () {
                return call ? call.id : 0;
            },
            soundOn: function () {
                return hooks.soundOn();
            }
        };
    }

    // The rings of the channel screen's look (ws_sync). A browser that
    // cannot call shows none.
    function rings(list, given) {
        hooks = given;

        if (!window.PGCallRing) {
            return;
        }

        window.PGCallRing.attach(ringPart());
        window.PGCallRing.take(supported() ? list : [], 'channel');
    }

    // A Workspace screen took the card from the bell's look too, with no
    // channel open; Accept on another panel screen opened this tab and
    // left its mark (PGCallRing.claim()): the call is joined now.
    function ringReady(given) {
        hooks = given;

        if (!window.PGCallRing) {
            return;
        }

        window.PGCallRing.attach(ringPart());

        var ring = window.PGCallRing.claim();

        if (ring && supported() && !call) {
            ringJoin(ring);
        }
    }

    // Joins the call of an accepted ring or a group card's Join: a group's
    // window carries the channel's name.
    function ringJoin(ring) {
        begin(ring.channel_id, ring.kind, ring.call_id, ring.group ? (String(ring.channel || '').replace(/^#/, '') || ring.caller) : ring.caller, !!ring.group);
    }

    // ── The call ──

    // The head's two buttons and its Join button, or null where the channel
    // holds no call.
    function headButtons(channel, view, given) {
        hooks = given;
        head = null;

        if (!supported() || !callable(channel, view)) {
            return null;
        }

        // Kept in a narrow (phone) head, where the head's other tools move
        // into the channel menu.
        var box = h().el('span', 'ws-call-head');
        var starts = [];
        var group = isGroup(channel);

        (startsCalls(channel, view) ? [['voice', 'bi-telephone', 'call_voice'], ['video', 'bi-camera-video', 'call_video']] : []).forEach(function (one) {
            var node = makeButton('pg-icon-button', '', one[1], t(one[2]));

            node.setAttribute('aria-label', t(one[2]));
            node.addEventListener('click', function () {
                begin(channel.id, one[0], 0, callName(channel), group);
            });
            box.appendChild(node);
            starts.push(node);
        });

        var join = makeButton('pg-button pg-button-fill pg-button-sm ws-call-join', t('call_join'), 'bi-telephone-plus');

        join.hidden = true;
        join.addEventListener('click', function () {
            if (head && head.state.callId) {
                begin(channel.id, head.state.kind, head.state.callId, callName(channel), group, head.state.here);
            }
        });
        box.appendChild(join);

        head = { channelId: channel.id, join: join, starts: starts, state: joinState(null, 0, 0), start: function (kind) {
            begin(channel.id, (kind === 'video') ? 'video' : 'voice', 0, callName(channel), group);
        } };

        // A call asked before this conversation opened starts once its
        // head is in the page; where it cannot be started here it is
        // dropped.
        if (pending && (pending.channelId === channel.id)) {
            var asked = pending;
            var mine = head;

            pending = null;

            if (starts.length && pendingFor(asked, channel.id, Date.now())) {
                setTimeout(function () {
                    if ((head === mine) && !call && !mine.starts[0].hidden) {
                        mine.start(asked.kind);
                    }
                }, 0);
            }
        }

        return box;
    }

    // Starts a call of this kind in a conversation: at once where its head
    // is the one drawn, else once it opens (the caller opens it).
    function ask(channelId, kind, given) {
        hooks = given || hooks;
        channelId = parseInt(channelId, 10) || 0;

        if (call) {
            h().toast(t('call_busy'), 'warning');
            return;
        }

        if (!supported()) {
            h().toast(t('call_unsupported'), 'warning');
            return;
        }

        if (head && (head.channelId === channelId) && head.join.isConnected && head.start) {
            if (head.starts.length && !head.starts[0].hidden) {
                head.start(kind);
            }

            return;
        }

        pending = { channelId: channelId, kind: (kind === 'video') ? 'video' : 'voice', until: Date.now() + PENDING_HOLD };
    }

    // The Join button alone, for a page that joins a running call and never
    // starts one (the guest page); channelCall() shows and labels it.
    function joinButton(channelId, name, given) {
        hooks = given;
        head = null;

        if (!supported()) {
            return null;
        }

        var box = h().el('span', 'ws-call-head');
        var join = makeButton('pg-button pg-button-fill pg-button-sm ws-call-join', t('call_join'), 'bi-telephone-plus');

        join.hidden = true;
        join.addEventListener('click', function () {
            if (head && head.state.callId) {
                begin(channelId, head.state.kind, head.state.callId, name, true, head.state.here);
            }
        });
        box.appendChild(join);
        head = { channelId: channelId, join: join, starts: [], state: joinState(null, 0, 0) };

        return box;
    }

    // The name a call window carries: the other person of a conversation
    // of two, a group's channel name.
    function callName(channel) {
        if (isGroup(channel)) {
            return channel.name || '';
        }

        var other = (channel.members || []).filter(function (member) { return member.id !== hooks.me; })[0];

        return other ? (other.name || '') : (channel.name || '');
    }

    // A button's own words, its icon kept.
    function relabel(node, text) {
        var words = node.lastChild;

        if (words && (words.nodeType === 3)) {
            words.nodeValue = text;
        } else {
            node.appendChild(document.createTextNode(text));
        }

        node.title = text;
        node.setAttribute('aria-label', text);
    }

    // The open channel's call from its look (ws_sync's call part): the
    // head shows Join with how many are in it, or that it is full, in place
    // of the two start buttons.
    function channelCall(channelId, part, given) {
        hooks = given;

        if (!head || (head.channelId !== channelId) || !head.join.isConnected) {
            return;
        }

        // A call this window is starting has no id until its start answers.
        var current = call ? (call.id || ((call.channelId === channelId && part && part.call) ? part.call.id : 0)) : 0;
        var state = joinState(part, current, hooks.max);

        head.state = state;
        head.join.hidden = !state.show;
        head.join.disabled = state.full;
        head.join.classList.toggle('pg-button-fill', !state.here);
        head.starts.forEach(function (node) { node.hidden = state.show || !!(part && part.member_id); });

        if (state.show) {
            relabel(head.join, state.here ? t('call_join_here') : (state.full ? t('call_full') : t('call_join_count', state.count, hooks.max || 4)));
            head.join.title = state.here ? t('call_elsewhere') : head.join.title;
        }
    }

    // Starts a call (callId 0) or joins one, once the devices are given;
    // again takes over the place the person holds in another window.
    function begin(channelId, kind, callId, name, group, again) {
        if (call) {
            h().toast(t('call_busy'), 'warning');
            return;
        }

        if (!supported()) {
            h().toast(t('call_unsupported'), 'warning');
            return;
        }

        // The devices and the mute and camera of the person's last call in
        // this browser.
        var chosen = choicesLoad();

        // Held at once, so a second click does not start a second call.
        call = { id: callId, channelId: channelId, kind: kind, name: name, group: !!group, memberId: 0, after: 0, peers: {}, names: {}, outgoing: !callId, since: Date.now(), aloneSince: Date.now(), devices: { audio: chosen.audio, video: chosen.video }, speaker: chosen.speaker, background: '', muted: false, cameraOff: kind !== 'video', size: chosen.size, pin: -1, selfHidden: false, ever: false, sending: Promise.resolve() };
        // Added only for the call's length: a beforeunload listener keeps
        // some browsers from holding the page in their back-forward cache.
        window.addEventListener('beforeunload', askBeforeLeaving);

        var mine = call;

        devicesGet(kind, mine.devices).then(function (got) {
            var stream = got.stream;

            mine.stream = stream;
            micWatch(mine, stream.getAudioTracks()[0]);

            // A video call without a camera (missing or refused) is joined
            // with the voice: the camera's mark says so to the others.
            if (got.voice) {
                mine.voiceOnly = true;
                mine.cameraOff = true;
                h().toast(t(got.voice));
            }

            // Silent from the first moment when the last call ended muted.
            stream.getAudioTracks().forEach(function (track) { track.enabled = !chosen.muted; });
            stream.getVideoTracks().forEach(function (track) { track.enabled = !chosen.cameraOff; });

            // The background effect of the last call, started before any
            // connection: the camera's own picture is held until the
            // effect draws, and is never sent where the effect cannot run.
            if (chosen.background && (mine.kind === 'video') && !mine.voiceOnly) {
                backgroundStart(mine, chosen.background);
            }

            var ask = { channel_id: channelId, call_id: callId };

            if (again) {
                ask.again = 1;
            }

            return callId ? h().api('ws_call_join', ask)
                : h().api('ws_call_start', { channel_id: channelId, kind: kind });
        }).then(function (result) {
            if (call !== mine) {
                return;
            }

            mine.id = result.call_id;
            mine.memberId = result.member_id;
            // The ring's time counts from here: the seconds the browser's
            // permission prompt took are not the caller's to lose.
            mine.since = Date.now();
            mine.aloneSince = mine.since;
            // The member's own servers, the relay's credentials among them.
            mine.ice = result.ice || null;
            mine.away = !!result.away;
            mine.readAt = Date.now();
            draw();

            if (chosen.muted) {
                mute(true);
            }

            if ((chosen.cameraOff || mine.voiceOnly || mine.effectDown) && (mine.kind === 'video')) {
                camera(true);
            }

            wakeHold(mine);
            look();
            // The keep-alive renews a share, a raised hand, the muted
            // microphone and the camera's mark too.
            mine.pinger = setInterval(function () {
                keepAlive(mine.sharing, mine.hand, mine.muted, cameraRenew(mine.kind, mine.cameraOff)).forEach(function (kind) { send(0, kind, ''); });
            }, PING_EVERY);
        }).catch(function (error) {
            finish(mine, false);

            // The server's refusal is already in the Workspace's words; a
            // request lost on the network is fetch's TypeError.
            if (mine.stream) {
                var lost = !!error && (error.name === 'TypeError');
                var said = (!lost && error && error.message) ? error.message : t(lost ? 'call_lost' : 'call_ended');

                // The person is in another call: a sentence, not a fault.
                h().toast(said, (error && (error.code === 'busy')) ? '' : 'danger');
                return;
            }

            var outcome = (error && error.device) || deviceOutcome(kind, deviceErrorKey(error), '', true);

            // A refused or missing microphone: the dialog says which and
            // asks again.
            if (outcome.action === 'ask') {
                var words = micAskWords(outcome.key);

                askDraw({ title: t(words.title), text: t(words.text), again: function () {
                    begin(channelId, kind, callId, name, group, again);
                } });
                return;
            }

            h().toast(t(outcome.key), 'danger');
        });
    }

    // Asks the browser for the call's devices: { stream, voice } where
    // voice names the sentence of a video call joined without its camera
    // (deviceOutcome()). A failure that ends the ask is rejected with its
    // outcome as the error's device.
    function devicesGet(kind, devices) {
        var asked = function (askKind, voiceTried) {
            return navigator.mediaDevices.getUserMedia(mediaAsk(askKind, devices, true)).then(function (stream) {
                return { stream: stream, voice: '' };
            }, function (error) {
                var key = deviceErrorKey(error);

                return missingOf(askKind, key).then(function (missing) {
                    var outcome = deviceOutcome(kind, key, missing, voiceTried);

                    if (outcome.action === 'voice') {
                        return asked('voice', true).then(function (got) {
                            return { stream: got.stream, voice: outcome.key };
                        });
                    }

                    var failed = new Error(outcome.key);

                    failed.device = outcome;
                    throw failed;
                });
            });
        };

        return asked(kind, false);
    }

    // Which device a "not found" missed, from the browser's list of them
    // (missingDevice()); '' for any other failure or no list.
    function missingOf(kind, key) {
        if ((key !== 'call_no_device') || !navigator.mediaDevices.enumerateDevices) {
            return Promise.resolve('');
        }

        return navigator.mediaDevices.enumerateDevices().then(function (list) {
            return missingDevice(kind, list);
        }, function () {
            return '';
        });
    }

    // Signals leave one after another, in the order they were made.
    function send(to, kind, body) {
        var mine = call;

        if (!mine || !mine.id) {
            return;
        }

        mine.sending = mine.sending.then(function () {
            return h().api('ws_call_signal', { call_id: mine.id, to_member_id: to, kind: kind, body: body, member_id: mine.memberId });
        }).catch(function () {});
    }

    function look() {
        var mine = call;

        if (!mine) {
            return;
        }

        h().api('ws_call_sync', { call_id: mine.id, call_after: mine.after, ice_until: iceUntil(mine.ice) }).then(function (data) {
            if (call === mine) {
                mine.readAt = Date.now();

                if (data.ice) {
                    iceRenew(mine, data.ice);
                }

                heard(mine, data.call);
            }
        }).catch(function (error) {
            // The call is gone (ended, or no longer readable); a read lost
            // on the network is tried again a while.
            if ((call === mine) && readGiveUp(error, mine.readAt, Date.now())) {
                hangUp((error && (error.name === 'TypeError')) ? 'call_lost' : ending(mine, mine.ever ? 'call_ended' : 'call_unanswered'));
            }
        }).then(function () {
            if (call === mine) {
                mine.timer = setTimeout(look, LOOK_EVERY);
            }
        });
    }

    // The relay's credentials renewed by the server before they expire: new
    // connections are made with them, and the ones already made take them
    // for their next ICE restart (a call may outlast the first ones).
    function iceRenew(mine, ice) {
        mine.ice = ice;

        Object.keys(mine.peers).forEach(function (id) {
            try {
                mine.peers[id].pc.setConfiguration({ iceServers: ice });
            } catch (error) {
                // A closed connection takes no configuration; it is not used again.
            }
        });
    }

    // The words a call's ending says on this side (endKey()).
    function ending(mine, outcome) {
        var key = endKey(outcome, mine.outgoing, mine.group, mine.ever, (Date.now() - mine.since) >= (hooks.ring || 45) * 1000);

        return unmadeKey(key, !!mine.connectedAt, mine.triedAt ? (Date.now() - mine.triedAt) : 0);
    }

    function heard(mine, part) {
        var outcome = ending(mine, placeOutcome(part, mine.id, mine.memberId, mine.ever));

        if (outcome) {
            // Its place is gone: nothing is left to leave on the server.
            finish(mine, outcome);
            return;
        }

        (part.call.members || []).forEach(function (member) {
            mine.names[member.member_id] = member.name || '';
        });

        mine.sharers = (part.call.sharers || []).map(Number);
        mine.hands = part.call.hands || [];
        mine.states = { muted: part.call.muted || [], cameras_off: part.call.cameras_off || [], cameras_on: part.call.cameras_on || [] };

        // The server no longer holds this member's share (it lapsed): the
        // screen stops. A read sent before the share was written is not
        // taken for that.
        if (mine.sharing && (mine.sharers.indexOf(mine.memberId) < 0)) {
            if ((Date.now() - mine.sharedAt) > SHARE_SETTLE) {
                shareStop(mine, false);
            } else {
                mine.sharers.push(mine.memberId);
            }
        }

        shareDraw(mine);

        var diff = peersDiff(part.call.members, mine.memberId, Object.keys(mine.peers).map(Number));

        diff.add.forEach(function (id) {
            mine.ever = true;
            peer(mine, id, offers(mine.memberId, id));
        });
        diff.remove.forEach(function (id) {
            peerClose(mine, id);
        });

        (part.signals || []).forEach(function (signal) {
            mine.after = Math.max(mine.after, signal.id);
            signalHeard(mine, signal);
        });

        // Alone in it: a call of two is over once the other one left, or
        // when nobody came while it rang; a group's waits a while.
        if (Object.keys(mine.peers).length) {
            mine.aloneSince = Date.now();
        } else if (mine.ever || mine.outgoing || mine.group) {
            var alone = ending(mine, aloneOutcome(mine.group, mine.ever, mine.ever ? mine.aloneSince : mine.since, Date.now(), hooks.ring || 45));

            if (alone) {
                hangUp(alone);
                return;
            }
        }

        names();
        marksDraw(mine);
        stageDraw(mine);
        status();
    }

    function peer(mine, id, offer) {
        var pc = new RTCPeerConnection({ iceServers: mine.ice || hooks.ice || [] });
        var held = { id: id, pc: pc, queue: [], since: Date.now(), madeAt: 0, lostAt: 0, restartAt: 0, offerer: !!offer, tile: tile(mine, id) };

        mine.peers[id] = held;
        mine.triedAt = mine.triedAt || held.since;
        // A voice call's camera, once on, rides its own line (below).
        mine.stream.getTracks().forEach(function (track) {
            if ((mine.kind === 'video') || (track.kind === 'audio')) {
                pc.addTrack(track, mine.stream);
            }
        });

        // A voice call's camera line, then the screen's line, last, in
        // every offer, so a camera turned on or a share needs no new offer;
        // the answerer finds them in the offer (signalHeard).
        if (offer) {
            if (mine.kind !== 'video') {
                held.cam = pc.addTransceiver('video', { direction: 'sendrecv', streams: [mine.stream] });
                cameraOn(held, mine.camTrack);
            } else if (mine.voiceOnly) {
                // A video call joined without a camera keeps the camera's
                // line in its place, so the screen's stays the second.
                held.cam = pc.addTransceiver('video', { direction: 'recvonly' });
            }

            held.slot = pc.addTransceiver('video', { direction: 'sendrecv' });
            screenOn(held, mine.screenTrack);
        }

        pc.onicecandidate = function (event) {
            if (event.candidate) {
                send(id, 'candidate', JSON.stringify(event.candidate));
            }
        };

        pc.ontrack = function (event) {
            var hasStream = !!(event.streams && event.streams[0]);
            var line = '';

            // A voice call's camera line the answerer sends on carries no
            // stream.
            if ((held.cam && (event.transceiver === held.cam)) || ((mine.kind !== 'video') && !hasStream && cameraLine(pc, event.transceiver))) {
                line = 'camera';
            } else if (held.slot && (event.transceiver === held.slot)) {
                line = 'screen';
            }

            var place = trackPlace(event.track.kind, line, hasStream);

            if (place === 'screen') {
                held.screen = new MediaStream([event.track]);
                stageDraw(mine);
            } else if (held.tile && trackPut((place === 'sound') ? held.tile.sound : held.tile.video, event.track)) {
                if (place === 'sound') {
                    listen(mine, held.tile, held.tile.sound.srcObject);
                    soundPlay(mine, held.tile.sound);
                } else {
                    // Waits for the camera's first frame.
                    held.tile.video.play().catch(function () {});
                    stageDraw(mine);
                }
            }
        };

        pc.onconnectionstatechange = function () {
            var state = pc.connectionState;

            if (state === 'connected') {
                held.lostAt = 0;
                held.upAt = Date.now();
                held.madeAt = held.madeAt || Date.now();
                mine.connectedAt = mine.connectedAt || Date.now();
            } else if ((state === 'failed') || (state === 'disconnected')) {
                held.lostAt = held.lostAt || Date.now();
            }

            status();
        };

        if (offer) {
            pc.createOffer().then(function (description) {
                return pc.setLocalDescription(description);
            }).then(function () {
                send(id, 'offer', JSON.stringify(pc.localDescription));
            }).catch(function () {});
        }

        return held;
    }

    // An ICE restart of one connection, by its offerer: a new offer that
    // gathers new routes; the answerer answers it as any offer. Not while an
    // offer is still unanswered.
    function restart(mine, held) {
        var pc = held.pc;

        if (pc.signalingState !== 'stable') {
            return;
        }

        held.restartAt = Date.now();

        pc.createOffer({ iceRestart: true }).then(function (description) {
            return pc.setLocalDescription(description);
        }).then(function () {
            send(held.id, 'offer', JSON.stringify(pc.localDescription));
        }).catch(function () {});
    }

    // Restarts the connections that are due; network: the device's network
    // changed, so every connection this window offers looks for a new route.
    function restartAll(mine, network) {
        var now = Date.now();

        Object.keys(mine.peers).forEach(function (id) {
            var held = mine.peers[id];

            if (restartDue(held.pc.connectionState, held.offerer, held.lostAt, held.restartAt, now, network)) {
                restart(mine, held);
            }
        });
    }

    function peerClose(mine, id) {
        var held = mine.peers[id];

        delete mine.peers[id];

        if (held) {
            try { held.pc.close(); } catch (error) { /* closed already */ }

            tileDrop(mine, held.tile);
        }
    }

    function signalHeard(mine, signal) {
        // A call that rang this person while busy here (written by the
        // server, from nobody): its caller is named a while.
        if (signal.kind === 'called') {
            mine.calledName = signal.body || '';
            mine.calledUntil = Date.now() + CALLED_HINT_HOLD;
            status();
            return;
        }

        var held = mine.peers[signal.from_member_id] || peer(mine, signal.from_member_id, false);
        var pc = held.pc;
        var body = null;

        try {
            body = JSON.parse(signal.body);
        } catch (error) {
            return;
        }

        var drain = function () {
            held.queue.splice(0).forEach(function (candidate) {
                pc.addIceCandidate(candidate).catch(function () {});
            });
        };

        if (signal.kind === 'offer') {
            pc.setRemoteDescription(body).then(function () {
                drain();
                screenSlotTake(mine, held);
                return pc.createAnswer();
            }).then(function (description) {
                return pc.setLocalDescription(description);
            }).then(function () {
                send(signal.from_member_id, 'answer', JSON.stringify(pc.localDescription));
            }).catch(function () {});
        } else if (signal.kind === 'answer') {
            pc.setRemoteDescription(body).then(drain).catch(function () {});
        } else if (signal.kind === 'candidate') {
            // A candidate may come before the description it belongs to.
            if (pc.remoteDescription) {
                pc.addIceCandidate(body).catch(function () {});
            } else {
                held.queue.push(body);
            }
        }
    }

    // A connection's video lines that have a mid.
    function videoLines(pc) {
        return pc.getTransceivers().filter(function (one) {
            return (one.mid !== null) && one.receiver && one.receiver.track && (one.receiver.track.kind === 'video');
        });
    }

    // Is this line a connection's camera line (cameraSlot()), beside a
    // screen line?
    function cameraLine(pc, transceiver) {
        var lines = videoLines(pc);

        return !!transceiver && (transceiver.mid !== null) && (lines.length > 1)
            && (Number(transceiver.mid) === cameraSlot(lines.map(function (one) { return one.mid; })));
    }

    // The answerer's screen line, and a voice call's camera line: the
    // offer's, made to send too, so this member can share or turn the
    // camera on without a new offer.
    function screenSlotTake(mine, held) {
        var videos = videoLines(held.pc);
        var mids = videos.map(function (one) { return one.mid; });
        var line = function (mid) { return videos.filter(function (one) { return Number(one.mid) === mid; })[0]; };

        if (!held.cam && (mine.kind !== 'video')) {
            var cam = line(cameraSlot(mids));

            if (cam && (screenSlot(mids) >= 0)) {
                cam.direction = 'sendrecv';
                held.cam = cam;
                cameraOn(held, mine.camTrack);
            }
        }

        if (held.slot) {
            return;
        }

        var slot = line(screenSlot(mids));

        if (slot) {
            slot.direction = 'sendrecv';
            held.slot = slot;
            screenOn(held, mine.screenTrack);
        }
    }

    // Puts a voice call's camera track (or none) on one connection's
    // camera line.
    function cameraOn(held, track) {
        if (held.cam && held.cam.sender) {
            held.cam.sender.replaceTrack(track || null).catch(function () {});
        }
    }

    // Puts another member's track, alone, into its element on the tile;
    // false where it is there already.
    function trackPut(node, track) {
        var shown = node.srcObject;

        if (shown && (shown.getTracks().indexOf(track) >= 0)) {
            return false;
        }

        node.srcObject = new MediaStream([track]);

        return true;
    }

    // Puts the screen's track (or none) on one connection's screen line.
    function screenOn(held, track) {
        if (held.slot && held.slot.sender) {
            held.slot.sender.replaceTrack(track || null).catch(function () {});
        }
    }

    // Starts sharing: the browser lets the person choose a screen, a window
    // or a tab; the server is told before the screen goes out.
    function shareStart(mine) {
        if (mine.sharing || mine.shareAsking) {
            return;
        }

        mine.shareAsking = true;

        navigator.mediaDevices.getDisplayMedia({ video: true, audio: false }).then(function (stream) {
            var track = stream.getVideoTracks()[0];

            if ((call !== mine) || !track) {
                stream.getTracks().forEach(function (one) { one.stop(); });
                mine.shareAsking = false;
                return;
            }

            return h().api('ws_call_signal', { call_id: mine.id, to_member_id: 0, kind: 'share', body: '', member_id: mine.memberId }).then(function () {
                mine.shareAsking = false;

                if (call !== mine) {
                    track.stop();
                    return;
                }

                if ('contentHint' in track) {
                    track.contentHint = 'detail';
                }

                mine.sharing = true;
                mine.sharedAt = Date.now();
                mine.screenTrack = track;
                mine.sharers = (mine.sharers || []).filter(function (id) { return id !== mine.memberId; }).concat([mine.memberId]);
                // The browser's own "Stop sharing" ends it as the button does.
                track.onended = function () { shareStop(mine, true); };
                Object.keys(mine.peers).forEach(function (id) { screenOn(mine.peers[id], track); });
                shareDraw(mine);
            }, function (error) {
                mine.shareAsking = false;
                track.stop();
                if (error && error.message) {
                    h().toast(error.message, 'warning');
                }
            });
        }).catch(function () {
            // The person closed the browser's chooser: nothing is shared.
            mine.shareAsking = false;
        });
    }

    // Stops sharing; tell says the server is told (not when it ended it).
    function shareStop(mine, tell) {
        var track = mine.screenTrack;

        mine.sharing = false;
        mine.screenTrack = null;

        mine.sharers = (mine.sharers || []).filter(function (id) { return id !== mine.memberId; });

        Object.keys(mine.peers).forEach(function (id) { screenOn(mine.peers[id], null); });

        if (track) {
            track.onended = null;
            track.stop();
        }

        if (tell) {
            send(0, 'unshare', '');
        }

        shareDraw(mine);
    }

    function shareDraw(mine) {
        stageDraw(mine);
    }

    // The window against its stage: the share or the pinned tile on it,
    // the notice, the share button and the head's size and full screen.
    function stageDraw(mine) {
        if (!mine.node) {
            return;
        }

        var full = !!document.fullscreenElement && (document.fullscreenElement === mine.node);
        var state = stageState(mine.sharers || [], mine.memberId, mine.size || '', !!mine.shareButton, full, mine.watching || 0, {
            pin: (typeof mine.pin === 'number') ? mine.pin : -1,
            tiles: Object.keys(mine.peers).map(Number),
            selfHidden: !!mine.selfHidden
        });
        var held = state.main ? mine.peers[state.main] : null;
        var pinned = (state.pin > 0) ? (mine.peers[state.pin] && mine.peers[state.pin].tile) : ((state.pin === 0) ? mine.selfTile : null);
        var picture = (held && held.screen) || (pinned && pinned.video.srcObject) || null;

        // A pinned member gone, or one's own picture hidden: nothing pinned.
        mine.pin = state.pin;

        Object.keys(state.classes).forEach(function (name) {
            mine.node.classList.toggle(name, state.classes[name]);
        });
        mine.shareArea.hidden = !state.classes['is-showing'];
        mine.notice.hidden = !state.classes['is-self-sharing'];

        if (mine.shareVideo.srcObject !== picture) {
            mine.shareVideo.srcObject = picture;
        }

        // The pinned tile shows on the stage, so not in the rail; without a
        // picture (a voice call, a camera off) its person icon.
        [mine.selfTile].concat(Object.keys(mine.peers).map(function (id) { return mine.peers[id].tile; })).forEach(function (one) {
            if (one) {
                one.node.classList.toggle('is-pinned', one === pinned);
                one.pin.setAttribute('aria-pressed', (one === pinned) ? 'true' : 'false');
            }
        });
        mine.shareIcon.hidden = !pinned || ((mine.kind === 'video') ? !pinned.node.classList.contains('is-camera-off') : pinned.node.classList.contains('is-camera-on'));
        mine.unpinButton.hidden = !pinned;

        if (held) {
            mine.shareName.textContent = t('call_sharing', mine.names[state.main] || '');
            mine.shareName.insertBefore(h().icon('bi-display'), mine.shareName.firstChild);
        } else if (pinned) {
            mine.shareName.textContent = (state.pin === 0) ? t('call_you') : (mine.names[state.pin] || '');
            mine.shareName.insertBefore(h().icon('bi-pin-angle-fill'), mine.shareName.firstChild);
        } else {
            mine.shareName.textContent = '';
        }
        iconSwap(mine.sizeButton, state.size.icon, t(state.size.label));
        mine.sizeButton.dataset.next = state.size.next;

        if (mine.fullButton) {
            iconSwap(mine.fullButton, state.full.icon, t(state.full.label));
            mine.fullButton.setAttribute('aria-pressed', full ? 'true' : 'false');
            mine.fullButton.classList.toggle('is-active', full);
        }

        if (mine.shareButton) {
            mine.shareButton.setAttribute('aria-pressed', state.share.on ? 'true' : 'false');
            mine.shareButton.classList.toggle('is-active', state.share.on);
            iconSwap(mine.shareButton, state.share.on ? 'bi-display-fill' : 'bi-display', t(state.share.on ? 'call_share_stop' : 'call_share'));
        }

        railDraw(mine, state.rail);
        names();
    }

    // The other shares as tiles at the rail's end, after the members'
    // tiles: the screen (never cut) and its sharer's name by a screen icon;
    // a click puts it on the stage, the one there taking its place here.
    function railDraw(mine, rail) {
        var el = h().el;

        mine.screens = mine.screens || {};
        Object.keys(mine.screens).forEach(function (id) {
            if (rail.indexOf(Number(id)) < 0) {
                mine.screens[id].node.remove();
                delete mine.screens[id];
            }
        });

        rail.forEach(function (id) {
            var held = mine.screens[id];

            if (!held) {
                var node = el('button', 'ws-call-tile is-screen');
                var video = el('video', 'ws-call-video');

                node.type = 'button';
                video.autoplay = true;
                video.playsInline = true;
                video.muted = true;
                node.appendChild(video);
                held = { node: node, video: video, name: el('div', 'ws-call-tile-name'), text: null };
                node.appendChild(held.name);
                node.addEventListener('click', function () {
                    mine.watching = id;
                    mine.pin = -1;
                    stageDraw(mine);
                });
                mine.screens[id] = held;
            }

            // In the rail's order, after the members' tiles.
            mine.grid.appendChild(held.node);

            var screen = (mine.peers[id] && mine.peers[id].screen) || null;
            var text = mine.names[id] || '';

            if (held.video.srcObject !== screen) {
                held.video.srcObject = screen;
            }

            if (held.text !== text) {
                held.text = text;
                held.name.textContent = text;
                held.name.insertBefore(h().icon('bi-display'), held.name.firstChild);
                held.node.setAttribute('aria-label', t('call_share_show', text));
                held.node.title = t('call_share_show', text);
            }
        });

        layout(mine);
    }

    // The share area: the shared screen or the pinned tile's picture
    // (never cut: contain), the sharer's or the pinned member's name, and
    // Unpin while a tile is pinned.
    function shareAreaDraw(mine) {
        var el = h().el;
        var area = el('div', 'ws-call-share');
        var tools = el('div', 'ws-call-share-tools');

        area.hidden = true;
        mine.shareVideo = el('video', 'ws-call-share-video');
        mine.shareVideo.autoplay = true;
        mine.shareVideo.playsInline = true;
        // The sound comes from the member's tile.
        mine.shareVideo.muted = true;
        area.appendChild(mine.shareVideo);
        mine.shareIcon = h().icon('bi-person-circle');
        mine.shareIcon.hidden = true;
        area.appendChild(mine.shareIcon);
        mine.shareName = el('div', 'ws-call-share-name');
        area.appendChild(mine.shareName);

        mine.unpinButton = makeButton('pg-icon-button', '', 'bi-pin-angle-fill', t('call_unpin'));
        mine.unpinButton.setAttribute('aria-label', t('call_unpin'));
        mine.unpinButton.hidden = true;
        mine.unpinButton.addEventListener('click', function () {
            mine.pin = -1;
            stageDraw(mine);
        });
        tools.appendChild(mine.unpinButton);

        area.appendChild(tools);
        mine.shareArea = area;

        return area;
    }

    // The window's head: its name, the call's state, Make larger or
    // smaller (remembered for the next call), Full screen where the page
    // may, and the window's menu.
    function headDraw(mine, win) {
        var el = h().el;
        var bar = el('div', 'ws-call-bar');

        // The name opens the call's conversation; on a page that is that
        // conversation (the guest page) it is the name only.
        if (hooks.openChannel) {
            var name = makeButton('ws-call-name', mine.name, '', t('call_open'));

            name.addEventListener('click', function () { hooks.openChannel(mine.channelId); });
            bar.appendChild(name);
            mine.nameNode = name;
        } else {
            mine.nameNode = bar.appendChild(el('span', 'ws-call-name', mine.name));
        }
        mine.state = el('span', 'ws-call-state');
        bar.appendChild(mine.state);

        mine.sizeButton = makeButton('pg-icon-button ws-call-not-popped', '', 'bi-arrows-angle-expand', t('call_larger'));
        mine.sizeButton.addEventListener('click', function () {
            mine.size = mine.sizeButton.dataset.next || 'large';
            choicesSave({ size: mine.size });
            stageDraw(mine);
        });
        bar.appendChild(mine.sizeButton);

        if (document.fullscreenEnabled && win.requestFullscreen) {
            mine.fullButton = makeButton('pg-icon-button ws-call-not-popped', '', 'bi-fullscreen', t('call_full_screen'));
            mine.fullButton.setAttribute('aria-pressed', 'false');
            mine.fullButton.addEventListener('click', function () {
                if (document.fullscreenElement) {
                    document.exitFullscreen().catch(function () {});
                } else {
                    win.requestFullscreen().catch(function () {});
                }
            });
            bar.appendChild(mine.fullButton);
        }

        // Pop out, where the browser has Document Picture-in-Picture.
        if (popState(!!window.documentPictureInPicture, false, mine.kind, 1).show) {
            var pop = makeButton('pg-icon-button ws-call-not-popped', '', 'bi-pip', t('call_pop_out'));

            pop.setAttribute('aria-label', t('call_pop_out'));
            pop.addEventListener('click', function () { popOut(mine); });
            bar.appendChild(pop);
        }

        var menu = menuDraw(mine);

        menu.classList.add('ws-call-not-popped');
        bar.appendChild(menu);

        return bar;
    }

    // Pop out: the call window moves into a Document Picture-in-Picture
    // window, which stays above other windows and tabs. The same nodes go
    // there, so their handlers and connections stay; it shows the tiles,
    // Mute, camera and Hang up (.is-popped hides the rest). Closing it
    // brings the window back to the page.
    function popOut(mine) {
        var size = popState(true, !!mine.pip, mine.kind, 1 + Object.keys(mine.peers).length);

        if (!size.show) {
            return;
        }

        if (document.fullscreenElement && (document.fullscreenElement === mine.node)) {
            document.exitFullscreen().catch(function () {});
        }

        window.documentPictureInPicture.requestWindow({ width: size.width, height: size.height }).then(function (pip) {
            if ((call !== mine) || !mine.node) {
                pip.close();
                return;
            }

            popDocument(pip.document);
            mine.pip = pip;
            mine.node.classList.add('is-popped');
            pip.document.body.appendChild(mine.node);
            mediaReplay(mine);
            pip.addEventListener('pagehide', function () { popBack(mine); });
        }).catch(function () {});
    }

    // The small window closed (by the person or the browser): the call
    // window returns to the page, unless the call ended with it.
    function popBack(mine) {
        if (!mine.pip) {
            return;
        }
        mine.pip = null;

        if ((call !== mine) || !mine.node) {
            return;
        }
        mine.node.classList.remove('is-popped');
        document.body.appendChild(mine.node);
        mediaReplay(mine);
        stageDraw(mine);
    }

    // The small window's page gets this page's theme and language (the
    // root's attributes) and its stylesheets: a linked sheet by its
    // address, an inline one by its rules.
    function popDocument(doc) {
        Array.prototype.forEach.call(document.documentElement.attributes, function (one) {
            doc.documentElement.setAttribute(one.name, one.value);
        });
        Array.prototype.forEach.call(document.styleSheets, function (sheet) {
            var node;

            if (sheet.href) {
                node = doc.createElement('link');
                node.rel = 'stylesheet';
                node.href = sheet.href;
            } else {
                node = doc.createElement('style');

                try {
                    node.textContent = Array.prototype.map.call(sheet.cssRules, function (rule) { return rule.cssText; }).join('\n');
                } catch (error) {
                    return;
                }
            }
            doc.head.appendChild(node);
        });
        doc.body.className = 'ws-call-pip';
    }

    // A moved picture or sound may stop; each plays on where it lands.
    function mediaReplay(mine) {
        Array.prototype.forEach.call(mine.node.querySelectorAll('audio, video'), function (media) {
            if (media.srcObject && media.paused) {
                media.play().catch(function () {});
            }
        });
    }

    // The window's menu: Hide my picture / Show my picture, which hides
    // one's own tile on this screen only (the others still see it).
    function menuDraw(mine) {
        var el = h().el;
        var wrap = el('div', 'ws-call-menu-wrap');
        var toggle = makeButton('pg-icon-button', '', 'bi-three-dots-vertical', t('call_more'));
        var menu = el('ul', 'menu ws-call-menu');
        var li = el('li');
        var item = makeButton('menu-item', t('call_self_hide'), 'bi-person-slash');
        var open = function (on) {
            menu.classList.toggle('show', on);
            toggle.setAttribute('aria-expanded', on ? 'true' : 'false');
        };

        toggle.setAttribute('aria-label', t('call_more'));
        toggle.setAttribute('aria-haspopup', 'true');
        toggle.setAttribute('aria-expanded', 'false');
        toggle.addEventListener('click', function () { open(!menu.classList.contains('show')); });
        item.addEventListener('click', function () {
            mine.selfHidden = !mine.selfHidden;
            mine.selfTile.node.hidden = mine.selfHidden;
            relabel(item, t(mine.selfHidden ? 'call_self_show' : 'call_self_hide'));
            iconSwap(item, mine.selfHidden ? 'bi-person' : 'bi-person-slash', t(mine.selfHidden ? 'call_self_show' : 'call_self_hide'));
            open(false);
            stageDraw(mine);
        });
        li.appendChild(item);
        menu.appendChild(li);
        wrap.appendChild(toggle);
        wrap.appendChild(menu);

        // A click elsewhere or Esc closes it.
        mine.onMenuAway = function (event) {
            if ((event.type === 'keydown') ? (event.key === 'Escape') : !wrap.contains(event.target)) {
                open(false);
            }
        };
        document.addEventListener('click', mine.onMenuAway);
        document.addEventListener('keydown', mine.onMenuAway);

        return wrap;
    }

    // The notice while this member shares: its own screen is not shown.
    function noticeDraw(mine) {
        var el = h().el;
        var notice = el('div', 'alert theme-info small ws-call-notice');
        var stop = makeButton('pg-button pg-button-danger pg-button-sm', t('call_share_stop'), '');

        notice.hidden = true;
        notice.setAttribute('role', 'status');
        notice.appendChild(el('span', '', t('call_self_sharing')));
        stop.addEventListener('click', function () { shareStop(mine, true); });
        notice.appendChild(stop);
        mine.notice = notice;

        return notice;
    }

    // "You are muted", with Unmute, while the muted person speaks.
    function mutedDraw(mine) {
        var el = h().el;
        var notice = el('div', 'alert theme-info small ws-call-notice');
        var unmute = makeButton('pg-button pg-button-sm', t('call_unmute'), '');

        notice.hidden = true;
        notice.setAttribute('role', 'status');
        notice.appendChild(el('span', '', t('call_muted_talk')));
        // Remembered for the next call, as the Mute button is.
        unmute.addEventListener('click', function () {
            mute(false);
            choicesSave({ muted: false });
        });
        notice.appendChild(unmute);
        mine.mutedNotice = notice;

        return notice;
    }

    // ── The window ──

    function draw() {
        var el = h().el;
        var mine = call;
        var win = el('div', 'pg-card ws-call');

        win.setAttribute('role', 'region');
        win.setAttribute('aria-label', t(mine.kind === 'video' ? 'call_video' : 'call_voice'));
        win.setAttribute('data-kind', mine.kind);

        win.appendChild(headDraw(mine, win));

        // The quiet line under the head (hintKey()).
        mine.hint = el('p', 'pg-text-meta ws-call-hint');
        mine.hint.hidden = true;
        mine.hint.setAttribute('role', 'status');
        win.appendChild(mine.hint);

        if (hooks.relay) {
            mine.relay = relayDraw('pg-text-meta ws-call-hint');
            mine.relay.hidden = true;
            win.appendChild(mine.relay);
        }

        // The grid: one tile a member, one's own first (its picture never
        // plays its own sound back).
        var body = el('div', 'ws-call-body');

        body.appendChild(shareAreaDraw(mine));
        mine.grid = el('div', 'ws-call-stage');
        mine.grid.setAttribute('role', 'list');
        body.appendChild(mine.grid);

        // Over the tiles while the browser holds the others' sound back.
        mine.hearButton = makeButton('pg-button pg-button-fill ws-call-hear', t('call_tap_to_hear'), 'bi-volume-up');
        mine.hearButton.hidden = true;
        mine.hearButton.addEventListener('click', function () { soundStart(mine); });
        body.appendChild(mine.hearButton);
        win.appendChild(body);
        mine.selfTile = tile(mine, 0);
        mine.selfTile.video.srcObject = mine.stream;
        selfListen(mine);
        Object.keys(mine.peers).forEach(function (id) {
            mine.peers[id].tile = mine.peers[id].tile || tile(mine, Number(id));
        });

        win.appendChild(noticeDraw(mine));
        win.appendChild(mutedDraw(mine));

        var tools = el('div', 'ws-call-tools');

        mine.muteButton = makeButton('pg-icon-button', '', 'bi-mic', t('call_mute'));
        mine.muteButton.addEventListener('click', function () {
            mute(!mine.muted);
            choicesSave({ muted: mine.muted });
        });
        tools.appendChild(mine.muteButton);

        if ((mine.kind === 'video') && mine.voiceOnly) {
            // Joined without a camera: the button says why it is off.
            mine.cameraButton = makeButton('pg-icon-button', '', 'bi-camera-video-off', t('call_camera_none'));
            mine.cameraButton.disabled = true;
            tools.appendChild(mine.cameraButton);
        } else if (mine.kind === 'video') {
            mine.cameraButton = makeButton('pg-icon-button', '', 'bi-camera-video', t('call_camera_off'));
            mine.cameraButton.addEventListener('click', function () {
                // Turned on after the effect was given up: the effect
                // starts again and the camera follows its first frame.
                if (mine.cameraOff && mine.effectDown) {
                    mine.cameraButton.disabled = true;
                    backgroundSet(mine, mine.background, true).then(function () {
                        mine.cameraButton.disabled = false;
                    });
                    choicesSave({ cameraOff: false });
                    return;
                }

                camera(!mine.cameraOff);
                choicesSave({ cameraOff: mine.cameraOff });
            });
            tools.appendChild(mine.cameraButton);
        } else {
            // A voice call's camera, off at first; not remembered, as the
            // next call's kind says whether it starts with the camera.
            mine.cameraButton = makeButton('pg-icon-button', '', 'bi-camera-video-off', t('call_camera_on'));
            mine.cameraButton.setAttribute('aria-pressed', 'false');
            mine.cameraButton.addEventListener('click', function () {
                voiceCamera(mine, mine.cameraOff);
            });
            tools.appendChild(mine.cameraButton);
        }

        // Sharing one's screen, where the browser can (not on a phone).
        if (shareState(0, 0, !!navigator.mediaDevices.getDisplayMedia).show) {
            mine.shareButton = makeButton('pg-icon-button', '', 'bi-display', t('call_share'));
            mine.shareButton.setAttribute('aria-pressed', 'false');
            mine.shareButton.addEventListener('click', function () {
                if (mine.sharing) {
                    shareStop(mine, true);
                } else {
                    shareStart(mine);
                }
            });
            tools.appendChild(mine.shareButton);
        }

        mine.handButton = makeButton('pg-icon-button', '', 'bi-hand-index', t('call_hand_raise'));
        mine.handButton.setAttribute('aria-pressed', 'false');
        mine.handButton.addEventListener('click', function () { hand(!mine.hand); });
        tools.appendChild(mine.handButton);

        var devices = makeButton('pg-icon-button', '', 'bi-gear', t('call_devices'));
        var panel = el('div', 'ws-call-devices');

        panel.hidden = true;
        devices.setAttribute('aria-expanded', 'false');
        devices.addEventListener('click', function () {
            panel.hidden = !panel.hidden;
            devices.setAttribute('aria-expanded', panel.hidden ? 'false' : 'true');

            if (!panel.hidden) {
                drawDevices(panel);
            }
        });
        tools.appendChild(devices);

        var hang = makeButton('pg-button pg-button-danger pg-button-sm', t('call_hang_up'), 'bi-telephone-x');

        hang.addEventListener('click', function () { hangUp(''); });
        tools.appendChild(hang);
        win.appendChild(tools);
        win.appendChild(panel);

        [mine.muteButton, mine.cameraButton, mine.shareButton, mine.handButton, devices].forEach(function (node) {
            if (node) {
                node.setAttribute('aria-label', node.title);
            }
        });

        // Popped out, the small window keeps Mute, camera and Hang up.
        [mine.shareButton, mine.handButton, devices, panel].forEach(function (node) {
            if (node) {
                node.classList.add('ws-call-not-popped');
            }
        });

        mine.node = win;
        document.body.appendChild(win);
        // Esc, or the browser's own way out of full screen.
        mine.onFull = function () { stageDraw(mine); };
        document.addEventListener('fullscreenchange', mine.onFull);
        mine.clock = setInterval(status, 1000);
        mine.meter = setInterval(function () { measure(mine); }, LEVEL_EVERY);
        mine.stats = setInterval(function () { statsRead(mine); }, STATS_EVERY);
        stageDraw(mine);
        status();
    }

    // A member's tile: the picture, the sound (another member's, in its own
    // element: trackPlace()), the name, the mark of the one speaking, and
    // the marks of a muted microphone, a camera turned off, a raised hand
    // and a weak connection. Member 0 is the viewer.
    function tile(mine, id) {
        if (!mine.grid) {
            return null;
        }

        var el = h().el;
        var node = el('div', 'ws-call-tile' + (id ? '' : ' is-self'));
        var video = el('video', 'ws-call-video');
        var sound = id ? el('audio', 'ws-call-sound') : null;
        var name = el('div', 'ws-call-tile-name');

        node.setAttribute('role', 'listitem');
        video.autoplay = true;
        video.playsInline = true;
        // A silent picture is never held back by the browser.
        video.muted = true;
        node.appendChild(video);
        if (sound) {
            sound.autoplay = true;
            node.appendChild(sound);
        }
        node.appendChild(h().icon('bi-person-circle'));
        node.appendChild(name);

        var marks = el('div', 'ws-call-tile-marks');
        var mutedMark = mark('bi-mic-mute-fill', '');
        var cameraMark = mark('bi-camera-video-off-fill', '');
        var handMark = mark('bi-hand-index-fill', t('call_hand_up'));
        var weakMark = mark('bi-reception-1', t('call_weak'));

        mutedMark.classList.add('is-quiet');
        cameraMark.classList.add('is-quiet');
        weakMark.classList.add('is-weak');

        marks.appendChild(mutedMark);
        marks.appendChild(cameraMark);
        marks.appendChild(handMark);
        marks.appendChild(weakMark);
        node.appendChild(marks);

        // The whole tile is a button that pins it large (one's own too); a
        // second click, or Unpin on the stage, lets it go.
        var pin = el('button', 'ws-call-tile-pin');

        pin.type = 'button';
        pin.title = t('call_pin');
        pin.setAttribute('aria-label', t('call_pin'));
        pin.setAttribute('aria-pressed', 'false');
        pin.addEventListener('click', function () {
            mine.pin = (mine.pin === id) ? -1 : id;
            stageDraw(mine);
        });
        node.appendChild(pin);

        var held = { id: id, node: node, video: video, sound: sound, name: name, pin: pin, loudAt: 0, speaking: false, mutedMark: mutedMark, cameraMark: cameraMark, handMark: handMark, weakMark: weakMark };

        // Another member's sound plays on the chosen speaker.
        if (sound && mine.speaker && sinkSupported()) {
            sinkSet(sound, mine.speaker);
        }

        // Before the other shares' tiles, which close the rail.
        mine.grid.insertBefore(node, mine.grid.querySelector('.is-screen'));
        layout(mine);

        return held;
    }

    // One mark of a tile: an icon named for the screen reader, hidden till on.
    function mark(iconName, label) {
        var node = h().el('span', 'ws-call-tile-mark');

        node.hidden = true;
        markLabel(node, label);
        node.setAttribute('role', 'img');
        node.appendChild(h().icon(iconName));

        return node;
    }

    function markLabel(node, label) {
        if (node.title !== label) {
            node.title = label;
            node.setAttribute('aria-label', label);
        }
    }

    // The tiles' marks: one's own as this window holds it, the others' as
    // the call part says (tileState()); the muted and camera marks name
    // their member.
    function marksDraw(mine) {
        var show = function (node, on) {
            if (node && (node.hidden === on)) {
                node.hidden = !on;
            }
        };

        if (mine.selfTile) {
            show(mine.selfTile.handMark, !!mine.hand);
            show(mine.selfTile.mutedMark, !!mine.muted);
            show(mine.selfTile.cameraMark, (mine.kind === 'video') && !!mine.cameraOff);
            markLabel(mine.selfTile.mutedMark, t('call_muted_talk'));
            markLabel(mine.selfTile.cameraMark, t('call_camera_off_self'));
            mine.selfTile.node.classList.toggle('is-camera-on', (mine.kind !== 'video') && !mine.cameraOff);
        }

        Object.keys(mine.peers).forEach(function (id) {
            var held = mine.peers[id];
            var state = tileState(mine.kind, id, mine.states);
            var name = mine.names[id] || '';

            if (held.tile) {
                show(held.tile.handMark, (mine.hands || []).indexOf(Number(id)) >= 0);
                show(held.tile.weakMark, weak(held.pc.connectionState, held.loss || 0));
                show(held.tile.mutedMark, state.muted);
                show(held.tile.cameraMark, state.cameraOff);
                markLabel(held.tile.mutedMark, t('call_muted_of', name));
                markLabel(held.tile.cameraMark, t('call_camera_off_of', name));
                held.tile.node.classList.toggle('is-camera-off', state.cameraOff);
                held.tile.node.classList.toggle('is-camera-on', (mine.kind !== 'video') && state.picture);
            }
        });
    }

    // Counts each connection's received and lost packets; the loss since
    // the last count marks a weak connection.
    function statsRead(mine) {
        Object.keys(mine.peers).forEach(function (id) {
            var held = mine.peers[id];

            if (held.pc.connectionState !== 'connected') {
                held.counts = null;
                held.loss = 0;
                return;
            }

            held.pc.getStats().then(function (report) {
                var entries = [];

                report.forEach(function (entry) { entries.push(entry); });

                var counts = inbound(entries);

                held.loss = lossRatio(held.counts, counts);
                held.counts = counts;

                // Kept across a broken spell, unlike counts: a packet
                // counted since the last read is media coming through.
                if (counts.received > (held.received || 0)) {
                    held.flowAt = Date.now();
                }

                held.received = counts.received;

                if (call === mine) {
                    marksDraw(mine);
                }
            }).catch(function () {});
        });
    }

    // Raises or lowers this member's hand; the others read it from the
    // call part, and the keep-alive renews it while it is up.
    function hand(on) {
        var mine = call;
        var state = handState(on);

        mine.hand = on;
        send(0, on ? 'hand' : 'unhand', '');
        mine.handButton.setAttribute('aria-pressed', state.pressed);
        mine.handButton.classList.toggle('is-active', on);
        iconSwap(mine.handButton, state.icon, t(state.label));
        marksDraw(mine);
    }

    function tileDrop(mine, held) {
        if (!held) {
            return;
        }

        if (held.source) {
            try { held.source.disconnect(); } catch (error) { /* gone already */ }
        }

        held.node.remove();
        layout(mine);
    }

    function layout(mine) {
        // The members' tiles only: the other shares' tiles are not people.
        var count = mine.grid ? mine.grid.querySelectorAll('.ws-call-tile:not(.is-screen)').length : 0;

        // The stylesheet lays the tiles out by their number.
        if (mine.grid) {
            mine.grid.setAttribute('data-count', String(count));
        }

        if (mine.node) {
            mine.node.classList.toggle('is-group', count > 2);
        }
    }

    // The tiles' names, as the call's members are known to the look.
    function names() {
        var mine = call;

        if (!mine || !mine.grid) {
            return;
        }

        var label = function (held, text, sharing) {
            if (held && ((held.name.textContent !== text) || (!!held.sharing !== sharing))) {
                held.name.textContent = text;
                held.sharing = sharing;
                held.node.setAttribute('aria-label', sharing ? t('call_sharing', text) : text);

                // The sharer's tile stays, its name marked with a screen.
                if (sharing) {
                    held.name.insertBefore(h().icon('bi-display'), held.name.firstChild);
                }
            }
        };

        label(mine.selfTile, t('call_you'), !!mine.sharing);
        Object.keys(mine.peers).forEach(function (id) {
            label(mine.peers[id].tile, mine.names[id] || '', (mine.sharers || []).indexOf(Number(id)) >= 0);
        });
    }

    // A stream's voice into an analyser of the call's one sound context.
    function listen(mine, held, stream) {
        var Context = window.AudioContext || window.webkitAudioContext;

        if (!held || !Context || !stream || !stream.getAudioTracks().length) {
            return;
        }

        try {
            mine.audio = mine.audio || new Context();

            if (held.source) {
                held.source.disconnect();
            }

            held.source = mine.audio.createMediaStreamSource(stream);
            held.analyser = mine.audio.createAnalyser();
            held.analyser.fftSize = 512;
            held.bytes = new Uint8Array(held.analyser.fftSize);
            held.source.connect(held.analyser);
        } catch (error) {
            // No mark of who speaks; the call itself goes on.
            held.analyser = null;
        }
    }

    // The person's own voice is heard from a copy of the microphone's track
    // that stays on while muted (a muted track gives silence), so "You are
    // muted" can be shown; the copy goes to no connection.
    function selfListen(mine) {
        var track = mine.stream.getAudioTracks()[0];
        var copy = null;

        if (mine.hearCopy) {
            mine.hearCopy.stop();
            mine.hearCopy = null;
        }

        try {
            copy = (track && window.MediaStream) ? track.clone() : null;
        } catch (error) {
            copy = null;
        }

        if (copy) {
            copy.enabled = true;
            mine.hearCopy = copy;
        }

        listen(mine, mine.selfTile, copy ? new window.MediaStream([copy]) : mine.stream);
    }

    // Marks the tiles of the ones speaking now.
    function measure(mine) {
        var now = Date.now();
        var tiles = [mine.selfTile].concat(Object.keys(mine.peers).map(function (id) { return mine.peers[id].tile; }));

        if (mine.audio && (mine.audio.state === 'suspended')) {
            mine.audio.resume().catch(function () {});
        }

        tiles.forEach(function (held) {
            if (!held || !held.analyser) {
                return;
            }

            held.analyser.getByteTimeDomainData(held.bytes);

            var heard = level(held.bytes);
            var loudness = (held === mine.selfTile && mine.muted) ? 0 : heard;

            if ((held === mine.selfTile) && mine.muted && (heard >= SPEAKING_LEVEL)) {
                mine.talkAt = now;
            }

            if (loudness >= SPEAKING_LEVEL) {
                held.loudAt = now;
            }

            var on = speaking(loudness, held.loudAt, now);

            if (on !== held.speaking) {
                held.speaking = on;
                held.node.classList.toggle('is-speaking', on);
            }
        });

        var hint = mutedHint(mine.muted, mine.talkAt, now);

        if (mine.mutedNotice && (mine.mutedNotice.hidden === hint)) {
            mine.mutedNotice.hidden = !hint;
        }
    }

    function status() {
        var mine = call;

        if (!mine || !mine.state) {
            return;
        }

        var ids = Object.keys(mine.peers);

        restartAll(mine, false);

        var now = Date.now();
        var states = ids.map(function (id) {
            var held = mine.peers[id];

            return pairState(held.since, held.madeAt, held.lostAt, now);
        });
        var gone = pairsOutcome(states);

        // Every connection broken or never made: the call ends here. One
        // of a group's: its tile says so while the others go on.
        if (gone) {
            hangUp(gone);
            return;
        }

        var silent = ids.map(function (id) {
            var held = mine.peers[id];

            return pairSilent(held.pc.connectionState === 'connected', held.upAt, held.flowAt, now);
        });

        ids.forEach(function (id, index) {
            var held = mine.peers[id];

            if (held.tile) {
                held.tile.node.classList.toggle('is-lost', (states[index] !== '') || silent[index]);
            }
        });

        marksDraw(mine);

        var connected = Object.keys(mine.peers).some(function (id) {
            return mine.peers[id].pc.connectionState === 'connected';
        });

        var ringing = ringbackOn({ id: mine.id, outgoing: mine.outgoing, group: mine.group, ever: mine.ever, peers: ids.length });

        mine.state.textContent = connected ? clock((Date.now() - mine.connectedAt) / 1000)
            : t(ids.length ? 'call_connecting' : (mine.group ? 'call_waiting' : (mine.ever ? 'call_connecting' : 'call_calling')));

        // While a call of two rings, the head's name reads "Calling
        // {name}…" in place of the name and the state.
        var calling = ringing && !!mine.name;

        mine.nameNode.textContent = calling ? t('call_calling_to', mine.name) : mine.name;
        mine.nameNode.classList.toggle('is-calling', calling);
        mine.state.hidden = calling;

        if (window.PGCallRing && window.PGCallRing.ringback) {
            window.PGCallRing.ringback(ringing);
        }

        var hint = hintKey({ ringing: ringing, away: !!mine.away, calledUntil: mine.calledUntil || 0, micLostUntil: mine.micLostUntil || 0, unmade: states.indexOf('unmade') >= 0, silent: silent.indexOf(true) >= 0, now: now });

        mine.hint.hidden = !hint;
        mine.hint.textContent = hint ? t(hint, (hint === 'call_called_you') ? mine.calledName : mine.name) : '';

        // Who may open the Calls card reads where a relay is entered.
        if (mine.relay) {
            mine.relay.hidden = (hint !== 'call_unmade') && (hint !== 'call_no_media');
        }
        mine.node.classList.toggle('is-connected', connected);
    }

    function iconSwap(node, name, title) {
        var mark = node.querySelector('.bi');

        if (mark) {
            mark.className = 'bi ' + name;
        }

        node.title = title;
        node.setAttribute('aria-label', title);
    }

    function mute(on) {
        var mine = call;

        mine.muted = on;
        mine.talkAt = 0;

        if (mine.mutedNotice) {
            mine.mutedNotice.hidden = true;
        }

        mine.stream.getAudioTracks().forEach(function (track) { track.enabled = !on; });
        mine.muteButton.setAttribute('aria-pressed', on ? 'true' : 'false');
        iconSwap(mine.muteButton, on ? 'bi-mic-mute' : 'bi-mic', t(on ? 'call_unmute' : 'call_mute'));
        // The others' tiles show it; the keep-alive renews it while muted.
        send(0, on ? 'mute' : 'unmute', '');
        marksDraw(mine);
    }

    function camera(off) {
        var mine = call;

        mine.cameraOff = off;
        mine.stream.getVideoTracks().forEach(function (track) { track.enabled = !off; });

        // The camera behind a background effect goes dark too.
        if (mine.rawVideo) {
            mine.rawVideo.enabled = !off;
        }
        if (!mine.voiceOnly) {
            mine.cameraButton.setAttribute('aria-pressed', off ? 'true' : 'false');
            iconSwap(mine.cameraButton, off ? 'bi-camera-video-off' : 'bi-camera-video', t(off ? 'call_camera_on' : 'call_camera_off'));
        }

        mine.node.classList.toggle('is-camera-off', off);
        mine.selfTile.node.classList.toggle('is-camera-off', off);
        send(0, off ? 'camoff' : 'camon', '');
        marksDraw(mine);
    }

    // Turns a voice call's camera on (asked of the browser) or off (the
    // camera is let go). Its picture goes on every connection's camera
    // line; the others' tiles show it from the camon mark.
    function voiceCamera(mine, on) {
        var done = function (off) {
            mine.cameraOff = off;
            mine.cameraButton.disabled = false;
            // Pressed while the camera is on, the call's exception.
            mine.cameraButton.setAttribute('aria-pressed', off ? 'false' : 'true');
            mine.cameraButton.classList.toggle('is-active', !off);
            iconSwap(mine.cameraButton, off ? 'bi-camera-video-off' : 'bi-camera-video', t(off ? 'call_camera_on' : 'call_camera_off'));
            send(0, off ? 'camoff' : 'camon', '');
            marksDraw(mine);
            stageDraw(mine);
        };

        if (!on) {
            var track = mine.camTrack;

            mine.camTrack = null;
            Object.keys(mine.peers).forEach(function (id) { cameraOn(mine.peers[id], null); });

            if (track) {
                mine.stream.removeTrack(track);
                track.stop();
            }

            done(true);
            return;
        }

        mine.cameraButton.disabled = true;
        navigator.mediaDevices.getUserMedia({ video: mediaAsk('video', mine.devices, true).video }).then(function (stream) {
            var track = stream.getVideoTracks()[0];

            if ((call !== mine) || !track || mine.camTrack) {
                stream.getTracks().forEach(function (one) { one.stop(); });
                return;
            }

            mine.camTrack = track;
            mine.stream.addTrack(track);
            Object.keys(mine.peers).forEach(function (id) { cameraOn(mine.peers[id], track); });

            if (mine.selfTile) {
                mine.selfTile.video.srcObject = mine.stream;
            }

            done(false);
        }).catch(function (error) {
            if (call === mine) {
                var key = deviceErrorKey(error);

                mine.cameraButton.disabled = false;
                // Only the camera was asked for.
                h().toast(t((key === 'call_no_device') ? 'call_no_camera' : key), 'danger');
            }
        });
    }

    // The microphones, cameras and speakers of the device, each a select
    // (speakers where the browser can choose one); a microphone or camera
    // chosen takes its track into every connection, a speaker plays every
    // member's sound. Each choice is remembered for the next call.
    function drawDevices(panel) {
        var mine = call;

        navigator.mediaDevices.enumerateDevices().then(function (list) {
            if (call !== mine) {
                return;
            }

            h().clear(panel);

            [['audio', 'audioinput', 'call_microphone'], ['video', 'videoinput', 'call_camera'], ['speaker', 'audiooutput', 'call_speaker']].forEach(function (one) {
                if ((one[0] === 'video') && ((mine.kind !== 'video') || mine.voiceOnly)) {
                    return;
                }

                if ((one[0] === 'speaker') && !sinkSupported()) {
                    return;
                }

                // With an effect on, the camera in use is the one behind it.
                var track = (one[0] === 'audio') ? mine.stream.getAudioTracks()[0] : (mine.rawVideo || mine.stream.getVideoTracks()[0]);
                var using = (track && track.getSettings) ? (track.getSettings().deviceId || '') : '';

                if (one[0] === 'speaker') {
                    using = speakerOf(list.filter(function (device) { return device.kind === 'audiooutput'; }), mine.speaker);
                }
                var id = 'ws-call-' + one[0];
                var label = h().el('label', 'pg-field-label', t(one[2]));
                var select = h().el('select', 'pg-input pg-input-sm');

                label.htmlFor = id;
                select.id = id;

                list.filter(function (device) { return device.kind === one[1]; }).forEach(function (device, index) {
                    var option = h().el('option', '', device.label || (t(one[2]) + ' ' + (index + 1)));

                    option.value = device.deviceId;
                    option.selected = device.deviceId === using;
                    select.appendChild(option);
                });

                select.addEventListener('change', function () {
                    if (one[0] === 'speaker') {
                        useSpeaker(select.value);
                    } else {
                        useDevice(one[0], select.value);
                    }
                });
                panel.appendChild(label);
                panel.appendChild(select);
            });
            backgroundDraw(mine, panel);
        }).catch(function () {});
    }

    // "Blur background" and "Remove background" under the camera, each
    // pressed while it is on; drawn only where it can run
    // (workspace_call_background.js).
    function backgroundDraw(mine, panel) {
        var effects = window.PGWsCallBackground;
        var raw = mine.rawVideo || mine.stream.getVideoTracks()[0];

        if ((mine.kind !== 'video') || !effects || !raw) {
            return;
        }

        var shown = effects.offer(effects.can(raw, hooks.background));
        var row = h().el('div', 'ws-call-background d-flex flex-wrap gap-2');

        [['blur', 'bi-person-bounding-box', 'call_background_blur'], ['remove', 'bi-person-square', 'call_background_remove']].forEach(function (one) {
            if (!shown[one[0]]) {
                return;
            }

            var on = mine.background === one[0];
            var button = makeButton('pg-button pg-button-quiet pg-button-sm' + (on ? ' is-active' : ''), t(one[2]), one[1]);

            button.setAttribute('aria-pressed', on ? 'true' : 'false');

            // Busy while its effect loads, until the first frame.
            if (on && mine.effect && !mine.effectShown) {
                button.disabled = true;
                button.setAttribute('aria-busy', 'true');
            }
            button.addEventListener('click', function () {
                var mode = (mine.background === one[0]) ? '' : one[0];

                // Busy while the effect loads; the panel is drawn again on
                // every path.
                button.disabled = true;
                button.setAttribute('aria-busy', 'true');
                backgroundSet(mine, mode, false).then(function () {
                    if (call === mine) {
                        h().clear(panel);
                        drawDevices(panel);
                    }
                });
            });
            row.appendChild(button);
        });

        if (row.childNodes.length) {
            panel.appendChild(h().el('span', 'pg-field-label', t('call_background')));
            panel.appendChild(row);
        }
    }

    // Puts a video track in place of the one the call sends: in the
    // stream (one's own tile, connections made later) and on every
    // connection but the screen's line. The track left is not stopped.
    function videoSwap(mine, track) {
        var current = mine.stream.getVideoTracks()[0];

        if (!current || (current === track)) {
            return;
        }

        track.enabled = !mine.cameraOff;
        Object.keys(mine.peers).forEach(function (id) {
            var slot = mine.peers[id].slot;

            mine.peers[id].pc.getSenders().forEach(function (sender) {
                if ((sender.track === current) && !(slot && (slot.sender === sender))) {
                    sender.replaceTrack(track).catch(function () {});
                }
            });
        });
        mine.stream.removeTrack(current);
        mine.stream.addTrack(track);

        if (mine.selfTile) {
            mine.selfTile.video.srcObject = mine.stream;
        }
    }

    // The remembered effect at the call's start: where it is not offered
    // here the call starts with the camera off and says why.
    function backgroundStart(mine, mode) {
        var effects = window.PGWsCallBackground;
        var raw = mine.stream.getVideoTracks()[0];

        if (!raw) {
            return;
        }

        if (!effects || !effects.offer(effects.can(raw, hooks.background))[mode]) {
            mine.effectDown = true;
            raw.enabled = false;
            h().toast(t('call_background_unavailable'), 'warning');
            return;
        }

        backgroundSet(mine, mode, true);
    }

    // The effect was given up (key: the toast saying why): the camera is
    // turned off as its button does, the effect stays chosen so that
    // turning the camera on starts it again, and nothing is remembered.
    function backgroundGiveUp(mine, effect, key) {
        if (effect) {
            effect.stop();
        }

        if ((call !== mine) || (mine.effect !== effect)) {
            return;
        }

        mine.effect = null;
        mine.effectDown = true;

        if (!mine.cameraOff) {
            if (mine.selfTile) {
                camera(true);
            } else {
                // Before the window is drawn: turned off once it is.
                mine.stream.getVideoTracks().forEach(function (track) { track.enabled = false; });
            }
        }

        if (mine.rawVideo) {
            mine.rawVideo.enabled = false;
        }

        h().toast(t(key), 'warning');
    }

    // Switches the background effect ('' for none); keep: the remembered
    // choice is left as it is. The switch is made at once, so switches run
    // one after another and the effect before is always stopped. While an
    // effect is chosen its own track is sent, without a frame until the
    // effect draws: the camera's own picture never goes out. Resolves true
    // once the chosen picture shows.
    function backgroundSet(mine, mode, keep) {
        var effects = window.PGWsCallBackground;
        var raw = mine.rawVideo || mine.stream.getVideoTracks()[0];
        var before = mine.effect;
        var wasDown = !!mine.effectDown;

        if ((call !== mine) || !raw) {
            return Promise.resolve(false);
        }

        if (!keep) {
            choicesSave({ background: mode });
        }

        mine.effectDown = false;

        if (!mode) {
            videoSwap(mine, raw);

            if (before) {
                before.stop();
            }

            mine.effect = null;
            mine.rawVideo = null;
            mine.background = '';

            // Given up before: the camera's own picture is sent now.
            if (wasDown && mine.cameraOff && mine.selfTile) {
                camera(false);
            }

            return Promise.resolve(true);
        }

        var offered = !!effects && effects.offer(effects.can(raw, hooks.background))[mode];
        var effect = offered ? effects.start(raw, mode, hooks.background, function () {
            backgroundGiveUp(mine, effect, 'call_background_stopped');
        }) : null;

        mine.background = mode;
        mine.rawVideo = raw;

        if (!effect || !effect.track) {
            mine.effect = before;
            backgroundGiveUp(mine, before, 'call_background_failed');
            return Promise.resolve(false);
        }

        mine.effect = effect;
        mine.effectShown = false;
        // The camera behind the effect runs after a give-up too, so the
        // effect can draw; the sent track follows the camera button.
        raw.enabled = wasDown || !mine.cameraOff;
        videoSwap(mine, effect.track);

        if (before) {
            before.stop();
        }

        // The camera's own blur: held dark until the camera says it blurs.
        if (effect.track === raw) {
            raw.enabled = false;
        }

        return effect.ready.then(function () {
            if ((call !== mine) || (mine.effect !== effect)) {
                return false;
            }

            mine.effectShown = true;

            if (effect.track === raw) {
                raw.enabled = !mine.cameraOff;
            }

            if (wasDown && mine.cameraOff && mine.selfTile) {
                camera(false);
            }

            return true;
        }, function () {
            // Stopped by a later switch or the hang-up: nothing to say.
            if ((call === mine) && (mine.effect === effect)) {
                backgroundGiveUp(mine, effect, 'call_background_failed');
            }

            return false;
        });
    }

    // A microphone or camera chosen in the window; fallback: the
    // microphone was unplugged, the browser's default takes its place and
    // the choice stays remembered for when it is back.
    function useDevice(kind, deviceId, fallback) {
        var mine = call;
        var ask = {};

        if (!fallback) {
            mine.devices[kind] = deviceId;
        }

        ask[kind] = mediaAsk(mine.kind, fallback ? {} : mine.devices)[kind];

        navigator.mediaDevices.getUserMedia(ask).then(function (stream) {
            var fresh = (kind === 'audio') ? stream.getAudioTracks()[0] : stream.getVideoTracks()[0];

            if ((call !== mine) || !fresh) {
                stream.getTracks().forEach(function (track) { track.stop(); });
                return;
            }

            var old = (kind === 'audio') ? mine.stream.getAudioTracks()[0] : mine.stream.getVideoTracks()[0];

            // With an effect chosen the new camera goes behind it: the
            // effect is started again on it, and the connections keep the
            // effect's track, so the camera's own picture is not sent.
            if ((kind === 'video') && mine.background && mine.rawVideo) {
                if (mine.effect) {
                    mine.effect.stop();
                    mine.effect = null;
                }

                mine.rawVideo.stop();
                mine.rawVideo = fresh;
                fresh.enabled = !mine.cameraOff;

                if (!fallback) {
                    choicesSave({ video: deviceId });
                }

                if (!mine.effectDown) {
                    backgroundSet(mine, mine.background, true);
                }

                return;
            }

            fresh.enabled = (kind === 'audio') ? !mine.muted : !mine.cameraOff;

            Object.keys(mine.peers).forEach(function (id) {
                var slot = mine.peers[id].slot;

                mine.peers[id].pc.getSenders().forEach(function (sender) {
                    // The screen's line keeps the shared screen.
                    if (sender.track && (sender.track.kind === fresh.kind) && !(slot && (slot.sender === sender))) {
                        sender.replaceTrack(fresh).catch(function () {});
                    }
                });
            });

            if (old) {
                mine.stream.removeTrack(old);
                old.stop();
            }

            mine.stream.addTrack(fresh);

            if (fallback) {
                mine.micLostUntil = Date.now() + MIC_LOST_HOLD;
            } else {
                choicesSave(kind === 'audio' ? { audio: deviceId } : { video: deviceId });
            }

            // The speaking mark hears the new microphone.
            if (kind === 'audio') {
                micWatch(mine, fresh);
                selfListen(mine);
            }
        }).catch(function (error) {
            // Unplugged with no other one: the window's line stays.
            if (!fallback && (call === mine)) {
                h().toast(t(deviceErrorKey(error)), 'danger');
            }
        });
    }

    // A microphone unplugged in the call (its track ends; one stopped here
    // does not): the window says so and takes the browser's default one
    // where there is one.
    function micWatch(mine, track) {
        if (!track) {
            return;
        }

        track.addEventListener('ended', function () {
            if ((call !== mine) || (mine.stream.getAudioTracks().indexOf(track) < 0)) {
                return;
            }

            mine.micLostUntil = Infinity;
            status();
            useDevice('audio', '', true);
        });
    }

    // Keeps a phone's screen awake while the person is in a call (the
    // browser's wake lock), asked again when the page comes back to sight,
    // as the browser lets it go when the page is hidden. Where the browser
    // has none, nothing is said.
    function wakeHold(mine) {
        if (!navigator.wakeLock || !navigator.wakeLock.request) {
            return;
        }

        var ask = function () {
            if ((call !== mine) || (document.visibilityState !== 'visible') || (mine.wake && !mine.wake.released)) {
                return;
            }

            navigator.wakeLock.request('screen').then(function (lock) {
                if (call === mine) {
                    mine.wake = lock;
                } else {
                    lock.release().catch(function () {});
                }
            }).catch(function () {});
        };

        mine.onSight = ask;
        document.addEventListener('visibilitychange', ask);
        ask();
    }

    // A member's sound started in its element; where the browser holds it
    // back until the person touches the page (a phone, a tab not yet
    // clicked), "Tap to hear" shows over the tiles.
    function soundPlay(mine, sound) {
        var played = sound.play();

        if (!played || !played.then) {
            return;
        }

        played.then(function () {
            soundHeld(mine, false);
        }, function (error) {
            if ((call === mine) && soundHeldBack(error)) {
                soundHeld(mine, true);
            }
        });
    }

    // "Tap to hear": the tap lets every member's sound play. It goes at
    // once, as play() may stay pending; a new refusal shows it again.
    function soundStart(mine) {
        if (mine.audio && (mine.audio.state === 'suspended')) {
            mine.audio.resume().catch(function () {});
        }

        soundHeld(mine, false);
        Object.keys(mine.peers).forEach(function (id) {
            var held = mine.peers[id];

            if (held.tile && held.tile.sound.srcObject) {
                soundPlay(mine, held.tile.sound);
            }
        });
    }

    function soundHeld(mine, on) {
        if (mine.hearButton && (mine.hearButton.hidden === on)) {
            mine.hearButton.hidden = !on;
        }
    }

    // The line with the way to the Calls card, for who may open it: a
    // relay lets through the calls a blocked network keeps from
    // connecting directly.
    function relayDraw(className) {
        var line = h().el('p', className);
        var link = h().el('a', '', t('call_relay_link'));

        link.href = hooks.relay;
        link.target = '_blank';
        link.rel = 'noopener';
        line.appendChild(document.createTextNode(t('call_relay') + ' '));
        line.appendChild(link);

        return line;
    }

    // A small dialog of the call's own (the guest page has no Bootstrap
    // script): a refused or missing microphone with Try again and Cancel,
    // or a call whose connection could not be made with Close. Esc and
    // Cancel close it; again() runs after Try again closes it.
    function askDraw(words) {
        var el = h().el;
        var old = document.querySelector('.ws-call-ask-wrap');

        if (old) {
            old.remove();
        }

        var wrap = el('div', 'ws-call-ask-wrap');
        var box = el('div', 'pg-card pg-card-sheet ws-call-ask');
        var top = el('div', 'd-flex align-items-start gap-3 p-5 pb-0');
        var tile = el('span', 'pg-icon-tile pg-icon-tile-lg pg-tone-rose');
        var text = el('div', 'min-w-0');
        var title = el('div', 'pg-title-section', words.title);
        var foot = el('div', 'border-top p-5 d-flex flex-wrap align-items-center justify-content-end gap-3');
        var before = document.activeElement;
        var close = function () {
            wrap.remove();
            document.removeEventListener('keydown', onKey, true);

            if (before && before.focus && document.contains(before)) {
                before.focus();
            }
        };
        var onKey = function (event) {
            if (event.key === 'Escape') {
                event.stopPropagation();
                close();
                return;
            }

            // A modal dialog: Tab and Shift+Tab go round its own buttons
            // and link, never to the page under the scrim.
            if (event.key === 'Tab') {
                var stops = Array.prototype.slice.call(box.querySelectorAll('button, a[href]'));
                var at = stops.indexOf(document.activeElement);

                if (!stops.length) {
                    return;
                }

                event.preventDefault();
                stops[(at < 0) ? 0 : ((at + (event.shiftKey ? stops.length - 1 : 1)) % stops.length)].focus();
            }
        };

        title.id = 'ws-call-ask-title';
        box.setAttribute('role', 'alertdialog');
        box.setAttribute('aria-modal', 'true');
        box.setAttribute('aria-labelledby', title.id);
        tile.setAttribute('aria-hidden', 'true');
        tile.appendChild(h().icon(words.again ? 'bi-mic-mute' : 'bi-wifi-off'));
        top.appendChild(tile);
        text.appendChild(title);
        text.appendChild(el('p', 'pg-card-sub', words.text));

        if (words.relay && hooks.relay) {
            text.appendChild(relayDraw('pg-card-sub'));
        }

        top.appendChild(text);
        box.appendChild(top);

        var first = null;

        if (words.again) {
            var cancel = makeButton('pg-button pg-button-quiet', t('call_ask_cancel'), '');
            var retry = makeButton('pg-button pg-button-fill', t('call_ask_again'), '');

            cancel.addEventListener('click', close);
            retry.addEventListener('click', function () {
                close();
                words.again();
            });
            foot.appendChild(cancel);
            foot.appendChild(retry);
            first = retry;
        } else {
            first = makeButton('pg-button pg-button-fill', t('call_ask_close'), '');
            first.addEventListener('click', close);
            foot.appendChild(first);
        }

        box.appendChild(foot);
        wrap.appendChild(box);
        document.body.appendChild(wrap);
        document.addEventListener('keydown', onKey, true);
        first.focus();
    }

    function useSpeaker(deviceId) {
        var mine = call;

        mine.speaker = deviceId;
        Object.keys(mine.peers).forEach(function (id) {
            if (mine.peers[id].tile) {
                sinkSet(mine.peers[id].tile.sound, deviceId);
            }
        });
        choicesSave({ speaker: deviceId });
    }

    // Leaves the call and closes the window; a reason is told in a toast.
    function hangUp(reason) {
        var mine = call;

        if (!mine) {
            return;
        }

        if (mine.id && mine.memberId) {
            h().api('ws_call_leave', { call_id: mine.id, member_id: mine.memberId }, { keepalive: true }).catch(function () {});
        }

        finish(mine, reason);
    }

    function finish(mine, reason) {
        if (call === mine) {
            call = null;
            window.removeEventListener('beforeunload', askBeforeLeaving);
        }

        clearTimeout(mine.timer);
        clearInterval(mine.pinger);
        clearInterval(mine.clock);
        clearInterval(mine.meter);
        clearInterval(mine.stats);
        Object.keys(mine.peers).forEach(function (id) { peerClose(mine, Number(id)); });

        if (mine.effect) {
            mine.effect.stop();
            mine.effect = null;
        }

        if (mine.rawVideo) {
            mine.rawVideo.stop();
            mine.rawVideo = null;
        }

        if (mine.stream) {
            mine.stream.getTracks().forEach(function (track) { track.stop(); });
        }

        if (mine.hearCopy) {
            mine.hearCopy.stop();
            mine.hearCopy = null;
        }

        if (mine.screenTrack) {
            mine.screenTrack.onended = null;
            mine.screenTrack.stop();
            mine.screenTrack = null;
        }

        if (mine.audio) {
            mine.audio.close().catch(function () {});
        }

        if (mine.onMenuAway) {
            document.removeEventListener('click', mine.onMenuAway);
            document.removeEventListener('keydown', mine.onMenuAway);
        }

        if (mine.onFull) {
            document.removeEventListener('fullscreenchange', mine.onFull);
        }

        if (mine.onSight) {
            document.removeEventListener('visibilitychange', mine.onSight);
        }

        if (mine.wake) {
            mine.wake.release().catch(function () {});
            mine.wake = null;
        }

        if (document.fullscreenElement && mine.node && (document.fullscreenElement === mine.node)) {
            document.exitFullscreen().catch(function () {});
        }

        // Its small window goes with the call (popBack() finds it ended).
        if (mine.pip) {
            mine.pip.close();
            mine.pip = null;
        }

        if (mine.node) {
            mine.node.remove();
        }

        if (window.PGCallRing && window.PGCallRing.ringback && !call) {
            window.PGCallRing.ringback(false);
        }

        // A connection that could not be made says why, and to who may
        // open the Calls card, where a relay is entered.
        if (reason === 'call_unmade') {
            askDraw({ title: t('call_unmade_title'), text: t('call_unmade_why'), relay: true });
        } else if (reason) {
            h().toast(t(reason, mine.name || ''));
        }
    }

    // A reload or a close during a call asks first; the browser writes the
    // question itself.
    function askBeforeLeaving(event) {
        if (call) {
            event.preventDefault();
            event.returnValue = '';
        }
    }

    // During a call a link that leaves the page (an order, a customer, a
    // page, the panel's menu) opens in a new tab, so the call's page and
    // its connections stay. Heard on the window, after the Workspace's own
    // handlers: a link they handle in the page (defaultPrevented) is left
    // alone, and a click with a modifier key keeps the browser's own way.
    window.addEventListener('click', function (event) {
        if (!call || event.defaultPrevented || (event.button !== 0) || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
            return;
        }

        var link = (event.target && event.target.closest) ? event.target.closest('a[href]') : null;

        if (!link || !leavesPage({ raw: link.getAttribute('href'), href: link.href, target: link.getAttribute('target'), download: link.hasAttribute('download') }, window.location)) {
            return;
        }

        event.preventDefault();
        window.open(link.href, '_blank', 'noopener');

        if (!call.toldNewTab) {
            call.toldNewTab = true;
            h().toast(t('call_new_tab'));
        }
    });

    // A tab closed or reloaded leaves its call: the leave is sent as the
    // page goes (keepalive). Where it never arrives (a phone that dropped
    // the page) the server takes the member out once it is unheard for 90
    // seconds.
    window.addEventListener('pagehide', function (event) {
        if (call && !event.persisted) {
            hangUp('');
        }
    });

    // The device back online, or on another network (a phone from Wi-Fi to
    // its mobile network): every connection this window offers is restarted
    // at once, before it is seen to break.
    window.addEventListener('online', function () {
        if (call && call.node) {
            restartAll(call, true);
        }
    });

    if (navigator.connection && navigator.connection.addEventListener) {
        navigator.connection.addEventListener('change', function () {
            if (call && call.node) {
                restartAll(call, true);
            }
        });
    }

    window.PGWsCalls = {
        supported: supported,
        headButtons: headButtons,
        joinButton: joinButton,
        rings: rings,
        ringReady: ringReady,
        channelCall: channelCall,
        ask: ask,
        busy: function () { return !!call; },
        personCalls: personCalls,
        pendingFor: pendingFor,
        // The pure parts, for the tests.
        callable: callable,
        isGroup: isGroup,
        startsCalls: startsCalls,
        deviceErrorKey: deviceErrorKey,
        missingDevice: missingDevice,
        deviceOutcome: deviceOutcome,
        micAskWords: micAskWords,
        pairState: pairState,
        pairsOutcome: pairsOutcome,
        pairSilent: pairSilent,
        soundHeldBack: soundHeldBack,
        unmadeKey: unmadeKey,
        joinState: joinState,
        restartDue: restartDue,
        placeOutcome: placeOutcome,
        readGiveUp: readGiveUp,
        aloneOutcome: aloneOutcome,
        endKey: endKey,
        ringbackOn: ringbackOn,
        hintKey: hintKey,
        level: level,
        speaking: speaking,
        offers: offers,
        peersDiff: peersDiff,
        clock: clock,
        mediaAsk: mediaAsk,
        choicesRead: choicesRead,
        choicesWith: choicesWith,
        speakerOf: speakerOf,
        screenSlot: screenSlot,
        cameraSlot: cameraSlot,
        trackPlace: trackPlace,
        cameraRenew: cameraRenew,
        tileState: tileState,
        shareState: shareState,
        stageState: stageState,
        leavesPage: leavesPage,
        popState: popState,
        keepAlive: keepAlive,
        handState: handState,
        inbound: inbound,
        lossRatio: lossRatio,
        weak: weak,
        mutedHint: mutedHint
    };
})();
