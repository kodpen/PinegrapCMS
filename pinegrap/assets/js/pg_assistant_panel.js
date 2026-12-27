/**
 * Pinegrap - Enterprise Website Platform
 *
 * The panel's Assistant column (#assistant_panel,
 * pg_assistant_panel_column() in includes/fn/assistant_panel.php). The top
 * bar's button [data-pg-assistant-toggle] opens and shuts it, and the
 * account menu's item [data-pg-assistant-open] opens it; Close,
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
 * The head's eye button is "Watch my screen": off until the person presses
 * it, kept for the session as the chosen assistant is. While it is on, the
 * Context row shows "Watching this screen" with Stop, and each line sent
 * carries the screen's text (pgAssistantWatch, pg_assistant_watch.js) and
 * the fields an answer may fill (pgAssistantFill, pg_assistant_fill.js).
 *
 * While it is on, a connection of the person's own (Claude over MCP) may
 * look at the screen and offer values for its fields too
 * (includes/workspace/ai_screen_outside.php): window.pgAssistantScreen hangs
 * on the bell's look (check_unread_notifications(), backend.src.js), which
 * then goes every 10 s. Only the tab in front asks: not a hidden one, and of
 * two windows side by side the one last used. Under "Watching this screen"
 * one line says which connection looked at this screen last, and when.
 *
 * window.pgAssistantPanel.open(from, fresh, key) opens it from elsewhere on the
 * screen (the dashboard's Assistant card), with the talk read again when
 * fresh is set: a line was just written into it, and on key's talk.
 * catchUp(assistant) is for whatever else on the page wrote into the same
 * talk (the canvas's Assistant tab as it closes, a Workspace note's answer):
 * the column reads once what came after its last line; shut, when opened.
 * shown() is the assistant whose talk it shows, "" while it is shut; the
 * document hears each change as pg-assistant-shown ({assistant, read}).
 *
 * window.pgAssistantPanel.ask(ref) opens it with a record's tag ({token,
 * label, icon}) at the caret of its field: "Ask the assistant" of a
 * Workspace record's menu on a panel screen (workspace.js). A record
 * dragged onto the field puts its tag there the same way
 * (workspace_ref_drag.js, PGWsRefDrag.intoTalk()).
 *
 * window.pgAssistantPanel.guide(guide, from) opens it with what the talk
 * says first and examples that fill its field ({text, examples}): New flow's
 * card on the Flows screen (workspace_flow.js). aside() shuts it where it
 * lies over the page or covers it, unless its field holds words.
 *
 * Opening puts the focus in the field, closing gives it back to the
 * button. Escape shuts the column only where it lies over the page or
 * covers it (below 1200 px), never where it is docked, and only when no
 * window, drawer, menu or box stands over it: that one goes first. Where
 * it covers the screen (below 768 px) the top bar, the menu and the screen
 * behind it are inert while it is open, so Tab stays in the column;
 * dialogs, drawers and menus opened from it sit outside them and still
 * take the keys.
 *
 * While a modal window is open (Site Settings, any panel dialog) the column
 * lives in it, above its backdrop and inside its focus loop; Escape there
 * closes the window, and shutting the column gives the focus back inside
 * the window. The Workspace's flow layer (.ws-flow-layer, workspace.js) takes
 * it the same way, told by place(); Escape there shuts a column that lies
 * over the layer. body.pg-assistant-over (workspace.js) says that a docked
 * column would leave the Workspace's centre too narrow, so it lies over the
 * page at that width too. The talk, and every box of the column that was
 * scrolled, stands after a move where it stood before (remember()).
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

    function part(tag, className, text) {
        var node = document.createElement(tag);

        node.className = className;
        node.textContent = text || "";

        return node;
    }

    // "Watching this screen" with Stop. words: on, stop, picture_on; shot:
    // the tab goes as a picture too; onStop: the press.
    function watchingRow(words, shot, onStop) {
        var row = part("div", "pg-assistant-watching");
        var stop = part("button", "pg-button pg-button-quiet pg-button-sm no-popover", words.stop);

        stop.type = "button";
        stop.addEventListener("click", onStop);
        row.appendChild(part("span", "pg-pill pg-tone-teal", words.on));
        if (shot) {
            row.appendChild(part("span", "pg-pill pg-tone-teal", words.picture_on));
        }
        row.appendChild(stop);

        return row;
    }

    // The line of the last look put into its place, null for none. Its place
    // stands empty while the switch is on, so nothing below it moves. A long
    // name is cut, the time never: the whole is in the title.
    function lookedInto(line, looked) {
        line.textContent = "";
        line.title = looked ? looked.said : "";
        if (looked) {
            line.appendChild(part("span", "", looked.before));
            line.appendChild(part("bdi", "pg-assistant-looked-name", looked.name));
            line.appendChild(part("span", "", looked.after));
        }

        return line;
    }

    // The two rows as the column draws them, for the Design examples screen.
    window.pgAssistantWatching = function (words, looked, onStop) {
        var rows = document.createDocumentFragment();

        rows.appendChild(watchingRow(words, false, onStop));
        rows.appendChild(lookedInto(part("div", "pg-text-meta pg-assistant-looked"), looked));

        return rows;
    };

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
        // Where the column is printed, to come back to when a window closes.
        var home = column.parentNode;
        var homeNext = column.nextSibling;
        // The last element outside the column that had the focus.
        var lastOutside = null;
        // null before the first reading, then "loading", "drawn" or "failed".
        var state = null;
        var talk = null;
        var opener = null;
        var focusWanted = false;
        // A record's tag waiting for the field: put there once the talk is
        // drawn (ask()).
        var tagWanted = null;
        // The guide the talk is to open with, until it is drawn.
        var guideWanted = null;
        // The assistant chosen in the picker; the server keeps it too.
        var chosen = "";
        // The assistant whose talk is drawn.
        var drawn = "";
        // The readings asked for: only the last one's answer is drawn.
        var readings = 0;
        // Another window wrote into the talk while it was being read.
        var written = false;
        // Where the scrolled boxes of the column stood (remember()).
        var places = [];
        // Moved while a window was still closing: a field put in where the
        // page is inert loses its caret with the focus the window gives back.
        var caretWaits = false;
        // Where a line sent from here says it was asked, "" for the panel's
        // screen.
        var askedIn = column.getAttribute("data-pg-assistant-place") || "";
        // "Watch my screen": as the server printed it for the session.
        var watchButton = column.querySelector("[data-pg-assistant-watch]");
        var watching = !!watchButton && (watchButton.getAttribute("aria-pressed") === "true");
        var watchWords = {};

        try {
            watchWords = JSON.parse(column.getAttribute("data-pg-assistant-watch-words") || "{}") || {};
        } catch (e) {
            watchWords = {};
        }

        // The screen's text as it stands now; '' while the switch is off.
        function screenText() {
            return (watching && window.pgAssistantWatch) ? pgAssistantWatch.read(column, watchWords) : "";
        }

        // The screen's fields an answer may fill; '' while the switch is off.
        function screenForm() {
            return (watching && window.pgAssistantFill) ? pgAssistantFill.form(column) : "";
        }

        // "Also as a picture" (the switch's menu): this tab shared by the
        // browser, one frame with each line and each look.
        var picture = window.pgAssistantWatch ? pgAssistantWatch.picture : null;
        var pictureItem = column.querySelector("[data-pg-assistant-picture]");
        var pictureNote = "";

        function screenPicture() {
            return (watching && picture && picture.on()) ? picture.frame() : "";
        }

        function pictureSay(note) {
            pictureNote = note || "";
            var pill = column.querySelector(".pg-assistant-watching");
            if (pill) {
                pill.remove();
            }
            drawWatch();
        }

        function pictureSwitch() {
            if (!picture) {
                return;
            }
            if (picture.on()) {
                picture.stop();
                pictureSay("");
                return;
            }
            if (!watching) {
                watch(true);
            }
            pictureStart("");
        }

        // refused: what is said when the person or the browser said no.
        function pictureStart(refused) {
            return picture.start(function () {
                // Stopped in the browser: the text stays.
                pictureSay("");
            }).then(function () {
                pictureSay("");
            }, function (error) {
                var kind = error ? (error.message || error.name || "") : "";
                pictureSay((kind === "not_tab") ? watchWords.picture_tab : ((kind === "unsupported") ? watchWords.picture_none : refused));
            });
        }

        // The first frame, once the covers of the secret parts stand still;
        // the answer does not wait longer than this for it, milliseconds.
        var FRAME = 3000;

        function firstFrame(since) {
            var frame = screenPicture();

            if (frame || !watching || !picture || !picture.on() || (Date.now() - since > FRAME)) {
                return Promise.resolve(frame);
            }
            return new Promise(function (go) {
                window.setTimeout(go, 200);
            }).then(function () {
                return firstFrame(since);
            });
        }

        // The person's yes to an assistant's question about the screen
        // (pg_assistant_questions.js), called in their press: the browser
        // asks for the tab only there. What is read goes with the answer,
        // which turns the switch on. Resolves with fields for the answer and
        // done(on), called with what came of it; null once "Stop" was pressed
        // meanwhile.
        function watchAsked(kind) {
            var before = watching;

            watching = true;
            drawWatch();

            return ((picture && kind === "picture") ? pictureStart(watchWords.picture_no).then(function () {
                return firstFrame(Date.now());
            }) : Promise.resolve("")).then(function (frame) {
                if (!watching) {
                    return null;
                }

                var text = screenText();
                var fields = text ? {screen_view: text, screen_form: screenForm()} : {};

                if (text && frame) {
                    fields.screen_picture = frame;
                }

                return {fields: fields, done: function (on) {
                    if (on) {
                        if (tabs && watching) {
                            tabs.postMessage({on: true});
                        }
                        lookLater(0);
                    } else if (!before) {
                        watching = false;
                        pictureNote = "";
                        drawWatch();
                    }
                }};
            });
        }

        if (pictureItem) {
            pictureItem.addEventListener("click", pictureSwitch);
        }

        // The switch is the session's, so every open tab follows it: a tab
        // left on would go on reading its screen after "Stop" elsewhere.
        var tabs = null;

        try {
            tabs = window.BroadcastChannel ? new BroadcastChannel("pg_assistant_watch") : null;
        } catch (e) {
            tabs = null;
        }
        if (tabs) {
            tabs.onmessage = function (event) {
                var on = !!(event.data && event.data.on);

                // No switch on this screen: nothing of it is read.
                if (watchButton && (on !== watching)) {
                    watching = on;
                    pictureNote = "";
                    drawWatch();
                }
            };
        }

        // ── A look at the screen, and values for it, from outside the talk

        var FRONT = "pg_assistant_front";
        // The next look at the bell, and how long the tab in front counts as
        // such without a word of it, milliseconds.
        var NEXT = 10000;
        var HOLDS = 25000;
        var me = window.pgAssistantFill ? pgAssistantFill.page : "";
        var outsideBox = column.querySelector(".pg-assistant-outside");
        var outside = (me && outsideBox) ? pgAssistantFill.outside(outsideBox, column, pgAssistantTalk.send) : null;
        var nextLook = 0;
        var looking = false;
        // Who looked last: its line, what it shows, and the place that
        // speaks it. The line is put back with each drawing of the talk, so
        // it is not the live one.
        var SPOKEN = "pg_assistant_looked";
        var lookedLine = part("div", "pg-text-meta pg-assistant-looked");
        var lookedNow = null;
        var lookedSaid = part("div", "visually-hidden");
        var lookedQuiet = 0;

        lookedSaid.setAttribute("role", "status");
        column.appendChild(lookedSaid);

        // The screen this is, for the server to compare: its file and its
        // record, or its address where it names no record. Another record of
        // the same file is another screen.
        function where() {
            var kind = toggle ? toggle.getAttribute("data-pg-assistant-kind") : "";
            var id = toggle ? toggle.getAttribute("data-pg-assistant-id") : "";

            return (column.getAttribute("data-pg-assistant-screen") || "") + "|" + ((kind && id) ? kind + ":" + id : window.location.search);
        }

        // Each look is spoken once in this browser: not with every poll, nor
        // when its screen is opened again.
        function speakLooked(looked) {
            try {
                if (window.localStorage.getItem(SPOKEN) === looked.id) {
                    return;
                }
                window.localStorage.setItem(SPOKEN, looked.id);
            } catch (e) {
                if (lookedNow && lookedNow.id === looked.id) {
                    return;
                }
            }
            lookedSaid.textContent = looked.said;
            // Spoken, it is not met a second time beside the line.
            window.clearTimeout(lookedQuiet);
            lookedQuiet = window.setTimeout(function () {
                lookedSaid.textContent = "";
            }, 10000);
        }

        function setLooked(looked) {
            if ((lookedNow ? lookedNow.id + lookedNow.said : "") === (looked ? looked.id + looked.said : "")) {
                return;
            }
            if (looked) {
                speakLooked(looked);
            } else {
                lookedSaid.textContent = "";
            }
            lookedNow = looked;
            lookedInto(lookedLine, looked);
        }

        function reachable() {
            return !!outside && watching && isOpen() && !document.hidden;
        }

        // Is this the tab in front? claim: it was just used.
        function inFront(claim) {
            var mark = null;

            try {
                mark = JSON.parse(window.localStorage.getItem(FRONT) || "null");
                if (!claim && mark && (mark.id !== me) && ((Date.now() - mark.at) < HOLDS) && (mark.at <= Date.now() + 5000)) {
                    return false;
                }
                window.localStorage.setItem(FRONT, JSON.stringify({id: me, at: Date.now()}));
            } catch (e) {
                return true;
            }

            return true;
        }

        function leaveFront() {
            try {
                if ((JSON.parse(window.localStorage.getItem(FRONT) || "null") || {}).id === me) {
                    window.localStorage.removeItem(FRONT);
                }
            } catch (e) {
                return;
            }
        }

        function lookLater(wait) {
            window.clearTimeout(nextLook);
            nextLook = reachable() ? window.setTimeout(function () {
                if (reachable() && inFront() && (typeof window.check_unread_notifications === "function")) {
                    window.check_unread_notifications("screen_check");
                }
                lookLater(NEXT);
            }, wait) : 0;
        }

        ["focus", "pointerdown", "keydown"].forEach(function (name) {
            window.addEventListener(name, function () {
                if (reachable()) {
                    inFront(true);
                }
            }, true);
        });
        window.addEventListener("pagehide", leaveFront);
        document.addEventListener("visibilitychange", function () {
            if (document.hidden) {
                leaveFront();
            }
            lookLater(NEXT);
        });

        window.pgAssistantScreen = {
            // What the bell's look says of this tab; null for nothing.
            asks: function () {
                return (reachable() && inFront()) ? {page: me, where: where()} : null;
            },
            // What it brought: a look wants the screen, a fill waits here.
            // Null when the look did not ask, or the session says no.
            frame: function (got) {
                lookLater(NEXT);
                if (!got || !reachable()) {
                    return;
                }
                outside.set(got.fill || null);
                setLooked(got.looked || null);
                if (got.look && !looking) {
                    looking = true;
                    pgAssistantTalk.send({action: "assistant_screen", "do": "look", text: screenText(), form: screenForm(), title: pgAssistantFill.title(), screen: column.getAttribute("data-pg-assistant-screen") || "", where: where()}).always(function () {
                        looking = false;
                    });
                }
            }
        };

        // The pill in the Context row while the switch is on: the row is
        // drawn again with each talk, so the pill is put back after it.
        function drawWatch() {
            var row = column.querySelector(".pg-assistant-context");
            var pill = column.querySelector(".pg-assistant-watching");

            // No sharing outlives the switch: turned off in another tab, a
            // keep that failed, or "Stop" while the browser still asked.
            if (!watching && picture && picture.on()) {
                picture.stop();
            }
            if (!watching && outside) {
                outside.drop();
                setLooked(null);
                leaveFront();
            }
            if (watchButton) {
                watchButton.setAttribute("aria-pressed", watching ? "true" : "false");
                var eye = watchButton.querySelector(".bi");
                if (eye) {
                    eye.className = "bi " + (watching ? "bi-eye-fill" : "bi-eye");
                }
            }
            if (pictureItem) {
                var can = !!picture && picture.can();
                pictureItem.setAttribute("aria-checked", (watching && can && picture.on()) ? "true" : "false");
                pictureItem.disabled = !can;
                pictureItem.title = can ? "" : (watchWords.picture_none || "");
            }
            if (!watching || !row) {
                if (pill) {
                    pill.remove();
                }
                lookedLine.remove();
                return;
            }
            if (pill) {
                return;
            }

            pill = watchingRow(watchWords, !!picture && picture.on(), function () {
                watch(false);
                if (watchButton) {
                    watchButton.focus();
                }
            });
            if (pictureNote) {
                var note = document.createElement("span");
                note.className = "pg-text-meta";
                note.setAttribute("role", "status");
                note.textContent = pictureNote;
                pill.appendChild(note);
            }
            row.insertBefore(pill, row.firstChild);
            row.insertBefore(lookedLine, pill.nextSibling);
            row.hidden = false;
        }

        // The switch is drawn at once, then as the session kept it: a keep
        // that failed shows off here instead of on the next screen.
        function watch(on) {
            var before = watching;
            var asked = !!on;

            // Off ends the picture too.
            if (!asked && picture) {
                picture.stop();
                pictureNote = "";
            }
            watching = asked;
            drawWatch();
            pgAssistantTalk.send({action: "assistant_panel_state", open: isOpen() ? 1 : 0, watch: asked ? 1 : 0}).done(function (answer) {
                var kept = (answer && answer.status === "success" && answer.data) ? !!answer.data.watch : before;

                if (tabs && watching === asked) {
                    tabs.postMessage({on: kept});
                }
                // A later press has its own answer coming.
                if (watching === asked && kept !== asked) {
                    watching = kept;
                    drawWatch();
                }
                lookLater(0);
            }).fail(function () {
                if (watching === asked) {
                    watching = before;
                    drawWatch();
                }
            });
        }

        if (watchButton) {
            watchButton.addEventListener("click", function () {
                watch(!watching);
            });
        }

        function isOpen() {
            return !column.hidden;
        }

        // The assistant whose talk is on the screen, or is being read.
        function shownKey() {
            return isOpen() ? (((state === "loading") && chosen) || drawn || chosen) : "";
        }

        // read: its lines are drawn, so nothing of it waits unread.
        function tell() {
            document.dispatchEvent(new CustomEvent("pg-assistant-shown", {detail: {assistant: shownKey(), read: isOpen() && (state === "drawn")}}));
        }

        // Does the column lie over the page or cover it? Docked, it does not.
        function over() {
            return (!!covering && covering.matches) || (!host() && document.body.classList.contains("pg-assistant-over"));
        }

        // The window the column lives in while one is open, or null.
        function host() {
            return (column.parentNode === home) ? null : column.parentNode;
        }

        // Inert behind the column while it covers the screen; only what it
        // made inert itself is given back. Inside a window, the window's own
        // parts lie behind it too.
        function shield(off) {
            var on = !off && isOpen() && !!phone && phone.matches;
            var parts = behind.slice();

            if (host()) {
                Array.prototype.forEach.call(host().children, function (node) {
                    if (node !== column) {
                        parts.push(node);
                    }
                });
            }

            parts.forEach(function (node) {
                if (on && !node.hasAttribute("inert")) {
                    node.setAttribute("inert", "");
                    node.setAttribute("data-pg-assistant-inert", "");
                } else if (!on && node.hasAttribute("data-pg-assistant-inert")) {
                    node.removeAttribute("inert");
                    node.removeAttribute("data-pg-assistant-inert");
                }
            });
        }

        // A modal window (Site Settings, any panel dialog) lays its backdrop
        // over the page and makes everything outside it inert, the column
        // too. While one is open the column lives in the top one, so it stays
        // above the backdrop and takes the pointer, the keys and the focus;
        // it goes back to its place as that window starts closing. Its fixed
        // place is the screen's, as an open dialog has no transform. A window
        // opened from the column sits inside it and is left alone; a drawer
        // (the bell's) lies over the column's own edge and is left alone too.
        // Where the column is not docked it would cover a window that one of
        // its own cards opened (Compare, "Apply 2 changes?"): that window
        // stands over the column, which waits behind it.
        var pressedHere = false;

        ["pointerdown", "keydown"].forEach(function (name) {
            document.addEventListener(name, function (event) {
                pressedHere = !!(event.target && event.target.nodeType === 1 && column.contains(event.target));
            }, true);
        });
        document.addEventListener("show.bs.dialog", function (event) {
            if (event.target && event.target.toggleAttribute) {
                event.target.toggleAttribute("data-pg-assistant-own", pressedHere);
            }
        });

        function covered(node) {
            return node.hasAttribute("data-pg-assistant-own") && over();
        }

        function modal(node) {
            try {
                return node.matches(":modal");
            } catch (e) {
                return !node.classList.contains("dialog-nonmodal");
            }
        }

        function hostWanted() {
            var open = document.querySelectorAll("dialog.dialog[open]");

            for (var i = open.length - 1; i >= 0; i--) {
                if (!open[i].classList.contains("hiding") && !column.contains(open[i]) && modal(open[i])) {
                    return covered(open[i]) ? null : open[i];
                }
            }

            // A layer over the whole page (the Workspace's flow layer) makes
            // the page inert as a modal window does.
            return document.querySelector(".ws-flow-layer:not(.hiding)");
        }

        // A box put in elsewhere, or not drawn, loses its scroll place, and
        // a field its caret; the focus stays where it is. The
        // talk is always among them: at its end it stays there, however
        // long it has become. A column not drawn has no places to read, so
        // those of before stay.
        function remember() {
            if (!column.getClientRects().length) {
                return;
            }
            places = Array.prototype.filter.call(column.querySelectorAll("*"), function (node) {
                return (node === talkBox) || node.scrollTop || node.scrollLeft || ((node.tagName === "TEXTAREA") && node.value);
            }).map(function (node) {
                return {node: node, top: node.scrollTop, left: node.scrollLeft, end: (node === talkBox) && ((node.scrollHeight - node.scrollTop - node.clientHeight) < 4), caret: (node.tagName === "TEXTAREA") ? [node.selectionStart, node.selectionEnd] : null};
            });
        }

        function restore(fieldsAlone) {
            places.forEach(function (one) {
                if (fieldsAlone && !one.caret) {
                    return;
                }
                // Before the scroll place: it may bring its line into sight.
                if (one.caret) {
                    one.node.setSelectionRange(one.caret[0], one.caret[1]);
                }
                one.node.scrollTop = one.end ? one.node.scrollHeight : one.top;
                one.node.scrollLeft = one.left;
            });
        }

        function place() {
            var wanted = hostWanted();
            var now = host();

            if (wanted === now) {
                return;
            }
            remember();
            shield(true);
            if (now) {
                now.classList.remove("pg-assistant-host");
            }
            if (wanted) {
                wanted.appendChild(column);
                wanted.classList.add("pg-assistant-host");
            } else {
                home.insertBefore(column, (homeNext && homeNext.parentNode === home) ? homeNext : null);
            }
            restore();
            caretWaits = !!document.querySelector("dialog.hiding[open]");
            shield();
        }

        document.addEventListener("shown.bs.dialog", place);
        // Bootstrap marks the window .hiding right after its hide event, when
        // no listener stopped it.
        document.addEventListener("hide.bs.dialog", function () {
            window.setTimeout(place, 0);
        });
        // Bootstrap gives the focus back to the window's opener once it has
        // closed; where the column covers the screen that opener is inert
        // behind it, so the focus goes to the column's field.
        document.addEventListener("hidden.bs.dialog", function () {
            if (!host() && isOpen() && phone && phone.matches && talk && !column.contains(document.activeElement)) {
                talk.focus();
            }
        });
        // A dialog closed without Bootstrap; close does not bubble.
        document.addEventListener("close", function (event) {
            if (event.target && event.target.tagName === "DIALOG") {
                place();
                if (caretWaits) {
                    restore(true);
                    caretWaits = false;
                }
            }
        }, true);
        document.addEventListener("focusin", function (event) {
            if (event.target && event.target.nodeType === 1 && !column.contains(event.target)) {
                lastOutside = event.target;
            }
        });

        // The assistant goes with it once one was chosen here, so the next
        // screen opens on the same one.
        function keep(open) {
            var kept = {action: "assistant_panel_state", open: open ? 1 : 0};

            if (chosen) {
                kept.assistant = chosen;
            }
            pgAssistantTalk.send(kept).always(function () {
                lookLater(0);
            });
        }

        // The waiting tag into the field, where the drag puts one.
        function putTag() {
            var ref = tagWanted;
            var field = column.querySelector("#pg_assistant_field");

            tagWanted = null;
            if (ref && talk) {
                talk.begin("");
            }
            if (ref && field && window.PGWsRefDrag && window.PGWsRefDrag.intoTalk) {
                window.PGWsRefDrag.intoTalk(field, ref);
            }
        }

        function failed(message) {
            state = "failed";
            tell();
            tagWanted = null;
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
            var text = screenText();
            if (text) {
                request.watch_chars = text.length;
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
            tell();

            var request = opening();
            var reading = ++readings;

            pgAssistantTalk.send(request).done(function (answer) {
                // Another assistant's talk was asked for meanwhile.
                if (reading !== readings) {
                    return;
                }

                var data = (answer && answer.status === "success") ? answer.data : null;

                if (!data) {
                    failed(answer && answer.message);
                    return;
                }

                state = "drawn";
                drawn = data.assistant || "";

                talk = pgAssistantTalk.mount(column, data, {
                    id: "pg_assistant",
                    place: askedIn,
                    screen: column.getAttribute("data-pg-assistant-screen") || "",
                    // Read again when the line goes: the list may have
                    // been sorted or scrolled since.
                    view: viewLine,
                    // The list's or report's source, for the Context's
                    // This screen.
                    source: (request.view || ""),
                    // While "Watch my screen" is on, the screen's text goes
                    // with each line, read as the line goes.
                    extra: function () {
                        var text = screenText();
                        var frame = text ? screenPicture() : "";
                        var sent = text ? {screen_view: text} : {};
                        var fields = text ? screenForm() : "";

                        if (fields) {
                            sent.screen_form = fields;
                        }

                        if (frame) {
                            sent.screen_picture = frame;
                        }

                        return sent;
                    },
                    watched: function () {
                        return screenText().length;
                    },
                    // An assistant looking at the screen again while it
                    // works gets the text as the screen stands now, and the
                    // fields that may be filled on it.
                    look: function () {
                        var text = screenText();

                        return text ? {text: text, form: screenForm()} : "";
                    },
                    watchAsked: watchButton ? watchAsked : null,
                    // With "Also as a picture", a frame beside it.
                    lookPicture: function () {
                        return screenPicture();
                    },
                    // The values an answer writes into this screen, and
                    // their card (pg_assistant_fill.js).
                    under: function (item) {
                        return window.pgAssistantFill ? pgAssistantFill.under(item, column, pgAssistantTalk.send) : null;
                    },
                    // Lines asked in the Studio, the canvas or the dashboard
                    // fold.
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

                drawWatch();
                tell();

                if (talk && !isOpen()) {
                    talk.pause();
                }
                if (talk && focusWanted) {
                    talk.focus();
                }
                focusWanted = false;
                if (talk && guideWanted) {
                    talk.guide(guideWanted);
                }
                guideWanted = null;
                if (talk && tagWanted) {
                    putTag();
                }
                if (talk && written) {
                    talk.catchUp();
                }
                written = false;
            }).fail(function () {
                if (reading === readings) {
                    failed("");
                }
            }).always(function () {
                if (reading === readings) {
                    column.removeAttribute("aria-busy");
                }
            });
        }

        function open(from) {
            opener = from || toggle;
            column.hidden = false;
            document.body.classList.add("pg-assistant-open");
            restore();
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
            tell();
        }

        // What opened the column, drawn again since (a row of the Workspace's
        // list): the same row as it stands now, else the button.
        function standing(node) {
            var key = (node && !node.isConnected) ? node.getAttribute("data-ws-side-key") : "";

            if (!key) {
                return (node && node.isConnected) ? node : toggle;
            }

            return Array.prototype.filter.call(document.querySelectorAll("[data-ws-side-key]"), function (row) {
                return row.getAttribute("data-ws-side-key") === key;
            })[0] || toggle;
        }

        function shut() {
            remember();
            column.hidden = true;
            document.body.classList.remove("pg-assistant-open");
            if (toggle) {
                toggle.setAttribute("aria-pressed", "false");
            }
            keep(false);
            shield();
            tell();

            if (talk) {
                talk.pause();
            }

            var back = standing(opener);
            opener = null;

            // Inside a window the page behind it is inert: the focus goes
            // back where it was in the window, else to the window.
            if (host()) {
                back = (lastOutside && host().contains(lastOutside)) ? lastOutside : host();
            }

            // The button is hidden below 360 px: the account menu's button.
            if (back && !back.offsetParent && !host()) {
                back = document.getElementById("user_menu_toggle") || back;
            }
            if (back && back.focus) {
                back.focus();
            }
            // A row of the main menu, shut again on a phone, takes no focus.
            if (!host() && toggle && (document.activeElement !== back)) {
                toggle.focus();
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

        // A window or drawer that stands over the column: one it does not
        // live in.
        function windowAbove() {
            return Array.prototype.some.call(document.querySelectorAll("dialog[open]"), function (node) {
                return !node.contains(column);
            });
        }

        // Escape shuts the column where it lies over the page or covers it;
        // a dialog or menu open in it takes the key first. Inside a window the
        // key is the window's: it closes the window, not the column; the
        // flow layer leaves the column its own.
        document.addEventListener("keydown", function (event) {
            if ((event.key !== "Escape") || event.defaultPrevented || !isOpen() || (host() && (host().tagName === "DIALOG")) || !over()) {
                return;
            }
            // The key goes to the topmost thing only: a window is closed after
            // this, by pg_ui.js; a menu or box takes it here.
            if (windowAbove() || pgAssistantTalk.escapeOpen(document, column)) {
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
                var other = !!key && (key !== ((state === "loading") ? chosen : drawn));

                if (other) {
                    chosen = key;
                }
                if ((other && state) || (fresh && (state === "drawn"))) {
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
                if (other) {
                    keep(true);
                }
                if (state === null || state === "failed") {
                    focusWanted = true;
                    load();
                } else if (talk) {
                    talk.focus();
                }
            },
            // ref: a record's tag for the field, put there at once when the
            // talk is drawn, else once it is.
            ask: function (ref, from) {
                tagWanted = ref || null;
                window.pgAssistantPanel.open(from, false);
                if (state === "drawn" && talk) {
                    putTag();
                }
            },
            guide: function (guide, from) {
                guideWanted = guide || null;
                window.pgAssistantPanel.open(from, false);
                if (state === "drawn" && talk && guideWanted) {
                    talk.guide(guideWanted);
                    guideWanted = null;
                }
            },
            aside: function () {
                var field = column.querySelector(".pg-assistant-field");

                if (!isOpen() || host() || !over() || (field && field.value.trim())) {
                    return false;
                }
                shut();

                return true;
            },
            // key: the assistant whose talk was written into. Shut, the talk
            // keeps that it is behind and reads when it is opened.
            catchUp: function (key) {
                if (state === "loading") {
                    written = true;
                } else if ((state === "drawn") && talk && (!key || (key === drawn))) {
                    talk.catchUp();
                }
            },
            shown: shownKey,
            // A layer over the page opened or is about to close.
            place: place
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
        // A screen opened with the focus is the one in front.
        if (reachable() && document.hasFocus()) {
            inFront(true);
        }
        // The bell's look on load may have gone before the column stood.
        lookLater(1000);
        openFromAddress();
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", init);
    } else {
        init();
    }
})();
