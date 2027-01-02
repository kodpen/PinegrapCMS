/**
 * Pinegrap - Enterprise Website Platform
 *
 * The new dashboard's Assistant card (assets/js/pg_dash.js draws the frame).
 * The data is what includes/dashboard/v2/cards/ai.php returns; every text in
 * it was translated on the server.
 *
 * Its one writing box asks or gives a job. "Just ask" writes into the
 * person's own talk (api.php assistant_talk_send, place "dashboard") and
 * opens the panel's Assistant column on it (window.pgAssistantPanel,
 * assets/js/pg_assistant_panel.js), where the answer is read. "Give a job"
 * writes a message into a channel with the Workspace's own ws_send, job_for
 * naming the one it is for (includes/workspace/job_send.php), and is answered
 * there. The card asks nothing more and polls nothing. The assistant picker
 * and the key a line sent again goes under are the column's
 * (pg_assistant.min.js).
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

    // A picture the server named, beside words that say whose it is; an
    // agent's own one is cut to the hexagon.
    function face(url, kind) {
        var img = pgDash.el("img", (kind === "agent") ? "ws-hexagon-cut" : "");

        img.src = url;
        img.alt = "";
        img.setAttribute("aria-hidden", "true");

        return img;
    }

    // The status chip in the card's header slot: the face of the assistant
    // it names, then the words that say the state; the tone only repeats it.
    function headChip(body, chip) {
        var box = body.closest ? body.closest(".pg-dash-card") : null;
        var slot = box ? box.querySelector(".pg-dash-card-chip") : null;

        if (!slot || !chip) {
            return;
        }

        slot.textContent = "";
        if (chip.avatar) {
            slot.appendChild(face(chip.avatar, chip.avatar_kind));
        }

        // Where there is no room the name is cut, never the state after it:
        // "not ready" cut short would read "ready".
        var words = pgDash.el("span", "pg-dash-ai-chip-words");
        var name = (chip.name && (chip.text.indexOf(chip.name) === 0)) ? chip.name : "";
        if (name) {
            words.appendChild(pgDash.el("span", "text-truncate", name));
        }
        words.appendChild(pgDash.el("span", "", chip.text.slice(name.length)));
        slot.appendChild(words);
        slot.title = chip.text;
        slot.setAttribute("data-tone", chip.tone || "");
        slot.hidden = false;
    }

    // No assistant works on the site: the lead, four tiles of one weight,
    // each with its face, its name, a sentence and a small button for who may
    // open the settings, and the note under them.
    function options(body, data) {
        var el = pgDash.el;
        var lead = el("p", "pg-dash-ai-lead");
        lead.appendChild(el("strong", "", data.lead.title));
        lead.appendChild(document.createTextNode(data.lead.text));
        body.appendChild(lead);

        var list = el("ul", "pg-dash-ai-options");
        data.options.forEach(function (option) {
            var item = el("li", "pg-dash-ai-option");

            if (option.faces.length > 1) {
                var faces = el("span", "pg-dash-ai-faces");
                option.faces.forEach(function (url) {
                    faces.appendChild(face(url));
                });
                item.appendChild(faces);
            } else {
                item.appendChild(face(option.faces[0]));
            }

            var name = el("span", "pg-dash-ai-option-name", option.name);
            if (option.pill) {
                name.appendChild(el("span", "pg-pill pg-tone-teal", option.pill));
            }
            item.appendChild(name);
            item.appendChild(el("p", "pg-dash-ai-option-text", option.text));

            var action = quietAction(option);
            if (action) {
                item.appendChild(action);
            }
            list.appendChild(item);
        });
        body.appendChild(list);

        body.appendChild(el("p", "pg-dash-card-note", data.note));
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

    // While no application agent is active: a grey block above the foot saying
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

    // The foot: the faces of the assistants that work, how many and who they
    // are, what is left of Pinegrap AI's allowance (the bar repeats the words
    // before it), and the way to the settings.
    function teamFoot(body, part) {
        var el = pgDash.el;

        if (!part) {
            return;
        }

        var foot = el("footer", "pg-dash-ai-team");

        if (part.title) {
            var faces = el("span", "pg-dash-ai-faces");
            part.faces.forEach(function (one) {
                faces.appendChild(face(one.avatar, one.avatar_kind));
            });
            foot.appendChild(faces);

            var text = el("p", "pg-dash-ai-team-text");
            text.appendChild(el("strong", "", part.title));
            text.appendChild(document.createTextNode(part.text));
            foot.appendChild(text);
        }

        if (part.left) {
            var left = el("span", "pg-dash-ai-left");
            var words = el("span", "");
            words.appendChild(document.createTextNode(part.left.label + " "));
            words.appendChild(el("b", "", part.left.text));
            left.appendChild(words);

            var bar = el("span", "pg-dash-ai-left-bar");
            bar.setAttribute("aria-hidden", "true");
            bar.style.setProperty("--share", part.left.share + "%");
            bar.appendChild(el("i", ""));
            left.appendChild(bar);
            foot.appendChild(left);
        }

        var action = quietAction(part);
        if (action) {
            foot.appendChild(action);
        }
        body.appendChild(foot);
    }

    // A digest's lines as rows, each opening its record or the message.
    function digestRows(rows) {
        var el = pgDash.el;
        var list = el("ul", "pg-dash-ai-summary");

        rows.forEach(function (row) {
            var item = el("li", "");
            var link = el("a", "pg-dash-ai-summary-line");
            link.href = row.url;
            link.appendChild(el("span", "pg-dash-ai-summary-text", row.text));
            item.appendChild(link);
            list.appendChild(item);
        });

        return list;
    }

    // The daily digest, the card's first part, as its writer's message:
    // Pinegrap AI's picture as it is, or Claude's gradient circle, beside a
    // bubble with the head line, the state in words and the lines (today's,
    // or yesterday's under "Yesterday"), then "Ask about it" and "Open it".
    // Off, to an administrator: one line and the link to the setting.
    function digest(body, data, hub) {
        var el = pgDash.el;
        var part = data.digest;

        if (!part) {
            return;
        }

        if (part.state === "off") {
            var off = el("div", "pg-dash-ai-digest-off");
            off.appendChild(el("p", "pg-dash-ai-digest-state", part.text));
            if (part.link && part.link.url) {
                var on = el("a", "pg-dash-btn-sm", part.link.label);
                on.href = part.link.url;
                off.appendChild(on);
            }
            body.appendChild(off);
            return;
        }

        var wrap = el("div", "pg-dash-ai-chat");
        // The server names the picture; an agent's own is cut to the hexagon.
        var avatar = el("img", "pg-dash-ai-picture" + (part.avatar_kind === "agent" ? " ws-hexagon-cut" : ""));

        avatar.src = part.avatar;
        avatar.alt = "";
        avatar.width = 32;
        avatar.height = 32;
        avatar.setAttribute("aria-hidden", "true");
        wrap.appendChild(avatar);

        var bubble = el("div", "pg-dash-ai-bubble");
        var head = el("h3", "pg-dash-rows-title", part.title);
        if (part.meta) {
            head.appendChild(el("span", "pg-dash-ai-digest-meta", " · " + part.meta));
        }
        bubble.appendChild(head);

        if (part.text) {
            var state = el("p", "pg-dash-ai-digest-state", part.text);
            state.setAttribute("data-tone", (part.state === "failed") ? "bad" : "");
            bubble.appendChild(state);
        }
        if (part.reason) {
            bubble.appendChild(el("p", "pg-dash-ai-digest-reason", part.reason));
        }
        if ((part.rows || []).length) {
            bubble.appendChild(digestRows(part.rows));
        }
        if (part.earlier && (part.earlier.rows || []).length) {
            bubble.appendChild(el("h4", "pg-dash-rows-title pg-dash-ai-digest-earlier", part.earlier.title));
            bubble.appendChild(digestRows(part.earlier.rows));
        }

        if (part.ask || part.open) {
            var actions = el("div", "pg-dash-ai-digest-actions");

            if (part.ask) {
                var ask = el("button", "pg-dash-btn-sm", part.ask.label);
                ask.type = "button";
                ask.addEventListener("click", function () {
                    if (hub.about) {
                        hub.about(part.ask);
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
        }

        wrap.appendChild(bubble);
        body.appendChild(wrap);
    }

    // What waits for the person: one title with the count, one list of
    // chips, each opening its card, and the line counting both kinds.
    // Nothing waiting is one line, without a heading over it.
    function waiting(body, part) {
        var el = pgDash.el;

        if (!part) {
            return;
        }
        if (part.none) {
            body.appendChild(el("p", "pg-dash-card-empty", part.none));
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
        body.appendChild(el("p", "pg-dash-card-note", part.count));
    }

    function post(request) {
        request.token = (typeof software_token !== "undefined") ? software_token : "";

        return $.ajax({
            contentType: "application/json",
            url: "api.php",
            data: JSON.stringify(request),
            type: "POST",
            dataType: "json"
        });
    }

    function oneOf(ones, key) {
        return (ones || []).filter(function (one) {
            return one.key === key;
        })[0] || null;
    }

    // Who takes the job: the one kept from before while it still can, else
    // the first that can, else the first of the list. Pure.
    function jobChosen(ones, kept) {
        var able = (ones || []).filter(function (one) {
            return !one.off;
        });

        return (oneOf(able, kept) || able[0] || (ones || [])[0] || {key: ""}).key;
    }

    // What the box shows for the way chosen and the one picked: the field's
    // words, whether Send is off, and the note under the box. Pure.
    function boxState(box, mode, key) {
        var one = (mode === "job") ? oneOf(box.job.ones, key) : null;

        return {
            placeholder: box[mode].placeholder,
            off: (mode === "job") ? !(one && one.channel_id) : !!box.ask.off,
            note: one ? one.note : "",
            mark: one ? one.mark : ""
        };
    }

    // What Send posts for it. Pure.
    function boxRequest(mode, one, text) {
        return (mode === "job")
            ? {action: "ws_send", channel_id: one.channel_id, job_for: one.key, body: text}
            : {action: "assistant_talk_send", assistant: one.key, body: text, place: "dashboard"};
    }

    // The field after "Ask about it": the words naming the digest, then what
    // was typed already; pressed twice it says them once. Pure.
    function boxAbout(text, typed) {
        typed = String(typed || "").trim();

        if (!text || (typed.indexOf(text) === 0)) {
            return typed;
        }

        return text + " " + typed;
    }

    pgDash.assistantBox = {chosen: jobChosen, state: boxState, request: boxRequest, about: boxAbout};

    // The one last given a job, kept in the browser for the person; where
    // that is not allowed, for this page alone.
    var keptHere = {};

    function kept(name, key) {
        try {
            if (key) {
                window.localStorage.setItem(name, key);
            }
            return window.localStorage.getItem(name) || "";
        } catch (ignore) {
            keptHere[name] = key || keptHere[name] || "";
            return keptHere[name];
        }
    }

    // The column, on the talk of the one that was asked, read again when a
    // line was just written into it.
    function openTalk(from, fresh, assistant) {
        var panel = window.pgAssistantPanel;

        if (!panel) {
            return false;
        }

        panel.open(from, fresh, assistant);
        return true;
    }

    // The talk's newest line and "Open the talk"; nothing before the first.
    function lastLine(holder, talk) {
        var el = pgDash.el;

        holder.textContent = "";
        if (!talk || !talk.last) {
            return;
        }

        var last = el("p", "pg-dash-ai-last");
        var mark = el("i", "bi bi-chat-left-text");
        mark.setAttribute("aria-hidden", "true");
        last.appendChild(mark);
        last.appendChild(el("span", "pg-dash-ai-last-text", talk.last));
        holder.appendChild(last);

        var open = el("button", "pg-dash-ai-open-talk", talk.open);
        open.type = "button";
        open.addEventListener("click", function () {
            openTalk(open, false, talk.assistant);
        });
        holder.appendChild(open);
    }

    // The one writing box: the field, under it the switch "Just ask" /
    // "Give a job", the assistant picker and Send; then the status line, and
    // the note on the job's channel or the talk's newest line.
    function writingBox(body, data, hub, card) {
        var el = pgDash.el;
        var box = data.box;
        var talk = data.talk;

        if (!box) {
            if (data.no_box) {
                body.appendChild(el("p", "pg-dash-card-note", data.no_box));
            }
            return;
        }

        var mode = box.ask.off ? "job" : "ask";
        var picked = {ask: talk ? talk.assistant : "", job: jobChosen(box.job.ones, kept(box.job.keep))};
        var busy = false;
        var keys = null;
        var asked = 0;

        var section = el("section", "pg-dash-ai-talk");
        var form = el("form", "pg-dash-ai-box");
        var label = el("label", "visually-hidden");
        label.htmlFor = "pg_dash_ai_ask";
        var input = el("input", "pg-input pg-dash-ai-input");
        input.type = "text";
        input.id = "pg_dash_ai_ask";
        input.maxLength = box.max;
        input.autocomplete = "off";
        input.setAttribute("aria-describedby", "pg_dash_ai_note");

        var row = el("div", "pg-dash-ai-box-row");
        var ways = el("div", "pg-seg");
        ways.setAttribute("role", "radiogroup");
        ways.setAttribute("aria-label", box.what);
        var radios = {};
        ["ask", "job"].forEach(function (way) {
            var item = el("label", "pg-seg-item");
            var radio = el("input", "visually-hidden");
            radio.type = "radio";
            radio.name = "pg_dash_ai_mode";
            radio.value = way;
            radio.disabled = !!box[way].off;
            radio.addEventListener("change", function () {
                if (radio.checked) {
                    say("");
                    turn(way);
                }
            });
            item.appendChild(radio);
            item.appendChild(document.createTextNode(box[way].label));
            ways.appendChild(item);
            radios[way] = radio;
        });

        var who = el("span", "pg-assistant-who");
        var go = el("button", "pg-icon-button pg-icon-button-fill pg-dash-ai-send");
        go.type = "submit";
        go.setAttribute("aria-label", box.send);
        go.title = box.send;
        var arrow = el("i", "bi bi-arrow-up");
        arrow.setAttribute("aria-hidden", "true");
        go.appendChild(arrow);
        row.appendChild(ways);
        row.appendChild(who);
        row.appendChild(go);
        form.appendChild(label);
        form.appendChild(input);
        form.appendChild(row);
        section.appendChild(form);

        var status = el("p", "pg-dash-card-note pg-dash-ai-status");
        status.setAttribute("role", "status");
        status.setAttribute("aria-live", "polite");
        section.appendChild(status);
        var note = el("p", "pg-dash-card-note");
        note.id = "pg_dash_ai_note";
        section.appendChild(note);
        var last = el("div", "pg-dash-ai-last-line");
        section.appendChild(last);

        function say(text, tone, url) {
            status.textContent = text;
            status.setAttribute("data-tone", tone || "");
            if (url) {
                status.appendChild(document.createTextNode(" "));
                var open = el("a", "", box.open);
                open.href = url;
                status.appendChild(open);
            }
        }

        // The picker for the way chosen, the column's own one.
        function drawWho(focus) {
            var cards = window.pgAssistantCards;
            var ones = box[mode].ones;
            var one = oneOf(ones, picked[mode]) || {key: "", name: ""};
            var fresh = cards ? cards.picker(ones, one, {pick: box.whom}, function (shown, className) {
                var img = face(shown.avatar, shown.avatar_kind);
                img.className = (className + " " + img.className).trim();
                return img;
            }, pick) : el("span", "pg-assistant-who", one.name);

            row.replaceChild(fresh, who);
            who = fresh;
            if (focus && who.querySelector("button")) {
                who.querySelector("button").focus();
            }
        }

        function turn(way, focus) {
            mode = way;
            radios[way].checked = true;
            var state = boxState(box, mode, picked[mode]);
            label.textContent = state.placeholder;
            input.placeholder = state.placeholder;
            go.disabled = busy || state.off;
            // The channel's name stands out in the note.
            note.textContent = "";
            var at = state.mark ? state.note.indexOf(state.mark) : -1;
            if (at !== -1) {
                note.appendChild(document.createTextNode(state.note.slice(0, at)));
                note.appendChild(el("strong", "", state.mark));
            }
            note.appendChild(document.createTextNode(state.note.slice((at !== -1) ? at + state.mark.length : 0)));
            note.hidden = !state.note;
            last.hidden = (mode !== "ask");
            drawWho(focus);
        }

        function pick(key) {
            picked[mode] = key;
            say("");
            if (mode === "job") {
                kept(box.job.keep, key);
            } else {
                askOther(key);
            }
            turn(mode, true);
        }

        // Another one is asked from now on: the column's picker keeps it for
        // the session, and the newest line under the box is of its talk.
        function askOther(key) {
            asked += 1;
            var turnNow = asked;
            lastLine(last, null);
            post({action: "assistant_panel_state", assistant: key}).done(function () {
                post({action: "dashboard_cards", cards: [{id: "ai", per: card.per || 0, cmp: card.cmp, parts: {}}]}).done(function (answer) {
                    var read = ((((answer || {}).cards || {}).ai || {}).data || {}).talk;
                    if ((turnNow === asked) && read && (read.assistant === key)) {
                        lastLine(last, read);
                    }
                });
            });
        }

        function sent(way, one, text, answer) {
            // What was typed while it was on its way stays.
            if (input.value.trim() === text) {
                input.value = "";
            }

            if (way === "ask") {
                if (answer.claude) {
                    post({action: "ws_claude_kick"});
                }
                openTalk(input, true, one.key);
                return;
            }

            // Held: the Workspace asks the person something in the channel
            // before the assistant starts. notice is the writer's own line.
            var held = (answer.memory_ask || []).length > 0;
            say((held ? one.held : one.sent) + (answer.notice ? " " + answer.notice : ""), held ? "" : "good",
                "workspace.php?channel=" + one.channel_id + "&message=" + answer.message_id);
            if (one.kick && !held) {
                post({action: one.kick});
            }
        }

        form.addEventListener("submit", function (event) {
            event.preventDefault();
            var text = input.value.trim();
            var way = mode;
            var one = oneOf(box[way].ones, picked[way]);
            var line = window.pgAssistantTalk;

            if (!text || busy || go.disabled || !one) {
                return;
            }
            if (!line || ((way === "ask") && !window.pgAssistantPanel)) {
                say(box.failed, "bad");
                return;
            }

            // A disabled button lets the focus go: it returns to the field.
            var pressed = (document.activeElement === go);
            busy = true;
            go.disabled = true;
            say("");
            // The words stay in the field when no answer came: sent again,
            // they are the same line.
            keys = keys || line.lineKeys();
            keys.send(way + " " + one.key + " " + (one.channel_id || "") + " " + text, boxRequest(way, one, text), line.send).done(function (answer) {
                if (!answer || (answer.status !== "success") || !answer.data || !answer.data.message_id) {
                    say((answer && answer.message) || box.failed, "bad");
                    return;
                }
                sent(way, one, text, answer.data);
            }).fail(function () {
                say(box.failed, "bad");
            }).always(function () {
                busy = false;
                go.disabled = boxState(box, mode, picked[mode]).off;
                if (pressed && (way === "job")) {
                    input.focus();
                }
            });
        });

        // The digest's "Ask about it": its writer is asked, and the field
        // starts the question with the words naming the digest.
        hub.about = function (about) {
            if (box.ask.off || !oneOf(box.ask.ones, about.key)) {
                return;
            }
            say("");
            if (picked.ask !== about.key) {
                picked.ask = about.key;
                askOther(about.key);
            }
            turn("ask");
            input.value = boxAbout(about.text, input.value);
            input.focus();
            if (input.setSelectionRange) {
                input.setSelectionRange(input.value.length, input.value.length);
            }
        };

        lastLine(last, talk);
        turn(mode);
        body.appendChild(section);
    }

    pgDash.renderers.ai = function (body, data, card) {
        // What the digest's "Ask about it" reaches in the field.
        var hub = {};

        headChip(body, data.chip);

        if (!data.ready) {
            options(body, data);
            waiting(body, data.waiting);
            return;
        }

        digest(body, data, hub);
        waiting(body, data.waiting);
        writingBox(body, data, hub, card || {});
        agentNote(body, data.agent);
        teamFoot(body, data.team);
    };
})();
