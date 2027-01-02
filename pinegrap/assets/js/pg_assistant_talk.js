/**
 * Pinegrap - Enterprise Website Platform
 *
 * A person's talk with an assistant, drawn into any holder in the panel's
 * look (window.pgAssistantTalk.mount(el, data, opts)): the about line, the
 * talk and the writing box, from the answer of the api.php action
 * assistant_talk_open (includes/fn/assistant_panel.php), whose words come
 * translated from the server.
 *
 * The talk: a day line when the day changes, a place line when the place a
 * line was asked from changes, the person's words in a filled bubble at the
 * right and the answer as plain text at the left; the newest lines, with
 * "Show earlier" above them. Lines asked in another place than the
 * holder's (opts.here: "panel") are one folded row a run, "Studio · Home
 * page · 6 lines", that opens them where it stands. While a request of the
 * talk runs a line says "Working…" (later, that the answer will come
 * here), Stop stands beside Send and the talk is read again every few
 * seconds; nothing is asked otherwise. A line sent meanwhile goes into the
 * running work and carries its mark, "Waiting for the next step", then
 * "Taken into the work" (item.added), and under the mark of the first few
 * a short answer (item.short). "+" picks a file that goes with the next
 * line (assistant_talk_attach, the Workspace's upload); where the screen
 * printed the picker (pg_picker.js) and the server offers it
 * (data.library), "+" is a menu of two, "From this device" and "From the
 * file manager", the latter a copy of a file the picker gave (kind
 * channel_file). Under an answer
 * stand its work list, its proposals' cards and its link buttons (the
 * questions it asks before a job stand over the box as a stack of cards,
 * pg_assistant_questions.js), and the
 * assistant's name is the picker (pg_assistant_cards.js); choosing another
 * assistant calls opts.onPick(key).
 *
 * The Context row, the ring, the More menu and the commands typed with
 * "/" are pgAssistantContext's (pg_assistant_context.js); a command runs
 * through assistant_talk_command and its answer is a quiet line kept only
 * until the next load. After New conversation the talk is empty again; the
 * conversations before stand in the list pgAssistantConversations draws in
 * the talk's place (pg_assistant_conversations.js). The server names the
 * floor the talk begins after: another one than the drawn talk's says that
 * a New conversation was pressed elsewhere, and the talk is read again.
 * Each answer names the moment it was read at; the next reading sends it
 * and is told the reactions that changed since on the lines drawn already
 * (takeReactions()).
 *
 * A line of the person or the assistant (not a quiet one) stands in a
 * .pg-assistant-line: a reply's box over it (the answered line's name and
 * words, hooked to the bubble), its reactions under it and a short bar in
 * the room above it while the pointer is on it or keyboard focus is in it
 * (a click never pins it), and under a tapped line on a screen without
 * hover, closed by a tap elsewhere or Escape: the reaction picker,
 * Reply, Copy and, on the person's own line, Edit. The same entries, the
 * emoji row on top, open as a menu on a right click, a long press and the
 * menu key. A reaction is the Workspace's (ws_react) and asks nobody;
 * Reply puts "Replying to …" over the field and the next line goes with
 * the answered line (parent_id). Edit turns the line into a box with Save
 * and Cancel (the Workspace's ws_edit); while the box is open and a
 * request of the talk is open, the line's request is held (ws_edit_hold,
 * a beat at most every 20 seconds of typing) and the talk says the
 * assistant waits; the saved line is marked "edited".
 *
 * The holder holds .pg-assistant-context, .pg-assistant-about,
 * .pg-assistant-talk and .pg-assistant-foot (and .pg-assistant-more in its
 * head). opts: id (the field's id prefix), screen (the panel screen's
 * file), view (a list's line), source (its source), place ("workspace"
 * for the column on the Workspace, "canvas" where no panel screen is
 * behind the talk), placeId (the
 * record of the place's own kind, or a function answering it: the canvas's
 * file), extra (a function answering more fields for the line, told
 * whether it is "Go on": the canvas's outline; the panel's screen text),
 * adds (a function answering whether those fields are enough for a line
 * with no words: the canvas's notes), stops (a function answering why the
 * line cannot go now, "" when it can), own (a function answering a node
 * for under a line of the person, or null: its notes), watched (a function
 * answering that text's length for the Context figure, 0 while it is not
 * sent), look (a function answering the screen's text as it is now, sent
 * with the sync after one whose answer says an assistant looks at the
 * screen again: the panel's column), lookPicture (a frame of the screen
 * sent beside that text while "Also as a picture" is on), here (the place whose lines do not fold), under (a
 * function answering a node for under an answer, or null: the steps the
 * answer ran on the open canvas), sent (a function told the id of each
 * line this holder sent: the canvas runs only answers to its own lines,
 * which name it as asked), send (a function answering a request as
 * a jQuery promise in place of api.php: Design examples' samples). mount()
 * returns {focus, pause, resume, catchUp, leave}: a paused
 * talk stops reading; resumed, it reads what came meanwhile. catchUp()
 * reads once what another window wrote into the same talk, and goes on only
 * while that answer says a request runs; paused, it does so when resumed.
 * leave() is for a window that closes: its talk stops reading, and the
 * panel's column behind it catches up. A reading leaves the talk where the
 * person scrolled it, and at its end when it stood there.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function () {
    "use strict";

    // How often a running request is read again, and after how long the
    // waiting line says the answer will come later, in milliseconds.
    var EVERY = 3000;
    var EVERY_LATE = 10000;
    var LATE = 60000;

    // The line under the box: what becomes of a line written now. waits: why
    // the question is held, "" while it is worked on. Pure.
    function boxHint(joins, waits, words) {
        return !joins ? words.hint : (waits ? words.hint_waiting : words.hint_working);
    }

    function apiSend(request) {
        request.token = (typeof software_token !== "undefined") ? software_token : "";

        return $.ajax({
            contentType: "application/json",
            url: "api.php",
            data: JSON.stringify(request),
            type: "POST",
            dataType: "json"
        });
    }

    // A request with a file, as a form part (the Workspace's upload).
    function apiSendFile(request, file) {
        var form = new FormData();

        request.token = (typeof software_token !== "undefined") ? software_token : "";
        Object.keys(request).forEach(function (key) {
            form.append(key, request[key]);
        });
        form.append("file", file, file.name);

        return $.ajax({
            url: "api.php",
            data: form,
            type: "POST",
            dataType: "json",
            processData: false,
            contentType: false
        });
    }

    // Whether a line may have been written although no usable answer came
    // back: the connection broke, the answer was cut off, or a gateway gave
    // up waiting (502, 504, a proxy's 52x). Pure.
    function answerLost(xhr) {
        var status = Number(xhr && xhr.status) || 0;

        return (status < 300) || (status === 502) || (status === 504) || ((status >= 520) && (status < 530));
    }

    // What stands over or under the talk takes room from it: a waiting file,
    // a reply, a field of several lines, "Watching this screen". Read at its
    // newest line (atEnd() says so) the talk stays there; hidden, it has no
    // height and no place. What comes back says whether the box still has the
    // height last seen: in a row that opens by steps a scroll is told when
    // the next step has already taken its room, and reads as scrolled up.
    function holdFoot(box, atEnd) {
        var seen = 0;

        if (!window.ResizeObserver) {
            return function () {
                return true;
            };
        }
        new window.ResizeObserver(function () {
            seen = box.clientHeight;
            if (seen && atEnd()) {
                box.scrollTop = box.scrollHeight;
            }
        }).observe(box);

        return function () {
            return box.clientHeight === seen;
        };
    }

    // Sends lines, each under a key of its own (workspace_send_key.js):
    // without an answer a line goes once more by itself, and the same line
    // sent again by hand goes under the same key, so the server answers with
    // the line that is there and nothing is asked twice.
    //
    //   send(sign, request, go)  sign: what makes two lines the same one, as
    //                            text; go(request) sends it as apiSend() does
    //   forget()                 the next line is a new one, whatever it says
    function lineKeys() {
        var keeper = null;
        var last = null;

        return {
            send: function (sign, request, go) {
                if (!window.PGWsSendKey) {
                    return go(request);
                }

                // Another line since: the words of the one before it, sent
                // now, are written on purpose.
                if (!keeper || (sign !== last)) {
                    keeper = window.PGWsSendKey.keeper();
                    last = sign;
                }

                var told = $.Deferred();

                keeper.send(sign, function (key) {
                    request.send_key = key;

                    return new Promise(function (resolve, reject) {
                        go(request).done(function (answer) {
                            if (answer && (answer.status === "success")) {
                                resolve(answer);
                                return;
                            }

                            reject({lost: !!answer && (answer.code === "still_running"), answer: answer});
                        }).fail(function (xhr) {
                            reject({lost: answerLost(xhr), xhr: xhr});
                        });
                    });
                }).then(function (answer) {
                    told.resolve(answer);
                }, function (error) {
                    if (error && error.answer) {
                        told.resolve(error.answer);
                    } else {
                        told.reject(error ? error.xhr : undefined);
                    }
                });

                return told.promise();
            },
            forget: function () {
                keeper = null;
            }
        };
    }

    // The words of the notes a canvas's line carries: they are part of what
    // is asked, as its other fields are not. Pure.
    function notesOf(request) {
        try {
            return JSON.parse(request.canvas || "{}").notes || [];
        } catch (error) {
            return [];
        }
    }

    // The talk's lines as rows, oldest first: a line, or a fold holding a
    // run of lines asked in another place than here. A line with no place
    // stays with the run before it, but for an assistant's own line that
    // answers none of the run: an answer has its question's place, so this
    // one tells of a note or a task, and its cards are not hidden there. The
    // Workspace is a screen of the panel: its lines were asked in the same
    // column. So is the dashboard: its card opens the column for the answer.
    // Pure.
    function rows(lines, here) {
        var out = [];
        var fold = null;
        var day = "";
        var unplaced = false;

        lines.forEach(function (item) {
            if (item.day !== day) {
                day = item.day;
                fold = null;
            }
            if (item.mine) {
                unplaced = !item.origin;
            } else if (!item.origin && !unplaced && (item.mine === false) && !item.quiet) {
                fold = null;
            }

            var origin = ((item.origin === "workspace") || (item.origin === "dashboard")) ? "panel" : item.origin;
            var away = !!(here && origin && (origin !== here));

            if (away || (fold && !item.origin)) {
                if (fold && (!item.origin || (fold.place === item.place))) {
                    fold.lines.push(item);
                    return;
                }

                fold = {fold: true, key: item.id, day: item.day, day_label: item.day_label, place: item.place, lines: [item]};
                out.push(fold);
                return;
            }

            fold = null;
            out.push(item);
        });

        return out;
    }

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

    function picture(assistant, className) {
        var img = el("img", className + (assistant.avatar_kind === "agent" ? " ws-hexagon-cut" : ""));
        img.src = assistant.avatar || "";
        img.alt = "";

        return img;
    }

    // This page among the browser's tabs, in what a talk tells the others.
    var PAGE = String(Math.random());

    // The words and file a writing box held when its picker chose the other
    // assistant, by the holder's id, until that talk's box takes them.
    var drafts = {};
    // The box whose talk a conversation was just gone on with in.
    var writes = null;

    // "Think deeply" of the writing box, by assistant: off until pressed,
    // kept for that talk until pressed again, on every screen alike (the
    // browser's storage, where it may be used).
    var THINK_KEY = "pg_assistant_think_";
    var thinking = {};

    function thinkOn(key) {
        if (!Object.prototype.hasOwnProperty.call(thinking, key)) {
            try {
                thinking[key] = window.localStorage.getItem(THINK_KEY + key) === "1";
            } catch (ignore) {
                thinking[key] = false;
            }
        }
        return thinking[key];
    }

    function thinkSet(key, on) {
        thinking[key] = !!on;
        try {
            if (on) {
                window.localStorage.setItem(THINK_KEY + key, "1");
            } else {
                window.localStorage.removeItem(THINK_KEY + key);
            }
        } catch (ignore) {
            // Kept for this page only.
        }
    }

    // The answers whose fill has to be read again, the newest most of them:
    // those with no report yet, and those another tab told of (told: line
    // id => a number). Pure.
    function fillsToRead(lines, told, most) {
        return lines.filter(function (item) {
            return !!item.fill && (!item.fill.result || !!told[item.id]);
        }).map(function (item) {
            return item.id;
        }).slice(-most);
    }

    // The lines in order, each id once.
    function merge(lines, more) {
        var seen = {};
        var out = [];

        lines.concat(more).forEach(function (line) {
            if (!seen[line.id]) {
                seen[line.id] = true;
                out.push(line);
            }
        });

        return out.sort(function (a, b) {
            return a.id - b.id;
        });
    }

    // The lines with every design's card as it is now: what the arrived ones
    // say of a file, one they drew or an earlier answer's they changed
    // (redrawn), goes on each line that holds it. The card stays where it
    // stands and a line without a change stays the same object.
    function designsNow(lines, arrived) {
        var now = {};

        arrived.slice().sort(function (a, b) {
            return a.id - b.id;
        }).forEach(function (line) {
            (line.designs || []).concat(line.redrawn || []).forEach(function (card) {
                now[card.file_id] = card;
            });
        });

        return lines.map(function (line) {
            var old = (line.designs || []).some(function (card) {
                return now[card.file_id] && (now[card.file_id] !== card);
            });

            return !old ? line : Object.assign({}, line, {designs: line.designs.map(function (card) {
                return now[card.file_id] || card;
            })});
        });
    }

    // The scripts that draw a talk's questions, one after the other and once
    // a page; a file that did not come is asked for again.
    var questionScripts = null;

    function questionFiles(urls) {
        questionScripts = questionScripts || urls.reduce(function (before, url) {
            return before.then(function () {
                return new Promise(function (resolve, reject) {
                    var script = document.createElement("script");
                    script.src = url;
                    script.onload = resolve;
                    script.onerror = reject;
                    document.head.appendChild(script);
                });
            });
        }, Promise.resolve());
        questionScripts.catch(function () {
            questionScripts = null;
        });

        return questionScripts;
    }

    function mount(holder, data, opts) {
        opts = opts || {};

        // How a request reaches the server: api.php, or the holder's own
        // opts.send (a sample's answers itself, so nothing is sent), which
        // then takes a file's request too.
        var send = opts.send || apiSend;
        var sendFile = opts.send ? function (request) {
            return opts.send(request);
        } : apiSendFile;
        var keys = opts.send ? null : lineKeys();
        var words = data.words || {};
        var aboutBox = holder.querySelector(".pg-assistant-about");
        var talkBox = holder.querySelector(".pg-assistant-talk");
        var foot = holder.querySelector(".pg-assistant-foot");
        var assistant = null;

        (data.assistants || []).forEach(function (one) {
            if (one.key === data.assistant) {
                assistant = one;
            }
        });

        talkBox.textContent = "";

        // The talk drawn here before leaves no "Reading my plans" behind.
        if (window.pgAssistantPlans) {
            pgAssistantPlans.detach(holder);
        }
        // Nor its list of conversations.
        if (window.pgAssistantConversations) {
            pgAssistantConversations.detach(holder);
        }

        // Nobody to ask: the sentence alone, no box.
        if (!assistant) {
            talkBox.appendChild(el("p", "pg-text-2 pg-assistant-none", words.none));
            foot.hidden = true;
            aboutBox.hidden = true;
            return null;
        }

        var lines = designsNow(data.lines || [], data.lines || []);
        var earlier = !!data.earlier;
        var running = !!data.running;
        // Read on for what is made in the background alone: a video, the
        // loop of a 3D drawing. The person may write meanwhile.
        var resting = !!data.resting;
        function busy() {
            return running && !resting;
        }

        // How many lines were sent: a reading that began before the last
        // one does not know what it asked.
        var asks = 0;

        // The running request's work list (pg_assistant_cards.js).
        var work = data.work || [];
        var cards = window.pgAssistantCards || null;
        var about = data.about || null;
        // Why nothing can be asked here any more, "" while it can.
        var closed = data.closed || "";
        var aboutOn = !!about && !closed;
        // The about line shown whole (Less) or folded to three lines (More);
        // kept while it is drawn again as the field is entered.
        var aboutWhole = false;
        var aboutName = null;
        var aboutMore = null;
        // When the last line was asked, and the text kept for "Try again"
        // with the server's sentence, if it gave one.
        var askedAt = 0;
        var failed = false;
        var failedText = "";
        var failedSay = "";
        // Why the earlier lines did not come, under their button.
        var earlierSay = "";
        // The answer a failed "Go on" took up, for Try again.
        var failedContinues = 0;
        // The file "+" picked for the next line (a File of this device, or
        // {library: id, name} of the file manager), and the folds opened
        // (the first line's id), kept across redraws.
        var staged = null;
        var opened = {};
        // What the talk opens with ({text, examples}, guide()), until a line
        // is sent.
        var guiding = null;
        var here = opts.here || "";
        var live = true;
        var timer = 0;
        // How often another window wrote into this talk (catchUp()), and how
        // many of those the last reading that arrived was sent after.
        var written = 0;
        var caughtUp = 0;
        // The window of this talk closed (leave()).
        var gone = false;
        // Does the talk stand at its end? Kept from its last scroll, so a
        // box over the field that takes room from it changes nothing.
        var atEnd = true;
        // An assistant waits for the screen's text (opts.look), and the
        // rounds a tab behind has let pass for it.
        var lookWanted = false;
        var lookPassed = 0;
        var screen = opts.screen || "";
        // A list's or report's line: a text, or a function that reads it as
        // the screen stands now (the panel's column: the list's sort and
        // rows shown change without a reload).
        function viewLine() {
            return String((typeof opts.view === "function") ? (opts.view() || "") : (opts.view || ""));
        }
        // Where the conversation of now begins (the server's), and whether
        // a new one began elsewhere while this talk was out of sight.
        var floor = Number(data.floor) || 0;
        var stale = false;
        // The moment of the last reading (the server's), sent with the next.
        var looked = Number(data.moment) || 0;
        // The person's own presses on a reaction: how many, how many are on
        // their way, and whether a reading was passed over for one.
        var presses = 0;
        var pressing = 0;
        var owed = false;
        // Was this tab out of sight since it last looked at the talk?
        var away = document.hidden;
        var conversations = null;
        // The conversation this one goes on from: {key, label}.
        var continued = data.continued || null;
        // A command's answers: quiet lines after the line they followed,
        // kept until the next load.
        var notes = [];
        var context = null;
        var setup = null;
        // A line's bar and menu: the emojis offered, the line a reply
        // answers ({id, name, text}), the menu open, what opened it, when,
        // and when the menu key was last pressed on a line.
        var quick = data.reactions || [];
        var replyTo = null;
        var menu = null;
        var menuOpener = null;
        var menuAt = 0;
        var keyAt = 0;
        // A screen without hover: there a tap shows a line's bar under it.
        var noHover = window.matchMedia ? window.matchMedia("(hover: none)") : null;
        // The line being edited ({id, item, form, area, save, error, beat:
        // when the hold was last beaten}), and the name of the assistant
        // waiting while a line that asked it is edited (the server's).
        var editing = null;
        var held = data.held || "";
        // Why the assistant does not work on it yet, and until when.
        var waitsFor = data.waits || "";
        // How often the edit box holds the request again while typed in.
        var BEAT = 20000;

        var log = el("div", "pg-assistant-log");
        log.setAttribute("role", "log");
        log.setAttribute("aria-live", "off");
        var say = el("div", "visually-hidden");
        say.setAttribute("aria-live", "polite");
        talkBox.appendChild(log);
        talkBox.appendChild(say);
        var settled = holdFoot(talkBox, function () {
            return atEnd;
        });
        talkBox.addEventListener("scroll", function () {
            // Hidden, it has no height and no place.
            if (talkBox.clientHeight && settled()) {
                atEnd = (talkBox.scrollHeight - talkBox.scrollTop - talkBox.clientHeight) < 4;
            }
        }, {passive: true});

        // The about line: the tag, what the screen names, and a close
        // button that takes it off the lines sent after.
        function drawAbout() {
            aboutBox.textContent = "";
            aboutBox.hidden = !aboutOn;
            // A list's line goes after the words in brackets: the field
            // leaves it room under the message ceiling.
            if (field) {
                var line = (aboutOn && about.view) ? viewLine() : "";
                field.maxLength = Math.max(1, (data.max || 4000) - (line ? line.length + 3 : 0));
            }

            if (!aboutOn) {
                return;
            }

            var tag = el("span", "pg-assistant-about-tag");
            tag.appendChild(icon(about.icon || "bi-tag"));
            tag.appendChild(document.createTextNode(words.about));
            // Wrapped whole (backend_assistant_context.src.css): what leaves
            // the screen is read before it goes.
            var name = el("span", "pg-assistant-about-name", about.view ? viewLine() : about.label);
            name.title = name.textContent;
            var off = el("button", "pg-icon-button pg-icon-button-sm no-popover");
            off.type = "button";
            off.setAttribute("aria-label", words.remove);
            off.title = words.remove;
            off.appendChild(icon("bi-x-lg"));
            off.addEventListener("click", function () {
                aboutOn = false;
                drawAbout();
                field.focus();
            });
            var text = el("div", "pg-assistant-about-text");
            name.id = (opts.id || "pg_assistant") + "_about_name";
            text.appendChild(name);
            // More / Less, shown only when the words pass three lines.
            var more = el("button", "pg-gather-toggle");
            more.type = "button";
            more.hidden = true;
            more.setAttribute("aria-controls", name.id);
            more.addEventListener("click", function () {
                var stay = keepFoot();
                aboutWhole = !aboutWhole;
                fold();
                stay();
            });
            text.appendChild(more);
            aboutBox.appendChild(tag);
            aboutBox.appendChild(text);
            aboutBox.appendChild(off);
            aboutName = name;
            aboutMore = more;
            fold();
        }

        // Folds the about line to three lines, or shows it whole, and shows
        // the toggle only when the words are longer than that. Measured
        // folded: a hidden column measures nothing, so it is done again on
        // a width change.
        function fold() {
            var name = aboutName;
            var more = aboutMore;

            if (!name || !more || !aboutOn) {
                return;
            }

            name.classList.add("is-clamped");
            var long = name.scrollHeight > name.clientHeight + 1;
            name.classList.toggle("is-clamped", long && !aboutWhole);
            more.hidden = !long;
            more.textContent = aboutWhole ? (words.about_less || "Less") : (words.about_more || "More");
            more.appendChild(icon(aboutWhole ? "bi-chevron-up" : "bi-chevron-down"));
            more.setAttribute("aria-expanded", aboutWhole ? "true" : "false");
        }

        // The about line's height changes under a talk read at its newest
        // line: it stays at its newest line.
        function keepFoot() {
            var atFoot = (talkBox.scrollHeight - talkBox.scrollTop - talkBox.clientHeight) < 4;

            return function () {
                if (atFoot) {
                    talkBox.scrollTop = talkBox.scrollHeight;
                }
            };
        }

        window.addEventListener("resize", function () {
            // A talk mounted again in the same holder drew its own line.
            if (!aboutName || !aboutName.isConnected) {
                return;
            }
            var stay = keepFoot();
            fold();
            stay();
        });

        // The questions asked before a job stand over the box as a stack, and
        // an answered one is a line that opens (pg_assistant_questions.js,
        // fetched with the first of either). got: an answer of the server;
        // opened: the talk was opened with it, so nothing is said.
        var stack = null;
        var asked = null;

        function takeQuestions(got, opened) {
            asked = got.questions || asked;
            if (stack) {
                stack.take(closed ? null : got.questions);
                return;
            }
            if (!got.questions_kit) {
                return;
            }
            questionFiles(got.questions_kit.scripts).then(function () {
                if (stack || !holder.isConnected) {
                    return;
                }
                stack = pgAssistantQuestions({
                    words: got.questions_kit.words,
                    key: "talk:" + assistant.key,
                    log: talkBox,
                    foot: foot,
                    field: field,
                    plain: function (html) {
                        return plainText({html: html}).replace(/\s+/g, " ");
                    },
                    send: function (request) {
                        return send($.extend({action: "assistant_talk_answers", assistant: assistant.key}, request));
                    },
                    // A yes to the question about the screen, in the press.
                    screen: opts.watchAsked,
                    place: opts.place || "",
                    sent: function (data) {
                        asked = data.questions || asked;
                        lines = merge(lines, data.lines || []);
                        running = running || !!data.running;
                        draw(false);
                        later();
                        tellTabs();
                    },
                    look: function () {
                        refresh(true);
                    }
                });
                draw(true);
                stack.take(closed ? null : asked, opened);
            }, function () {
                note(el("p", "pg-text-meta pg-assistant-quiet", words.failed));
            });
        }

        // The questions the stack draws out of the log, as one text.
        function askedNow() {
            return asked ? asked.items.map(function (one) {
                return one.message_id;
            }).join(",") : "";
        }

        // A question is read in its card, and once answered in its line; one
        // passed over stays as it was asked.
        function withoutAsked(list) {
            var drawn = stack ? ((asked && !closed) ? asked.items : []).concat(list.map(function (item) {
                return item.answer || {};
            })).map(function (one) {
                return one.message_id;
            }) : [];

            return list.filter(function (item) {
                return drawn.indexOf(item.id) === -1;
            });
        }

        function line(item) {
            if (item.answer && stack) {
                return stack.line(item);
            }

            var node = el("div", item.quiet ? "pg-text-meta pg-assistant-quiet" : (item.mine ? "pg-assistant-me" : "pg-assistant-answer"));
            // The server's markup of the line (ws_render_body()).
            node.innerHTML = item.html;
            node.setAttribute("data-id", item.id);

            // The file the line carries (a file sent with "+"), by name.
            if (item.file && item.file.name) {
                var file = el("a", "pg-assistant-line-file");
                file.href = item.file.url || "#";
                file.target = "_blank";
                file.rel = "noopener";
                file.appendChild(icon("bi-paperclip"));
                file.appendChild(el("span", "", item.file.name));
                node.appendChild(file);
            }

            // An answer to a line sent with "Think deeply" on.
            if (item.thought && !item.mine && !item.quiet) {
                var thought = el("p", "pg-text-meta pg-assistant-thought");
                thought.appendChild(icon("bi-lightbulb"));
                thought.appendChild(el("span", "", words.thought));
                node.appendChild(thought);
            }

            // The model that wrote a model assistant's answer, beside the
            // assistant's name.
            if (item.model && !item.mine && !item.quiet) {
                var wrote = el("p", "pg-text-meta pg-assistant-thought pg-assistant-model");
                wrote.appendChild(icon("bi-cpu"));
                wrote.appendChild(el("span", "", assistant.name + " · " + item.model));
                node.appendChild(wrote);
            }

            // What the person's line went with from the holder's own place
            // (the canvas: its notes).
            if (opts.own && item.mine && !item.quiet) {
                var went = opts.own(item);
                if (went) {
                    node.appendChild(went);
                }
            }

            // Under an answer: its work list, its proposals' cards, its
            // pictures, its link buttons.
            if (cards && !item.mine && !item.quiet) {
                node.appendChild(cards.under(item, words, decide, decideAll, {leave: leave, goOn: closed ? null : goOn, again: again, post: post, asked: function () {
                    refresh(true);
                }}));
            }

            // What the holder's own place puts under an answer (the canvas:
            // the steps the answer ran on it).
            if (opts.under && !item.mine && !item.quiet) {
                var own = opts.under(item, function () {
                    tellFilled(item.id);
                });
                if (own) {
                    node.appendChild(own);
                }
            }

            return node;
        }

        // Under a line written while the assistant works: it waits for the
        // next step, or the work has it.
        function addedMark(state) {
            var taken = state === "taken";
            var mark = el("span", "pg-assistant-added");
            mark.appendChild(icon(taken ? "bi-check2" : "bi-hourglass-split"));
            mark.appendChild(el("span", "", taken ? words.added_taken : words.added_waiting));

            return mark;
        }

        // The marks as they stand now, for lines drawn before, and the short
        // answer under them; one due is asked for once by this window.
        var shortAsked = {};

        function takeMarks(marks) {
            (marks || []).forEach(function (one) {
                lines.forEach(function (item) {
                    if (item.id === one.id) {
                        item.added = one.mark || "";
                        item.short = one.short || item.short || "";
                    }
                });
                if (one.due && !shortAsked[one.id]) {
                    shortAsked[one.id] = true;
                    askShort(one.id);
                }
            });
        }

        function askShort(id) {
            send({action: "assistant_talk_short", assistant: assistant.key, id: id}).done(function (answer) {
                var text = (answer && answer.status === "success" && answer.data && answer.data.short) || "";

                lines.forEach(function (item) {
                    if (text && (item.id === id) && !item.short) {
                        item.short = text;
                        say.textContent = text;
                        draw("stay");
                    }
                });
            });
        }

        // A line of the person or the assistant with its reply box, its
        // reactions and its bar; a quiet line stays as it is.
        function lineRow(item) {
            var node = line(item);

            if (item.quiet) {
                return node;
            }

            var inEdit = !!(editing && (editing.id === item.id));

            if (inEdit) {
                node = editing.form;
            } else if (item.edited) {
                var mark = el("span", "pg-assistant-edited", words.edited);
                mark.title = item.edited_time || words.edited;
                node.appendChild(mark);
            }

            var wrap = el("div", "pg-assistant-line " + (item.mine ? "pg-assistant-line-me" : "pg-assistant-line-answer") + (inEdit ? " is-editing" : ""));
            wrap.setAttribute("data-line", item.id);
            wrap.setAttribute("role", "article");
            wrap.tabIndex = -1;

            if (item.parent) {
                wrap.appendChild(replyBox(item.parent));
            }
            wrap.appendChild(node);
            if (item.added && !inEdit) {
                wrap.appendChild(addedMark(item.added));
                if (item.short) {
                    var brief = el("div", "pg-assistant-short");
                    brief.appendChild(icon("bi-chat-left-text"));
                    brief.appendChild(el("span", "", item.short));
                    wrap.appendChild(brief);
                }
            }
            if (item.reactions && item.reactions.length) {
                wrap.appendChild(reactionRow(item));
            }
            if (!inEdit) {
                wrap.appendChild(lineBar(item, wrap));
            }

            // A right click, the menu key and Shift+F10 open the menu; a
            // keyboard one stands at the line, not at the pointer.
            wrap.addEventListener("keydown", function (event) {
                if ((event.key === "ContextMenu") || (event.shiftKey && event.key === "F10")) {
                    keyAt = Date.now();
                }
            }, true);

            // Escape closes a shown bar and leaves the focus on the line; it
            // comes back once the pointer or the focus has left the line.
            wrap.addEventListener("keydown", function (event) {
                var bar = wrap.querySelector(":scope > .pg-assistant-tools");

                if ((event.key !== "Escape") || event.defaultPrevented || !bar || event.target.closest(".pg-assistant-edit") || (window.getComputedStyle(bar).display === "none")) {
                    return;
                }
                event.preventDefault();
                wrap.classList.remove("is-active");
                wrap.classList.add("is-hushed");
                if (bar.contains(document.activeElement)) {
                    wrap.focus();
                }
            });
            wrap.addEventListener("mouseleave", function () {
                wrap.classList.remove("is-hushed");
            });
            wrap.addEventListener("focusout", function (event) {
                if (!event.relatedTarget || !wrap.contains(event.relatedTarget)) {
                    wrap.classList.remove("is-hushed");
                }
            });
            wrap.addEventListener("contextmenu", function (event) {
                var keyed = (Date.now() - keyAt < 400) || (!event.clientX && !event.clientY);

                // A link and the edit box keep the browser's own menu.
                if ((!keyed && event.target.closest("a")) || event.target.closest(".pg-assistant-edit")) {
                    return;
                }
                event.preventDefault();
                var box = wrap.getBoundingClientRect();
                openMenu(item, keyed ? box.left + 12 : event.clientX, keyed ? box.top + 12 : event.clientY, false, wrap);
            });

            // A long press on a touch screen; iOS fires no contextmenu, and
            // Android's is kept from opening it twice.
            var press = 0;
            wrap.addEventListener("touchstart", function (event) {
                if ((event.touches.length !== 1) || event.target.closest(".pg-assistant-edit")) {
                    return;
                }
                var touch = event.touches[0];
                window.clearTimeout(press);
                press = window.setTimeout(function () {
                    press = 0;
                    if (!menu) {
                        openMenu(item, touch.clientX, touch.clientY, false, wrap);
                    }
                }, 550);
            }, {passive: true});
            ["touchend", "touchmove", "touchcancel"].forEach(function (name) {
                wrap.addEventListener(name, function () {
                    window.clearTimeout(press);
                }, {passive: true});
            });

            // A tap on a screen without hover shows the bar under the line;
            // with a pointer a click does nothing to it, so the bar goes
            // with the pointer.
            wrap.addEventListener("click", function (event) {
                if (!noHover || !noHover.matches || event.target.closest("a, button, input, textarea, select")) {
                    return;
                }
                var on = !wrap.classList.contains("is-active");
                Array.prototype.forEach.call(log.querySelectorAll(".pg-assistant-line.is-active"), function (other) {
                    other.classList.remove("is-active");
                });
                wrap.classList.toggle("is-active", on);
                // Under the last line it would stand below the log's edge.
                var bar = wrap.querySelector(":scope > .pg-assistant-tools");
                if (on && bar) {
                    bar.scrollIntoView({block: "nearest"});
                }
            });

            return wrap;
        }

        // The answered line as a small box hooked to the reply: its name,
        // then its words, cut after two lines; a deleted one reads "An
        // earlier message". A click brings the line into view.
        function replyBox(parent) {
            var holderNode = el("div", "pg-assistant-replyto");
            var box = el("button", "pg-assistant-quote no-popover");
            var text = el("span", "pg-assistant-quote-text");
            var gone = parent.deleted || (!parent.name && !parent.text);

            box.type = "button";
            if (gone) {
                text.textContent = words.earlier_message;
                box.title = words.earlier_message + "\n" + words.reply_go_to;
            } else {
                if (parent.name) {
                    text.appendChild(el("b", "", parent.name));
                    text.appendChild(document.createTextNode(" "));
                }
                text.appendChild(document.createTextNode(parent.text));
                box.title = (parent.name ? parent.name + ": " : "") + parent.text + "\n" + words.reply_go_to;
            }
            box.appendChild(text);
            box.addEventListener("click", function (event) {
                event.stopPropagation();
                if (!parent.deleted) {
                    jumpTo(parent.id);
                }
            });
            holderNode.appendChild(box);

            return holderNode;
        }

        // A drawn line brought into view and lit up for a moment.
        function jumpTo(id) {
            var target = log.querySelector('[data-line="' + id + '"]');

            if (!target) {
                return;
            }
            target.scrollIntoView({block: "center", behavior: "smooth"});
            target.classList.add("is-flash");
            window.setTimeout(function () {
                target.classList.remove("is-flash");
            }, 1600);
        }

        // The reactions under a line, as a channel's: the emoji and the
        // count, who left it in the tooltip; a click leaves or takes back
        // one's own.
        function reactionRow(item) {
            var row = el("div", "pg-assistant-reactions");

            item.reactions.forEach(function (group) {
                var chip = el("button", "pg-assistant-react no-popover" + (group.mine ? " is-mine" : ""));
                chip.type = "button";
                chip.appendChild(el("span", "pg-assistant-react-emoji", group.emoji));
                chip.appendChild(el("span", "pg-assistant-react-count", String(group.count)));
                chip.title = String(words.reacted_by || "").replace("{who}", function () { return (group.who || []).join(", "); }).replace("{e}", group.emoji);
                chip.setAttribute("aria-label", chip.title);
                chip.setAttribute("aria-pressed", group.mine ? "true" : "false");
                if (item.can_react) {
                    chip.addEventListener("click", function (event) {
                        event.stopPropagation();
                        react(item, group.emoji, false);
                    });
                } else {
                    chip.disabled = true;
                }
                row.appendChild(chip);
            });

            return row;
        }

        // The list with the reactions a reading says changed; a line that is
        // not in it is left out. A reading that began before a press of the
        // person's may not know it: nothing of it is taken, and the next one
        // asks from the same moment again. pressed: presses as it was sent.
        function takeReactions(list, got, pressed) {
            var now = {};

            if (pressing || (presses !== pressed)) {
                owed = true;
                return list;
            }
            owed = false;
            looked = Number(got.moment) || looked;
            (got.reacted || []).forEach(function (one) {
                now[one.id] = one.reactions || [];
            });

            return list.map(function (item) {
                return now[item.id] ? Object.assign({}, item, {reactions: now[item.id]}) : item;
            });
        }

        // What was passed over for a press is read once, where no reading
        // is due anyway.
        function readOwed() {
            if (owed && !pressing && !running) {
                refresh(true);
            }
        }

        // Leaves or takes back an emoji; "on" leaves it whatever was there.
        // The line comes back with its reactions.
        function react(item, emoji, on) {
            var request = {action: "ws_react", message_id: item.id, emoji: emoji};

            if (on) {
                request.on = 1;
            }
            presses++;
            pressing++;
            send(request).done(function (answer) {
                var got = (answer && answer.status === "success" && answer.data && answer.data.message) ? answer.data.message : null;

                if (!got) {
                    return;
                }
                lines.forEach(function (one) {
                    if (one.id === item.id) {
                        one.reactions = got.reactions || [];
                    }
                });
                draw(true);
            }).always(function () {
                pressing--;
                readOwed();
            });
        }

        // The words of a line as plain text, a block a line.
        function plainText(item) {
            var box = document.createElement("div");
            box.innerHTML = item.html || "";
            Array.prototype.forEach.call(box.querySelectorAll("br, p, li, div, pre, tr, h1, h2, h3, h4, h5, h6, blockquote"), function (node) {
                node.appendChild(document.createTextNode("\n"));
            });

            return (box.textContent || "").replace(/[ \t]+\n/g, "\n").replace(/\n{3,}/g, "\n\n").trim();
        }

        function copyLine(item) {
            // A line of a file alone copies the file's name.
            var text = plainText(item) || ((item.file && item.file.name) ? item.file.name : "");
            var done = function () {
                say.textContent = "";
                say.textContent = words.copied;
            };

            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(done, function () {
                    copyByHand(text);
                    done();
                });
                return;
            }
            copyByHand(text);
            done();
        }

        // Where a part that floats over the talk goes: the window the talk
        // sits in (the Artifact Canvas, a panel dialog), else the body. An
        // open <dialog> is in the browser's top layer, above everything of
        // the page at any z-index, and the page behind it is inert. A part
        // of that window shown full screen lies over the window in turn.
        function floatHost() {
            var full = document.fullscreenElement;

            if (full && full.contains(holder)) {
                return full;
            }

            return window.pgUI ? pgUI.overlayHost(holder) : document.body;
        }

        // Where the clipboard API is not offered (no secure context).
        function copyByHand(text) {
            var area = el("textarea", "visually-hidden");
            var back = document.activeElement;
            area.value = text;
            floatHost().appendChild(area);
            area.select();
            try {
                document.execCommand("copy");
            } catch (e) {
                // Nothing more can be done; the words stay on the screen.
            }
            area.remove();
            if (back && back.isConnected && back.focus) {
                back.focus({preventScroll: true});
            }
        }

        // Reply: the row over the field names the line; the next line goes
        // with it.
        function startReply(item) {
            var first = plainText(item).replace(/\s+/g, " ");

            replyTo = {
                id: item.id,
                name: item.mine ? (data.me || "") : assistant.name,
                text: (first.length > 80) ? first.slice(0, 79).trim() + "…" : (first || (item.file ? item.file.name : ""))
            };
            drawReply();
            field.focus();
        }

        // Edit: the line becomes a box with Save and Cancel. While a request
        // of the talk is open the line's own is held, so the assistant
        // answers the saved words; the server holds nothing for a line
        // already answered.
        function startEdit(item) {
            if (editing) {
                stopEdit(true);
            }

            var form = el("form", "pg-assistant-box pg-assistant-edit");
            var area = el("textarea", "pg-assistant-field pg-assistant-edit-field");
            var buttons = el("div", "pg-assistant-edit-row");
            var error = el("p", "pg-text-2 pg-assistant-edit-error");
            var cancel = el("button", "pg-button pg-button-quiet pg-button-sm", words.cancel);
            var save = el("button", "pg-button pg-button-fill pg-button-sm", words.save);

            area.value = item.raw || plainText(item);
            area.rows = Math.min(8, Math.max(2, area.value.split("\n").length));
            area.maxLength = data.max || 4000;
            area.setAttribute("aria-label", words.edit_field);
            error.hidden = true;
            error.setAttribute("role", "alert");
            cancel.type = "button";
            save.type = "submit";
            buttons.appendChild(cancel);
            buttons.appendChild(save);
            form.appendChild(area);
            form.appendChild(error);
            form.appendChild(buttons);

            editing = {id: item.id, item: item, form: form, area: area, save: save, error: error, beat: 0};

            cancel.addEventListener("click", function (event) {
                event.stopPropagation();
                stopEdit(true);
            });
            form.addEventListener("submit", function (event) {
                event.preventDefault();
                saveEdit();
            });
            area.addEventListener("input", function () {
                if (editing && editing.beat && (Date.now() - editing.beat > BEAT)) {
                    holdBeat();
                }
            });
            // Enter saves, Shift+Enter starts a new line, Escape cancels.
            area.addEventListener("keydown", function (event) {
                event.stopPropagation();
                if (event.key === "Escape") {
                    event.preventDefault();
                    stopEdit(true);
                } else if ((event.key === "Enter") && !event.shiftKey && !event.isComposing) {
                    event.preventDefault();
                    saveEdit();
                }
            });

            if (running) {
                holdBeat();
            }
            draw(true);
            area.focus();
            area.setSelectionRange(area.value.length, area.value.length);
        }

        function holdBeat() {
            editing.beat = Date.now();
            // Once held, the talk is read again at once: it says the
            // assistant waits.
            send({action: "ws_edit_hold", message_id: editing.id}).done(function (answer) {
                if (running && answer && answer.data && answer.data.held) {
                    later(true);
                }
            });
        }

        // Closes the box; unsaved (release), the held request goes on with
        // the words of before.
        function stopEdit(release) {
            if (!editing) {
                return;
            }
            var id = editing.id;
            if (release && editing.beat) {
                send({action: "ws_edit_hold", message_id: editing.id, release: 1}).always(function () {
                    if (running) {
                        later(true);
                    }
                });
            }
            editing = null;
            draw(true);
            var back = log.querySelector('[data-line="' + id + '"]');
            if (back) {
                back.focus({preventScroll: true});
            }
        }

        function saveEdit() {
            if (!editing || editing.save.disabled) {
                return;
            }
            var item = editing.item;
            var text = editing.area.value.trim();
            var box = editing;

            if (!text && !item.file) {
                return;
            }
            box.save.disabled = true;
            box.error.hidden = true;

            send({action: "ws_edit", message_id: item.id, body: text}).done(function (answer) {
                var got = (answer && answer.status === "success" && answer.data && answer.data.message) ? answer.data.message : null;

                if (!got) {
                    box.error.textContent = (answer && answer.message) || words.failed;
                    box.error.hidden = false;
                    return;
                }
                lines.forEach(function (one) {
                    if (one.id === item.id) {
                        one.html = got.html;
                        one.raw = got.raw || text;
                        one.edited = !!got.edited;
                        one.edited_time = got.edited_time || "";
                    }
                });
                if (editing === box) {
                    editing = null;
                }
                draw(true);
                // A run that started over reads the new words.
                if (running) {
                    if (assistant.key === "claude") {
                        send({action: "ws_claude_kick"});
                    }
                    later(true);
                }
            }).fail(function () {
                box.error.textContent = words.failed;
                box.error.hidden = false;
            }).always(function () {
                box.save.disabled = false;
            });
        }

        // The line's bar: the reaction picker, Reply, Copy, Edit.
        function lineBar(item) {
            var bar = el("div", "pg-assistant-tools");
            bar.setAttribute("role", "toolbar");
            bar.setAttribute("aria-label", words.actions);

            function tool(name, label, act) {
                var b = el("button", "pg-icon-button pg-icon-button-sm no-popover");
                b.type = "button";
                b.title = label;
                b.setAttribute("aria-label", label);
                b.appendChild(icon(name));
                b.addEventListener("click", function (event) {
                    event.stopPropagation();
                    act(b);
                });
                bar.appendChild(b);

                return b;
            }

            if (item.can_react && quick.length) {
                var pick = tool("bi-emoji-smile", words.add_reaction, function (b) {
                    var box = b.getBoundingClientRect();
                    openMenu(item, box.left, box.bottom + 4, true, b);
                });
                pick.setAttribute("aria-haspopup", "menu");
                pick.setAttribute("aria-expanded", "false");
            }
            if (!closed) {
                tool("bi-reply", words.reply, function () {
                    startReply(item);
                });
            }
            tool("bi-copy", words.copy, function () {
                copyLine(item);
            });
            if (item.can_edit && !closed) {
                tool("bi-pencil", words.edit, function () {
                    startEdit(item);
                });
            }

            return bar;
        }

        // The line's menu: the emoji row on top, then Reply and Copy; from
        // the bar's picker, the emoji row alone.
        function openMenu(item, x, y, emojiOnly, opener) {
            closeMenu(false);

            var list = el("ul", "menu show pg-assistant-ctx");
            list.setAttribute("role", "menu");
            list.setAttribute("aria-label", words.actions);
            list.tabIndex = -1;
            menuOpener = opener || document.activeElement;
            menuAt = Date.now();

            if (item.can_react && quick.length) {
                var mine = (item.reactions || []).filter(function (group) {
                    return group.mine;
                }).map(function (group) {
                    return group.emoji;
                });
                var row = el("li", "pg-assistant-ctx-emoji");
                row.setAttribute("role", "none");
                quick.forEach(function (emoji) {
                    var b = el("button", "no-popover" + ((mine.indexOf(emoji) !== -1) ? " is-mine" : ""), emoji);
                    b.type = "button";
                    b.setAttribute("role", "menuitem");
                    b.title = String(words.react_with || "").replace("{e}", emoji);
                    b.setAttribute("aria-label", b.title);
                    b.addEventListener("click", function () {
                        closeMenu(true);
                        react(item, emoji, mine.indexOf(emoji) === -1);
                    });
                    row.appendChild(b);
                });
                list.appendChild(row);
            }

            if (!emojiOnly) {
                var entries = [["bi-copy", words.copy, function () { copyLine(item); }]];
                if (!closed) {
                    entries.unshift(["bi-reply", words.reply, function () { startReply(item); }]);
                }
                if (item.can_edit && !closed) {
                    entries.push(["bi-pencil", words.edit, function () { startEdit(item); }]);
                }
                entries.forEach(function (entry) {
                    var li = el("li");
                    var b = el("button", "menu-item");
                    var mark = icon(entry[0]);
                    li.setAttribute("role", "none");
                    b.type = "button";
                    b.setAttribute("role", "menuitem");
                    mark.classList.add("me-3");
                    b.appendChild(mark);
                    b.appendChild(el("span", "flex-fill", entry[1]));
                    b.addEventListener("click", function () {
                        closeMenu(false);
                        entry[2]();
                    });
                    li.appendChild(b);
                    list.appendChild(li);
                });
            }

            if (!list.children.length) {
                return;
            }
            floatHost().appendChild(list);
            menu = list;

            // Kept on the screen; measured without the opening scale.
            list.style.left = Math.max(8, Math.min(x, window.innerWidth - list.offsetWidth - 8)) + "px";
            list.style.top = Math.max(8, Math.min(y, window.innerHeight - list.offsetHeight - 8)) + "px";

            var first = list.querySelector("button");
            if (first) {
                first.focus();
            }
            if (menuOpener && menuOpener.hasAttribute && menuOpener.hasAttribute("aria-haspopup")) {
                menuOpener.setAttribute("aria-expanded", "true");
            }
        }

        function closeMenu(giveBack) {
            if (!menu) {
                return;
            }
            var had = menu.contains(document.activeElement);
            menu.remove();
            menu = null;
            if (menuOpener && menuOpener.hasAttribute && menuOpener.hasAttribute("aria-haspopup")) {
                menuOpener.setAttribute("aria-expanded", "false");
            }
            if ((giveBack || had) && menuOpener && menuOpener.isConnected) {
                menuOpener.focus();
            }
            menuOpener = null;
        }

        // The menu's keys, taken on the window before Bootstrap's own
        // handler of every .menu: arrows, Home and End move, Escape and
        // Tab close it.
        window.addEventListener("keydown", function (event) {
            if (!menu || !menu.contains(event.target)) {
                return;
            }
            var items = Array.prototype.slice.call(menu.querySelectorAll("button"));
            var at = items.indexOf(document.activeElement);

            if (event.key === "Escape" || event.key === "Tab") {
                event.stopPropagation();
                event.preventDefault();
                closeMenu(true);
                return;
            }
            var next = {ArrowDown: at + 1, ArrowRight: at + 1, ArrowUp: at - 1, ArrowLeft: at - 1, Home: 0, End: items.length - 1}[event.key];
            if (next === undefined || !items.length) {
                return;
            }
            event.stopPropagation();
            event.preventDefault();
            items[(next + items.length) % items.length].focus();
        }, true);

        // A tap outside a tapped line, on empty space too, closes its bar.
        document.addEventListener("click", function (event) {
            var line = event.target.closest ? event.target.closest(".pg-assistant-line") : null;

            Array.prototype.forEach.call(log.querySelectorAll(".pg-assistant-line.is-active"), function (other) {
                if (other !== line) {
                    other.classList.remove("is-active");
                }
            });
        }, true);

        // A part of the column other than the line's menu stands open: a
        // menu of the look, the picker of assistants, the ring's box.
        function partOpen() {
            return !!holder.querySelector(".menu.show, .pg-assistant-pick-list:not([hidden]), .pg-assistant-pop:not([hidden])");
        }

        // A press beside the menu closes it. On the backdrop of the window
        // the talk sits in, the click that ends the press would close that
        // window too: it is held, and the open parts, which close on a click
        // anywhere beside them, get one on the talk instead. The pointer's
        // own event, as the canvas's stage lets no mousedown through.
        var letGo = null;
        function pressOutside(event) {
            var under = event.target;

            if (letGo) {
                letGo();
            }
            if (menu && menu.contains(under)) {
                return;
            }
            var some = !!menu || partOpen();
            closeMenu(false);
            if (!some || (under.tagName !== "DIALOG") || !under.contains(holder)) {
                return;
            }
            var hold = function (click) {
                letGo();
                click.stopImmediatePropagation();
                talkBox.click();
            };
            letGo = function () {
                under.removeEventListener("click", hold, true);
                letGo = null;
            };
            under.addEventListener("click", hold, true);
        }
        window.addEventListener("pointerdown", pressOutside, true);
        window.addEventListener("resize", function () {
            closeMenu(false);
        });
        window.addEventListener("blur", function () {
            closeMenu(false);
        });
        // A scroll closes it, but not the glide of the wheel that opened it.
        window.addEventListener("scroll", function () {
            if (menu && (Date.now() - menuAt > 300)) {
                closeMenu(false);
            }
        }, true);

        // Up and Down move between the lines; one line holds the Tab stop.
        log.addEventListener("keydown", function (event) {
            var current = event.target;

            if (!current.classList || !current.classList.contains("pg-assistant-line")) {
                return;
            }
            var all = Array.prototype.slice.call(log.querySelectorAll(".pg-assistant-line"));
            var at = all.indexOf(current);
            var next = {ArrowDown: at + 1, ArrowUp: at - 1, Home: 0, End: all.length - 1}[event.key];

            if (next === undefined || next < 0 || next >= all.length) {
                return;
            }
            event.preventDefault();
            all.forEach(function (one) {
                one.tabIndex = -1;
            });
            all[next].tabIndex = 0;
            all[next].focus();
        });

        // The answer a card stands under, by the card's id.
        function answerOf(cardId) {
            var found = lines.filter(function (item) {
                return (item.cards || []).some(function (one) {
                    return one.id === cardId;
                });
            })[0];

            return found ? found.id : 0;
        }

        // What a decision left of its job: each answer's leave card and "Go
        // on" drawn again; the other tabs are told. True when the job goes
        // on by itself, its line sent now.
        function jobMarks(marks) {
            var next = 0;

            (marks || []).forEach(function (one) {
                lines.forEach(function (item) {
                    if (item.id !== one.id) {
                        return;
                    }
                    item.leave = one.leave;
                    item.go_on = one.go_on;
                    item.stopped = one.stopped;
                    var node = log.querySelector('[data-id="' + one.id + '"]');
                    if (node && cards) {
                        cards.marks(node, item, words, {leave: leave, goOn: closed ? null : goOn});
                    }
                });
                next = one.on || next;
            });
            tellTabs();

            return goesOn(next);
        }

        // The job goes on by itself under its leave: the line "Go on" sends,
        // once the decision that led here is drawn. The server takes the
        // answer up once, whichever tab asks first.
        function goesOn(request) {
            if (!request || busy()) {
                return false;
            }
            window.setTimeout(function () {
                goOn(request);
            }, 0);

            return true;
        }

        // The answers whose cards a decision closed beside its own, since
        // they would have done the same: drawn where they stand.
        function others(list) {
            (list || []).forEach(function (one) {
                lines.forEach(function (item) {
                    if (item.id !== one.id) {
                        return;
                    }
                    item.cards = one.cards;
                    item.bulk = one.bulk || null;
                    var node = log.querySelector('[data-id="' + one.id + '"]');
                    if (node && node.parentNode) {
                        node.parentNode.replaceChild(lineRow(item), node);
                    }
                });
            });
        }

        // Apply, Dismiss, Undo or Open as a flow on a card: the card as it stands after
        // is kept on its line, so a redraw shows it decided.
        function decide(id, decision) {
            return new Promise(function (resolve, reject) {
                send({action: "assistant_talk_decide", assistant: assistant.key, change_id: id, message_id: answerOf(id), decision: decision}).done(function (answer) {
                    var after = (answer && answer.status === "success" && answer.data) ? answer.data.card : null;

                    if (!after) {
                        reject((answer && answer.message) || "");
                        return;
                    }

                    // A flow draft opened: the new flow's editor, and what
                    // the flow did not keep of a drafted scheduled action.
                    if (answer.data.flow_url) {
                        after.go = answer.data.flow_url;
                        after.left = answer.data.left || [];
                        after.flow = answer.data.flow_id ? {id: answer.data.flow_id, notes: answer.data.notes || []} : null;
                    }

                    if (cards) {
                        cards.told(cards.cardsOf(lines), answer.data.cards || [after]);
                    }
                    lines.forEach(function (item) {
                        (item.cards || []).forEach(function (one, index) {
                            if (one.id === id) {
                                item.cards[index] = after;
                                // Others name this new record: their cards
                                // follow its decision.
                                if (answer.data.cards) {
                                    item.cards = answer.data.cards;
                                }
                                // A design proposal's answer carries no row.
                                if ("bulk" in answer.data) {
                                    item.bulk = answer.data.bulk || null;
                                }
                            }
                        });
                    });
                    resolve(after);
                    others(answer.data.others);
                    jobMarks(answer.data.job);
                    if (answer.data.cards) {
                        window.setTimeout(function () {
                            draw(false);
                        }, 0);
                    }
                }).fail(function () {
                    reject("");
                });
            });
        }

        // The one new flow an answer that just came drafted goes on the Flows
        // screen's canvas while nothing there waits. Of several none is
        // chosen for the person, and a busy canvas is never written over:
        // the draft stays on its card.
        function openDrafted(fresh) {
            var canvas = window.PGWsFlow ? window.PGWsFlow.drafts : null;
            var waiting = [];

            fresh.forEach(function (item) {
                (item.cards || []).forEach(function (one) {
                    if (one.status === "pending" && one.can_open && one.opens_here) {
                        waiting.push(one);
                    }
                });
            });
            if (waiting.length !== 1 || document.hidden || !canvas || !canvas.free()) {
                return;
            }

            decide(waiting[0].id, "open").then(function (after) {
                draw(false);
                // Something was begun on the canvas meanwhile: the flow is
                // made, and its card opens it.
                if (after.flow && canvas.free()) {
                    canvas.show(after.flow.id, after.flow.notes).catch(function () {});
                }
            }, function () {
                refresh(true);
            });
        }

        // A button of a job's leave card: the job's answers come back as
        // they stand after and are drawn again.
        function leave(request, choice) {
            return new Promise(function (resolve, reject) {
                send({action: "assistant_talk_leave", assistant: assistant.key, request_id: request, choice: choice}).done(function (answer) {
                    var got = (answer && answer.status === "success" && answer.data) ? answer.data : null;

                    if (!got) {
                        reject((answer && answer.message) || "");
                        return;
                    }

                    if (cards) {
                        cards.told(cards.cardsOf(lines), cards.cardsOf(got.lines));
                    }
                    lines = designsNow(merge(got.lines || [], lines), got.lines || []);
                    draw(false);
                    resolve();
                    tellTabs();
                    goesOn(goingOn(got.lines));
                }).fail(function () {
                    reject("");
                });
            });
        }

        // "Apply all" or "Dismiss all" under one answer: one request; its
        // cards as they stand after, the foot row and the sentence are
        // kept on its line.
        function decideAll(messageId, decision) {
            return new Promise(function (resolve, reject) {
                send({action: "assistant_talk_decide", assistant: assistant.key, message_id: messageId, all: 1, decision: decision}).done(function (answer) {
                    var data = (answer && answer.status === "success" && answer.data && answer.data.cards) ? answer.data : null;

                    if (!data) {
                        reject((answer && answer.message) || "");
                        return;
                    }

                    if (cards) {
                        cards.told(cards.cardsOf(lines), data.cards);
                    }
                    lines.forEach(function (item) {
                        if (item.id === messageId) {
                            item.cards = data.cards;
                            item.bulk = data.bulk || null;
                        }
                    });
                    others(data.others);
                    data.goes = jobMarks(data.job);
                    resolve(data);
                }).fail(function () {
                    reject("");
                });
            });
        }

        // "Draw again" under a picture: its words in the writing box, for
        // the person to change or send.
        function again(text) {
            field.value = text;
            field.dispatchEvent(new Event("input"));
            field.focus();
        }

        // A Workspace action a card's window runs (a document saved as a
        // note or sent to a channel): its data, or the server's sentence.
        function post(request) {
            return new Promise(function (resolve, reject) {
                send(request).done(function (answer) {
                    if (answer && answer.status === "success") {
                        resolve(answer.data || {});
                        return;
                    }
                    reject((answer && answer.message) || "");
                }).fail(function () {
                    reject("");
                });
            });
        }

        // The request that goes on by itself among some lines, 0 for none.
        function goingOn(items) {
            return (items || []).reduce(function (found, item) {
                return item.on || found;
            }, 0);
        }

        // "Go on" under an answer: a line that carries on its job.
        function goOn(request) {
            if (busy()) {
                return;
            }
            failed = false;
            ask(words.go_on, request);
        }

        // A folded run: "place · n lines" and a chevron; a click opens
        // its lines under it.
        function foldRow(row) {
            var open = !!opened[row.key];
            var n = row.lines.length;
            var button = el("button", "pg-text-meta pg-assistant-place pg-assistant-fold");
            var box = el("div", "pg-assistant-folded");
            var chevron = icon(open ? "bi-chevron-up" : "bi-chevron-down");

            button.type = "button";
            button.setAttribute("aria-expanded", open ? "true" : "false");
            var what = el("span", "");
            what.appendChild(el("span", "pg-assistant-fold-place", row.place));
            what.appendChild(document.createTextNode(" · " + ((n === 1) ? words.fold_one : String(words.fold || "").replace("{n}", n))));
            button.appendChild(what);
            button.appendChild(chevron);
            box.hidden = !open;
            row.lines.forEach(function (item) {
                box.appendChild(lineRow(item));
            });
            button.addEventListener("click", function () {
                opened[row.key] = box.hidden;
                box.hidden = !box.hidden;
                button.setAttribute("aria-expanded", box.hidden ? "false" : "true");
                chevron.className = "bi " + (box.hidden ? "bi-chevron-down" : "bi-chevron-up");
            });
            log.appendChild(button);
            log.appendChild(box);
        }

        // A command's answers after the line they followed; -1 for those
        // whose line is not drawn.
        function noteRows(after) {
            notes.forEach(function (note) {
                var drawnLine = lines.some(function (item) {
                    return item.id === note.after;
                });

                if ((note.after === after) || ((after === -1) && !drawnLine)) {
                    log.appendChild(note.node);
                }
            });
        }

        // What the talk opens with when a screen sends the person here for
        // one thing (guide()): a sentence and examples of what to write.
        function guideRow() {
            var box = el("div", "pg-assistant-guide");
            var text = el("p", "", guiding.text);

            text.id = field.id + "_guide";
            box.setAttribute("role", "group");
            box.setAttribute("aria-labelledby", text.id);
            box.appendChild(text);
            guiding.examples.forEach(function (example) {
                var one = el("button", "pg-assistant-example no-popover", example);

                one.type = "button";
                one.addEventListener("click", function () {
                    fillGuide(example);
                });
                box.appendChild(one);
            });
            log.appendChild(box);
        }

        // An example is put in the field to be changed and sent by the
        // person. It takes the place of another untouched example; words of
        // their own stay, the example under them.
        function fillGuide(example) {
            var now = field.value.trim();

            if (!now || guiding.examples.indexOf(now) !== -1) {
                field.value = example;
            } else if (now.indexOf(example) === -1) {
                field.value = field.value.replace(/\s+$/, "") + "\n" + example;
            }
            field.dispatchEvent(new Event("input"));
            field.focus();
            field.setSelectionRange(field.value.length, field.value.length);
        }

        // The scrolled boxes inside the lines (a code block, a long card),
        // each by its line and its order in it: the drawing makes new ones.
        function innerPlaces() {
            var places = [];

            Array.prototype.forEach.call(log.querySelectorAll(".pg-assistant-line"), function (node) {
                Array.prototype.forEach.call(node.querySelectorAll("*"), function (one, index) {
                    if (one.scrollTop || one.scrollLeft) {
                        places.push({line: node.getAttribute("data-line"), index: index, tag: one.tagName, top: one.scrollTop, left: one.scrollLeft});
                    }
                });
            });

            return function () {
                places.forEach(function (place) {
                    var node = log.querySelector('.pg-assistant-line[data-line="' + place.line + '"]');
                    var one = node ? node.querySelectorAll("*")[place.index] : null;

                    if (one && (one.tagName === place.tag)) {
                        one.scrollTop = place.top;
                        one.scrollLeft = place.left;
                    }
                });
            };
        }

        // keepPlace: false for the newest line, true when earlier lines come
        // in above, "stay" for a reading: the talk stays where the person
        // scrolled it, and at its end when it stood there.
        function draw(keepPlace) {
            var fromFoot = talkBox.scrollHeight - talkBox.scrollTop;
            var top = talkBox.scrollTop;
            var stays = (keepPlace === "stay") && !atEnd;
            var putInner = innerPlaces();
            // The edit box is drawn again as it stands, its caret kept.
            var caret = (editing && (document.activeElement === editing.area)) ? [editing.area.selectionStart, editing.area.selectionEnd] : null;
            // "Show earlier" is drawn again too, or is there no more: the
            // focus stays on it, or goes to the line that stood under it.
            var onEarlier = (keepPlace === true) && !!document.activeElement && log.contains(document.activeElement) && document.activeElement.classList.contains("pg-assistant-earlier");
            var under = onEarlier ? log.querySelector(".pg-assistant-line") : null;
            log.textContent = "";

            if (earlier) {
                var more = el("button", "pg-button pg-button-quiet pg-button-sm pg-assistant-earlier", words.earlier);
                more.type = "button";
                more.addEventListener("click", showEarlier);
                log.appendChild(more);
                if (earlierSay) {
                    var said = el("p", "pg-text-meta pg-assistant-quiet", earlierSay);
                    said.setAttribute("role", "alert");
                    log.appendChild(said);
                }
            } else if (continued && conversations) {
                log.appendChild(conversations.above(continued, talkBox));
            }

            if (!lines.length && !continued && !busy() && !work.length && !failed) {
                var empty = el("div", "pg-assistant-empty");
                empty.appendChild(picture(assistant, "pg-assistant-face pg-assistant-face-lg"));
                if (!guiding) {
                    empty.appendChild(el("p", "pg-title-status", words.empty));
                    empty.appendChild(el("p", "pg-text-2", words.empty_line));
                }
                log.appendChild(empty);
            }

            var day = "";
            var place = "";

            rows(withoutAsked(lines), here).forEach(function (item) {
                if (item.day !== day) {
                    day = item.day;
                    place = "";
                    log.appendChild(el("div", "pg-text-meta pg-assistant-day", item.day_label));
                }
                if (item.fold) {
                    place = item.place;
                    foldRow(item);
                    noteRows(item.lines[item.lines.length - 1].id);
                    return;
                }
                if (item.place && (item.place !== place)) {
                    place = item.place;
                    var where = el("div", "pg-text-meta pg-assistant-place");
                    where.appendChild(el("span", "", item.place));
                    log.appendChild(where);
                }
                log.appendChild(lineRow(item));
                noteRows(item.id);
            });

            noteRows(-1);

            if (running) {
                var steps = cards ? cards.steps(work, words, false) : null;
                if (steps) {
                    log.appendChild(steps);
                }
                var wait = el("p", "pg-text-meta pg-assistant-wait");
                var late = askedAt && (Date.now() - askedAt > LATE);
                // A line that asked is being edited: the assistant waits.
                if (held) {
                    wait.appendChild(icon("bi-pencil"));
                    wait.appendChild(el("span", "", String(words.edit_waiting || "").replace("{name}", function () { return held; })));
                } else if (waitsFor) {
                    wait.appendChild(icon("bi-hourglass-split"));
                    wait.appendChild(el("span", "", waitsFor));
                } else {
                    if (!late) {
                        var spin = el("span", "spinner-border spinner-border-sm");
                        spin.setAttribute("aria-hidden", "true");
                        wait.appendChild(spin);
                    }
                    wait.appendChild(el("span", "", late ? words.late : words.working));
                }
                if (!resting) {
                    log.appendChild(wait);
                }
            }

            if (failed) {
                var trouble = el("div", "pg-assistant-failed");
                trouble.setAttribute("role", "alert");
                trouble.appendChild(el("p", "pg-text-2", failedSay || words.failed));
                var again = el("button", "pg-button pg-button-quiet pg-button-sm", words.again);
                again.type = "button";
                again.addEventListener("click", function () {
                    var text = failedText;
                    var takenUp = failedContinues;
                    failed = false;
                    failedText = "";
                    failedContinues = 0;
                    ask(text, takenUp);
                });
                trouble.appendChild(again);
                log.appendChild(trouble);
            }

            if (guiding && !running) {
                guideRow();
            }

            // The newest line holds the Tab stop.
            var drawn = log.querySelectorAll(".pg-assistant-line");
            if (drawn.length) {
                drawn[drawn.length - 1].tabIndex = 0;
            }

            // The newest line stays in sight; earlier lines put above keep
            // the one that was in sight where it was.
            talkBox.scrollTop = stays ? top : ((keepPlace === true) ? (talkBox.scrollHeight - fromFoot) : talkBox.scrollHeight);
            atEnd = (keepPlace === true) ? atEnd : !stays;
            putInner();
            drawBox();

            if (onEarlier) {
                var next = log.querySelector(".pg-assistant-earlier") || (under && log.querySelector('.pg-assistant-line[data-line="' + under.getAttribute("data-line") + '"]'));
                if (next) {
                    next.focus({preventScroll: true});
                }
            }

            if (caret && editing.area.isConnected) {
                editing.area.focus({preventScroll: true});
                editing.area.setSelectionRange(caret[0], caret[1]);
            }
        }

        // The writing box: the field, then "+", the assistant's picture and
        // name and the round Send, with Stop before it while a request runs.
        var form = el("form", "pg-assistant-box");
        var label = el("label", "visually-hidden", words.field);
        var field = el("textarea", "pg-assistant-field");
        field.id = (opts.id || "pg_assistant") + "_field";
        label.htmlFor = field.id;
        field.rows = 2;
        field.placeholder = words.field;
        field.maxLength = data.max || 4000;
        var row = el("div", "pg-assistant-box-row");
        // Reply: "Replying to …" above the field until sent, with a close
        // button.
        var replyRow = el("div", "pg-assistant-reply");
        replyRow.hidden = true;
        // "+": a file for the next line, shown above the field until sent.
        var chip = el("div", "pg-assistant-file");
        chip.hidden = true;
        var picker = el("input", "");
        picker.type = "file";
        picker.hidden = true;
        picker.tabIndex = -1;
        var plus = el("button", "pg-icon-button pg-icon-button-sm pg-assistant-add no-popover");
        plus.type = "button";
        plus.setAttribute("aria-label", words.add_file);
        plus.title = words.add_file;
        plus.appendChild(icon("bi-plus-lg"));
        // With the file manager: the look's menu of the two doors, as the
        // Workspace's paperclip opens them.
        var library = !!data.library && !!(window.pgPicker && window.pgPicker.open);
        if (library) {
            var plusWrap = el("span", "pg-menu-wrap pg-assistant-add-wrap");
            var plusMenu = el("ul", "menu pg-assistant-add-menu");
            plus.setAttribute("data-bs-toggle", "menu");
            plus.setAttribute("data-bs-placement", "top-start");
            plus.setAttribute("aria-expanded", "false");
            [["bi-laptop", words.from_device, fromDevice], ["bi-folder2-open", words.from_manager, fromManager]].forEach(function (item) {
                var entry = el("button", "menu-item");
                var mark = icon(item[0]);
                var entryItem = el("li");
                entry.type = "button";
                mark.classList.add("me-3");
                entry.appendChild(mark);
                entry.appendChild(document.createTextNode(item[1]));
                entry.addEventListener("click", item[2]);
                entryItem.appendChild(entry);
                plusMenu.appendChild(entryItem);
            });
            plusWrap.appendChild(plus);
            plusWrap.appendChild(plusMenu);
            row.appendChild(plusWrap);
        } else {
            row.appendChild(plus);
        }
        // The assistant's picture and name; with two, the picker. The other
        // talk is drawn afresh: the box's words and file go with it.
        function keepBox() {
            drafts[opts.id || ""] = {text: field.value, staged: staged, guide: guiding};
        }
        function picked(key) {
            keepBox();
            (opts.onPick || function () {})(key);
        }
        var who = cards ? cards.picker(data.assistants || [assistant], assistant, words, picture, picked) : el("span", "pg-assistant-who", assistant.name);
        // "Think deeply" beside the picker, the look's icon toggle: in the
        // panel's column; disabled, with its tip, for an assistant that
        // cannot be asked to.
        var think = null;
        if (here === "panel") {
            think = el("button", "pg-icon-button pg-icon-button-sm pg-assistant-think no-popover");
            think.type = "button";
            think.setAttribute("aria-label", words.think);
            think.appendChild(icon("bi-lightbulb"));
            if (assistant.think) {
                think.title = assistant.think_tip || words.think_tip;
                think.setAttribute("aria-pressed", thinkOn(assistant.key) ? "true" : "false");
                think.addEventListener("click", function () {
                    var on = !thinkOn(assistant.key);
                    thinkSet(assistant.key, on);
                    think.setAttribute("aria-pressed", on ? "true" : "false");
                });
            } else {
                think.title = words.think_none;
                think.setAttribute("aria-pressed", "false");
                think.disabled = true;
            }
            // A disabled button shows no tip: its holder carries it.
            var thinkWrap = el("span", "pg-assistant-think-wrap");
            thinkWrap.title = think.title;
            thinkWrap.appendChild(think);
            row.appendChild(thinkWrap);
        }
        var ring = el("span", "pg-assistant-ring-slot");
        var go = el("button", "pg-assistant-send no-popover");
        go.type = "submit";
        // Stop has its own button beside Send while a line may still go.
        var halt = el("button", "pg-assistant-send is-stop no-popover");
        halt.type = "button";
        halt.hidden = true;
        halt.setAttribute("aria-label", words.stop);
        halt.title = words.stop;
        halt.appendChild(icon("bi-stop-fill"));
        halt.addEventListener("click", stopWork);
        row.appendChild(who);
        row.appendChild(ring);
        row.appendChild(halt);
        row.appendChild(go);
        form.appendChild(replyRow);
        form.appendChild(chip);
        form.appendChild(label);
        form.appendChild(field);
        form.appendChild(row);
        form.appendChild(picker);
        var hint = el("p", "pg-text-meta pg-assistant-hint");
        var hintMark = icon("bi-lock");
        var hintText = el("span", "", words.hint);
        hint.appendChild(hintMark);
        hint.appendChild(hintText);
        foot.textContent = "";
        // The old talk of an assistant that can be asked no more: the
        // reason and the picker stand where the box would.
        if (closed) {
            var shut = el("div", "pg-assistant-closed");
            shut.appendChild(el("p", "pg-text-2", closed));
            shut.appendChild(who);
            foot.appendChild(shut);
        } else {
            foot.appendChild(form);
            foot.appendChild(hint);
        }
        foot.hidden = false;

        // "My memory": in the head's menu, or in the opened Context of a
        // window without one (the canvas).
        function myMemory(box) {
            if (window.pgAssistantMemory && data.memory && box) {
                pgAssistantMemory.attach({menu: box, memory: data.memory});
            }
        }

        if (window.pgAssistantContext && !closed) {
            context = pgAssistantContext.attach({
                id: opts.id,
                holder: holder,
                field: field,
                form: form,
                ring: ring,
                words: words,
                assistant: assistant.key,
                commands: data.commands || [],
                context: data.context || null,
                more: myMemory,
                run: command
            });
        }

        // An assistant named with "@" that is not set up: its row and card.
        if (window.pgAssistantSetup && !closed) {
            setup = pgAssistantSetup.attach({id: opts.id, field: field, form: form});
        }

        myMemory(holder.querySelector(".pg-assistant-more .menu"));

        // "Read my plans" in the head menu and its pill (Pinegrap AI's talk).
        if (window.pgAssistantPlans && data.plans) {
            pgAssistantPlans.attach({holder: holder, plans: data.plans, send: send});
        }
        if (window.pgAssistantPlans && data.past) {
            pgAssistantPlans.attach({holder: holder, plans: data.past, send: send});
        }

        // The list of the conversations before, in the talk's place.
        if (window.pgAssistantConversations) {
            conversations = pgAssistantConversations.attach({
                holder: holder,
                before: talkBox.nextSibling,
                assistant: assistant.key,
                title: words.conversations,
                field: closed ? null : field,
                post: function (request) {
                    return new Promise(function (resolve, reject) {
                        send(request).done(function (answer) {
                            if (answer && answer.status === "success" && answer.data) {
                                resolve(answer.data);
                            } else {
                                reject((answer && answer.message) || words.failed);
                            }
                        }).fail(function () {
                            reject("");
                        });
                    });
                },
                closed: function () {
                    draw(false);
                },
                gone: function (began) {
                    began.forEach(function (key) {
                        if (tabs) {
                            tabs.postMessage({began: key});
                        }
                    });
                    if (began.indexOf(assistant.key) !== -1) {
                        reopen();
                    }
                },
                went: function (key) {
                    if (tabs) {
                        tabs.postMessage({began: key});
                    }
                    if (key === assistant.key) {
                        reopen();
                        field.focus();
                    } else {
                        writes = opts.id || "";
                        picked(key);
                    }
                }
            });
            // The first drawing was made before the list was there.
            if (continued) {
                draw(false);
            }
        }

        // What the server is told of the screen with a command or a
        // reading: the record or the list the about line names.
        function screenRequest(request) {
            if (aboutOn && about.kind) {
                request.kind = about.kind;
                request.id = about.id;
            } else if (aboutOn && about.view && opts.source) {
                request.view = opts.source;
            }

            // The length of the screen's text while "Watch my screen" is
            // on, for the Context's This screen (the panel's column).
            var watched = (typeof opts.watched === "function") ? opts.watched() : 0;
            if (watched > 0) {
                request.watch_chars = watched;
            }

            return request;
        }

        function note(node) {
            notes.push({after: newest(), node: node});
            draw(false);
        }

        // A command typed with "/" or pressed in a menu: run on the server,
        // never sent to the assistant; its answer is a quiet line.
        function command(text) {
            var parsed = context ? context.command(text) : null;

            if (!parsed) {
                return;
            }
            if (parsed.name === "unknown") {
                context.problem(words.unknown);
                return;
            }

            context.problem("");
            if (((parsed.name === "history") || (parsed.name === "resume")) && conversations) {
                clearSent(text);
                conversations.open(null, "", (parsed.name === "resume") ? parsed.value : undefined);
                return;
            }
            if ((parsed.name === "delete") && conversations) {
                clearSent(text);
                // The one drawn, not one another window began since.
                conversations.remove({key: "now", assistant: assistant.key, begins: floor + 1});
                return;
            }
            send(screenRequest({action: "assistant_talk_command", assistant: assistant.key, line: text})).done(function (answer) {
                var got = (answer && answer.status === "success" && answer.data) ? answer.data : null;

                if (!got) {
                    context.problem((answer && answer.message) || words.failed);
                    return;
                }

                clearSent(text);
                context.set(got.context);

                if (got.command === "clear") {
                    if (got.made && tabs) {
                        tabs.postMessage({began: assistant.key});
                    }
                    reopen();
                    return;
                }
                if (got.text) {
                    note(el("p", "pg-text-meta pg-assistant-quiet", got.text));
                }
                if (got.card) {
                    note(context.card(got.card));
                }
            }).fail(function () {
                context.problem(words.failed);
            });
        }

        // After New conversation, here or in another window: the talk read
        // again. A request that ran was stopped, and nothing the box held
        // points at a line of before; the words and the file in it stay.
        function reopen() {
            stale = false;
            var since = written;
            send({action: "assistant_talk_open", assistant: assistant.key}).done(function (answer) {
                var got = (answer && answer.status === "success" && answer.data) ? answer.data : null;

                if (!got) {
                    return;
                }

                lines = designsNow(got.lines || [], got.lines || []);
                earlier = !!got.earlier;
                running = !!got.running;
                resting = !!got.resting;
                waitsFor = got.waits || "";
                held = got.held || "";
                floor = Number(got.floor) || 0;
                looked = Number(got.moment) || 0;
                continued = got.continued || null;
                caughtUp = since;
                work = got.work || [];
                editing = null;
                failed = false;
                if (keys) {
                    keys.forget();
                }
                replyTo = null;
                drawReply();
                notes = [];
                if (context) {
                    context.set(got.context);
                }
                takeQuestions(got);
                draw(false);
                later();
            });
        }

        // The line the next one replies to, named over the field.
        function drawReply() {
            replyRow.textContent = "";
            replyRow.hidden = !replyTo;

            if (!replyTo) {
                return;
            }

            replyRow.appendChild(icon("bi-reply"));
            replyRow.appendChild(el("span", "pg-assistant-reply-text", String(words.replying_to || "").replace("{name}", function () { return replyTo.name; }).replace("{text}", function () { return replyTo.text; })));
            var off = el("button", "pg-icon-button pg-icon-button-sm no-popover");
            off.type = "button";
            off.setAttribute("aria-label", words.remove);
            off.title = words.remove;
            off.appendChild(icon("bi-x-lg"));
            off.addEventListener("click", function () {
                replyTo = null;
                drawReply();
                field.focus();
            });
            replyRow.appendChild(off);
        }

        // The file waiting for the next line, or why it was not taken.
        function drawFile(refusal) {
            chip.textContent = "";
            chip.hidden = !staged && !refusal;

            if (refusal) {
                var note = el("p", "pg-text-meta pg-assistant-file-note", refusal);
                note.setAttribute("role", "alert");
                chip.appendChild(note);
                return;
            }
            if (!staged) {
                return;
            }

            chip.appendChild(icon("bi-paperclip"));
            chip.appendChild(el("span", "pg-assistant-file-name", staged.name));
            var off = el("button", "pg-icon-button pg-icon-button-sm no-popover");
            off.type = "button";
            off.setAttribute("aria-label", words.remove);
            off.title = words.remove;
            off.appendChild(icon("bi-x-lg"));
            off.addEventListener("click", function () {
                staged = null;
                drawFile("");
                field.focus();
            });
            chip.appendChild(off);
        }

        function fromDevice() {
            picker.value = "";
            picker.click();
        }

        // The one picker, kind channel_file: the folders the person may
        // open, less the Workspace folder and archived ones; a file a
        // channel would refuse is marked there and cannot be chosen. The
        // server checks the file again (ws_library_file()).
        function fromManager() {
            window.pgPicker.open({kind: "channel_file", title: words.from_manager}).then(function (file) {
                if (!file || !file.id) {
                    return;
                }

                staged = {library: file.id, name: String(file.text || file.name || "")};
                drawFile("");
                field.focus();
            });
        }

        if (!library) {
            plus.addEventListener("click", fromDevice);
        }

        // A file from the computer, chosen with "+" or let go over the box
        // (dropsFiles()): it waits for the next line.
        // others: more were let go together; a line carries one, and the
        // person is told which.
        function takeFile(file, others) {
            if (!file) {
                return;
            }
            if (data.upload_max && (file.size > data.upload_max)) {
                staged = null;
                drawFile(words.too_large);
                return;
            }

            staged = file;
            drawFile("");
            if (others) {
                var rest = el("span", "pg-text-meta pg-assistant-file-note", words.one_file);
                rest.setAttribute("role", "alert");
                chip.appendChild(rest);
            }
            field.focus();
        }

        picker.addEventListener("change", function () {
            takeFile((picker.files && picker.files[0]) ? picker.files[0] : null);
        });
        form.pgTakeFile = takeFile;

        function drawBox() {
            var joins = busy();
            if (halt.hidden === joins) {
                // The focus stays in the box when its button goes.
                if (!joins && (document.activeElement === halt)) {
                    field.focus();
                }
                halt.hidden = !joins;
                hintMark.hidden = joins;
            }
            hintText.textContent = boxHint(joins, held || waitsFor, words);
            // A longer line under the box takes room from the talk.
            if (atEnd) {
                talkBox.scrollTop = talkBox.scrollHeight;
            }
            go.textContent = "";
            go.appendChild(icon("bi-arrow-up"));
            go.setAttribute("aria-label", words.send);
            go.title = words.send;
        }

        // now: read at once (an edit box opened, closed or saved).
        function later(now) {
            if (timer) {
                window.clearTimeout(timer);
            }
            timer = 0;

            if (live && running) {
                timer = window.setTimeout(read, now ? 0 : ((askedAt && (Date.now() - askedAt > LATE)) ? EVERY_LATE : EVERY));
            }
        }

        function newest() {
            return lines.length ? lines[lines.length - 1].id : 0;
        }

        // Does this tab answer the look an assistant waits for? With the talk
        // open in two tabs the one in front does: a tab behind lets two
        // rounds pass first, or its own screen would be told as the one the
        // person has before them.
        function looksNow(asked) {
            if (!asked || (typeof opts.look !== "function")) {
                lookPassed = 0;

                return false;
            }
            lookPassed += 1;

            return !document.hidden || (lookPassed > 2);
        }

        // The lines after the newest drawn; an answer is said once.
        function read() {
            // A line sent meanwhile reads at once: one reading is due.
            if (timer) {
                window.clearTimeout(timer);
            }
            timer = 0;
            var began = asks;

            // A holder taken off the page (the Workspace moved to another
            // view) asks nothing more.
            if (!live || !holder.isConnected) {
                return;
            }

            // Pinegrap AI and a model assistant go on a step at a time,
            // carried on by a screen that waits for it.
            if ((assistant.key === "ai") || (assistant.key.indexOf("model:") === 0)) {
                send({action: "ws_ai_kick"});
            }

            // A piece this tab draws in the background says how far it is
            // (pg_assistant_pieces.js).
            var pieces = window.pgAssistantPieces || null;
            var syncing = {action: "assistant_talk_sync", assistant: assistant.key, after_id: newest(), since: looked, questions: stack ? stack.stamp() : ""};
            var pressed = presses;
            var drawing = pieces ? pieces.drawing() : null;
            if (drawing) {
                syncing.drawing = drawing;
            }

            // An assistant looks at the screen again: its fresh text
            // answers the look (ai_screen.php).
            if (lookWanted && (typeof opts.look === "function")) {
                syncing.look = opts.look() || "";
                if (typeof opts.lookPicture === "function") {
                    syncing.look_picture = opts.lookPicture() || "";
                }
            }
            lookWanted = false;
            var since = written;

            send(screenRequest(syncing)).done(function (answer) {
                var got = (answer && answer.status === "success" && answer.data) ? answer.data : null;

                if (!got) {
                    return;
                }
                if (moved(got)) {
                    return;
                }
                caughtUp = since;

                var fresh = (got.lines || []).filter(function (item) {
                    return !item.mine && (item.id > newest());
                });

                var pending = work.length;

                // Applied as the answer came, under a leave given before.
                if (cards) {
                    cards.told(cards.cardsOf(lines), cards.cardsOf(fresh));
                }
                lines = designsNow(merge(lines, got.lines || []), got.lines || []);
                lines = takeReactions(lines, got, pressed);
                takeMarks(got.added);
                if (began === asks) {
                    running = !!got.running;
                    resting = !!got.resting;
                }
                work = got.work || [];
                if (pieces && got.pieces) {
                    pieces.take(got.pieces);
                }
                waitsFor = got.waits || "";
                held = got.held || "";
                lookWanted = looksNow(got.look);
                if (context && got.context) {
                    context.set(got.context);
                }

                if (fresh.length) {
                    say.textContent = plainText(fresh[fresh.length - 1]).replace(/\s+/g, " ");
                }
                takeQuestions(got);
                draw("stay");

                // An answer whose changes were applied under the leave as
                // it came goes on by itself. Otherwise the job's card stands
                // on the new answer, so the ones before are read again.
                // So is an answer whose last piece was drawn meanwhile: its
                // card shows what came in, also while another piece waits.
                if (!busy() && (behind() || fresh.length || ((!running || (work.length < pending)) && lines.some(waits))) && !goesOn(goingOn(fresh))) {
                    refresh();
                }
                openDrafted(fresh);
            }).always(function () {
                // The look waits: its text goes at once.
                later(lookWanted);
                readOwed();
            });
        }

        // An answer with something still to be drawn when it was read.
        function waits(item) {
            return !!item.drawing;
        }

        // Did another window write into this talk since it was last read?
        function behind() {
            return written !== caughtUp;
        }

        // The panel's column shows the same talk behind this window.
        function tellColumn() {
            var column = window.pgAssistantPanel;

            if (column && column.catchUp) {
                column.catchUp(assistant.key);
            }
        }

        // The answer that spoke last of each design none of the open ones
        // speaks of, as many as a reading still takes: read again with them,
        // never on their own, for a version saved or taken back elsewhere.
        function drawnOn(open) {
            var known = {};
            var more = [];

            lines.slice().reverse().sort(function (a, b) {
                return (open.indexOf(b.id) >= 0) - (open.indexOf(a.id) >= 0);
            }).forEach(function (item) {
                var files = (item.designs || []).concat(item.redrawn || []).filter(function (card) {
                    return !known[card.file_id];
                });

                files.forEach(function (card) {
                    known[card.file_id] = true;
                });
                if (files.length && (open.indexOf(item.id) < 0)) {
                    more.push(item.id);
                }
            });

            return more.slice(0, Math.max(0, 20 - open.length));
        }

        // The answers with something left to decide, read again: another tab
        // may have decided them, or carried the job on. Nothing is started
        // here. always: also with nothing open, for the lines another tab
        // brought; so while the talk is behind.
        var refreshing = false;
        var refreshNext = "";
        // The answers another tab filled or undid since they were read here.
        var filledThere = {};
        var filledCount = 0;

        function refresh(always) {
            var open = lines.filter(function (item) {
                return waits(item) || item.go_on || (item.leave && item.leave.state !== "back") || (item.cards || []).some(function (one) {
                    return one.status === "pending" || one.status === "applying";
                });
            }).map(function (item) {
                return item.id;
            }).slice(-20);

            // Asked for while one is under way: once more after it.
            if (refreshing) {
                refreshNext = always ? "always" : (refreshNext || "open");
                return;
            }
            if (!live || !holder.isConnected || busy() || (!open.length && !always && !behind() && !(asked && asked.items.length)) || !cards) {
                return;
            }

            refreshing = true;
            var before = JSON.stringify(lines);
            var since = written;
            var pressed = presses;
            var toldThen = Object.assign({}, filledThere);
            var again = open.concat((open.length < 20) ? fillsToRead(lines, filledThere, 20).filter(function (id) {
                return open.indexOf(id) < 0;
            }).slice(open.length - 20) : []);
            send({action: "assistant_talk_sync", assistant: assistant.key, after_id: newest(), since: looked, again: again.concat(drawnOn(again)).join(","), questions: stack ? stack.stamp() : ""}).done(function (answer) {
                var got = (answer && answer.status === "success" && answer.data) ? answer.data : null;

                if (got && moved(got)) {
                    return;
                }
                // A line was sent, or a card decided, while this was read:
                // what the talk is behind by is asked for once more.
                if (!got || busy() || (JSON.stringify(lines) !== before)) {
                    if (got && behind()) {
                        refreshNext = refreshNext || "open";
                    }
                    return;
                }
                caughtUp = since;

                var brought = (got.again || []).concat(got.lines || []);
                brought.forEach(function (item) {
                    if (filledThere[item.id] === toldThen[item.id]) {
                        delete filledThere[item.id];
                    }
                });
                var after = designsNow(merge(brought, lines), brought);
                after = takeReactions(after, got, pressed);
                running = !!got.running;
                resting = !!got.resting;
                work = got.work || [];
                waitsFor = got.waits || "";
                held = got.held || "";

                var stood = askedNow();
                takeQuestions(got);
                if (cards) {
                    cards.told(cards.cardsOf(lines), cards.cardsOf(after));
                }
                // Nothing new: the drawn cards keep the lines they hold.
                if (running || (askedNow() !== stood) || (JSON.stringify(after) !== before)) {
                    lines = after;
                    draw("stay");
                }
                later();
            }).always(function () {
                refreshing = false;
                if (refreshNext) {
                    var next = refreshNext;
                    refreshNext = "";
                    refresh(next === "always");
                }
            });
        }

        // An answer read from after another floor than the drawn talk's: a
        // new conversation began elsewhere, and the talk is read again.
        function moved(got) {
            if ((got.floor === undefined) || (Number(got.floor) === floor)) {
                return false;
            }
            running = false;
            reopen();

            return true;
        }

        // The tabs of one browser tell each other of a decision, of a New
        // conversation, of a line sent and of a fill written or undone; a
        // tab entered again looks for itself (another browser, a phone).
        var tabs = (!opts.send && window.BroadcastChannel) ? new window.BroadcastChannel("pg_assistant_talk") : null;

        function tellTabs() {
            if (tabs) {
                tabs.postMessage(assistant.key);
            }
        }

        function tellFilled(id) {
            if (tabs) {
                tabs.postMessage({filled: assistant.key, id: id});
            }
        }

        if (tabs) {
            tabs.onmessage = function (event) {
                if (!holder.isConnected) {
                    tabs.close();
                    tabs = null;
                    return;
                }
                if (event.data === assistant.key) {
                    refresh();
                }
                // Out of sight or shut it is read when shown. A window of
                // this page tells its column itself (leave()).
                if (event.data && (event.data.wrote === assistant.key) && (event.data.page !== PAGE) && live && !document.hidden) {
                    written++;
                    refresh();
                }
                if (event.data && (event.data.filled === assistant.key)) {
                    filledThere[event.data.id] = ++filledCount;
                    if (live && !document.hidden) {
                        written++;
                        refresh();
                    }
                }
                if (event.data && (event.data.began === assistant.key)) {
                    // Out of sight nothing is asked: it is read when shown.
                    stale = !live || document.hidden;
                    if (!stale) {
                        reopen();
                    }
                }
            };
        }

        function seenAgain() {
            if (!holder.isConnected) {
                document.removeEventListener("visibilitychange", seenAgain);
                window.removeEventListener("focus", seenAgain);
                return;
            }
            if (document.hidden) {
                away = true;
                return;
            }
            // Entered after it was out of sight, it is behind until it has
            // read once: another tab may have written into the talk.
            var entered = away;
            away = false;
            if (entered) {
                written++;
            }
            if (stale && live) {
                reopen();
            } else if (entered || !refreshing) {
                refresh();
            }
        }

        if (!opts.send) {
            document.addEventListener("visibilitychange", seenAgain);
            window.addEventListener("focus", seenAgain);
        }

        function showEarlier() {
            var before = lines.length ? lines[0].id : 0;

            // The lines asked for go above this one: after New conversation,
            // or once they came with another press, it is not the first.
            function late() {
                return (lines.length ? lines[0].id : 0) !== before;
            }

            function missed() {
                if (late()) {
                    return;
                }

                earlierSay = words.unread || words.failed;
                draw(true);
            }

            send({action: "assistant_talk_open", assistant: assistant.key, before_id: before}).done(function (answer) {
                if (late()) {
                    return;
                }

                var got = (answer && answer.status === "success" && answer.data) ? answer.data : null;

                if (got) {
                    lines = designsNow(merge(got.lines || [], lines), got.lines || []);
                    earlier = !!got.earlier;
                    earlierSay = "";
                    draw(true);
                    takeQuestions(got, true);
                } else {
                    missed();
                }
            }).fail(missed);
        }

        // Empties the field after a send, unless the person has written
        // on meanwhile: it stays open while the request is out.
        function clearSent(text) {
            if (field.value.trim() === text) {
                field.value = "";
            }
        }

        // Whether there is something to send: words, a file, or what the
        // holder adds (the canvas's notes).
        function something(text) {
            return !!(text || staged || (opts.adds && opts.adds()));
        }

        // continues: the answered request "Go on" takes up.
        function ask(text, continues) {
            // Why the holder's part of the line cannot go, said before
            // anything is sent; the field and the holder keep what they hold.
            var stopped = (!continues && opts.stops) ? opts.stops() : "";

            if (stopped || (!continues && !something(text))) {
                failed = !!stopped;
                failedText = text;
                failedContinues = 0;
                failedSay = stopped;
                draw(false);
                return;
            }

            var file = continues ? null : staged;
            var request = {action: file ? "assistant_talk_attach" : "assistant_talk_send", assistant: assistant.key, body: text, place_screen: screen};

            if (continues) {
                request.continues = continues;
            }

            // "Think deeply" is on: the line carries the mark.
            if (think && assistant.think && thinkOn(assistant.key)) {
                request.think = 1;
            }

            // A reply goes with the line it answers; "Go on" never does.
            var replying = continues ? null : replyTo;
            if (replying) {
                request.parent_id = replying.id;
            }

            // A file of the file manager goes by its id; the server posts
            // the copy.
            if (file && file.library) {
                request.file_id = file.library;
            }

            // A holder may name its own place (the column on the
            // Workspace: "workspace"), and the record of its own kind that
            // place names (the canvas's saved file).
            if (opts.place) {
                request.place = opts.place;

                var placeId = (typeof opts.placeId === "function") ? opts.placeId() : (opts.placeId || 0);
                if (placeId > 0) {
                    request.place_id = placeId;
                }
            }

            // What the holder sends beside the line (the canvas's outline).
            if (typeof opts.extra === "function") {
                var extra = opts.extra(!!continues) || {};
                Object.keys(extra).forEach(function (key) {
                    request[key] = extra[key];
                });
            }

            // The record the about line names goes as the line's place; a
            // list's or report's line, the server's words, after the text.
            var sentView = (aboutOn && about.view) ? viewLine() : "";

            if (sentView) {
                request.body = text + " (" + sentView + ")";
            } else if (aboutOn && about.kind) {
                request.place_kind = about.kind;
                request.place_id = about.id;
            }

            // Taken up now: the answer offers "Go on" and its leave no more.
            if (continues) {
                lines.forEach(function (item) {
                    if (item.go_on === continues) {
                        item.go_on = 0;
                        item.stopped = "";
                        item.leave = (item.leave && item.leave.state === "ask") ? null : item.leave;
                    }
                });
            }

            if (!continues) {
                guiding = null;
            }

            // Into the work under way: what runs goes on, sent or not.
            var joins = busy();
            var before = {running: running, resting: resting};

            function unasked() {
                if (!joins) {
                    running = before.running;
                    resting = before.resting;
                }
            }

            if (!joins) {
                running = true;
                resting = false;
                askedAt = Date.now();
            }
            go.disabled = true;
            plus.disabled = true;
            draw(false);

            var way = (file && !file.library) ? function (asked) { return sendFile(asked, file); } : send;
            // What the screen shows may differ by the time it is sent again.
            var sign = JSON.stringify([assistant.key, text, continues || 0, replying ? replying.id : 0, notesOf(request),
                file ? [file.library || 0, file.name, file.size, file.lastModified, file.type] : null]);

            (keys ? keys.send(sign, request, way) : way(request)).done(function (answer) {
                var sent = (answer && answer.status === "success" && answer.data) ? answer.data : null;

                // Taken up already, by another press or tab: the talk is
                // read again, and nothing failed.
                if (continues && answer && answer.taken) {
                    unasked();
                    draw(false);
                    refresh(true);
                    return;
                }

                if (!sent || !sent.message_id) {
                    unasked();
                    failed = true;
                    failedText = text;
                    failedContinues = continues || 0;
                    failedSay = (answer && answer.message) || "";
                    draw(false);
                    return;
                }

                // Asked now, whatever a reading that was under way says.
                asks++;
                running = true;
                resting = false;
                // "Go on" leaves what the field holds.
                if (!continues) {
                    clearSent(text);
                }
                if (file && (staged === file)) {
                    staged = null;
                    drawFile("");
                }
                if (replying && (replyTo === replying)) {
                    replyTo = null;
                    drawReply();
                }
                // The other tabs show it; a job that went on is offered no
                // more in this page's other window either.
                if (tabs) {
                    tabs.postMessage({wrote: assistant.key, page: continues ? "" : PAGE});
                }
                if (sent.claude) {
                    send({action: "ws_claude_kick"});
                }
                // The holder told the line sent, before its answer is read.
                if (typeof opts.sent === "function") {
                    opts.sent(Number(sent.message_id) || 0);
                }
                read();
            }).fail(function () {
                unasked();
                failed = true;
                failedText = text;
                failedContinues = continues || 0;
                failedSay = "";
                draw(false);
            }).always(function () {
                go.disabled = false;
                plus.disabled = false;
                // Its window closed while the line was on its way.
                if (gone) {
                    tellColumn();
                }
            });
        }

        function stopWork() {
            send({action: "assistant_talk_stop", assistant: assistant.key}).always(read);
        }

        form.addEventListener("submit", function (event) {
            event.preventDefault();

            // The last line is still on its way.
            if (go.disabled) {
                return;
            }

            var text = field.value.trim();

            // A command runs here and is never sent; a file stays picked.
            if (context && context.command(text)) {
                command(text);
                return;
            }

            if (something(text)) {
                failed = false;
                failedText = "";
                failedContinues = 0;
                ask(text);
            }
        });

        // The about line drawn again as the field is entered: a list's
        // line shows the sort and rows the screen has now.
        field.addEventListener("focus", function () {
            if (aboutOn && about.view) {
                drawAbout();
            }
        });

        // Enter sends; Shift+Enter starts a new line.
        field.addEventListener("keydown", function (event) {
            // The lists' keys first.
            if ((context && context.key(event)) || (setup && setup.key(event))) {
                return;
            }
            // Escape lets go of the line being replied to.
            if ((event.key === "Escape") && replyTo) {
                event.preventDefault();
                replyTo = null;
                drawReply();
                return;
            }
            if ((event.key === "Enter") && !event.shiftKey && !event.isComposing) {
                event.preventDefault();
                // A command runs while a request runs too (/clear stops it).
                if (context && context.command(field.value.trim())) {
                    command(field.value.trim());
                } else {
                    form.requestSubmit ? form.requestSubmit() : form.dispatchEvent(new Event("submit", {cancelable: true}));
                }
            }
        });

        // What the box held before the picker chose this assistant.
        var draft = drafts[opts.id || ""];
        if (draft) {
            delete drafts[opts.id || ""];
            if (!field.value && draft.text) {
                field.value = draft.text;
                field.dispatchEvent(new Event("input"));
            }
            if (!staged && draft.staged) {
                staged = draft.staged;
                drawFile("");
            }
            guiding = draft.guide || null;
            // Gone on with here: the next line is the person's.
            if (writes === (opts.id || "")) {
                writes = null;
                field.focus();
                // The question's window may still be closing: nothing behind it
                // takes the focus until it is gone.
                window.setTimeout(function () {
                    if (field.isConnected && (document.activeElement === document.body)) {
                        field.focus();
                    }
                }, 500);
            }
        }

        // Something is put into the box from outside: the list makes room.
        function toTalk() {
            if (conversations) {
                conversations.close();
            }
        }

        drawAbout();
        draw(false);
        takeQuestions(data, true);
        later();

        function pause() {
            live = false;
            if (timer) {
                window.clearTimeout(timer);
                timer = 0;
            }
        }

        return {
            focus: function () {
                (holder.querySelector(".pg-assistant-past-title") || field).focus();
            },
            // An empty field begun with words the person finishes.
            begin: function (text) {
                toTalk();
                if (!field.value.trim()) {
                    field.value = text;
                    field.dispatchEvent(new Event("input"));
                }
                field.focus();
                field.setSelectionRange(field.value.length, field.value.length);
            },
            // {text, examples}: a sentence and examples under the talk, each
            // of which only fills the field.
            guide: function (guide) {
                toTalk();
                guiding = guide ? {text: String(guide.text || ""), examples: guide.examples || []} : null;
                draw(false);
            },
            pause: pause,
            // The box's words and file wait for the talk the holder draws
            // next in its place.
            keepBox: keepBox,
            leave: function () {
                pause();
                gone = true;
                tellColumn();
            },
            catchUp: function () {
                written++;
                refresh();
            },
            resume: function () {
                // Opened again: another tab may have written meanwhile.
                if (!live) {
                    written++;
                }
                live = true;
                // Drawn while the column was shut, the about line measured
                // nothing.
                fold();
                if (stale) {
                    reopen();
                } else if (running) {
                    read();
                } else {
                    refresh();
                }
            }
        };
    }

    // Files from the computer over a talk's box: without this the browser
    // opens the one let go. On the window, after the screen's own listeners
    // on the document: the File Manager gives such a drag the no-drop sign
    // everywhere outside its list.
    function dropsFiles() {
        function boxUnder(event) {
            var box = (event.target && event.target.closest) ? event.target.closest(".pg-assistant-box") : null;
            var types = (event.dataTransfer && event.dataTransfer.types) || [];

            // A picture dragged off a page names a file too, beside its HTML:
            // that one stays the browser's.
            return (box && box.pgTakeFile && (Array.prototype.indexOf.call(types, "Files") !== -1)
                && (Array.prototype.indexOf.call(types, "text/html") === -1)) ? box : null;
        }

        ["dragenter", "dragover"].forEach(function (name) {
            window.addEventListener(name, function (event) {
                if (boxUnder(event)) {
                    event.preventDefault();
                    event.dataTransfer.dropEffect = "copy";
                }
            });
        });
        window.addEventListener("drop", function (event) {
            var box = boxUnder(event);

            if (box) {
                event.preventDefault();
                var files = event.dataTransfer.files || [];
                box.pgTakeFile(files[0] || null, files.length > 1);
            }
        });
    }

    if (window.addEventListener) {
        dropsFiles();
    }

    // Escape for the menu, list or box that stands open last in root and does
    // not hold the node besides. One that lost the focus (a press on its plain
    // text, or its focused button drawn again) never gets the key, and what
    // lies under it would close instead: the key is handed to it here. True
    // when it was taken; one that takes no key (a drawn example of a menu)
    // holds nothing back.
    var handing = false;

    function escapeOpen(root, besides) {
        if (handing) {
            return true;
        }

        var open = Array.prototype.filter.call(root.querySelectorAll(".menu.show, .pg-assistant-pick-list:not([hidden]), .pg-assistant-pop:not([hidden]), .pg-assistant-past:not([hidden])"), function (node) {
            return !(besides && node.contains(besides)) && (node.getClientRects().length > 0);
        }).pop();

        if (!open) {
            return false;
        }
        handing = true;
        try {
            return !open.dispatchEvent(new KeyboardEvent("keydown", {key: "Escape", bubbles: true, cancelable: true}));
        } finally {
            handing = false;
        }
    }

    window.pgAssistantTalk = {mount: mount, send: apiSend, lineKeys: lineKeys, rows: rows, escapeOpen: escapeOpen};
})();
