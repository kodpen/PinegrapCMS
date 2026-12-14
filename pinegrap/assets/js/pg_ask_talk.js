/**
 * Pinegrap - Enterprise Website Platform
 *
 * Asking an assistant from the panel: the chat box that talks with an
 * assistant in a Workspace channel, its pure helpers and the browser store
 * that keeps a talk's ids. The dashboard's Assistant card draws it
 * (assets/js/pg_dash_cards_assistant.js); the data and every text in it come
 * from includes/fn/panel_ask.php, translated on the server. It needs no
 * dashboard: it builds its own elements.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    "use strict";

    function el(tag, className, text) {
        var node = document.createElement(tag);
        if (className) {
            node.className = className;
        }
        if ((text !== undefined) && (text !== null)) {
            node.textContent = String(text);
        }
        return node;
    }

    // Giving a job, or a chat line, posts through the Workspace's own send
    // action; asking an assistant to start is a call of its own. Every call
    // checks the person again.
    function send(request) {
        request.token = (typeof software_token !== "undefined") ? software_token : "";

        return $.ajax({
            contentType: "application/json",
            url: "api.php",
            data: JSON.stringify(request),
            type: "POST",
            dataType: "json"
        });
    }

    function messageUrl(channelId, messageId) {
        return "workspace.php?channel=" + channelId + "&message=" + messageId;
    }

    // A labelled field and the gradient send button, with a status line read
    // out when it changes; the job box and the chat box share it. With look
    // set, the field and the button are the panel look's own (the top bar's
    // drawer) instead of the dashboard card's.
    function box(part, inputId, className, look) {
        var form = el("form", "pg-dash-ai-job" + (className ? " " + className : ""));
        var label = el("label", "visually-hidden", part.label);
        label.htmlFor = inputId;

        var input = el("input", (look ? "pg-input" : "form-control") + " pg-dash-ai-input");
        input.type = "text";
        input.id = inputId;
        input.maxLength = part.max;
        input.placeholder = part.placeholder;
        input.autocomplete = "off";

        var button = el("button", (look ? "pg-icon-button pg-icon-button-fill" : "btn btn-solid theme-primary") + " pg-dash-ai-send");
        button.type = "submit";
        button.setAttribute("aria-label", part.send);
        if (look) {
            button.title = part.send;
        }
        var arrow = el("i", "bi bi-arrow-right");
        arrow.setAttribute("aria-hidden", "true");
        button.appendChild(arrow);

        form.appendChild(label);
        form.appendChild(input);
        form.appendChild(button);

        var status = el("p", "pg-dash-card-note pg-dash-ai-status", part.note);
        status.setAttribute("role", "status");
        status.setAttribute("aria-live", "polite");

        function say(text, tone, url) {
            status.textContent = text;
            status.setAttribute("data-tone", tone || "");
            if (url) {
                status.appendChild(document.createTextNode(" "));
                var open = el("a", "", part.open);
                open.href = url;
                status.appendChild(open);
            }
        }

        // Enter submits the form; an empty field or a send under way does
        // nothing.
        function onSend(handler) {
            form.addEventListener("submit", function (event) {
                event.preventDefault();
                var text = input.value.trim();

                if (!text || button.disabled) {
                    return;
                }

                button.disabled = true;
                handler(text, function () {
                    button.disabled = false;
                });
            });
        }

        return {form: form, input: input, status: status, say: say, onSend: onSend};
    }

    // A message's text without its markup: the Workspace drew it, and a
    // parsed document runs nothing and loads nothing.
    function plain(html) {
        if (!html || !window.DOMParser) {
            return "";
        }

        return (new DOMParser().parseFromString(html, "text/html").body.textContent || "").replace(/\s+/g, " ").trim();
    }

    // The chat polls the channel for answers this long after the last line
    // sent, this often.
    var CHAT_WAIT = 10 * 60 * 1000;
    var CHAT_EVERY = 8000;

    // A talk is kept this long after its last line, and a reload shows its
    // last lines; the browser holds no more ids than this of it.
    var CHAT_KEEP = 24 * 60 * 60 * 1000;
    var CHAT_LINES = 5;
    var CHAT_IDS = 100;

    function positive(value) {
        return (typeof value === "number") && (value > 0) && (Math.floor(value) === value);
    }

    // A record a talk was last about, as "kind:id" (the drawer's chip).
    var SUBJECT = /^[a-z_]{1,32}:[1-9][0-9]{0,9}$/;
    // The hash of the list or report line a talk last carried.
    var VIEW = /^[0-9a-f]{8}$/;

    // A short hash of a screen's line (32-bit FNV-1a, eight hex digits): the
    // kept talk remembers which line it carried without keeping its words.
    // Pure.
    function talkHash(text) {
        var hash = 0x811c9dc5;
        text = String(text || "");

        for (var i = 0; i < text.length; i++) {
            hash ^= text.charCodeAt(i);
            hash = Math.imul(hash, 0x01000193) >>> 0;
        }

        return ("0000000" + hash.toString(16)).slice(-8);
    }

    // What the browser keeps of a talk: the assistant, its channel and the
    // chain's ids and times, never a message's text; the record it was last
    // about only when there is one (kind and id, no label), and the hash of
    // the list or report line it last carried. Pure.
    function talkPack(talk) {
        var kept = {
            key: talk.key,
            channel_id: talk.channel_id,
            root: talk.root,
            ids: talk.ids.slice(-CHAT_IDS),
            at: talk.at,
            sent: talk.sent,
            ai: !!talk.ai,
            agent: !!talk.agent
        };

        if (talk.subject && SUBJECT.test(talk.subject)) {
            kept.subject = talk.subject;
        }

        if (talk.view && VIEW.test(talk.view)) {
            kept.view = talk.view;
        }

        return kept;
    }

    // A kept talk back with the index of its assistant among the options, or
    // null: unreadable, a day past its last line, or its assistant no longer
    // askable in that channel. Pure.
    function talkUnpack(kept, now, options) {
        if (!kept || (typeof kept !== "object") || !positive(kept.channel_id) || !positive(kept.root)
            || !Array.isArray(kept.ids) || !positive(kept.at) || (now - kept.at > CHAT_KEEP)) {
            return null;
        }

        var index = -1;
        (options || []).forEach(function (option, at) {
            if ((index < 0) && (option.key === kept.key) && (option.channel_id === kept.channel_id)) {
                index = at;
            }
        });

        if (index < 0) {
            return null;
        }

        var ids = kept.ids.filter(positive).slice(-CHAT_IDS);

        if (ids.indexOf(kept.root) < 0) {
            ids.unshift(kept.root);
        }

        return {
            index: index,
            talk: {
                key: kept.key,
                channel_id: kept.channel_id,
                root: kept.root,
                ids: ids,
                last: kept.root - 1,
                at: kept.at,
                sent: positive(kept.sent) ? kept.sent : 0,
                ai: !!kept.ai,
                agent: !!kept.agent,
                subject: ((typeof kept.subject === "string") && SUBJECT.test(kept.subject)) ? kept.subject : "",
                view: ((typeof kept.view === "string") && VIEW.test(kept.view)) ? kept.view : ""
            }
        };
    }

    // The chain's messages among a channel's (oldest first): the person's
    // own lines of it, and every other message answering one of the chain's,
    // which joins it. A deleted one shows nothing. Pure.
    function talkChain(rows, ids) {
        var known = ids.slice();
        var chain = [];

        (rows || []).forEach(function (message) {
            if (!message || message.deleted) {
                return;
            }

            var member = known.indexOf(message.id) >= 0;

            if (!member && (message.mine || (known.indexOf(message.parent_id) < 0))) {
                return;
            }

            if (!member) {
                known.push(message.id);
            }
            chain.push(message);
        });

        return {messages: chain, ids: known};
    }

    // The person's own line as they wrote it: the tag that asked the
    // assistant comes off, the record's tag the drawer put after it, and the
    // screen's line in brackets at its end when it is this screen's (tail).
    // Pure.
    function talkOwnText(raw, prefix, tail) {
        raw = String(raw || "");

        if (prefix && (raw.indexOf(prefix) === 0)) {
            raw = raw.slice(prefix.length).replace(/^\s*<#[a-z_]{1,32}:[0-9]{1,10}>/, "");

            var end = tail ? " (" + tail + ")" : "";

            if (end && (raw.length > end.length) && (raw.slice(-end.length) === end)) {
                raw = raw.slice(0, -end.length);
            }
        }

        return raw.replace(/\s+/g, " ").trim();
    }

    // The drawer's sentence before the first question (data.notice, from
    // pg_panel_ask_notice()) shows while the browser does not keep it seen
    // (kept: what its key holds). Pure.
    function noticeDue(notice, kept) {
        return !!notice && (typeof notice.store === "string") && (notice.store !== "")
            && Array.isArray(notice.lines) && (notice.lines.length > 0) && !kept;
    }

    // The browser storage may be missing or refuse a write (a private
    // window, a full quota): the chat then lives as long as the page.
    function storeRead(key) {
        try {
            return key ? JSON.parse(window.localStorage.getItem(key) || "null") : null;
        } catch (e) {
            return null;
        }
    }

    function storeWrite(key, value) {
        try {
            if (!key) {
                return;
            }
            if (value) {
                window.localStorage.setItem(key, JSON.stringify(value));
            } else {
                window.localStorage.removeItem(key);
            }
        } catch (e) {
            // Nothing kept; the talk goes on in the page.
        }
    }

    // The chat box drawn into body: a reply chain in the chosen assistant's
    // channel (data.chat, from pg_dashboard_v2_ai_chat()). The
    // first line is a new message, the next ones answer it; every message
    // answering one of the chain's joins it and shows here. "Ask about it"
    // on the digest (hub.about) starts a chain under the digest's message,
    // asking its writer in its channel.
    //
    // opts, for a box drawn outside the card (the top bar's drawer): id, the
    // prefix of the box's ids (two boxes on the dashboard); head, where "New
    // chat" goes instead of the box's own title row; foot, where the field
    // and its note go; lines, how many kept lines a reload shows; look, the
    // panel look's field and buttons. data.about (the drawer's, from
    // pg_panel_ask_about()) is the record the screen named: a chip above
    // the field shows it, and the next line carries its tag once. data.view
    // (pg_panel_ask_view_about(), with the button's line) is the list or
    // report the screen shows: the chip and the line under it, and the next
    // line ends with that line in brackets. data.notice (the drawer's) is
    // the sentence shown once above the field before the first question in
    // this browser; "Got it", or sending a line, keeps it seen under its own
    // key, which "New chat" leaves alone. Returns
    // pause() and resume(), or null when no talk is drawn: paused, nothing
    // is polled; resumed, the kept talk is read again.
    function mount(body, data, hub, opts) {
        var part = data.chat;
        var digestAsk = (data.digest && data.digest.ask) ? data.digest.ask : null;
        opts = opts || {};
        var ids = opts.id || "pg_dash_ai_chat";
        var lines = opts.lines || CHAT_LINES;

        if (!part) {
            return null;
        }

        if (!(part.options || []).length) {
            body.appendChild(el("p", "pg-dash-card-note", part.none));
            return null;
        }

        var section = el("section", "pg-dash-ai-talk");
        var fresh = el("button", opts.look ? "pg-button pg-button-quiet pg-button-sm pg-dash-ai-new" : "btn btn-link btn-sm pg-dash-ai-new", part["new"] || "");
        fresh.type = "button";
        fresh.hidden = true;

        if (opts.head) {
            opts.head.appendChild(fresh);
        } else {
            section.setAttribute("aria-labelledby", ids + "_title");
            var head = el("div", "pg-dash-ai-talk-head");
            var title = el("h3", "pg-dash-rows-title", part.title);
            title.id = ids + "_title";
            head.appendChild(title);
            head.appendChild(fresh);
            section.appendChild(head);
        }

        var picker = null;

        if (part.options.length > 1) {
            var row = el("div", "pg-dash-ai-pick");
            var pickLabel = el("label", (opts.look ? "pg-field-label" : "form-label") + " pg-dash-ai-pick-label", part.pick);
            pickLabel.htmlFor = ids + "_to";
            picker = el("select", (opts.look ? "pg-input pg-input-sm" : "form-control form-control-sm") + " pg-dash-ai-pick-select");
            picker.id = ids + "_to";
            part.options.forEach(function (option, index) {
                var item = el("option", "", option.name + " · #" + option.channel);
                item.value = String(index);
                picker.appendChild(item);
            });
            row.appendChild(pickLabel);
            row.appendChild(picker);
            section.appendChild(row);
        }

        var log = el("ol", "pg-dash-ai-log");
        log.setAttribute("role", "log");
        log.setAttribute("aria-live", "polite");
        log.hidden = true;
        section.appendChild(log);

        var first = part.options[0];
        var ui = box({label: part.label, max: first.max, placeholder: part.placeholder, send: part.send, note: first.note, open: part.open}, ids, "pg-dash-ai-chat-form", opts.look);
        var foot = opts.foot || section;

        // What goes where, said once before the first question: the
        // channel of the assistant picked is named.
        var notice = (opts.foot && noticeDue(data.notice, storeRead(data.notice && data.notice.store))) ? data.notice : null;
        var noticeBox = null;
        var noticeText = null;

        if (notice) {
            noticeBox = el("div", "pg-result pg-ask-notice");
            noticeBox.setAttribute("role", "note");
            var tile = el("span", "pg-icon-tile pg-tone-gray");
            tile.setAttribute("aria-hidden", "true");
            tile.appendChild(el("i", "bi bi-info-lg"));
            noticeText = el("span", "pg-result-line pg-ask-notice-text", notice.lines[0]);
            var seen = el("button", "pg-button pg-button-quiet pg-button-sm pg-ask-notice-ok", notice.ok);
            seen.type = "button";
            noticeBox.appendChild(tile);
            noticeBox.appendChild(noticeText);
            noticeBox.appendChild(seen);
            foot.appendChild(noticeBox);
            seen.addEventListener("click", function () {
                noticeSeen();
                ui.input.focus();
            });
        }

        // The sentence names the channel of the assistant picked.
        function noticeName() {
            if (noticeBox && picker) {
                noticeText.textContent = notice.lines[parseInt(picker.value, 10) || 0] || notice.lines[0];
            }
        }

        // Seen: kept in the browser, and the sentence goes.
        function noticeSeen() {
            if (!noticeBox) {
                return;
            }
            storeWrite(notice.store, 1);
            noticeBox.parentNode.removeChild(noticeBox);
            noticeBox = null;
        }

        // The record the screen named: its chip above the field, a quiet
        // line under the note. Only its tag ever goes with a line.
        var record = (data.about && data.about.tag && SUBJECT.test(data.about.kind + ":" + data.about.id)) ? data.about : null;
        // Or the list or report it shows: the chip, and under it the line
        // that goes in brackets after the person's words.
        var view = (!record && data.view && (typeof data.view.line === "string") && data.view.line && data.view.text) ? data.view : null;
        var subject = record || view;
        var subjectKey = record ? (record.kind + ":" + record.id) : (view ? talkHash(view.line) : "");
        // What a line carries while the chip shows, beside the words.
        var subjectCost = record ? record.tag.length + 1 : (view ? view.line.length + 3 : 0);
        var chip = null;
        var chipNote = null;
        var viewLine = null;
        // Taken off with its Remove button, until the screen is left.
        var removed = false;
        // The record the talk on show (or being read back) was last about,
        // and the hash of the screen's line it last carried.
        var lastSubject = "";
        var lastView = "";

        if (subject) {
            chip = el("div", "pg-ask-about");
            var pill = el("span", "pg-pill pg-tone-gray pg-ask-about-pill");
            pill.title = subject.text;
            if (subject.icon) {
                var mark = el("i", "bi " + subject.icon);
                mark.setAttribute("aria-hidden", "true");
                pill.appendChild(mark);
            }
            pill.appendChild(el("span", "pg-ask-about-text", subject.text));
            var drop = el("button", "pg-icon-button pg-icon-button-sm pg-ask-about-remove");
            drop.type = "button";
            drop.setAttribute("aria-label", subject.remove);
            drop.title = subject.remove;
            var cross = el("i", "bi bi-x-lg");
            cross.setAttribute("aria-hidden", "true");
            drop.appendChild(cross);
            chip.appendChild(pill);
            chip.appendChild(drop);
            chip.hidden = true;
            foot.appendChild(chip);
            if (record) {
                chipNote = el("p", "pg-text-meta pg-ask-about-note", record.note);
                chipNote.hidden = true;
            } else {
                viewLine = el("p", "pg-text-meta pg-ask-view-line", view.line);
                viewLine.hidden = true;
                foot.appendChild(viewLine);
            }
        }

        foot.appendChild(ui.form);
        foot.appendChild(ui.status);
        if (chipNote) {
            foot.appendChild(chipNote);
        }
        body.appendChild(section);

        // The conversation: its channel, the ids in it, the newest id read.
        var talk = null;
        var timer = 0;
        // False while the box is out of sight (a closed drawer): no polling.
        var live = true;
        // The digest's writer while the talk is about the digest.
        var about = null;

        function chosen() {
            return about || part.options[picker ? (parseInt(picker.value, 10) || 0) : 0];
        }

        // The chip shows while the screen's record is not the one the talk
        // was last about (or its line not the one the talk last carried) and
        // the person has not removed it.
        function subjectOn() {
            return !!subject && !removed && ((record ? lastSubject : lastView) !== subjectKey);
        }

        // The field's limit: the assistant's, less what the line carries
        // while the chip shows (the record's tag and a space, or the
        // screen's line in brackets).
        function fieldMax(option) {
            return Math.max(0, option.max - (subjectOn() ? subjectCost : 0));
        }

        function subjectDraw() {
            if (!subject) {
                return;
            }
            var on = subjectOn();
            chip.hidden = !on;
            (chipNote || viewLine).hidden = !on;
            ui.input.maxLength = fieldMax(chosen());
        }

        if (subject) {
            drop.addEventListener("click", function () {
                removed = true;
                subjectDraw();
                ui.input.focus();
            });
        }

        if (picker) {
            picker.addEventListener("change", function () {
                if (about) {
                    forget();
                }
                var option = chosen();
                ui.input.maxLength = fieldMax(option);
                ui.say(option.note, "");
                noticeName();
            });
        }

        function keep() {
            storeWrite(part.store, talk ? talkPack(talk) : null);
            fresh.hidden = !talk;
            lastSubject = talk ? (talk.subject || "") : "";
            lastView = talk ? (talk.view || "") : "";
            subjectDraw();
        }

        function line(who, text, mine, url) {
            var item = el("li", "pg-dash-ai-line");
            item.setAttribute("data-mine", mine ? "1" : "0");
            item.appendChild(el("span", "pg-dash-ai-line-who", who));
            item.appendChild(el("span", "pg-dash-ai-line-text", text));
            if (url) {
                var open = el("a", "pg-dash-ai-line-open", part.open);
                open.href = url;
                item.appendChild(open);
            }
            log.appendChild(item);
            log.hidden = false;
            // The newest line at the foot stays in sight.
            log.scrollTop = log.scrollHeight;
        }

        function poll() {
            timer = 0;

            if (!live) {
                return;
            }

            if (!talk || (Date.now() > talk.until)) {
                if (talk && talk.waiting) {
                    talk.waiting = false;
                    ui.say(part.late, "");
                }
                return;
            }

            var asked = talk;

            send({action: "ws_sync", channel_id: talk.channel_id, since_id: talk.last, panel: 1}).done(function (answer) {
                // "New chat" was pressed while the reading ran.
                if (talk !== asked) {
                    return;
                }

                var rows = (answer && answer.status === "success" && answer.data) ? (answer.data.messages || []) : [];

                rows.forEach(function (message) {
                    talk.last = Math.max(talk.last, message.id);

                    if (message.deleted || message.mine || (talk.ids.indexOf(message.parent_id) < 0) || (talk.ids.indexOf(message.id) >= 0)) {
                        return;
                    }

                    talk.ids.push(message.id);
                    var text = plain(message.html);

                    if (text) {
                        talk.waiting = false;
                        talk.at = Math.max(talk.at, (message.timestamp * 1000) || Date.now());
                        line((message.sender && message.sender.name) || "", text, false, messageUrl(talk.channel_id, message.id));
                    }
                });

                // The channel is no longer the person's to read.
                if (answer && answer.data && answer.data.gone) {
                    forget();
                    return;
                }
                keep();

                // Pinegrap AI, a model assistant and an MCP agent go on a step
                // at a time, carried on by a screen that waits for them.
                if (talk.ai) {
                    send({action: "ws_ai_kick"});
                }
                if (talk.agent) {
                    send({action: "ws_mcp_agent_kick"});
                }
            }).always(function () {
                if ((talk === asked) && !timer && live) {
                    timer = window.setTimeout(poll, CHAT_EVERY);
                }
            });
        }

        // The lines and the timer go; the kept ids stay.
        function clear() {
            talk = null;
            about = null;
            lastSubject = "";
            lastView = "";
            if (timer) {
                window.clearTimeout(timer);
                timer = 0;
            }
            while (log.firstChild) {
                log.removeChild(log.firstChild);
            }
            log.hidden = true;
        }

        // The box empties: no lines, no kept talk, no polling.
        function forget() {
            clear();
            keep();
        }

        // A new talk forgets the record too: the chip is back.
        fresh.addEventListener("click", function () {
            removed = false;
            forget();
            ui.say(chosen().note, "");
            ui.input.focus();
        });

        // A question about the digest: the next line answers its message.
        hub.about = function (ask) {
            forget();
            about = ask;
            talk = {key: ask.key, channel_id: ask.channel_id, root: ask.root, ids: [ask.root], last: ask.root, at: Date.now(), sent: 0, ai: ask.key === "ai", agent: false};
            ui.input.maxLength = fieldMax(ask);
            ui.say(ask.note, "");
            keep();
            ui.input.focus();
        };

        // After a reload: the kept talk's last lines, read again through the
        // Workspace, which shows only what the person may still read. A page
        // of the channel is 200 messages; a busy channel takes a few.
        function restore() {
            var options = part.options.concat(digestAsk ? [digestAsk] : []);
            var found = talkUnpack(storeRead(part.store), Date.now(), options);

            if (!found) {
                storeWrite(part.store, null);
                subjectDraw();
                return;
            }

            // While the talk is read back, the chip already follows what it
            // was last about; a talk that cannot be read forgets it.
            lastSubject = found.talk.subject;
            lastView = found.talk.view;
            function unread() {
                storeWrite(part.store, null);
                if (!talk) {
                    lastSubject = "";
                    lastView = "";
                    subjectDraw();
                }
            }

            var kept = found.talk;
            var option = options[found.index];
            // A talk about the digest: its message is not one of the lines.
            var aboutKept = (found.index === part.options.length) && (kept.root === digestAsk.root);

            if (found.index === part.options.length && !aboutKept) {
                unread();
                return;
            }
            var seen = [];
            var pages = 0;

            if (aboutKept) {
                ui.input.maxLength = fieldMax(option);
                ui.say(option.note, "");
            } else if (picker) {
                picker.value = String(found.index);
                noticeName();
                ui.input.maxLength = fieldMax(option);
                ui.say(option.note, "");
            }
            if (!aboutKept) {
                subjectDraw();
            }

            function show() {
                var chain = talkChain(seen, kept.ids);

                // A line sent before the reading came back began a talk of
                // its own.
                if (talk) {
                    return;
                }

                if (aboutKept) {
                    chain.messages = chain.messages.filter(function (message) {
                        return message.id !== kept.root;
                    });
                }

                if (!chain.messages.length) {
                    unread();
                    return;
                }

                kept.ids = chain.ids;
                talk = kept;
                about = aboutKept ? option : null;

                chain.messages.slice(-lines).forEach(function (message) {
                    var text = message.mine ? (talkOwnText(message.raw, option.prefix, view ? view.line : "") || plain(message.html)) : plain(message.html);

                    if (text) {
                        line(message.mine ? part.you : ((message.sender && message.sender.name) || ""), text, message.mine, message.mine ? "" : messageUrl(talk.channel_id, message.id));
                    }
                    talk.at = Math.max(talk.at, (message.timestamp || 0) * 1000);
                });

                // The person's line still waits for its answer: polling goes
                // on to the end of its ten minutes.
                var tail = chain.messages[chain.messages.length - 1];

                if (tail.mine && talk.sent && (Date.now() < talk.sent + CHAT_WAIT)) {
                    talk.until = talk.sent + CHAT_WAIT;
                    talk.waiting = true;
                    ui.say(option.sent + " " + part.wait, "good", messageUrl(talk.channel_id, tail.id));
                    if (!timer && live) {
                        timer = window.setTimeout(poll, CHAT_EVERY);
                    }
                }
                keep();
            }

            function read(since) {
                send({action: "ws_sync", channel_id: kept.channel_id, since_id: since, panel: 1}).done(function (answer) {
                    var data = (answer && answer.status === "success") ? answer.data : null;

                    if (!data || data.gone) {
                        unread();
                        return;
                    }

                    var rows = data.messages || [];
                    seen = seen.concat(rows);
                    pages += 1;

                    if (rows.length) {
                        kept.last = Math.max(kept.last, rows[rows.length - 1].id);
                    }

                    if ((rows.length >= 200) && (pages < 10)) {
                        read(kept.last);
                        return;
                    }
                    show();
                });
            }

            read(kept.root - 1);
        }

        restore();

        ui.onSend(function (text, done) {
            // Sending the first line with the notice in view counts as having seen it.
            noticeSeen();
            var option = chosen();

            // Another assistant, or another channel, starts a conversation of
            // its own; so does a talk a day past its last line.
            if (talk && ((talk.channel_id !== option.channel_id) || (talk.key !== option.key) || (Date.now() - talk.at > CHAT_KEEP))) {
                forget();
            }

            // While the chip shows, the line carries the record's tag once,
            // after the assistant's and before the person's words; or the
            // screen's line in brackets after them.
            var carry = subjectOn();
            var request = {action: "ws_send", channel_id: option.channel_id, body: option.prefix + ((carry && record) ? record.tag + " " : "") + text + ((carry && view) ? " (" + view.line + ")" : "")};

            if (talk) {
                request.parent_id = talk.root;
            }

            send(request).done(function (answer) {
                done();
                var sent = (answer && answer.status === "success" && answer.data) ? answer.data : null;

                if (!sent || !sent.message_id) {
                    ui.say((answer && answer.message) || part.failed, "bad");
                    return;
                }

                if (!talk) {
                    talk = {key: option.key, channel_id: option.channel_id, root: sent.message_id, ids: [], last: sent.message_id - 1};
                }

                talk.ids.push(sent.message_id);
                talk.at = talk.sent = Date.now();
                talk.until = talk.sent + CHAT_WAIT;
                talk.waiting = true;
                talk.ai = talk.ai || !!sent.ai;
                talk.agent = talk.agent || !!sent.agent;
                if (carry && record) {
                    talk.subject = subjectKey;
                }
                if (carry && view) {
                    talk.view = subjectKey;
                }
                ui.input.value = "";
                line(part.you, text, true, "");
                ui.say(option.sent + " " + part.wait, "good", messageUrl(option.channel_id, sent.message_id));
                keep();

                if (sent.claude) {
                    send({action: "ws_claude_kick"});
                }
                if (!timer && live) {
                    poll();
                }
            }).fail(function () {
                done();
                ui.say(part.failed, "bad");
            });
        });

        return {
            input: ui.input,
            // Out of sight: the timer stops, a reading under way draws
            // nothing more.
            pause: function () {
                live = false;
                if (timer) {
                    window.clearTimeout(timer);
                    timer = 0;
                }
            },
            // Back in sight: the kept talk is read again, as after a reload;
            // a line asked meanwhile on the card is in it.
            resume: function () {
                live = true;
                clear();
                fresh.hidden = true;
                ui.say(chosen().note, "");
                restore();
            }
        };
    }

    window.pgAskTalk = {
        mount: mount,
        send: send,
        box: box,
        messageUrl: messageUrl,
        pack: talkPack,
        unpack: talkUnpack,
        chain: talkChain,
        ownText: talkOwnText,
        hash: talkHash,
        noticeDue: noticeDue,
        keep: CHAT_KEEP,
        lines: CHAT_LINES,
        wait: CHAT_WAIT
    };
})();
