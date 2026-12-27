/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Watch my screen" beside a talk: the head's eye button
 * ([data-pg-assistant-watch]) with its menu's "Also as a picture"
 * ([data-pg-assistant-picture]), both printed by
 * includes/fn/assistant_panel.php, and "Watching this screen" with Stop in
 * the Context row. Off until the person presses it; every open tab follows
 * the session's switch, and nothing is read or shared while it is off. What
 * is read comes from the place itself (opts.text, opts.form). An assistant
 * that is shown no pictures gets the text alone, and the menu says so.
 * A place that keeps something back marks it data-pg-unwatched: "screen"
 * (nothing is read, and the pill says it) or "part" (a line under it says
 * it).
 *
 * window.pgAssistantWatchSwitch.attach(opts) answers {on, text, form,
 * frame, sent, look, asked, draw}. opts: root (holds the button, the menu
 * and the Context row), words, text(), form(), sees() (the assistant is
 * shown pictures), keep(on) (posts the switch, a jQuery promise), line (a
 * row under the pill), off() (it is off), kept() (the session has it).
 * row(words, shot, onStop, unread) draws the pill's row alone.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function () {
    "use strict";

    // The panel's talk and the Studio's Assistant tab both bring it: one is enough.
    if (window.pgAssistantWatchSwitch) {
        return;
    }

    // How long an answer waits for the first frame, while the covers of the
    // secret parts come to stand still, milliseconds.
    var FRAME = 3000;

    function part(tag, className, text) {
        var node = document.createElement(tag);

        node.className = className;
        node.textContent = text || "";

        return node;
    }

    // "Watching this screen" with Stop. words: on, stop, picture_on; shot:
    // the tab goes as a picture too; onStop: the press; unread: what the
    // screen keeps back (keptBack()), said in place of the pill or beside it.
    function watchingRow(words, shot, onStop, unread) {
        var row = part("div", "pg-assistant-watching");
        var stop = part("button", "pg-button pg-button-quiet pg-button-sm no-popover", words.stop);

        stop.type = "button";
        stop.addEventListener("click", onStop);
        if (unread === "screen") {
            row.appendChild(part("span", "pg-pill", words.unread)).setAttribute("role", "status");
        } else {
            row.appendChild(part("span", "pg-pill pg-tone-teal", words.on));
        }
        if (shot && (unread !== "screen")) {
            row.appendChild(part("span", "pg-pill pg-tone-teal", words.picture_on));
        }
        row.appendChild(stop);
        if (unread === "part") {
            var line = part("span", "pg-text-meta pg-assistant-unread", words.unread_part);

            line.setAttribute("role", "status");
            row.appendChild(line);
        }

        return row;
    }

    // What the screen keeps back now: "screen", "part" or "" for nothing.
    function keptBack() {
        var found = "";

        Array.prototype.some.call(document.querySelectorAll("[data-pg-unwatched]"), function (node) {
            if (node.getClientRects().length) {
                found = (node.getAttribute("data-pg-unwatched") === "screen") ? "screen" : "part";
            }
            return found === "screen";
        });

        return found;
    }

    function attach(opts) {
        var root = opts.root;
        var watchWords = opts.words;
        var watchButton = root.querySelector("[data-pg-assistant-watch]");
        // As the server printed it for the session.
        var watching = !!watchButton && (watchButton.getAttribute("aria-pressed") === "true");
        // "Also as a picture": this tab shared by the browser, one frame
        // with each line and each look.
        var picture = pgAssistantWatch.picture;
        var pictureItem = root.querySelector("[data-pg-assistant-picture]");
        var pictureUnseen = root.querySelector("[data-pg-assistant-picture-unseen]");
        var pictureNote = "";
        // The switch is the session's, so every open tab follows it: a tab
        // left on would go on reading its screen after "Stop" elsewhere.
        var tabs = null;
        // Follows the marks while the switch is on.
        var marks = null;
        var drawnUnread = "";

        // The screen's text as it stands now; '' while the switch is off. Of
        // a screen that is not watched only that is told, so the assistant
        // does not answer as if it had seen it.
        function screenText() {
            if (!watching) {
                return "";
            }
            return (keptBack() === "screen") ? "(this screen is not read)" : opts.text();
        }

        // The screen's fields an answer may fill; '' while the switch is off.
        function screenForm() {
            return (watching && (keptBack() !== "screen")) ? opts.form() : "";
        }

        function screenPicture() {
            return (watching && picture.on() && (keptBack() !== "screen")) ? picture.frame() : "";
        }

        // What goes with a line: the text, and beside it the fields and the
        // frame.
        function sent() {
            var text = screenText();
            var frame = text ? screenPicture() : "";
            var fields = text ? screenForm() : "";
            var out = text ? {screen_view: text} : {};

            if (fields) {
                out.screen_form = fields;
            }
            if (frame) {
                out.screen_picture = frame;
            }

            return out;
        }

        function look() {
            var text = screenText();

            return text ? {text: text, form: screenForm()} : "";
        }

        function pictureSay(note) {
            pictureNote = note || "";
            var pill = root.querySelector(".pg-assistant-watching");
            if (pill) {
                pill.remove();
            }
            drawWatch();
        }

        function pictureSwitch() {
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

        // The first frame, once the covers of the secret parts stand still.
        function firstFrame(since) {
            var frame = screenPicture();

            if (frame || !watching || !picture.on() || (keptBack() === "screen") || (Date.now() - since > FRAME)) {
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

            return (((kind === "picture") && opts.sees()) ? pictureStart(watchWords.picture_no).then(function () {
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
                        opts.kept();
                    } else if (!before) {
                        watching = false;
                        pictureNote = "";
                        drawWatch();
                    }
                }};
            });
        }

        // The pill follows what the screen keeps back as it comes and goes.
        function follow() {
            if ((watching === !!marks) || !window.MutationObserver) {
                return;
            }
            if (!watching) {
                marks.disconnect();
                marks = null;
                return;
            }
            marks = new window.MutationObserver(function () {
                if (keptBack() !== drawnUnread) {
                    drawWatch();
                }
            });
            marks.observe(document.body, {subtree: true, childList: true, attributes: true, attributeFilter: ["data-pg-unwatched", "hidden", "class"]});
        }

        // The pill in the Context row while the switch is on: the row is
        // drawn again with each talk, so the pill is put back after it.
        function drawWatch() {
            var row = root.querySelector(".pg-assistant-context");
            var pill = root.querySelector(".pg-assistant-watching");

            // No sharing outlives the switch: turned off in another tab, a
            // keep that failed, or "Stop" while the browser still asked.
            // Nor an assistant that is shown no pictures.
            if ((!watching || !opts.sees()) && picture.on()) {
                picture.stop();
            }
            if (!watching) {
                opts.off();
            }
            follow();
            if (watchButton) {
                watchButton.setAttribute("aria-pressed", watching ? "true" : "false");
                var eye = watchButton.querySelector(".bi");
                if (eye) {
                    eye.className = "bi " + (watching ? "bi-eye-fill" : "bi-eye");
                }
            }
            if (pictureItem) {
                var can = picture.can() && opts.sees();
                pictureItem.setAttribute("aria-checked", (watching && can && picture.on()) ? "true" : "false");
                pictureItem.disabled = !can;
                pictureItem.title = (can || !opts.sees()) ? "" : (watchWords.picture_none || "");
                if (pictureUnseen) {
                    pictureUnseen.hidden = !!opts.sees();
                }
            }

            var held = watching ? keptBack() : "";
            var same = (held === drawnUnread);

            drawnUnread = held;
            if (!watching || !row) {
                if (pill) {
                    pill.remove();
                }
                opts.line.remove();
                return;
            }
            if (pill && same) {
                return;
            }
            if (pill) {
                pill.remove();
            }
            pill = watchingRow(watchWords, picture.on(), function () {
                watch(false);
                if (watchButton) {
                    watchButton.focus();
                }
            }, held);
            if (pictureNote) {
                var note = part("span", "pg-text-meta", pictureNote);
                note.setAttribute("role", "status");
                pill.appendChild(note);
            }
            row.insertBefore(pill, row.firstChild);
            row.insertBefore(opts.line, pill.nextSibling);
            row.hidden = false;
        }

        // The switch is drawn at once, then as the session kept it: a keep
        // that failed shows off here instead of on the next screen.
        function watch(on) {
            var before = watching;
            var asked = !!on;

            // Off ends the picture too.
            if (!asked) {
                picture.stop();
                pictureNote = "";
            }
            watching = asked;
            drawWatch();
            opts.keep(asked).done(function (answer) {
                var kept = (answer && answer.status === "success" && answer.data) ? !!answer.data.watch : before;

                if (tabs && watching === asked) {
                    tabs.postMessage({on: kept});
                }
                // A later press has its own answer coming.
                if (watching === asked && kept !== asked) {
                    watching = kept;
                    drawWatch();
                }
                opts.kept();
            }).fail(function () {
                if (watching === asked) {
                    watching = before;
                    drawWatch();
                }
            });
        }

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
        if (pictureItem) {
            pictureItem.addEventListener("click", pictureSwitch);
        }
        if (watchButton) {
            watchButton.addEventListener("click", function () {
                watch(!watching);
            });
        }

        return {
            on: function () {
                return watching;
            },
            text: screenText,
            form: screenForm,
            frame: screenPicture,
            sent: sent,
            look: look,
            asked: watchButton ? watchAsked : null,
            draw: drawWatch
        };
    }

    window.pgAssistantWatchSwitch = {attach: attach, row: watchingRow};
})();
