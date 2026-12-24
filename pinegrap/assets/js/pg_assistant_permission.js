/**
 * Pinegrap - Enterprise Website Platform
 *
 * The card "Permission needed" under an assistant's answer
 * (window.pgAssistantPermission.card()): the application, the permission by
 * its Application Access label, one sentence on what the request wanted, and
 * "Give the permission" for a person who may give it; anybody else reads who
 * can.
 *
 * One builder for every window: the panel's Assistant column and a talk
 * (pgAssistantCards.under()), an answer in a channel (workspace.js) and the
 * Studio's Assistant (designer_ai.js). The press asks first, naming the
 * application and the permission, then posts the panel action
 * assistant_permission_give; the server checks everything again, gives it
 * and asks the request again (includes/workspace/assistant_permission_card.php).
 *
 * A window draws its list anew while an answer runs, so a press under way, a
 * refusal and the card after a decision are kept by the card's id.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function () {
    "use strict";

    // Two bundles carry this file, the panel's assistant and the Studio's:
    // a page with both keeps the first, and the presses under way in it.
    if (window.pgAssistantPermission) {
        return;
    }

    // The classes of the panel's and the Workspace's cards; the Studio, with
    // a stylesheet of its own, brings its own.
    var LOOK = {
        card: "pg-card-inner pg-assistant-card",
        title: "pg-assistant-card-title",
        foot: "pg-assistant-card-foot",
        button: "pg-button pg-button-sm pg-button-fill",
        line: "pg-text-meta pg-assistant-card-done flex-nowrap",
        error: "pg-text-meta fg-danger pg-assistant-card-error"
    };

    // By card id: the card's data, its node, a press under way, a refusal.
    var kept = {};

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

    // A panel action where the window brings no road of its own: a Promise
    // of its data, refused with the server's sentence.
    function send(request) {
        request.token = window.software_token || "";

        return window.fetch((window.path || "/") + (window.software_directory || "pinegrap") + "/api.php", {
            method: "POST",
            credentials: "same-origin",
            headers: {"Content-Type": "application/json", "X-Requested-With": "XMLHttpRequest", "Accept": "application/json"},
            body: JSON.stringify(request)
        }).then(function (answer) {
            return answer.json();
        }).catch(function () {
            return null;
        }).then(function (answer) {
            if (answer && answer.status === "success") {
                return answer.data || {};
            }
            throw (answer && answer.message) || "";
        });
    }

    // Drawn anew after a press, the focus on the card its button left.
    function settle(state) {
        paint(state);
        state.node.tabIndex = -1;
        state.node.focus({preventScroll: true});
    }

    function give(state) {
        var data = state.data;
        var words = data.words;
        var message = words.app + ": " + data.app + " · " + words.permission + ": " + data.permission;

        if (state.busy) {
            return;
        }

        var asked = (typeof window.pgConfirm === "function")
            ? window.pgConfirm({title: words.question, message: message, confirmText: words.give, variant: "primary", look: "a", afterClose: true})
            : Promise.resolve(window.confirm(words.question + "\n" + message));

        asked.then(function (yes) {
            if (!yes || state.busy) {
                if (state.button && state.button.isConnected) {
                    state.button.focus();
                }
                return;
            }

            state.busy = true;
            state.error = "";
            paint(state);
            state.post({action: "assistant_permission_give", card: data.id}).then(function (answer) {
                state.busy = false;
                state.data = answer.card || data;
                // Said once more only where the card's own line does not.
                state.error = (answer.refused && (state.data.state === "ask")) ? answer.refused : "";
                settle(state);
                if (state.after) {
                    state.after(state.data);
                }
            }, function (why) {
                state.busy = false;
                state.error = (typeof why === "string" && why) ? why : words.failed;
                settle(state);
            });
        });
    }

    function paint(state) {
        var data = state.data;
        var words = data.words;
        var node = state.node;
        var look = state.look;
        var title = el(look.titleTag || "div", look.title);

        node.textContent = "";
        state.button = null;
        title.appendChild(icon("bi-key"));
        title.appendChild(el("span", "", data.title));
        node.appendChild(title);

        if (data.app) {
            node.appendChild(el("p", "", words.app + ": " + data.app));
        }
        node.appendChild(el("p", "", words.permission + ": " + data.permission));
        node.appendChild(el("p", "", data.want));

        if (state.error) {
            var trouble = el("p", look.error, state.error);

            trouble.setAttribute("role", "alert");
            node.appendChild(trouble);
        }

        if (data.state === "ask") {
            var foot = el("div", look.foot);
            var go = el("button", look.button, words.give);

            go.type = "button";
            go.disabled = state.busy;
            go.addEventListener("click", function () {
                give(state);
            });
            state.button = go;
            foot.appendChild(go);
            node.appendChild(foot);
            return;
        }

        var line = el(look.lineTag || "p", look.line);

        line.appendChild(icon((data.state === "given") ? "bi-check2" : "bi-info-circle"));
        line.appendChild(document.createTextNode(" "));
        line.appendChild(el("span", "", data.line));
        node.appendChild(line);
    }

    // The card of an answer. post(request): the window's own road to a panel
    // action, a Promise of its data; after(card): called once a press was
    // answered, for the window to read its list again. look: the window's own
    // classes, LOOK's keys, and titleTag and lineTag where its stylesheet
    // styles the elements themselves.
    function card(data, post, after, look) {
        var state = kept[data.id];

        if (!state) {
            state = kept[data.id] = {busy: false, error: "", data: data};
        } else if (state.data.state !== "given") {
            // Given or changed meanwhile, in another tab or by somebody else.
            state.data = data;
        }

        state.post = post || send;
        state.after = after || null;
        state.look = look || LOOK;
        state.node = el("div", state.look.card);
        state.node.setAttribute("role", "group");
        state.node.setAttribute("aria-label", data.title);
        paint(state);

        return state.node;
    }

    window.pgAssistantPermission = {card: card};
}());
