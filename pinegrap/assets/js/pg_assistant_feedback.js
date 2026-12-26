/**
 * Pinegrap - Enterprise Website Platform
 *
 * The card of a message to Kodpen an assistant drafted in a person's talk
 * (window.pgAssistantFeedback.card(), called by pgAssistantCards.under()):
 * the draft in a text field with its live count, the switch "Include this
 * site's address", then "Send feedback", "Add an e-mail for an answer" and
 * "Dismiss".
 *
 * Nothing leaves the site before the person presses "Send feedback": it
 * posts the panel action feedback_send, as the Send feedback window, with
 * what the field holds then. A refusal keeps the text and says why. What
 * was decided is kept through assistant_talk_decide
 * (includes/workspace/ai_feedback.php). "Add an e-mail for an answer" opens
 * the Send feedback window (#pg_feedback) with the text filled in, where the
 * page has it; a message sent from there closes the card too.
 *
 * The talk is drawn anew while an answer runs, so what was typed, the
 * switch, a refusal and the caret are kept by the card's id.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function () {
    "use strict";

    // The panel's talk and the Studio's Assistant tab both bring it.
    if (window.pgAssistantFeedback) {
        return;
    }

    // By card id: the card's data, its node and field, and what the person
    // did in it so far.
    var kept = {};
    // The card whose text the Send feedback window was opened with.
    var inWindow = null;
    var watched = null;
    var seq = 0;

    function el(tag, className, text) {
        var node = document.createElement(tag);

        if (className) {
            node.className = className;
        }
        if (text) {
            node.textContent = text;
        }

        return node;
    }

    function icon(name) {
        var node = el("i", "bi " + name);

        node.setAttribute("aria-hidden", "true");

        return node;
    }

    function button(className, text) {
        var node = el("button", "pg-button pg-button-sm " + className, text);

        node.type = "button";

        return node;
    }

    // "15:24", or "3:24 PM" on a 12-hour site, for a card whose decision the
    // server could not keep.
    function clock() {
        return window.PGWsDates.text(Date.now() / 1000, "time");
    }

    // The card in its new state, the focus moved to its line.
    function close(state, data) {
        state.data = data;
        state.focused = false;
        paint(state);
        state.node.tabIndex = -1;
        state.node.focus({preventScroll: true});
    }

    function decide(state, decision) {
        return state.post({action: "assistant_talk_decide", assistant: state.data.assistant, change_id: state.data.id, decision: decision});
    }

    // The message has gone: said at once, and kept on the answer.
    function sent(state) {
        var data = state.data;
        var here = Object.assign({}, data, {state: "sent", text: "", line: data.words.sent + " · " + clock()});

        close(state, here);
        decide(state, "sent").then(function (answer) {
            if (answer.card) {
                state.data = answer.card;
                paint(state);
            }
        }, function () {
            // It was sent all the same; the card on this page says so.
        });
    }

    function refuse(state, message) {
        state.busy = false;
        state.error = message;
        paint(state);
    }

    function send(state) {
        var words = state.data.words;

        if (state.busy) {
            return;
        }
        if (state.text.trim() === "") {
            refuse(state, words.empty);
            state.area.focus();
            return;
        }

        state.busy = true;
        state.error = "";
        paint(state);
        state.post({
            action: "feedback_send",
            text: state.text,
            reply_email: "",
            include_site: state.site ? 1 : 0,
            screen: window.location.pathname.split("/").pop()
        }).then(function () {
            state.busy = false;
            sent(state);
        }, function (message) {
            refuse(state, message || words.failed);
        });
    }

    function dismiss(state) {
        if (state.busy) {
            return;
        }

        state.busy = true;
        state.error = "";
        paint(state);
        decide(state, "dismiss").then(function (answer) {
            state.busy = false;
            close(state, answer.card || state.data);
        }, function (message) {
            refuse(state, message || state.data.words.failed);
        });
    }

    // The Send feedback window with this text, for the reply address it asks.
    function openWindow(state, dialog) {
        var text = document.getElementById("pg_feedback_text");
        var site = document.getElementById("pg_feedback_site");

        text.value = state.text;
        text.dispatchEvent(new Event("input"));
        site.checked = state.site;
        inWindow = state;

        if (watched !== dialog) {
            watched = dialog;
            dialog.addEventListener("pg:feedback-sent", function () {
                if (inWindow && (inWindow.data.state === "draft")) {
                    sent(inWindow);
                }
                inWindow = null;
            });
        }

        window.pgUI.drawer.show(dialog);
    }

    // The draft as it stands: the field, the count, the switch, the foot.
    function draft(state) {
        var data = state.data;
        var words = data.words;
        var node = state.node;
        var id = "pg_assistant_feedback_" + (seq += 1);
        var label = el("label", "visually-hidden", words.field);
        var area = el("textarea", "pg-input pg-assistant-feedback-text");
        var count = el("div", "pg-text-meta pg-assistant-feedback-count");

        area.id = id;
        area.rows = 7;
        area.maxLength = data.max;
        area.value = state.text;
        area.readOnly = state.busy;
        area.setAttribute("aria-describedby", id + "_count");
        label.htmlFor = id;
        count.id = id + "_count";

        function counted() {
            count.textContent = area.value.length + " / " + data.max;
        }

        counted();
        area.addEventListener("input", function () {
            state.text = area.value;
            counted();
        });
        area.addEventListener("focus", function () {
            state.focused = true;
        });
        area.addEventListener("blur", function () {
            // Taken off by a redraw, the field was not left by the person.
            window.setTimeout(function () {
                if (area.isConnected && (document.activeElement !== area)) {
                    state.focused = false;
                }
            }, 0);
        });
        state.area = area;

        var row = el("div", "pg-assistant-feedback-site");
        var siteLabel = el("label", "", words.site);
        var site = el("input", "pg-switch");

        site.type = "checkbox";
        site.id = id + "_site";
        site.checked = state.site;
        site.disabled = state.busy;
        siteLabel.htmlFor = site.id;
        site.addEventListener("change", function () {
            state.site = site.checked;
        });
        row.appendChild(siteLabel);
        row.appendChild(site);

        node.appendChild(label);
        node.appendChild(area);
        node.appendChild(count);
        node.appendChild(row);
        node.appendChild(el("p", "pg-text-meta", words.meta));

        if (state.error) {
            var trouble = el("p", "pg-text-meta fg-danger pg-assistant-card-error", state.error);

            trouble.setAttribute("role", "alert");
            node.appendChild(trouble);
        }

        var dialog = document.getElementById("pg_feedback");

        if (dialog && window.pgUI && window.pgUI.drawer) {
            var mail = el("button", "pg-assistant-feedback-mail", words.email);

            mail.type = "button";
            mail.disabled = state.busy;
            mail.addEventListener("click", function () {
                openWindow(state, dialog);
            });
            node.appendChild(mail);
        }

        var foot = el("div", "pg-assistant-card-foot");
        var go = button("pg-button-fill", words.send);
        var away = button("pg-button-ghost pg-assistant-card-dismiss", words.dismiss);

        go.disabled = state.busy;
        go.addEventListener("click", function () {
            send(state);
        });
        foot.appendChild(go);

        away.disabled = state.busy;
        away.addEventListener("click", function () {
            dismiss(state);
        });
        foot.appendChild(away);
        node.appendChild(foot);
    }

    function paint(state) {
        var data = state.data;
        var node = state.node;
        var title = el("div", "pg-assistant-card-title");

        node.textContent = "";
        title.appendChild(icon("bi-chat-left-text"));
        title.appendChild(el("span", "", data.title));
        node.appendChild(title);

        if (data.state === "draft") {
            draft(state);
            return;
        }

        var done = el("p", "pg-text-meta pg-assistant-card-done");

        done.appendChild(icon((data.state === "sent") ? "bi-check2" : "bi-dash-circle"));
        done.appendChild(el("span", "", data.line));
        node.appendChild(done);
    }

    // The caret back into the field a redraw of the talk took away.
    function refocus(state, from, to) {
        Promise.resolve().then(function () {
            var now = document.activeElement;

            if (!state.area || !state.area.isConnected || (now && (now !== document.body))) {
                state.focused = false;
                return;
            }
            state.area.focus({preventScroll: true});
            state.area.setSelectionRange(from, to);
        });
    }

    // The card of an answer's draft. post(request) sends a panel action as
    // the talk sends its own: a Promise of its data, refused with the
    // server's sentence.
    function card(data, post) {
        var state = kept[data.id];

        if (!state) {
            state = kept[data.id] = {text: data.text, site: false, error: "", busy: false, focused: false, data: data};
        } else if (state.data.state === "draft") {
            // Decided meanwhile in another tab.
            state.data = data;
        }

        var held = (state.focused && state.area) ? [state.area.selectionStart, state.area.selectionEnd] : null;

        state.post = post;
        state.node = el("div", "pg-card-inner pg-assistant-card pg-assistant-feedback");
        state.node.setAttribute("role", "group");
        state.node.setAttribute("aria-label", data.title);
        paint(state);

        if (held && (state.data.state === "draft")) {
            refocus(state, held[0], held[1]);
        }

        return state.node;
    }

    window.pgAssistantFeedback = {card: card};
}());
