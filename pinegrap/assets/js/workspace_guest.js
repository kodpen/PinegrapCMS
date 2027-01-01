/**
 * Pinegrap - Enterprise Website Platform
 *
 * The guest's side of a conversation in the workspace (workspace_guest.php):
 * the token is taken from behind the "#" and claimed, then the room is read
 * and asked for news every few seconds. The guest writes text with bold,
 * italics and strike-through, answers a message and leaves an emoji. While
 * the room holds a call, a bar under the head offers to join it; the call
 * window itself is assets/js/workspace_calls.js's, bundled before this file.
 *
 * Served minified as assets/js/workspace_guest.min.js (pg_js_bundles(),
 * includes/fn/output.php); after editing run `php tools/build_js.php`.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function () {
    'use strict';

    var CONF = JSON.parse(document.getElementById('pg-guest-config').textContent || '{}');
    var S = CONF.strings || {};
    var log = document.getElementById('pg-guest-log');
    var foot = document.getElementById('pg-guest-foot');
    var text = document.getElementById('pg-guest-text');
    var sendButton = document.getElementById('pg-guest-send');
    var replyBar = document.getElementById('pg-guest-reply');

    var state = {
        csrf: '',
        signature: '',
        messages: [],
        // The first line read, whether others come before it, and whether
        // earlier lines than the newest are held (showEarlier()).
        first: 0,
        more: false,
        earlier: false,
        replyTo: null,
        sending: false,
        timer: null,
        failures: 0,
        closed: false,
        picker: null,
        // A row was left as it stood by the last drawing (rowInUse()).
        stale: false
    };

    // Polls whose own answer is being written, by id.
    var answering = {};

    // Light or dark, as the device is.
    if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
        document.documentElement.setAttribute('data-bs-theme', 'dark');
    }

    function t(key) {
        var text = Object.prototype.hasOwnProperty.call(S, key) ? S[key] : key;
        var values = Array.prototype.slice.call(arguments, 1);

        values.forEach(function (value, index) {
            text = text.split('{' + (index + 1) + '}').join(String(value));
            // {s1}: the English plural's ending beside the count {1}.
            text = text.split('{s' + (index + 1) + '}').join((String(value) === '1') ? '' : 's');
        });

        return text;
    }

    // The eight tones of the panel's Avatar, in pg_avatar_theme_class()'s
    // order (includes/fn/contacts.php).
    var AVATAR_THEMES = ['theme-primary', 'theme-info', 'theme-warning', 'theme-accent', 'theme-danger', 'theme-secondary', 'theme-success', 'theme-inverse'];

    // The drawing of readers' highlights, from the same bundle.
    var Highlights = window.PGWsHighlights || null;

    // A highlight's colour: its maker's tone, as the panel's senderTone()
    // names it for data-ws-tone.
    function highlightTone(person) {
        return AVATAR_THEMES[((parseInt((person || {}).tone, 10) || 0) % 8 + 8) % 8].slice(6);
    }

    // A person as a Bootstrap 6 Avatar: the photo, or their letters on their
    // tone; a picture of letters is drawn as the letters themselves.
    function avatar(person) {
        var face = el('span', 'avatar pg-guest-face');
        var src = String(person.avatar || '');

        if (src && (src.indexOf('data:image/svg+xml') !== 0) && (person.avatar_kind !== 'contact') && (person.avatar_kind !== 'user')) {
            var img = el('img', 'avatar-img');
            img.src = src;
            img.alt = '';
            face.appendChild(img);

            // An agent is a hexagon, never a circle (avatar() of
            // workspace.js).
            if (person.ai || (person.avatar_kind === 'agent') || (person.avatar_kind === 'mark')) {
                face.classList.add('ws-agent-face', 'ws-agent-face-' + (person.ai ? 'ai' : ((person.avatar_kind === 'agent') ? 'picture' : 'mark')));
            }
        } else {
            face.classList.add((person.avatar_kind === 'user') ? 'theme-secondary' : AVATAR_THEMES[((parseInt(person.tone, 10) || 0) % 8 + 8) % 8]);
            face.textContent = String(person.initials || String(person.name || '?').charAt(0).toLocaleUpperCase(document.documentElement.lang || undefined));
        }

        face.setAttribute('aria-hidden', 'true');

        return face;
    }

    function el(tag, className, content) {
        var node = document.createElement(tag);

        if (className) {
            node.className = className;
        }

        if ((content !== undefined) && (content !== null) && (content !== '')) {
            node.textContent = String(content);
        }

        return node;
    }

    function icon(name) {
        // The canvas's own drawing in one colour (CONF.canvas_icon, server
        // markup); the easel glyph when the config has none.
        if ((name === 'pg-design-canvas') && CONF.canvas_icon) {
            var holder = document.createElement('span');

            holder.innerHTML = CONF.canvas_icon;

            if (holder.firstElementChild) {
                return holder.firstElementChild;
            }
        }

        var node = el('i', 'bi ' + (name === 'pg-design-canvas' ? 'bi-easel' : name));
        node.setAttribute('aria-hidden', 'true');
        return node;
    }

    function post(action, data, options) {
        var payload = data || {};

        payload.action = action;

        if (state.csrf) {
            payload.csrf = state.csrf;
        }

        // The answer brings what changed in the earlier lines held here.
        if (state.earlier && (action !== 'earlier')) {
            payload.from = state.first;
            payload.signature = state.signature;
        }

        return fetch(CONF.endpoint, {
            method: 'POST',
            credentials: 'same-origin',
            cache: 'no-store',
            keepalive: !!(options && options.keepalive),
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        }).then(function (response) {
            return response.json();
        }).catch(function (error) {
            // No whole answer came: whether the server did the work is not
            // known (workspace_send_key.js).
            error.lost = true;
            throw error;
        });
    }

    // A line in place of the conversation: opening, refused, ended, asked.
    function note(message, kind) {
        log.textContent = '';
        log.setAttribute('aria-busy', 'false');

        var box = el('div', 'pg-guest-note' + (kind ? ' pg-guest-note-' + kind : ''));

        if (kind) {
            box.appendChild(icon(kind === 'closed' ? 'bi-door-closed' : (kind === 'ask' ? 'bi-signpost-split' : 'bi-info-circle')));
        }

        box.appendChild(el('div', '', message));
        log.appendChild(box);
    }

    function close(message) {
        state.closed = true;
        clearTimeout(state.timer);
        foot.classList.add('d-none');

        if (call.bar) {
            call.bar.classList.add('d-none');
        }

        note(message || t('error'), 'closed');
    }

    var toastTimer = null;
    var toastSaid = null;

    // A screen reader says what is added to a live region that is there
    // already. So the words come in a moment after the box, each time: the
    // first notice is said, and one with the same words again. They leave
    // with the notice, whose box only fades.
    function toast(message) {
        var box = document.getElementById('pg-guest-toast');
        var words;

        if (!box) {
            box = el('div', 'pg-guest-toast');
            box.id = 'pg-guest-toast';
            box.setAttribute('role', 'status');
            box.appendChild(el('span'));
            document.body.appendChild(box);
        }

        words = box.firstChild;
        words.setAttribute('aria-hidden', 'true');
        words.textContent = message;
        box.classList.add('show');
        clearTimeout(toastSaid);
        toastSaid = setTimeout(function () { words.removeAttribute('aria-hidden'); }, 100);
        clearTimeout(toastTimer);
        toastTimer = setTimeout(function () {
            box.classList.remove('show');
            words.setAttribute('aria-hidden', 'true');
        }, 4000);
    }

    // ── The room's call ──────────────────────────────────────────────────

    // The call actions of the Workspace's call window, as the guest page
    // names them: the guest joins, signals, reads and leaves, never starts.
    var CALL_ACTIONS = { ws_call_join: 'call_join', ws_call_signal: 'call_signal', ws_call_sync: 'call_sync', ws_call_leave: 'call_leave' };

    var call = { bar: document.getElementById('pg-guest-call'), join: null, hooks: null };

    function button(className, label, iconName, title) {
        var node = el('button', className);

        node.type = 'button';

        if (iconName) {
            node.appendChild(icon(iconName));
        }

        if (label) {
            node.appendChild(document.createTextNode(label));
        }

        if (title) {
            node.title = title;
            node.setAttribute('aria-label', title);
        }

        return node;
    }

    function callApi(action, data, options) {
        if (!CALL_ACTIONS[action]) {
            return Promise.reject(new Error(t('error')));
        }

        return post(CALL_ACTIONS[action], data, options).then(function (answer) {
            if (!answer || (answer.status !== 'ok')) {
                throw new Error((answer && answer.message) || t('error'));
            }

            return answer;
        });
    }

    // The bar under the head, its Join button from the call window's
    // module: shown while the room holds a call the guest is not in, and
    // never to a guest who only reads, or where calls are off or the
    // browser cannot take part.
    function drawCall(data) {
        var Calls = window.PGWsCalls;

        if (!CONF.calls || !Calls || data.read_only || !call.bar) {
            if (call.bar) {
                call.bar.classList.add('d-none');
            }

            return;
        }

        if (!call.join) {
            call.hooks = {
                helpers: { t: t, el: el, icon: icon, button: button, api: callApi, toast: toast, clear: function (node) { node.textContent = ''; } },
                me: 0,
                ice: CONF.calls.ice || [],
                max: CONF.calls.max || 4,
                background: CONF.calls.background || null,
                soundOn: function () { return false; }
            };

            var box = Calls.joinButton(0, data.title || data.topic || t('title'), call.hooks);

            if (!box) {
                return;
            }

            call.join = box.querySelector('.ws-call-join');
            call.join.addEventListener('click', function () { call.bar.classList.add('d-none'); });
            call.bar.appendChild(box);
        }

        Calls.channelCall(0, data.call || null, call.hooks);

        var live = (data.call && data.call.call) || null;
        var on = !call.join.hidden && !Calls.busy();

        call.bar.classList.toggle('d-none', !on);

        if (on) {
            var mark = call.bar.querySelector('.pg-guest-call-icon');

            mark.className = 'bi pg-guest-call-icon ' + ((live && (live.kind === 'video')) ? 'bi-camera-video' : 'bi-telephone');
            document.getElementById('pg-guest-call-text').textContent = t((live && (live.kind === 'video')) ? 'call_on_video' : 'call_on');
        }
    }

    // ── The room ─────────────────────────────────────────────────────────

    function drawHead(data) {
        var title = document.getElementById('pg-guest-title');

        // A channel of the team shared with the guest carries its name; a
        // room of their own its topic.
        title.textContent = data.title || data.topic || t('title');
        title.title = (data.title && data.topic) ? data.topic : '';

        var hint = document.querySelector('.pg-guest-hint');

        if (hint && data.privacy) {
            hint.textContent = data.privacy;
        }

        var badge = document.getElementById('pg-guest-readonly');

        if (data.read_only && !badge) {
            badge = el('span', 'pg-guest-readonly-badge', t('readonly_badge'));
            badge.id = 'pg-guest-readonly';
            badge.title = t('read_only');
            title.parentNode.appendChild(badge);
        } else if (!data.read_only && badge) {
            badge.remove();
        }

        var staff = document.getElementById('pg-guest-staff');
        staff.textContent = '';

        (data.staff || []).slice(0, 4).forEach(function (person) {
            var face = avatar(person);
            face.title = person.name;
            staff.appendChild(face);
        });
    }

    function nearEnd() {
        return (log.scrollHeight - log.scrollTop - log.clientHeight) < 80;
    }

    // The lines held with the newest ones sent: an earlier line that changed
    // is replaced, one no longer shown goes. Without changed (nothing earlier
    // held, or let go) the newest stand alone. Pure.
    function joinLines(held, changed, first, newest) {
        if (!changed) {
            return newest;
        }

        var lines = {};

        held.forEach(function (one) {
            if ((one.id < first) && (changed.ids.indexOf(one.id) === -1)) {
                lines[one.id] = one;
            }
        });

        changed.messages.concat(newest).forEach(function (one) {
            lines[one.id] = one;
        });

        return Object.keys(lines).map(function (id) {
            return lines[id];
        }).sort(function (a, b) {
            return a.id - b.id;
        });
    }

    // The lines an answer brought, over what is held.
    function takeMessages(data) {
        var changed = state.earlier ? (data.earlier || null) : null;
        var messages = joinLines(state.messages, changed, data.first, data.messages);

        if (!changed) {
            state.earlier = false;
            state.first = data.first;
            state.more = !!data.more;
        }

        drawMessages(messages);
    }

    // The page of lines before the first one held, drawn over it; what is on
    // the screen stays where it is. Answers whether lines were brought.
    function readEarlier() {
        var asked = state.first;

        return post('earlier', { before: asked }).then(function (data) {
            if (!data || (data.status !== 'ok')) {
                apply(data);
                return false;
            }

            // Let go meanwhile by an answer that came first.
            if (state.first !== asked) {
                return false;
            }

            var fromEnd = log.scrollHeight - log.scrollTop;

            state.earlier = true;
            state.first = data.first || asked;
            state.more = !!data.more;
            drawMessages(joinLines(state.messages, { ids: [], messages: data.messages }, Infinity, []));
            log.scrollTop = log.scrollHeight - fromEnd;

            return true;
        }).catch(function () {
            toast(t('error'));
            return false;
        });
    }

    function showEarlier(pressed) {
        pressed.disabled = true;

        readEarlier().then(function (brought) {
            pressed.disabled = false;

            var next = brought ? log.querySelector('.pg-guest-earlier button') : null;

            if (next) {
                next.focus({ preventScroll: true });
            }
        });
    }

    function flashLine(row) {
        row.scrollIntoView({ block: 'center', behavior: 'smooth' });
        row.classList.add('pg-guest-flash');
        setTimeout(function () { row.classList.remove('pg-guest-flash'); }, 1600);
    }

    // How many earlier pages one press on an answered line brings at most;
    // from there "Earlier messages" goes on.
    var EARLIER_PAGES_MAX = 10;

    // To a line of the conversation: one before the first line held is
    // brought first, page by page.
    function goToLine(id, brought) {
        var row = log.querySelector('[data-id="' + id + '"]');
        var pagesRead = brought || 0;

        if (row) {
            flashLine(row);
            return;
        }

        if (!state.more || (id >= state.first)) {
            return;
        }

        if (pagesRead >= EARLIER_PAGES_MAX) {
            log.scrollTop = 0;
            return;
        }

        readEarlier().then(function (more) {
            if (more) {
                goToLine(id, pagesRead + 1);
            }
        });
    }

    function drawEarlier() {
        var row = el('div', 'pg-guest-earlier');
        var more = button('pg-button pg-button-quiet pg-button-sm', t('earlier'));

        more.addEventListener('click', function () { showEarlier(more); });
        row.appendChild(more);
        log.insertBefore(row, log.firstChild);
    }

    // Whether the guest is in the middle of something in a row: words for a
    // poll's "Other" row, the open emoji, a film or a sound that plays.
    // Drawn anew, the row would lose it. A message that was deleted, or a
    // poll that takes no answer any more, is drawn as it is now.
    function rowInUse(row, message) {
        if (message.deleted || state.readOnly) {
            return false;
        }

        if (message.poll && answering[message.poll.id] && !message.poll.closed && !message.poll.withdrawn) {
            return true;
        }

        if (state.picker && row.contains(state.picker)) {
            return true;
        }

        return Array.prototype.some.call(row.querySelectorAll('video, audio'), function (player) {
            return !player.paused && !player.ended;
        });
    }

    // What a row in use missed is drawn once it is let go.
    function drawLeft() {
        if (state.stale && !state.messages.some(function (message) {
            var row = log.querySelector('[data-id="' + message.id + '"]');

            return row && rowInUse(row, message);
        })) {
            drawMessages(state.messages);
        }
    }

    function drawMessages(messages) {
        var stay = nearEnd() || !state.messages.length;
        var before = log.scrollTop;

        state.messages = messages;
        log.setAttribute('aria-busy', 'false');

        // A row whose live page is open stays where it is: moving or
        // redrawing its frame would start the page again. So does a row in
        // use (rowInUse()). Every other row is drawn anew around them.
        var kept = {};

        state.stale = false;

        messages.forEach(function (message) {
            if (pages[message.id] && message.page && document.contains(pages[message.id].row)) {
                kept[message.id] = pages[message.id].row;
                return;
            }

            var row = log.querySelector('[data-id="' + message.id + '"]');

            if (row && rowInUse(row, message)) {
                kept[message.id] = row;
                state.stale = true;
            }
        });

        Object.keys(pages).forEach(function (id) {
            if (!kept[id]) {
                closePage(id);
            }
        });

        Array.prototype.slice.call(log.childNodes).forEach(function (node) {
            if (!Object.keys(kept).some(function (id) { return kept[id] === node; })) {
                node.remove();
            }
        });

        if (!messages.length) {
            log.appendChild(el('div', 'pg-guest-note', t(state.readOnly ? 'empty_read' : 'empty')));
            return;
        }

        var keptIds = messages.filter(function (message) { return kept[message.id]; }).map(function (message) { return message.id; });
        var anchor = keptIds.length ? kept[keptIds[0]] : null;

        messages.forEach(function (message) {
            if (kept[message.id]) {
                keptIds.shift();
                anchor = keptIds.length ? kept[keptIds[0]] : null;
                return;
            }

            // A file sent with others is drawn in its head's message.
            if (groupHead(message)) {
                return;
            }

            log.insertBefore(drawMessage(message), anchor);
        });

        if (state.more) {
            drawEarlier();
        }

        if (stay) {
            log.scrollTop = log.scrollHeight;
        } else {
            log.scrollTop = before;
        }
    }

    // The sender's name, an agent's badge and facts, and the time.
    function drawMeta(message) {
        var meta = el('div', 'pg-guest-meta');
        meta.appendChild(el('b', '', message.mine ? t('you') : message.name));

        // An agent or an assistant is named with its badge; a guest wakes
        // none of them, whatever they write.
        if (message.agent && message.badge) {
            meta.appendChild(el('span', 'pg-guest-badge', message.badge));

            // Its role, its reported model and that it was deleted, muted; an
            // empty fact is left out.
            var facts = [message.role, message.model, message.gone].filter(function (fact) { return typeof fact === 'string' && fact !== ''; });

            if (facts.length) {
                meta.appendChild(el('span', 'pg-guest-agent-facts', facts.join(' · ')));
            }
        }

        meta.appendChild(el('span', '', message.time + (message.edited ? ' · ' + t('edited') : '')));

        return meta;
    }

    // A message deleted for everyone after somebody else wrote: the line
    // under its sender and time, never its words, files or reactions, and
    // nothing to act on, as the panel draws it.
    function drawTrace(message) {
        var row = el('div', 'pg-guest-msg pg-guest-deleted' + (message.mine ? ' pg-guest-mine' : ''));
        row.setAttribute('data-id', message.id);

        if (!message.mine) {
            row.appendChild(avatar(message));
        }

        var bubble = el('div', 'pg-guest-bubble');
        bubble.appendChild(drawMeta(message));
        bubble.appendChild(el('div', 'pg-guest-body', t('deleted')));
        row.appendChild(bubble);

        return row;
    }

    function drawMessage(message) {
        if (message.deleted) {
            return drawTrace(message);
        }

        var row = el('div', 'pg-guest-msg' + (message.mine ? ' pg-guest-mine' : ''));
        row.setAttribute('data-id', message.id);

        if (!message.mine) {
            row.appendChild(avatar(message));
        }

        var bubble = el('div', 'pg-guest-bubble');
        bubble.appendChild(drawMeta(message));

        if (message.parent) {
            // The answered message as a small box hooked to the reply
            // (.pg-guest-quote-wrap); the tooltip holds the whole excerpt.
            var quoteWrap = el('div', 'pg-guest-quote-wrap');
            var quote = el('button', 'pg-guest-quote');
            var quoteWords = el('span', '');
            quote.type = 'button';
            quote.title = (message.parent.name ? message.parent.name + ': ' : '') + message.parent.text;

            if (message.parent.name) {
                quoteWords.appendChild(el('b', '', message.parent.name));
                quoteWords.appendChild(document.createTextNode(' '));
            }

            quoteWords.appendChild(document.createTextNode(message.parent.text));
            quote.appendChild(quoteWords);
            quote.addEventListener('click', function () {
                goToLine(message.parent.id);
            });
            quoteWrap.appendChild(quote);
            bubble.appendChild(quoteWrap);
        }

        // Written by the server from the kept words, by the same engine the
        // staff's screen uses (tables, sums, code, checklists); what the guest
        // wrote with the few marks a guest may use.
        var body = el('div', 'pg-guest-body');
        body.innerHTML = message.html;
        wireBody(body, message);

        // Readers' highlights made for everyone, read only: the panel's
        // drawing (workspace_highlights.js) without its bar, card or note.
        if (Highlights) {
            Highlights.drawReadOnly(message, body, highlightTone);
        }
        bubble.appendChild(body);

        var group = groupFiles(message);

        if (group) {
            bubble.appendChild(drawGroup(group));
        } else if (message.file) {
            bubble.appendChild(drawFile(message.file));
        }

        goneFiles(message, state.messages).forEach(function (file) {
            bubble.appendChild(drawGoneFile(file));
        });

        if (message.poll) {
            bubble.appendChild(drawPoll(message.poll));
        }

        if (message.approval) {
            bubble.appendChild(drawApproval(message.approval));
        }

        if (message.task) {
            bubble.appendChild(drawTask(message.task));
        }

        if (message.page) {
            bubble.appendChild(drawPage(message));
        }

        // What an agent's answer made: its pictures and videos as files, a
        // document to unfold, what is still being drawn.
        if (message.made) {
            message.made.files.forEach(function (file) {
                bubble.appendChild(drawFile(file));
            });
            message.made.documents.forEach(function (one) {
                var fold = el('details', 'pg-guest-doc');
                var words = el('div', 'pg-guest-body');

                fold.appendChild(el('summary', '', one.title));
                words.innerHTML = one.html;
                fold.appendChild(words);
                bubble.appendChild(fold);
            });
            message.made.lines.forEach(function (line) {
                bubble.appendChild(el('div', 'pg-guest-made-line', line));
            });
        }

        var actions = el('div', 'pg-guest-actions');

        // Reading only: the emoji are shown, nothing is offered.
        (message.reactions || []).forEach(function (reaction) {
            var chip = el(state.readOnly ? 'span' : 'button', 'pg-guest-reaction' + (reaction.mine ? ' mine' : ''));
            chip.textContent = reaction.emoji + ' ' + reaction.count;

            if (!state.readOnly) {
                chip.type = 'button';
                chip.setAttribute('aria-pressed', reaction.mine ? 'true' : 'false');
                chip.addEventListener('click', function () { react(message.id, reaction.emoji); });
            }

            actions.appendChild(chip);
        });

        if (state.readOnly) {
            if (actions.children.length) {
                bubble.appendChild(actions);
            }

            row.appendChild(bubble);

            return row;
        }

        var add = el('button', 'pg-guest-tool');
        add.type = 'button';
        add.title = t('react');
        add.setAttribute('aria-label', t('react'));
        add.appendChild(icon('bi-emoji-smile'));
        add.addEventListener('click', function (event) {
            event.stopPropagation();
            openPicker(add, message.id);
        });
        actions.appendChild(add);

        // A task card is never quoted back, so it takes no answer.
        if (!message.task) {
            var answer = el('button', 'pg-guest-tool');
            answer.type = 'button';
            answer.title = t('reply');
            answer.setAttribute('aria-label', t('reply'));
            answer.appendChild(icon('bi-reply'));
            answer.addEventListener('click', function () { startReply(message); });
            actions.appendChild(answer);
        }

        bubble.appendChild(actions);
        row.appendChild(bubble);

        return row;
    }

    // A checklist staff wrote is ticked here too (not one that became
    // tasks: the server leaves its boxes disabled); a block of code copies.
    function wireBody(body, message) {
        Array.prototype.forEach.call(body.querySelectorAll('input[data-ws-check]'), function (box) {
            if (state.readOnly) {
                box.disabled = true;
            }

            if (box.disabled) {
                return;
            }

            box.addEventListener('change', function () {
                box.disabled = true;
                post('check', { message_id: message.id, item: parseInt(box.getAttribute('data-ws-check'), 10) || 0, mark: box.getAttribute('data-ws-item-mark') || '', checked: box.checked ? 1 : 0 }).then(function (data) {
                    if (data && data.status === 'ok') {
                        state.signature = '';
                    }

                    apply(data);
                }).catch(function () {
                    box.disabled = false;
                    toast(t('error'));
                });
            });
        });

        Array.prototype.forEach.call(body.querySelectorAll('[data-ws-copy-code]'), function (button) {
            button.addEventListener('click', function () {
                var code = button.closest('.ws-code');
                var text = code ? (code.querySelector('pre') || code).textContent : '';

                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(text).then(function () { button.classList.add('copied'); });
                }
            });
        });
    }

    // The head a file sent with others is drawn in, when it is on the page
    // (ws_file_groups.php); null for any other message.
    function groupHead(message) {
        if (!(message.file_group > 0) || (message.file_group === message.id)) {
            return null;
        }

        for (var i = 0; i < state.messages.length; i++) {
            if (state.messages[i].id === message.file_group) {
                return state.messages[i];
            }
        }

        return null;
    }

    // The files of a head's group in their order, its own first; null for a
    // message that heads none.
    function groupFiles(message) {
        if (message.file_group !== message.id) {
            return null;
        }

        var files = message.file ? [message.file] : [];

        state.messages.forEach(function (other) {
            if ((other.file_group === message.id) && (other.id !== message.id) && other.file) {
                files.push(other.file);
            }
        });

        return ((files.length > 1) || (files.length && !message.file)) ? files : null;
    }

    // The files deleted for good of a message and of the group it heads,
    // its own first. Pure.
    function goneFiles(message, messages) {
        var files = message.file_gone ? [message.file_gone] : [];

        messages.forEach(function (other) {
            if ((other.file_group === message.id) && (other.id !== message.id) && other.file_gone) {
                files.push(other.file_gone);
            }
        });

        return files;
    }

    // A file deleted for good: its name and what became of it.
    function drawGoneFile(file) {
        var box = el('div', 'pg-guest-file');
        var card = el('div', 'pg-guest-canvas-wait');
        var words = el('div', 'pg-guest-canvas-wait-text');

        words.appendChild(el('b', '', file.name));
        words.appendChild(el('span', '', file.text));
        card.appendChild(icon('bi-file-earmark-x'));
        card.appendChild(words);
        box.appendChild(card);

        return box;
    }

    // The files of a group as the staff's screen draws them, without the
    // menu: the pictures and videos as a grid of squares (4 at most, the
    // last under "+N" for those not shown), the other files under it.
    function drawGroup(files) {
        var box = el('div', 'pg-guest-file pg-guest-group');
        var pictures = files.filter(function (file) {
            return ((file.kind === 'image') && !(file.canvas && file.pending)) || (file.kind === 'video');
        });
        var rest = files.filter(function (file) {
            return pictures.indexOf(file) === -1;
        });

        box.setAttribute('role', 'list');
        box.setAttribute('aria-label', t('group_files', files.length));

        if (pictures.length === 1) {
            rest.unshift(pictures[0]);
        } else if (pictures.length > 1) {
            var shown = Math.min(pictures.length, 4);
            var grid = el('div', 'pg-guest-grid pg-guest-grid-' + shown);

            pictures.slice(0, shown).forEach(function (file, index) {
                var hidden = (index === shown - 1) ? pictures.length - shown : 0;
                var opens = hidden ? pictures[shown] : file;
                var tile = el('a', 'pg-guest-tile');

                tile.setAttribute('role', 'listitem');
                tile.href = opens.url;
                tile.target = '_blank';
                tile.rel = 'noopener';
                tile.title = file.name;
                tile.setAttribute('aria-label', hidden ? t('group_more_files', hidden) : file.name);

                if (file.kind === 'video') {
                    var video = el('video');

                    video.src = file.url + '#t=0.1';
                    video.preload = 'metadata';
                    video.muted = true;
                    video.playsInline = true;
                    video.setAttribute('aria-hidden', 'true');
                    tile.appendChild(video);
                    tile.appendChild(el('i', 'bi bi-play-fill pg-guest-tile-play'));
                } else {
                    var picture = el('img');

                    picture.src = file.url;
                    picture.alt = '';
                    picture.loading = 'lazy';
                    tile.appendChild(picture);
                }

                if (hidden) {
                    tile.appendChild(el('span', 'pg-guest-tile-veil', '+' + hidden));
                }

                grid.appendChild(tile);
            });

            box.appendChild(grid);
        }

        rest.forEach(function (file) {
            var row = drawFile(file);

            row.setAttribute('role', 'listitem');
            box.appendChild(row);
        });

        return box;
    }

    // A picture, a video, a sound or a document staff put in the room.
    function drawFile(file) {
        var box = el('div', 'pg-guest-file');

        // A canvas is shown as its drawn picture only; while an agent's
        // picture waits to be drawn, a line says so instead of a blank.
        if (file.canvas && file.pending) {
            var waiting = el('div', 'pg-guest-canvas-wait');
            waiting.appendChild(icon('pg-design-canvas'));
            var words = el('div', 'pg-guest-canvas-wait-text');
            words.appendChild(el('b', '', file.name));
            words.appendChild(el('span', '', t('preview_not_ready')));
            waiting.appendChild(words);
            box.appendChild(waiting);

            return box;
        }

        if (file.kind === 'image') {
            var link = el('a', 'pg-guest-image');
            link.href = file.url;
            link.target = '_blank';
            link.rel = 'noopener';

            var picture = el('img');
            picture.src = file.url;
            picture.alt = file.name;
            picture.loading = 'lazy';
            picture.addEventListener('load', function () {
                if (nearEnd()) {
                    log.scrollTop = log.scrollHeight;
                }
            });
            link.appendChild(picture);
            box.appendChild(link);

            return box;
        }

        if ((file.kind === 'video') || (file.kind === 'audio')) {
            var player = el(file.kind);
            player.src = file.url;
            player.controls = true;
            player.preload = 'metadata';
            box.appendChild(player);
        }

        var download = el('a', 'pg-guest-download');
        download.href = file.url;
        download.target = '_blank';
        download.rel = 'noopener';
        download.appendChild(icon(file.kind === 'pdf' ? 'bi-file-earmark-pdf' : 'bi-file-earmark-arrow-down'));
        download.appendChild(el('span', '', file.name));
        download.title = t('download');
        box.appendChild(download);

        return box;
    }

    // A poll staff opened in the room: the guest votes like anybody in it.
    // An agent's is read only, and so is one taken back. Choosing the
    // "Other" row asks for the guest's own words, sent with Send: the vote
    // is refused without them.
    function drawPoll(poll) {
        var box = el('div', 'pg-guest-poll');
        var total = poll.options.reduce(function (sum, option) { return sum + option.count; }, 0);
        var chosen = {};
        var other = null;
        var otherText = '';
        // An agent's poll asks the team: the guest reads it.
        var open = !poll.closed && !poll.withdrawn && !state.readOnly && !poll.readonly;

        poll.options.forEach(function (option) {
            chosen[option.id] = option.mine;

            if (option.other) {
                other = option;
                otherText = option.my_text || '';
            }
        });

        var list = el('div', 'pg-guest-poll-options');
        var words = el('div', 'pg-guest-poll-other');
        var field = el('textarea', 'pg-input pg-guest-words');
        var send = el('button', 'pg-button pg-button-quiet', t('send'));
        var shown = null;

        field.rows = 1;
        field.maxLength = 255;
        field.setAttribute('enterkeyhint', touchScreen() ? 'enter' : 'send');
        field.placeholder = t('poll_other');
        field.setAttribute('aria-label', t('poll_other'));
        field.value = otherText;
        send.type = 'button';
        words.appendChild(field);
        words.appendChild(send);

        function showWords() {
            words.hidden = !(other && chosen[other.id]);

            if (shown) {
                shown.hidden = words.hidden;
            }
        }

        // The "Other" row goes only with words; without them the field asks.
        function submit() {
            var text = field.value.trim();

            if (other && chosen[other.id] && text === '') {
                showWords();
                field.focus();

                return;
            }

            vote(poll.id, chosen, (other && chosen[other.id]) ? text : '', poll.anonymous);
        }

        send.addEventListener('click', submit);
        field.addEventListener('keydown', function (event) {
            if (enterSends(event, touchScreen())) {
                event.preventDefault();

                if (!event.repeat) {
                    submit();
                }
            }
        });
        field.addEventListener('input', function () { answering[poll.id] = true; });
        growWords(field);

        poll.options.forEach(function (option) {
            var row = el(open ? 'label' : 'div', 'pg-guest-poll-option' + (option.leading && total ? ' leading' : ''));
            var share = total ? Math.round(option.count * 100 / total) : 0;

            if (open) {
                var pick = el('input', poll.multiple ? 'check' : 'radio');
                pick.type = poll.multiple ? 'checkbox' : 'radio';
                pick.name = 'poll-' + poll.id;
                pick.checked = option.mine;
                pick.addEventListener('change', function () {
                    if (!poll.multiple) {
                        Object.keys(chosen).forEach(function (key) { chosen[key] = false; });
                    }

                    chosen[option.id] = pick.checked;
                    showWords();

                    // Ticking "Other" waits for the words and Send.
                    if (option.other && pick.checked) {
                        answering[poll.id] = true;
                        field.focus();

                        return;
                    }

                    submit();
                });
                row.appendChild(pick);
            }

            var text = el('span', 'pg-guest-poll-label', option.label);

            // An anonymous poll's words, nobody's name with them.
            (option.words || []).forEach(function (line) {
                text.appendChild(el('span', 'pg-guest-poll-word', line));
            });
            row.appendChild(text);
            row.appendChild(el('span', 'pg-guest-poll-count', option.count + (total ? ' · %' + share : '')));

            var bar = el('span', 'pg-guest-poll-bar');
            bar.style.width = share + '%';
            row.appendChild(bar);

            if (option.voters && option.voters.length) {
                row.title = option.voters.join(', ');
            }

            list.appendChild(row);
        });

        box.appendChild(list);

        if (open && other) {
            showWords();
            box.appendChild(words);

            if (poll.anonymous) {
                shown = el('div', 'pg-guest-poll-shown', t('poll_other_shown'));
                shown.id = 'pg-guest-poll-shown-' + poll.id;
                field.setAttribute('aria-describedby', shown.id);
                shown.hidden = words.hidden;
                box.appendChild(shown);
            }
        }

        var foot = [poll.agents_voted ? t('poll_voters_all', poll.voters) : ((poll.voters === 1) ? t('poll_voters_one') : t('poll_voters', poll.voters))];

        if (poll.withdrawn) {
            foot.push(t(poll.question ? 'question_taken_back' : 'poll_taken_back'));
        } else if (poll.closed) {
            foot.push(t('poll_closed'));
        } else {
            if (poll.multiple) {
                foot.push(t('poll_multiple'));
            }

            if (poll.closes) {
                foot.push(t('poll_closes', poll.closes));
            }
        }

        box.appendChild(el('div', 'pg-guest-poll-foot', foot.join(' · ')));

        return box;
    }

    // told: the words field stood over the sentence that says they are shown.
    function vote(pollId, chosen, otherText, told) {
        var ids = Object.keys(chosen).filter(function (key) { return chosen[key]; }).map(Number);

        post('vote', { poll_id: pollId, option_ids: ids, other_text: otherText || '', other_shown: told ? 1 : 0 }).then(function (data) {
            if (data && data.status === 'ok') {
                state.signature = '';
                delete answering[pollId];
            }

            apply(data);
        }).catch(function () { toast(t('error')); });
    }

    // An approval request staff made in the room, to read: the guest is
    // never one of the people asked.
    function drawApproval(approval) {
        var box = el('div', 'pg-guest-task' + (approval.open ? '' : ' done'));
        box.appendChild(icon(approval.open ? 'bi-patch-question' : 'bi-patch-check'));

        var text = el('div', 'pg-guest-task-text');
        text.appendChild(el('b', '', approval.title));
        text.appendChild(el('span', '', [t('approval'), approval.state].concat((approval.people || []).map(function (person) {
            return person.name + (person.decision === 'approved' ? ' ✓' : (person.decision === 'rejected' ? ' ✗' : ''));
        }).join(', ')).filter(Boolean).join(' · ')));
        box.appendChild(text);

        return box;
    }

    // A task staff made in the room, to read.
    // An agent's live page: its card, and on Open the guarded frame from
    // the guest's own address, sandboxed as in the panel. The frame is
    // made on Open and removed on Close, so the page runs only when asked.
    var PAGE_MIN = 120;
    var PAGE_MAX = 640;
    var pages = {};

    function pageFull(entry) {
        return document.fullscreenElement === entry.box;
    }

    // The page is told its frame's size; nothing else goes in.
    function pageSize(entry) {
        if (entry.frame.contentWindow) {
            entry.frame.contentWindow.postMessage({ pg: 'guarded-frame', width: entry.frame.clientWidth, height: entry.frame.clientHeight }, '*');
        }
    }

    function closePage(id) {
        var entry = pages[id];

        if (!entry) {
            return;
        }

        if (pageFull(entry) && document.exitFullscreen) {
            document.exitFullscreen().catch(function () { /* already left */ });
        }

        // Taking the frame out of the document stops the page's script.
        entry.frame.remove();
        entry.box.hidden = true;
        entry.button.textContent = t('page_open');
        entry.button.setAttribute('aria-expanded', 'false');
        delete pages[id];
    }

    function openPage(message, row, box, button) {
        var frame = el('iframe', 'pg-guest-page-frame');
        frame.setAttribute('sandbox', message.page.sandbox);
        frame.setAttribute('referrerpolicy', 'no-referrer');
        frame.title = message.page.name;
        frame.style.height = PAGE_MIN + 'px';
        frame.src = message.page.frame;

        var entry = { frame: frame, box: box, row: row, button: button };
        frame.addEventListener('load', function () { pageSize(entry); });
        pages[message.id] = entry;
        box.appendChild(frame);
        box.hidden = false;
        button.textContent = t('page_close');
        button.setAttribute('aria-expanded', 'true');

        return entry;
    }

    // Only what a frame of a card posts is taken, and only its height; the
    // page itself may post to this window too, and that is dropped.
    window.addEventListener('message', function (event) {
        var data = event.data;
        var entry = null;

        Object.keys(pages).forEach(function (id) {
            if (pages[id].frame.contentWindow === event.source) {
                entry = pages[id];
            }
        });

        if (!entry || !data || (typeof data !== 'object') || (data.pg !== 'guarded-frame')) {
            return;
        }

        var height = (typeof data.height === 'number') && isFinite(data.height) ? Math.round(data.height) : -1;

        if ((height >= 0) && !pageFull(entry)) {
            entry.frame.style.height = Math.max(PAGE_MIN, Math.min(PAGE_MAX, height)) + 'px';
            pageSize(entry);
        }
    });

    window.addEventListener('resize', function () {
        Object.keys(pages).forEach(function (id) { pageSize(pages[id]); });
    });

    document.addEventListener('fullscreenchange', function () {
        Object.keys(pages).forEach(function (id) {
            var entry = pages[id];
            var full = pageFull(entry);

            entry.box.classList.toggle('pg-guest-page-full', full);
            entry.frame.style.height = full ? '' : PAGE_MIN + 'px';
            pageSize(entry);
        });
    });

    function drawPage(message) {
        var page = message.page;
        var card = el('div', 'pg-guest-page');
        var head = el('div', 'pg-guest-page-head');
        head.appendChild(icon('bi-window'));

        var words = el('div', 'pg-guest-page-text');
        words.appendChild(el('b', '', page.name));
        head.appendChild(words);
        card.appendChild(head);

        // A page a person made with a connected application: its name alone.
        if (!page.frame) {
            words.appendChild(el('span', '', t('page_team')));

            return card;
        }

        // The agent's line sits outside the frame, in the card and in Full
        // screen: nothing in the page can cover it.
        var box = el('div', 'pg-guest-page-box');
        box.hidden = true;
        box.appendChild(el('div', 'pg-guest-page-by', t('page_by', page.by)));
        words.appendChild(el('span', '', t('page_by', page.by)));

        var tools = el('div', 'pg-guest-page-tools');
        var openButton = el('button', 'btn btn-outline theme-secondary btn-sm', t('page_open'));
        openButton.type = 'button';
        openButton.setAttribute('aria-expanded', 'false');

        var fullButton = el('button', 'btn btn-outline theme-secondary btn-sm', t('page_full_screen'));
        fullButton.type = 'button';
        fullButton.hidden = !(box.requestFullscreen && document.fullscreenEnabled);

        openButton.addEventListener('click', function () {
            if (pages[message.id]) {
                closePage(message.id);
                return;
            }

            openPage(message, card.closest('.pg-guest-msg'), box, openButton);
        });

        fullButton.addEventListener('click', function () {
            if (!pages[message.id]) {
                openPage(message, card.closest('.pg-guest-msg'), box, openButton);
            }

            box.requestFullscreen().catch(function () { /* the browser said no */ });
        });

        tools.appendChild(openButton);
        tools.appendChild(fullButton);
        card.appendChild(tools);
        card.appendChild(box);

        return card;
    }

    function drawTask(task) {
        var box = el('div', 'pg-guest-task' + (task.open ? '' : ' done'));
        box.appendChild(icon(task.open ? 'bi-check2-square' : 'bi-check2-circle'));

        var text = el('div', 'pg-guest-task-text');
        text.appendChild(el('b', '', task.title));
        text.appendChild(el('span', '', [t('task'), task.status, task.due].filter(Boolean).join(' · ')));
        box.appendChild(text);

        return box;
    }

    function openPicker(anchor, messageId) {
        closePicker();

        var picker = el('div', 'pg-guest-picker');
        picker.setAttribute('role', 'menu');

        (CONF.emoji || []).forEach(function (emoji) {
            var choice = el('button', '', emoji);
            choice.type = 'button';
            choice.setAttribute('role', 'menuitem');
            choice.addEventListener('click', function () {
                closePicker();
                react(messageId, emoji);
            });
            picker.appendChild(choice);
        });

        anchor.parentNode.appendChild(picker);
        state.picker = picker;

        var first = picker.querySelector('button');

        if (first) {
            first.focus();
        }
    }

    function closePicker() {
        if (state.picker) {
            state.picker.remove();
            state.picker = null;
        }
    }

    document.addEventListener('click', function (event) {
        if (state.picker && !state.picker.contains(event.target)) {
            closePicker();
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            closePicker();

            if (state.replyTo) {
                endReply();
            }
        }
    });

    function startReply(message) {
        state.replyTo = message;
        replyBar.textContent = '';

        var what = el('div', 'pg-guest-reply-text');
        what.appendChild(el('b', '', message.mine ? t('you') : message.name));
        what.appendChild(el('span', '', (message.html ? tempText(message.html) : '').slice(0, 120)));
        replyBar.appendChild(icon('bi-reply'));
        replyBar.appendChild(what);

        var cancel = el('button', 'btn btn-sm btn-link');
        cancel.type = 'button';
        cancel.setAttribute('aria-label', t('cancel'));
        cancel.appendChild(icon('bi-x-lg'));
        cancel.addEventListener('click', endReply);
        replyBar.appendChild(cancel);

        replyBar.classList.remove('d-none');
        text.focus();
    }

    function endReply() {
        state.replyTo = null;
        replyBar.classList.add('d-none');
        replyBar.textContent = '';
    }

    function tempText(html) {
        var box = document.createElement('div');
        box.innerHTML = html;
        return (box.textContent || '').replace(/\s+/g, ' ').trim();
    }

    // ── Talking to the server ────────────────────────────────────────────

    function apply(data) {
        if (!data) {
            return;
        }

        if (data.status === 'ok') {
            var readOnly = !!data.read_only;

            state.csrf = data.csrf || state.csrf;
            drawHead(data);

            // Shared to read only: no writing box; the messages are drawn
            // again without their buttons when that changes.
            if (readOnly !== !!state.readOnly) {
                state.readOnly = readOnly;
                data.same = false;
                state.signature = '';
            }

            foot.classList.toggle('d-none', readOnly);
            drawCall(data);

            if (!data.same && data.messages) {
                state.signature = data.signature;
                takeMessages(data);
            }

            return;
        }

        if ((data.status === 'ended') || (data.status === 'refused')) {
            close(data.message);
            return;
        }

        if (data.status === 'none') {
            close(t('no_link'));
            return;
        }

        // Another guest's link in a browser already in a room: the person
        // chooses; nothing is spent until they open it.
        if (data.status === 'ask') {
            ask(data.message);
            return;
        }

        toast(data.message || t('error'));
    }

    function schedule() {
        clearTimeout(state.timer);

        if (state.closed) {
            return;
        }

        var wait = (document.visibilityState === 'hidden') ? 15000 : 4000;

        // Lost connection: asked again later and later, up to a minute.
        if (state.failures > 0) {
            wait = Math.min(60000, wait * Math.pow(2, state.failures));
        }

        state.timer = setTimeout(poll, wait);
    }

    function poll() {
        post('state', { signature: state.signature }).then(function (data) {
            state.failures = 0;
            document.body.classList.remove('pg-guest-offline');
            apply(data);
            drawLeft();
            schedule();
        }).catch(function () {
            state.failures += 1;
            document.body.classList.add('pg-guest-offline');
            toast(t('offline'));
            schedule();
        });
    }

    document.addEventListener('visibilitychange', function () {
        if ((document.visibilityState === 'visible') && !state.closed && state.csrf) {
            poll();
        }
    });

    var sendKeys = window.PGWsSendKey.keeper();

    // What stays in the box once a message is sent: what was written after
    // it while it was on its way. Pure.
    function wordsLeft(now, sent) {
        return (now.indexOf(sent) === 0) ? now.slice(sent.length).trim() : now;
    }

    function send() {
        var written = text.value;
        var words = written.trim();

        if (!words || state.sending) {
            return;
        }

        var parent = state.replyTo ? state.replyTo.id : 0;

        state.sending = true;
        sendButton.disabled = true;

        // A message whose answer is lost is sent again as the same one.
        sendKeys.send(parent + ' ' + words, function (key) {
            return post('send', { text: words, parent_id: parent, send_key: key });
        }).then(function (data) {
            state.sending = false;
            sendButton.disabled = false;

            if (data && data.status === 'ok') {
                text.value = wordsLeft(text.value, written);
                grow();

                // An answer to another line, begun meanwhile, goes on.
                if ((state.replyTo ? state.replyTo.id : 0) === parent) {
                    endReply();
                }

                state.signature = '';
                apply(data);
                log.scrollTop = log.scrollHeight;
                text.focus();
                schedule();
                return;
            }

            apply(data);
        }).catch(function () {
            state.sending = false;
            sendButton.disabled = false;
            toast(t('error'));
        });
    }

    function react(messageId, emoji) {
        post('react', { message_id: messageId, emoji: emoji }).then(function (data) {
            if (data && data.status === 'ok') {
                state.signature = '';
            }

            apply(data);
        }).catch(function () { toast(t('error')); });
    }

    // ── The composer ─────────────────────────────────────────────────────

    function grow() {
        text.style.height = 'auto';
        text.style.height = Math.min(text.scrollHeight, 180) + 'px';
    }

    function touchScreen() {
        return !!(window.matchMedia && window.matchMedia('(pointer: coarse)').matches);
    }

    // Whether a key sends, in the message box and in a poll's "Other" field:
    // Enter without Shift, not on a touch screen, where the button sends.
    // Safari marks the Enter that ends a word of an input method by its
    // keyCode alone. Pure.
    function enterSends(event, touch) {
        return (event.key === 'Enter') && !event.shiftKey && !event.isComposing && (event.keyCode !== 229) && !touch;
    }

    // A browser that sizes no field by its content is told the height of the
    // "Other" field; the stylesheet stops it at four lines.
    function growWords(field) {
        var width = 0;

        if (!window.ResizeObserver || (window.CSS && CSS.supports && CSS.supports('field-sizing', 'content'))) {
            return;
        }

        function fit() {
            field.style.height = 'auto';
            field.style.height = (field.scrollHeight + field.offsetHeight - field.clientHeight) + 'px';
        }

        field.addEventListener('input', fit);
        new ResizeObserver(function () {
            if (field.offsetWidth !== width) {
                width = field.offsetWidth;
                fit();
            }
        }).observe(field);
    }

    text.addEventListener('input', grow);
    text.addEventListener('keydown', function (event) {
        if (enterSends(event, touchScreen())) {
            event.preventDefault();
            send();
        }
    });
    sendButton.addEventListener('click', send);

    // Bold, italics, strike-through: the marks around what is selected, or
    // an empty pair to write into.
    Array.prototype.forEach.call(document.querySelectorAll('[data-wrap]'), function (tool) {
        tool.addEventListener('click', function () {
            var mark = tool.getAttribute('data-wrap');
            var start = text.selectionStart;
            var end = text.selectionEnd;
            var value = text.value;
            var chosen = value.slice(start, end);

            text.value = value.slice(0, start) + mark + chosen + mark + value.slice(end);
            text.focus();
            text.setSelectionRange(start + mark.length, start + mark.length + chosen.length);
            grow();
        });
    });

    // Files alone: words copied from a document bring a picture of
    // themselves along, and stay words.
    function carriesFiles(data) {
        var types = Array.prototype.slice.call((data && data.types) || []);

        return (types.indexOf('Files') !== -1) && (types.indexOf('text/plain') === -1);
    }

    // A guest adds no files. The browser would open a dropped one in place
    // of the conversation, and a pasted picture would vanish without a word.
    function refuseFiles(event) {
        if (!carriesFiles(event.dataTransfer || event.clipboardData)) {
            return;
        }

        event.preventDefault();

        if (event.type !== 'dragover') {
            toast(t('no_files'));
        }
    }

    ['dragover', 'drop', 'paste'].forEach(function (type) {
        document.addEventListener(type, refuseFiles);
    });

    if (touchScreen()) {
        text.setAttribute('enterkeyhint', 'enter');
    } else {
        text.title = t('hint');
    }

    // ── Coming in ────────────────────────────────────────────────────────

    var found = /(?:^#|&)t=([A-Za-z0-9_-]{43})/.exec(window.location.hash || '');
    var token = found ? found[1] : '';

    // The token leaves the address at once: nothing after this carries it.
    if (window.location.hash && window.history && window.history.replaceState) {
        window.history.replaceState(null, '', window.location.pathname);
    }

    // Asks to come in: request makes the request, so one whose answer was
    // lost, or that was refused for the moment, can be made again. The page
    // is the only holder of the link by then.
    function enter(request) {
        request().then(function (data) {
            if (data && (data.status === 'error')) {
                askAgain(data.message || t('error'), function () { enter(request); });
                return;
            }

            apply(data);

            if (data && data.status === 'ok') {
                log.scrollTop = log.scrollHeight;
                schedule();

                if (!touchScreen()) {
                    text.focus();
                }
            }
        }).catch(function () {
            askAgain(t('error'), function () { enter(request); });
        });
    }

    // The line of a way in that did not open this time, with its button.
    function askAgain(message, press) {
        note(message, 'again');

        var actions = el('div', 'pg-guest-note-actions');
        var again = button('pg-button pg-button-fill', t('try_again'));

        actions.appendChild(again);
        log.querySelector('.pg-guest-note').appendChild(actions);

        again.addEventListener('click', function () {
            again.disabled = true;
            press();
        });

        again.focus();
    }

    // The question, where a refused link's line stands: open the new link
    // (the room this browser is in is left), or go on in that room and keep
    // the new link unspent for later or another browser.
    function ask(message) {
        note(message, 'ask');

        var actions = el('div', 'pg-guest-note-actions');
        var open = button('pg-button pg-button-fill', t('switch_open'));
        var stay = button('pg-button pg-button-quiet', t('switch_stay'));

        actions.appendChild(open);
        actions.appendChild(stay);
        log.querySelector('.pg-guest-note').appendChild(actions);

        open.addEventListener('click', function () {
            open.disabled = true;
            stay.disabled = true;
            enter(function () { return post('claim', { token: token, switch: 1 }); });
        });

        stay.addEventListener('click', function () {
            open.disabled = true;
            stay.disabled = true;
            enter(function () { return post('hello'); });
        });

        open.focus();
    }

    enter(function () { return token ? post('claim', { token: token }) : post('hello'); });
})();
