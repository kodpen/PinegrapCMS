/**
 * Pinegrap - Enterprise Website Platform
 *
 * The card over a channel's message box on which an agent asks for a push
 * door at its routine's address (includes/workspace/agent_door_ask.php). It
 * stands above the stack of agent questions, for people who may edit agents
 * alone: the server hands it to nobody else, and this script is loaded for
 * nobody else. The frame is pgAssistantAsk's; the token is typed into its
 * field, sent once and emptied at that moment, and kept nowhere.
 *
 * window.PGWsAgentDoor.hold(view, api) puts the cards of view.doorAsks into
 * the channel's holder; called again it moves the same nodes, so a card in
 * use is never drawn anew.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function () {
    "use strict";

    // The cards of this page by the request's mark: node, and whether it is
    // decided here (its line stands until the channel is opened anew).
    var cards = {};

    function el(tag, className, text) {
        var node = document.createElement(tag);

        node.className = className || "";
        node.textContent = text || "";

        return node;
    }

    function title(item) {
        var node = el("span", "ws-door-title");

        if (item.face && item.face.avatar) {
            var picture = el("img", "ws-door-picture" + (item.face.avatar_kind === "agent" ? " ws-hexagon-cut" : ""));

            picture.src = item.face.avatar;
            picture.alt = "";
            picture.addEventListener("error", function () { picture.remove(); });
            node.appendChild(picture);
        }
        node.appendChild(el("span", "", item.title));

        return node;
    }

    // The host is what the eye meets first; the reason is the agent's own
    // words as they are, no link or tag in them.
    function facts(item) {
        var address = el("div", "pg-assistant-card-row");
        var reason = el("div", "pg-assistant-card-row");

        address.appendChild(el("span", "pg-assistant-card-label", item.words.address + ": "));
        address.appendChild(el("strong", "ws-door-host", item.host));
        address.appendChild(el("span", "ws-door-path", item.path));
        reason.appendChild(el("span", "pg-assistant-card-label", item.words.reason + ": "));
        reason.appendChild(el("span", "", item.reason));

        return [address, reason];
    }

    function make(item, api) {
        var ask = window.pgAssistantAsk;
        var words = item.words;
        var kept = {node: el("div"), decided: false};
        var trouble = ask.trouble("");
        var spec = {
            kind: "door",
            id: item.mark,
            icon: "bi-door-open",
            title: title(item),
            does: words.does,
            facts: facts(item),
            field: {label: words.token, type: "password", help: words.help},
            trouble: trouble,
            open: words.open,
            buttons: [{rank: "yes", text: words.save, run: save}, {rank: "no", text: words.dismiss, run: function () { send("ws_agent_door_ask_dismiss", {}); }}]
        };

        function send(action, more) {
            var field = kept.node.askField;
            var body = {agent_id: item.agent, mark: item.mark};

            Object.keys(more).forEach(function (key) { body[key] = more[key]; });
            busy(true);
            field.tell("");
            trouble.hidden = true;

            api(action, body).then(function (data) {
                kept.decided = true;
                spec.decided = {icon: (data.state === "saved") ? "bi-check2" : "bi-dash-circle", name: item.title, text: data.line};
                spec.trouble = null;
                ask.paint(kept.node, spec);
            }, function (error) {
                var said = (error && error.message) || words.failed;

                busy(false);
                if (action === "ws_agent_door_ask_token") {
                    field.tell(said);
                    field.input.focus();
                } else {
                    trouble.textContent = said;
                    trouble.hidden = false;
                }
            });
        }

        function busy(on) {
            kept.node.askField.busy(on);
            spec.buttons.forEach(function (one) { one.node.disabled = on; });
        }

        function save() {
            var token = kept.node.askField.take().trim();

            if (!token) {
                kept.node.askField.tell(words.empty);
                kept.node.askField.input.focus();
                return;
            }

            send("ws_agent_door_ask_token", {routine_token: token});
        }

        ask.paint(kept.node, spec);

        return kept;
    }

    function hold(view, api) {
        var asks = view.doorAsks;

        if (!window.pgAssistantAsk || !view.composerWrap || view.isThread || view.era || (view.tab !== "messages")) {
            return;
        }

        var host = view.composerWrap.querySelector(":scope > .ws-door-asks");

        if (!host) {
            host = el("div", "ws-door-asks");
            view.composerWrap.insertBefore(host, view.composerWrap.firstChild);
        }

        var wanted = ((asks && asks.items) || []).map(function (item) {
            cards[item.mark] = cards[item.mark] || make(item, api);

            return cards[item.mark].node;
        });

        // One decided elsewhere goes; one decided here keeps its line.
        Array.prototype.slice.call(host.children).forEach(function (node) {
            var mine = Object.keys(cards).filter(function (mark) { return cards[mark].node === node; })[0];

            if (wanted.indexOf(node) < 0 && !(mine && cards[mine].decided)) {
                if (node.askField) {
                    node.askField.take();
                }
                delete cards[mine];
                node.remove();
            }
        });
        wanted.forEach(function (node) {
            if (node.parentNode !== host) {
                host.appendChild(node);
            }
        });
    }

    window.PGWsAgentDoor = {hold: hold};
}());
