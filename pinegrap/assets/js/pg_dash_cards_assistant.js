/**
 * Pinegrap - Enterprise Website Platform
 *
 * The new dashboard's Assistant card (assets/js/pg_dash.js draws the frame).
 * The data is what includes/dashboard/v2/cards/ai.php returns; every text in
 * it was translated on the server.
 *
 * Its field "Ask the assistant" writes into the person's own talk (api.php
 * assistant_talk_send, place "dashboard") and opens the panel's Assistant
 * column on it (window.pgAssistantPanel, assets/js/pg_assistant_panel.js),
 * where the answer is read: the card asks nothing more and polls nothing.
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
        var avatar;

        if (part.avatar) {
            avatar = el("img", "pg-dash-ai-picture");
            avatar.src = part.avatar;
            avatar.alt = "";
            avatar.width = 32;
            avatar.height = 32;
        } else {
            avatar = el("span", "pg-dash-ai-avatar");
            avatar.appendChild(el("i", "bi bi-stars"));
        }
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

        // While Claude is not ready only proposals that wait are drawn;
        // none waiting is one line, without a heading over it.
        if (!(part.chips || []).length) {
            if (part.none) {
                body.appendChild(el("p", "pg-dash-card-empty", part.none));
            }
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

    // Giving a job posts through the Workspace's own send action; asking
    // Claude to start is a call of its own. Every call checks the person
    // again.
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

    function messageUrl(channelId, messageId) {
        return "workspace.php?channel=" + channelId + "&message=" + messageId;
    }

    // The job box: a labelled field and the gradient send button, with a
    // status line read out when it changes. Enter submits; an empty field
    // or a send under way does nothing.
    function jobBox(part, inputId) {
        var form = pgDash.el("form", "pg-dash-ai-job");
        var label = pgDash.el("label", "visually-hidden", part.label);
        label.htmlFor = inputId;

        var input = pgDash.el("input", "pg-input pg-dash-ai-input");
        input.type = "text";
        input.id = inputId;
        input.maxLength = part.max;
        input.placeholder = part.placeholder;
        input.autocomplete = "off";

        var button = pgDash.el("button", "pg-icon-button pg-icon-button-fill pg-dash-ai-send");
        button.type = "submit";
        button.setAttribute("aria-label", part.send);
        button.title = part.send;
        var arrow = pgDash.el("i", "bi bi-arrow-right");
        arrow.setAttribute("aria-hidden", "true");
        button.appendChild(arrow);

        form.appendChild(label);
        form.appendChild(input);
        form.appendChild(button);

        var status = pgDash.el("p", "pg-dash-card-note pg-dash-ai-status", part.note);
        status.setAttribute("role", "status");
        status.setAttribute("aria-live", "polite");

        function say(text, tone, url) {
            status.textContent = text;
            status.setAttribute("data-tone", tone || "");
            if (url) {
                status.appendChild(document.createTextNode(" "));
                var open = pgDash.el("a", "", part.open);
                open.href = url;
                status.appendChild(open);
            }
        }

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

        var ui = jobBox(part, "pg_dash_ai_job");
        body.appendChild(ui.form);
        body.appendChild(ui.status);

        ui.onSend(function (text, done) {
            post({action: "ws_send", channel_id: part.channel_id, body: part.tag + " " + text}).done(function (answer) {
                done();
                if (!answer || answer.status !== "success") {
                    ui.say((answer && answer.message) || part.failed, "bad");
                    return;
                }
                ui.input.value = "";
                ui.say(part.sent, "good", (answer.data && answer.data.message_id) ? messageUrl(part.channel_id, answer.data.message_id) : "");
                post({action: "ws_claude_kick"});
            }).fail(function () {
                done();
                ui.say(part.failed, "bad");
            });
        });
    }

    // The column the field opens, with the talk read again when a line was
    // just written into it; null where the screen has none.
    // assistant: the talk to show, the one the field asks.
    function openTalk(from, fresh, assistant) {
        var panel = window.pgAssistantPanel;

        if (!panel) {
            return false;
        }

        panel.open(from, fresh, assistant);
        return true;
    }

    // "Ask the assistant": one field with Send, then the talk's newest line
    // and "Open the talk". Send writes the line into the talk and opens the
    // column on it; the answer is never drawn in the card.
    function ask(body, data, hub) {
        var el = pgDash.el;
        var part = data.talk;

        if (!part) {
            return;
        }

        var section = el("section", "pg-dash-ai-talk");
        var form = el("form", "pg-dash-ai-job pg-dash-ai-ask");
        var label = el("label", "visually-hidden", part.label);
        label.htmlFor = "pg_dash_ai_ask";
        var input = el("input", "pg-input pg-dash-ai-input");
        input.type = "text";
        input.id = "pg_dash_ai_ask";
        input.maxLength = part.max;
        input.placeholder = part.label;
        input.autocomplete = "off";
        var go = el("button", "pg-icon-button pg-icon-button-fill pg-dash-ai-send");
        go.type = "submit";
        go.setAttribute("aria-label", part.send);
        go.title = part.send;
        var arrow = el("i", "bi bi-arrow-up");
        arrow.setAttribute("aria-hidden", "true");
        go.appendChild(arrow);
        form.appendChild(label);
        form.appendChild(input);
        form.appendChild(go);
        section.appendChild(form);

        var status = el("p", "pg-dash-card-note pg-dash-ai-status");
        status.setAttribute("role", "status");
        status.setAttribute("aria-live", "polite");
        status.hidden = true;
        section.appendChild(status);

        if (part.last) {
            var last = el("p", "pg-dash-ai-last");
            var mark = el("i", "bi bi-chat-left-text");
            mark.setAttribute("aria-hidden", "true");
            last.appendChild(mark);
            last.appendChild(el("span", "pg-dash-ai-last-text", part.last));
            section.appendChild(last);

            var open = el("button", "pg-dash-ai-open-talk", part.open);
            open.type = "button";
            open.addEventListener("click", function () {
                openTalk(open, false, part.assistant);
            });
            section.appendChild(open);
        }

        function failed(message) {
            status.textContent = message || part.failed;
            status.setAttribute("data-tone", "bad");
            status.hidden = false;
        }

        var keys = null;

        form.addEventListener("submit", function (event) {
            event.preventDefault();
            var text = input.value.trim();
            var talk = window.pgAssistantTalk;

            if (!text || go.disabled) {
                return;
            }
            if (!talk || !window.pgAssistantPanel) {
                failed("");
                return;
            }

            go.disabled = true;
            status.hidden = true;
            // The words stay in the field when no answer came: sent again,
            // they are the same line.
            keys = keys || talk.lineKeys();
            keys.send(part.assistant + " " + text, {action: "assistant_talk_send", assistant: part.assistant, body: text, place: "dashboard"}, talk.send).done(function (answer) {
                var sent = (answer && answer.status === "success" && answer.data) ? answer.data : null;

                if (!sent || !sent.message_id) {
                    failed(answer && answer.message);
                    return;
                }

                input.value = "";
                if (sent.claude) {
                    talk.send({action: "ws_claude_kick"});
                }
                openTalk(input, true, part.assistant);
            }).fail(function () {
                failed("");
            }).always(function () {
                go.disabled = false;
            });
        });

        // The digest's "Ask about it": the field starts the question with
        // the words naming the digest.
        hub.about = function (about) {
            input.value = about.text ? about.text + " " : "";
            input.focus();
            if (input.setSelectionRange) {
                input.setSelectionRange(input.value.length, input.value.length);
            }
        };

        body.appendChild(section);
    }

    pgDash.renderers.ai = function (body, data) {
        // What the digest's "Ask about it" reaches in the field.
        var hub = {};

        headChip(body, data.chip);
        digest(body, data, hub);

        // Claude not connected: the notice above what the agents bring, or
        // the offer alone when there is nothing else.
        if (!data.connected) {
            if (data.notice) {
                notice(body, data.notice);
                questions(body, data);
                proposals(body, data);
                ask(body, data, hub);
            } else {
                offline(body, data);
            }
        } else {
            questions(body, data);
            proposals(body, data);
            job(body, data);
            ask(body, data, hub);
        }

        agentNote(body, data.agent);
    };
})();
