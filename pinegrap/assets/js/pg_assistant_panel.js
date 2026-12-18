/**
 * Pinegrap - Enterprise Website Platform
 *
 * The panel's Assistant column (#assistant_panel,
 * pg_assistant_panel_column() in includes/fn/assistant_panel.php). The top
 * bar's button [data-pg-assistant-toggle] opens and shuts it, and below
 * 576 px the account menu's item [data-pg-assistant-open] opens it; Close,
 * and the back arrow on a phone, shut it. Each change is kept for the
 * session (api.php assistant_panel_state), so the next screen prints it as
 * it was left.
 *
 * Nothing is asked while it is shut. Open, one action assistant_talk_open
 * reads the talk, then pgAssistantTalk.mount() (pg_assistant_talk.js, the
 * same bundle) draws it; the talk is read again only while a request of it
 * runs.
 *
 * The address's #assistant (the bell's line for an answer that came while
 * it was shut) opens it.
 *
 * The writing box's picker opens another assistant's talk: it is read
 * again, and the choice is kept for the session with the open state.
 *
 * window.pgAssistantPanel.open(from, fresh, key) opens it from elsewhere on the
 * screen (the dashboard's Assistant card), with the talk read again when
 * fresh is set: a line was just written into it, and on key's talk.
 *
 * Opening puts the focus in the field, closing gives it back to the
 * button. Escape shuts the column only where it lies over the page or
 * covers it (below 1200 px), never where it is docked. Where it covers the
 * screen (below 768 px) the top bar, the menu and the screen behind it are
 * inert while it is open, so Tab stays in the column; dialogs, drawers and
 * menus opened from it sit outside them and still take the keys.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function () {
    "use strict";

    // A list's sort and rows shown as parts of the line the screen named
    // itself with ("Sort: Product Name ↑, Price ↓", "Rows shown: 1–50 /
    // 312"): the server reads them by the shape of their values
    // (ws_talk_screen_order()), since the labels are the person's language.
    // At most three levels; a heading loses the commas, brackets and dots
    // that would break the line. levels: [{sort, order}], headings: key =>
    // heading, shown: the rows loaded, total: the rows of the list.
    function listParts(levels, headings, shown, total, words) {
        var parts = [];
        var named = (levels || []).slice(0, 3).map(function (level) {
            var heading = String(headings[level.sort] || "").replace(/[,()\u00B7:]+/g, " ").replace(/\s+/g, " ").trim();

            return heading ? heading + " " + ((level.order === "desc") ? "\u2193" : "\u2191") : "";
        }).filter(Boolean);

        if (named.length) {
            parts.push(words.sort + ": " + named.join(", "));
        }
        if (shown > 0) {
            parts.push(words.rows + ": 1\u2013" + shown + " / " + Math.max(shown, total));
        }

        return parts;
    }

    window.pgAssistantListParts = listParts;

    function init() {
        var column = document.getElementById("assistant_panel");
        var toggle = document.querySelector("[data-pg-assistant-toggle]");

        if (!column || !window.pgAssistantTalk) {
            return;
        }

        var talkBox = column.querySelector(".pg-assistant-talk");
        var covering = window.matchMedia ? window.matchMedia("(max-width: 1199.98px)") : null;
        var phone = window.matchMedia ? window.matchMedia("(max-width: 767.98px)") : null;
        // What the column covers on a phone: its siblings, never itself.
        var behind = Array.prototype.filter.call(document.querySelectorAll(".software-navbar, .software-sidebar, .software-content"), function (node) {
            return !node.contains(column);
        });
        // null before the first reading, then "loading", "drawn" or "failed".
        var state = null;
        var talk = null;
        var opener = null;
        var focusWanted = false;
        // The assistant chosen in the picker; the server keeps it too.
        var chosen = "";
        // The assistant whose talk is drawn.
        var drawn = "";

        function isOpen() {
            return !column.hidden;
        }

        // Inert behind the column while it covers the screen; only what it
        // made inert itself is given back.
        function shield() {
            var on = isOpen() && !!phone && phone.matches;

            behind.forEach(function (node) {
                if (on && !node.hasAttribute("inert")) {
                    node.setAttribute("inert", "");
                    node.setAttribute("data-pg-assistant-inert", "");
                } else if (!on && node.hasAttribute("data-pg-assistant-inert")) {
                    node.removeAttribute("inert");
                    node.removeAttribute("data-pg-assistant-inert");
                }
            });
        }

        function keep(open) {
            pgAssistantTalk.send({action: "assistant_panel_state", open: open ? 1 : 0});
        }

        function failed(message) {
            state = "failed";
            talkBox.textContent = "";
            var line = document.createElement("p");
            line.className = "pg-text-2 pg-assistant-failed";
            line.setAttribute("role", "alert");
            line.textContent = message || column.getAttribute("data-pg-assistant-failed") || "";
            talkBox.appendChild(line);
        }

        // The record the screen named, as its kind and id, or else the list
        // or report it shows, as its source: all that leaves the screen.
        function opening() {
            var request = {action: "assistant_talk_open"};

            if (chosen) {
                request.assistant = chosen;
            }
            var kind = toggle ? (toggle.getAttribute("data-pg-assistant-kind") || "") : "";
            var id = toggle ? parseInt(toggle.getAttribute("data-pg-assistant-id") || "", 10) : 0;
            var source = toggle ? (toggle.getAttribute("data-pg-assistant-source") || "") : "";

            if (/^[a-z_]{1,32}$/.test(kind) && (id > 0)) {
                request.kind = kind;
                request.id = id;
            } else if (/^(report:)?[a-z_]{1,32}$/.test(source) && viewLine()) {
                request.view = source;
            }

            return request;
        }

        // The line the server built of the screen's list or report, with
        // the list's sort and rows shown as they are now: a heading click
        // sorts and a scroll loads rows without a reload.
        function viewLine() {
            var line = toggle ? (toggle.getAttribute("data-pg-assistant-view") || "") : "";
            var source = toggle ? (toggle.getAttribute("data-pg-assistant-source") || "") : "";
            var root = (line && source && (source.indexOf("report:") !== 0)) ? document.querySelector(".pg-list-table[data-pg-list-table]") : null;
            var list = root ? root.pgListTable : null;
            var words = null;

            try {
                words = JSON.parse(column.getAttribute("data-pg-assistant-list-words") || "null");
            } catch (e) {
                words = null;
            }

            if (!list || !words) {
                return line;
            }

            var headings = {};

            (list.model || []).forEach(function (item) {
                headings[item.key] = item.heading;
            });

            var shown = Array.prototype.filter.call(list.tbody.querySelectorAll("tr[data-pg-id]"), function (row) {
                return !row.hidden;
            }).length;
            var parts = listParts(list.levels, headings, shown, list.total || 0, words);

            return parts.length ? line + " \u00B7 " + parts.join(" \u00B7 ") : line;
        }

        function load() {
            state = "loading";
            column.setAttribute("aria-busy", "true");

            var request = opening();

            pgAssistantTalk.send(request).done(function (answer) {
                var data = (answer && answer.status === "success") ? answer.data : null;

                if (!data) {
                    failed(answer && answer.message);
                    return;
                }

                state = "drawn";
                drawn = data.assistant || "";

                // "Open in Workspace" lands on this assistant's talk there.
                var away = column.querySelector("[data-pg-assistant-workspace]");

                if (away && data.assistant) {
                    away.href = "workspace.php?assistant=" + encodeURIComponent(data.assistant);
                }

                talk = pgAssistantTalk.mount(column, data, {
                    id: "pg_assistant",
                    screen: column.getAttribute("data-pg-assistant-screen") || "",
                    // Read again when the line goes: the list may have
                    // been sorted or scrolled since.
                    view: viewLine,
                    // The list's or report's source, for the Context's
                    // This screen.
                    source: (request.view || ""),
                    // Lines asked in the Studio, the canvas, the Workspace or
                    // the dashboard fold.
                    here: "panel",
                    // The picker: that assistant's talk, kept for the session.
                    onPick: function (key) {
                        chosen = key;
                        pgAssistantTalk.send({action: "assistant_panel_state", open: 1, assistant: key});
                        if (talk) {
                            talk.pause();
                        }
                        talk = null;
                        focusWanted = true;
                        load();
                    }
                });

                if (talk && !isOpen()) {
                    talk.pause();
                }
                if (talk && focusWanted) {
                    talk.focus();
                }
                focusWanted = false;
            }).fail(function () {
                failed("");
            }).always(function () {
                column.removeAttribute("aria-busy");
            });
        }

        function open(from) {
            opener = from || toggle;
            column.hidden = false;
            document.body.classList.add("pg-assistant-open");
            if (toggle) {
                toggle.setAttribute("aria-pressed", "true");
            }
            keep(true);
            shield();

            if (state === null || state === "failed") {
                focusWanted = true;
                load();
            } else if (talk) {
                talk.resume();
                talk.focus();
            }
        }

        function shut() {
            column.hidden = true;
            document.body.classList.remove("pg-assistant-open");
            if (toggle) {
                toggle.setAttribute("aria-pressed", "false");
            }
            keep(false);
            shield();

            if (talk) {
                talk.pause();
            }

            var back = opener || toggle;
            opener = null;

            // The button is hidden below 576 px: the account menu's button.
            if (back && !back.offsetParent) {
                back = document.getElementById("user_menu_toggle") || back;
            }
            if (back && back.focus) {
                back.focus();
            }
        }

        if (toggle) {
            toggle.addEventListener("click", function () {
                if (isOpen()) {
                    shut();
                } else {
                    open(toggle);
                }
            });
        }

        column.querySelector(".pg-assistant-close").addEventListener("click", shut);
        column.querySelector(".pg-assistant-back").addEventListener("click", shut);

        document.addEventListener("click", function (event) {
            var item = (event.target && event.target.closest) ? event.target.closest("[data-pg-assistant-open]") : null;

            if (!item) {
                return;
            }

            event.preventDefault();
            var account = document.getElementById("user_menu_toggle");

            if (account && window.pgUI) {
                pgUI.menu.hide(account);
            }
            open(account || item);
        });

        // Escape shuts the column where it lies over the page or covers it;
        // a dialog or menu open in it takes the key first.
        document.addEventListener("keydown", function (event) {
            if ((event.key !== "Escape") || event.defaultPrevented || !isOpen() || !covering || !covering.matches) {
                return;
            }
            if (column.contains(document.activeElement) || (document.activeElement === document.body)) {
                shut();
            }
        });

        // Opened by another part of the screen. Fresh: the talk drawn
        // before the line was written is read again.
        window.pgAssistantPanel = {
            // key: the assistant whose talk to show (the dashboard card's
            // field wrote into it); another than the drawn one is read.
            open: function (from, fresh, key) {
                if (key && (key !== drawn)) {
                    chosen = key;
                    fresh = true;
                }
                if (fresh && (state === "drawn")) {
                    if (talk) {
                        talk.pause();
                    }
                    talk = null;
                    state = null;
                }

                if (!isOpen()) {
                    open(from);
                    return;
                }

                opener = from || opener;
                if (state === null || state === "failed") {
                    focusWanted = true;
                    load();
                } else if (talk) {
                    talk.focus();
                }
            }
        };

        // The bell's line opens the column with #assistant; the mark is
        // taken off the address so a reload does not open it again.
        function openFromAddress() {
            if (window.location.hash !== "#assistant") {
                return false;
            }
            if (window.history && window.history.replaceState) {
                window.history.replaceState(null, "", window.location.pathname + window.location.search);
            }
            if (!isOpen()) {
                open(toggle);
            } else if (talk) {
                talk.focus();
            }

            return true;
        }

        window.addEventListener("hashchange", openFromAddress);

        if (phone) {
            if (phone.addEventListener) {
                phone.addEventListener("change", shield);
            } else if (phone.addListener) {
                phone.addListener(shield);
            }
        }
        shield();

        // Printed open by the header: the talk is read, the focus stays
        // where the screen puts it.
        if (isOpen()) {
            load();
        }
        openFromAddress();
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", init);
    } else {
        init();
    }
})();
