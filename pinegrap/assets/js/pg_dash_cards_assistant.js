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

    // The job box shares the chat's field, send button and Workspace call
    // (assets/js/pg_ask_talk.js, bundle pg_ask.min.js, loaded first).
    function job(body, data) {
        var part = data.job;

        if (!part) {
            body.appendChild(pgDash.el("p", "pg-dash-card-note", data.no_job));
            return;
        }

        var ui = window.pgAskTalk.box(part, "pg_dash_ai_job");
        body.appendChild(ui.form);
        body.appendChild(ui.status);

        ui.onSend(function (text, done) {
            window.pgAskTalk.send({action: "ws_send", channel_id: part.channel_id, body: part.tag + " " + text}).done(function (answer) {
                done();
                if (!answer || answer.status !== "success") {
                    ui.say((answer && answer.message) || part.failed, "bad");
                    return;
                }
                ui.input.value = "";
                ui.say(part.sent, "good", (answer.data && answer.data.message_id) ? window.pgAskTalk.messageUrl(part.channel_id, answer.data.message_id) : "");
                window.pgAskTalk.send({action: "ws_claude_kick"});
            }).fail(function () {
                done();
                ui.say(part.failed, "bad");
            });
        });
    }

    // The chat's pure helpers under the names the card's tests read.
    if (window.pgAskTalk) {
        pgDash.aiTalk = {
            pack: window.pgAskTalk.pack,
            unpack: window.pgAskTalk.unpack,
            chain: window.pgAskTalk.chain,
            ownText: window.pgAskTalk.ownText,
            keep: window.pgAskTalk.keep,
            lines: window.pgAskTalk.lines,
            wait: window.pgAskTalk.wait
        };
    }

    pgDash.renderers.ai = function (body, data) {
        // What the digest's "Ask about it" reaches in the chat box.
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
                window.pgAskTalk.mount(body, data, hub);
            } else {
                offline(body, data);
            }
        } else {
            questions(body, data);
            proposals(body, data);
            job(body, data);
            window.pgAskTalk.mount(body, data, hub);
        }

        agentNote(body, data.agent);
    };
})();
