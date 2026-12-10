/**
 * Pinegrap - Enterprise Website Platform
 *
 * The new dashboard's Assistant card (assets/js/pg_dash.js draws the frame).
 * The data is what includes/dashboard/v2/cards/ai.php returns; every text in
 * it was translated on the server.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    "use strict";

    var pgDash = window.pgDash = window.pgDash || {};
    pgDash.renderers = pgDash.renderers || {};

    // The status chip in the card's header slot: its words say the state,
    // the tone only repeats it.
    function headChip(body, chip) {
        var box = body.closest ? body.closest(".pg-dash-card") : null;
        var slot = box ? box.querySelector(".pg-dash-card-chip") : null;

        if (!slot || !chip) {
            return;
        }

        slot.textContent = chip.text;
        slot.setAttribute("data-tone", chip.tone || "");
        slot.hidden = false;
    }

    function offline(body, data) {
        var el = pgDash.el;
        var row = el("div", "pg-dash-ai-off");
        var icon = el("span", "pg-dash-ai-off-icon");
        icon.setAttribute("aria-hidden", "true");
        icon.appendChild(el("i", "bi bi-plug"));
        row.appendChild(icon);

        var main = el("div", "pg-dash-ai-off-main");
        main.appendChild(el("h3", "pg-dash-ai-off-title", data.title));
        main.appendChild(el("p", "pg-dash-ai-off-text", data.text));

        if ((data.buttons || []).length) {
            var buttons = el("div", "pg-dash-ai-buttons");
            data.buttons.forEach(function (button) {
                var link = el("a", button.main ? "pg-dash-btn pg-dash-btn-main" : "pg-dash-btn", button.label);
                link.href = button.url;
                buttons.appendChild(link);
            });
            main.appendChild(buttons);
        } else if (data.ask) {
            main.appendChild(el("p", "pg-dash-ai-off-text", data.ask));
        }

        main.appendChild(el("p", "pg-dash-card-note", data.note));
        row.appendChild(main);
        body.appendChild(row);
    }

    // A quiet small button to a settings row, or the line naming who
    // opens it.
    function quietAction(part) {
        var el = pgDash.el;

        if (part.button) {
            var link = el("a", "pg-dash-btn-sm", part.button.label);
            link.href = part.button.url;
            return link;
        }

        return part.ask ? el("p", "pg-dash-ai-quiet-ask", part.ask) : null;
    }

    // While Claude is not connected and the card holds something else: one
    // row at the top, the small plug tile, the state and what is missing,
    // and Connect Claude at its right (or who connects it under the text).
    function notice(body, part) {
        var el = pgDash.el;
        var row = el("div", "pg-dash-ai-notice");
        var icon = el("span", "pg-dash-ai-notice-icon");
        icon.setAttribute("aria-hidden", "true");
        icon.appendChild(el("i", "bi bi-plug"));
        row.appendChild(icon);

        var main = el("div", "pg-dash-ai-notice-main");
        main.appendChild(el("strong", "pg-dash-ai-notice-title", part.title));
        main.appendChild(el("p", "pg-dash-ai-notice-text", part.text));
        row.appendChild(main);

        var action = quietAction(part);
        if (action) {
            (part.button ? row : main).appendChild(action);
        }
        body.appendChild(row);
    }

    // While no application agent is active: a grey block at the foot saying
    // what an agent and its channel are, and where one is connected.
    function agentNote(body, part) {
        var el = pgDash.el;

        if (!part) {
            return;
        }

        var block = el("section", "pg-dash-ai-agents");
        block.setAttribute("aria-labelledby", "pg_dash_ai_agents_title");
        var title = el("h3", "pg-dash-rows-title", part.title);
        title.id = "pg_dash_ai_agents_title";
        block.appendChild(title);
        (part.lines || []).forEach(function (line) {
            block.appendChild(el("p", "pg-dash-ai-agents-line", line));
        });

        var action = quietAction(part);
        if (action) {
            block.appendChild(action);
        }
        body.appendChild(block);
    }

    // The digest's rows: each opens the record it names, else the message.
    function digestRows(rows) {
        var el = pgDash.el;
        var list = el("ul", "pg-dash-ai-summary");

        rows.forEach(function (row) {
            var item = el("li", "");
            var link = el("a", "pg-dash-ai-summary-line", row.text);
            link.href = row.url;
            item.appendChild(link);
            list.appendChild(item);
        });

        return list;
    }

    // The writer's face: Pinegrap AI's picture as it is, or Claude's round
    // gradient with the sparkle. The name is in the head line beside it.
    function digestFace(part) {
        var el = pgDash.el;

        if (part.avatar) {
            var picture = el("img", "pg-dash-ai-picture");
            picture.src = part.avatar;
            picture.alt = "";
            picture.width = 32;
            picture.height = 32;
            return picture;
        }

        var avatar = el("span", "pg-dash-ai-avatar");
        avatar.setAttribute("aria-hidden", "true");
        avatar.appendChild(el("i", "bi bi-stars"));
        return avatar;
    }

    // The daily digest, the card's first part, as its writer's message: the
    // face beside a bubble with the head line ("Today's digest · 08:00 ·
    // Pinegrap AI") and the rows, then "Ask about it" (the chat box answers
    // in the digest's thread) and "Open it". Before its hour, or while it is
    // written, yesterday's rows; failed, the reason. Off, for an
    // administrator, one line and the way to switch it on.
    function digest(body, data, hooks) {
        var el = pgDash.el;
        var part = data.digest;

        if (!part) {
            return;
        }

        if (part.state === "off") {
            var off = el("p", "pg-dash-card-note pg-dash-ai-digest-off", part.text);
            if (part.button && part.button.url) {
                off.appendChild(document.createTextNode(" "));
                var on = el("a", "", part.button.label);
                on.href = part.button.url;
                off.appendChild(on);
            }
            body.appendChild(off);
            return;
        }

        var chat = el("section", "pg-dash-ai-chat pg-dash-ai-digest");
        chat.setAttribute("data-state", part.state);
        chat.setAttribute("aria-labelledby", "pg_dash_ai_digest_title");
        chat.appendChild(digestFace(part));

        var bubble = el("div", "pg-dash-ai-bubble");
        var head = el("h3", "pg-dash-ai-digest-head", part.title);
        head.id = "pg_dash_ai_digest_title";
        bubble.appendChild(head);

        if (part.state === "today") {
            bubble.appendChild(digestRows(part.rows || []));

            var actions = el("div", "pg-dash-ai-digest-actions");
            if (part.ask) {
                var ask = el("button", "pg-dash-btn-sm", part.ask.label);
                ask.type = "button";
                ask.addEventListener("click", function () {
                    if (hooks.chat) {
                        hooks.chat.thread(part.ask.option, part.ask.root);
                    }
                });
                actions.appendChild(ask);
            }
            if (part.open) {
                var open = el("a", "pg-dash-btn-sm", part.open.label);
                open.href = part.open.url;
                actions.appendChild(open);
            }
            bubble.appendChild(actions);
        } else {
            bubble.appendChild(el("p", "pg-dash-ai-digest-text", part.text));

            if (part.reason) {
                bubble.appendChild(el("p", "pg-dash-ai-digest-reason", part.reason));
            }

            if (part.yesterday && (part.yesterday.rows || []).length) {
                bubble.appendChild(el("h4", "pg-dash-ai-digest-sub", part.yesterday.title));
                bubble.appendChild(digestRows(part.yesterday.rows));
            }
        }

        chat.appendChild(bubble);
        body.appendChild(chat);
    }

    // The agent questions asked of the person, drawn only when there are
    // any, as the proposals' chips; each opens the question to answer it.
    function questions(body, data) {
        var part = data.questions || {};

        if ((part.chips || []).length) {
            proposals(body, { proposals: part });
        }
    }

    function proposals(body, data) {
        var el = pgDash.el;
        var part = data.proposals || {};

        // While Claude is not ready only proposals that wait are drawn.
        if (!(part.chips || []).length && !part.none) {
            return;
        }

        // Nothing waiting: one line, no heading counting none.
        if (!(part.chips || []).length) {
            body.appendChild(el("p", "pg-dash-card-empty pg-dash-ai-none", part.none));
            return;
        }

        body.appendChild(el("h3", "pg-dash-rows-title", part.title));

        var list = el("ul", "pg-dash-ai-chips");
        part.chips.forEach(function (chip) {
            var item = el("li", "");
            var link = el(chip.url ? "a" : "span", "pg-dash-ai-chip", chip.text);
            link.setAttribute("data-kind", chip.kind);
            if (chip.url) {
                link.href = chip.url;
            }
            item.appendChild(link);
            list.appendChild(item);
        });
        body.appendChild(list);

        if (part.more) {
            body.appendChild(el("p", "pg-dash-card-note", part.more));
        }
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
    // out when it changes; the job box and the chat box share it.
    function box(part, inputId, className) {
        var el = pgDash.el;
        var form = el("form", "pg-dash-ai-job" + (className ? " " + className : ""));
        var label = el("label", "visually-hidden", part.label);
        label.htmlFor = inputId;

        var input = el("input", "form-control pg-dash-ai-input");
        input.type = "text";
        input.id = inputId;
        input.maxLength = part.max;
        input.placeholder = part.placeholder;
        input.autocomplete = "off";

        var button = el("button", "btn btn-solid theme-primary pg-dash-ai-send");
        button.type = "submit";
        button.setAttribute("aria-label", part.send);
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

    function job(body, data) {
        var part = data.job;

        if (!part) {
            body.appendChild(pgDash.el("p", "pg-dash-card-note", data.no_job));
            return;
        }

        var ui = box(part, "pg_dash_ai_job");
        body.appendChild(ui.form);
        body.appendChild(ui.status);

        ui.onSend(function (text, done) {
            send({action: "ws_send", channel_id: part.channel_id, body: part.tag + " " + text}).done(function (answer) {
                done();
                if (!answer || answer.status !== "success") {
                    ui.say((answer && answer.message) || part.failed, "bad");
                    return;
                }
                ui.input.value = "";
                ui.say(part.sent, "good", (answer.data && answer.data.message_id) ? messageUrl(part.channel_id, answer.data.message_id) : "");
                send({action: "ws_claude_kick"});
            }).fail(function () {
                done();
                ui.say(part.failed, "bad");
            });
        });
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

    // What the browser keeps of a talk: the assistant, its channel and the
    // chain's ids and times, never a message's text. Pure.
    function talkPack(talk) {
        return {
            key: talk.key,
            channel_id: talk.channel_id,
            root: talk.root,
            ids: talk.ids.slice(-CHAT_IDS),
            at: talk.at,
            sent: talk.sent,
            ai: !!talk.ai,
            agent: !!talk.agent
        };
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
                agent: !!kept.agent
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
    // assistant comes off. Pure.
    function talkOwnText(raw, prefix) {
        raw = String(raw || "");

        if (prefix && (raw.indexOf(prefix) === 0)) {
            raw = raw.slice(prefix.length);
        }

        return raw.replace(/\s+/g, " ").trim();
    }

    pgDash.aiTalk = {pack: talkPack, unpack: talkUnpack, chain: talkChain, ownText: talkOwnText, keep: CHAT_KEEP, lines: CHAT_LINES, wait: CHAT_WAIT};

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

    // The chat box: a reply chain in the chosen assistant's channel. The
    // first line is a new message, the next ones answer it; every message
    // answering one of the chain's joins it and shows here.
    function chat(body, data) {
        var el = pgDash.el;
        var part = data.chat;

        if (!part) {
            return;
        }

        if (!(part.options || []).length) {
            body.appendChild(el("p", "pg-dash-card-note", part.none));
            return null;
        }

        var section = el("section", "pg-dash-ai-talk");
        section.setAttribute("aria-labelledby", "pg_dash_ai_chat_title");
        var head = el("div", "pg-dash-ai-talk-head");
        var title = el("h3", "pg-dash-rows-title", part.title);
        title.id = "pg_dash_ai_chat_title";
        head.appendChild(title);
        var fresh = el("button", "btn btn-link btn-sm pg-dash-ai-new", part["new"] || "");
        fresh.type = "button";
        fresh.hidden = true;
        head.appendChild(fresh);
        section.appendChild(head);

        var picker = null;

        if (part.options.length > 1) {
            var row = el("div", "pg-dash-ai-pick");
            var pickLabel = el("label", "form-label pg-dash-ai-pick-label", part.pick);
            pickLabel.htmlFor = "pg_dash_ai_chat_to";
            picker = el("select", "form-control form-control-sm pg-dash-ai-pick-select");
            picker.id = "pg_dash_ai_chat_to";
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
        var ui = box({label: part.label, max: first.max, placeholder: part.placeholder, send: part.send, note: first.note, open: part.open}, "pg_dash_ai_chat", "pg-dash-ai-chat-form");
        section.appendChild(ui.form);
        section.appendChild(ui.status);
        body.appendChild(section);

        // The conversation: its channel, the ids in it, the newest id read.
        var talk = null;
        var timer = 0;

        function chosen() {
            return part.options[picker ? (parseInt(picker.value, 10) || 0) : 0];
        }

        if (picker) {
            picker.addEventListener("change", function () {
                var option = chosen();
                ui.input.maxLength = option.max;
                ui.say(option.note, "");
            });
        }

        function keep() {
            storeWrite(part.store, talk ? talkPack(talk) : null);
            fresh.hidden = !talk;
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
        }

        function poll() {
            timer = 0;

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
                if ((talk === asked) && !timer) {
                    timer = window.setTimeout(poll, CHAT_EVERY);
                }
            });
        }

        // The box empties: no lines, no kept talk, no polling.
        function forget() {
            talk = null;
            if (timer) {
                window.clearTimeout(timer);
                timer = 0;
            }
            while (log.firstChild) {
                log.removeChild(log.firstChild);
            }
            log.hidden = true;
            keep();
        }

        fresh.addEventListener("click", function () {
            forget();
            ui.say(chosen().note, "");
            ui.input.focus();
        });

        // After a reload: the kept talk's last lines, read again through the
        // Workspace, which shows only what the person may still read. A page
        // of the channel is 200 messages; a busy channel takes a few.
        function restore() {
            var found = talkUnpack(storeRead(part.store), Date.now(), part.options);

            if (!found) {
                storeWrite(part.store, null);
                return;
            }

            var kept = found.talk;
            var option = part.options[found.index];
            var seen = [];
            var pages = 0;

            if (picker) {
                picker.value = String(found.index);
                ui.input.maxLength = option.max;
                ui.say(option.note, "");
            }

            function show() {
                var chain = talkChain(seen, kept.ids);

                // A line sent before the reading came back began a talk of
                // its own.
                if (talk) {
                    return;
                }

                if (!chain.messages.length) {
                    storeWrite(part.store, null);
                    return;
                }

                kept.ids = chain.ids;
                talk = kept;

                chain.messages.slice(-CHAT_LINES).forEach(function (message) {
                    var text = message.mine ? (talkOwnText(message.raw, option.prefix) || plain(message.html)) : plain(message.html);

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
                    if (!timer) {
                        timer = window.setTimeout(poll, CHAT_EVERY);
                    }
                }
                keep();
            }

            function read(since) {
                send({action: "ws_sync", channel_id: kept.channel_id, since_id: since, panel: 1}).done(function (answer) {
                    var data = (answer && answer.status === "success") ? answer.data : null;

                    if (!data || data.gone) {
                        storeWrite(part.store, null);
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

        // "Ask about it" on the digest: the next line replies to the digest,
        // asking its writer in its channel. Kept in the browser once a line
        // is sent.
        function thread(index, root) {
            var option = part.options[index];

            if (!option || !positive(root)) {
                return;
            }

            forget();
            if (picker) {
                picker.value = String(index);
            }
            ui.input.maxLength = option.max;
            ui.say(option.note, "");
            talk = {key: option.key, channel_id: option.channel_id, root: root, ids: [root], last: root, at: Date.now(), sent: 0};
            fresh.hidden = false;
            if (section.scrollIntoView) {
                section.scrollIntoView({block: "nearest"});
            }
            ui.input.focus();
        }

        ui.onSend(function (text, done) {
            var option = chosen();

            // Another assistant, or another channel, starts a conversation of
            // its own; so does a talk a day past its last line.
            if (talk && ((talk.channel_id !== option.channel_id) || (talk.key !== option.key) || (Date.now() - talk.at > CHAT_KEEP))) {
                forget();
            }

            var request = {action: "ws_send", channel_id: option.channel_id, body: option.prefix + text};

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
                ui.input.value = "";
                line(part.you, text, true, "");
                ui.say(option.sent + " " + part.wait, "good", messageUrl(option.channel_id, sent.message_id));
                keep();

                if (sent.claude) {
                    send({action: "ws_claude_kick"});
                }
                if (!timer) {
                    poll();
                }
            }).fail(function () {
                done();
                ui.say(part.failed, "bad");
            });
        });

        return {thread: thread};
    }

    pgDash.renderers.ai = function (body, data) {
        // The digest's "Ask about it" reaches the chat box drawn after it.
        var hooks = {chat: null};

        headChip(body, data.chip);

        // Claude not connected: the notice above what the agents bring, or
        // the offer alone when there is nothing else.
        if (!data.connected) {
            if (data.notice) {
                notice(body, data.notice);
                digest(body, data, hooks);
                questions(body, data);
                proposals(body, data);
                hooks.chat = chat(body, data);
            } else {
                offline(body, data);
            }
        } else {
            digest(body, data, hooks);
            questions(body, data);
            proposals(body, data);
            job(body, data);
            hooks.chat = chat(body, data);
        }

        agentNote(body, data.agent);
    };
})();
