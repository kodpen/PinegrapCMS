/**
 * Pinegrap - Enterprise Website Platform
 *
 * The top bar's "Ask the assistant" drawer (#ask_assistant,
 * pg_panel_ask_drawer() in includes/fn/panel_ask.php). Nothing is asked
 * before it is first opened: then one api.php action, ask_assistant_open,
 * answers what the dashboard's Assistant card gets, and pgAskTalk.mount()
 * (pg_ask_talk.js, the same bundle) draws the talk into the drawer, the
 * field and its note into the foot. Answers are polled only while the
 * drawer is open; opening it again reads the kept talk again, so a line
 * asked on the card meanwhile is in it.
 *
 * A record screen's button carries its record (data-pg-ask-kind,
 * data-pg-ask-id): the action answers it as about when the person may open
 * it, and the talk shows it as a chip above the field. A list or report
 * screen's button carries the line the server built of it (data-pg-ask-view)
 * and its source (data-pg-ask-source): only the source is sent, and the
 * action answers view when the person may read it; the chip then shows the
 * line that will go.
 *
 * Opened by the bar's button (data-bs-toggle="drawer") and, below 576 px,
 * by the account menu's item [data-pg-ask-open]. The focus goes into the
 * field once it is in, and back to what opened it when it closes.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function () {
    "use strict";

    // The kept talk's lines the drawer shows after a reload or a reopening.
    var LINES = 20;

    function init() {
        var drawer = document.getElementById("ask_assistant");

        if (!drawer || !window.pgUI || !window.pgAskTalk) {
            return;
        }

        var body = drawer.querySelector(".pg-ask-body");
        var foot = drawer.querySelector(".pg-ask-foot");
        var tools = drawer.querySelector(".pg-ask-tools");
        var close = drawer.querySelector(".pg-ask-close");
        // null before the first opening, then "loading", "drawn" or "failed".
        var state = null;
        var talk = null;
        var input = null;
        var opener = null;

        // The field, or Close while there is none; never away from another
        // control of the drawer the person already moved to.
        function focusField() {
            var to = (input && !foot.hidden) ? input : close;
            var at = document.activeElement;

            if (!to || !pgUI.drawer.isOpen(drawer) || (at && (at !== close) && drawer.contains(at))) {
                return;
            }
            to.focus();
        }

        function failed(message) {
            state = "failed";
            body.textContent = "";
            var line = document.createElement("p");
            line.className = "pg-text-2 pg-ask-failed";
            line.setAttribute("role", "alert");
            line.textContent = message || drawer.getAttribute("data-pg-ask-failed") || "";
            body.appendChild(line);
        }

        // The record the screen named (pg_panel_ask_subject()), from the
        // bar's button: its kind and id are all that leave the screen. Or
        // else the list or report it shows (pg_panel_ask_view()): its source.
        function opening() {
            var request = {action: "ask_assistant_open"};
            var button = document.getElementById("ask_toggle");
            var kind = button ? (button.getAttribute("data-pg-ask-kind") || "") : "";
            var id = button ? parseInt(button.getAttribute("data-pg-ask-id") || "", 10) : 0;
            var source = button ? (button.getAttribute("data-pg-ask-source") || "") : "";

            if (/^[a-z_]{1,32}$/.test(kind) && (id > 0)) {
                request.kind = kind;
                request.id = id;
            } else if (/^(report:)?[a-z_]{1,32}$/.test(source) && viewLine()) {
                request.view = source;
            }

            return request;
        }

        // The line the server built of the screen's list or report, as the
        // button carries it; never rebuilt here.
        function viewLine() {
            var button = document.getElementById("ask_toggle");

            return button ? (button.getAttribute("data-pg-ask-view") || "") : "";
        }

        function load() {
            state = "loading";
            drawer.setAttribute("aria-busy", "true");

            pgAskTalk.send(opening()).done(function (answer) {
                var data = (answer && answer.status === "success") ? answer.data : null;

                if (!data || !data.chat) {
                    failed(answer && answer.message);
                    return;
                }

                if (data.view) {
                    data.view.line = viewLine();
                }

                state = "drawn";
                body.textContent = "";
                talk = pgAskTalk.mount(body, data, {}, {id: "pg_ask_chat", head: tools, foot: foot, lines: LINES, look: true});
                input = talk ? talk.input : null;
                // Nobody to ask: the sentence alone, no field.
                foot.hidden = !talk;

                if (talk && !pgUI.drawer.isOpen(drawer)) {
                    talk.pause();
                }
                focusField();
            }).fail(function () {
                failed("");
            }).always(function () {
                drawer.removeAttribute("aria-busy");
            });
        }

        // What opened it, for the focus to come back to: the bar's button,
        // or the account menu's button when the menu's item did.
        document.addEventListener("click", function (event) {
            var target = event.target;

            if (!target || !target.closest) {
                return;
            }

            var item = target.closest("[data-pg-ask-open]");

            if (item) {
                event.preventDefault();
                var account = document.getElementById("user_menu_toggle");
                opener = account || item;
                if (account) {
                    pgUI.menu.hide(account);
                }
                pgUI.drawer.show(drawer);
                return;
            }

            var button = target.closest("[data-bs-target=\"#ask_assistant\"]");

            if (button) {
                opener = button;
            }
        });

        pgUI.drawer.on(drawer, "show", function () {
            if (!opener) {
                opener = document.activeElement;
            }
            if (state === null || state === "failed") {
                load();
            } else if (talk) {
                talk.resume();
            }
        });

        // A shut drawer is visibility: hidden while it slides in, so the
        // focus is put in once it is there.
        pgUI.drawer.on(drawer, "shown", focusField);

        pgUI.drawer.on(drawer, "hidden", function () {
            if (talk) {
                talk.pause();
            }

            var back = opener;
            opener = null;
            var at = document.activeElement;

            if (back && back.focus && (!at || (at === document.body) || drawer.contains(at) || !at.offsetParent)) {
                back.focus();
            }
        });
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", init);
    } else {
        init();
    }
})();
