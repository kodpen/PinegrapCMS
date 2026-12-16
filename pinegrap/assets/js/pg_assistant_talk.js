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
 * here), Send is Stop and the talk is read again every few seconds;
 * nothing is asked otherwise. "+" picks a file that goes with the next
 * line (assistant_talk_attach, the Workspace's upload); where the screen
 * printed the picker (pg_picker.js) and the server offers it
 * (data.library), "+" is a menu of two, "From this device" and "From the
 * file manager", the latter a copy of a file the picker gave (kind
 * channel_file). Under an answer
 * stand its work list, its proposals' cards and its link buttons, and the
 * assistant's name is the picker (pg_assistant_cards.js); choosing another
 * assistant calls opts.onPick(key).
 *
 * The Context row, the ring, the More menu and the commands typed with
 * "/" are pgAssistantContext's (pg_assistant_context.js); a command runs
 * through assistant_talk_command and its answer is a quiet line kept only
 * until the next load. After New conversation a mark row stands where the
 * conversation began, and the lines before it fold under "Previous
 * conversation · n lines", read when it is opened.
 *
 * The holder holds .pg-assistant-context, .pg-assistant-about,
 * .pg-assistant-talk and .pg-assistant-foot (and .pg-assistant-more in its
 * head). opts: id (the field's id prefix), screen (the panel screen's
 * file), view (a list's line), source (its source), place ("workspace"
 * where no screen is behind the talk). mount() returns {focus, pause, resume}: a paused
 * talk stops reading; resumed, it reads what came meanwhile.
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

    function send(request) {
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
    function sendFile(request, file) {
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

    // The talk's lines as rows, oldest first: a line, or a fold holding a
    // run of lines asked in another place than here. A line with no place
    // stays with the run before it. Pure.
    function rows(lines, here) {
        var out = [];
        var fold = null;
        var day = "";

        lines.forEach(function (item) {
            if (item.day !== day) {
                day = item.day;
                fold = null;
            }

            var away = !!(here && item.origin && (item.origin !== here));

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
        var img = el("img", className);
        img.src = assistant.avatar || "";
        img.alt = "";

        return img;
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

    function mount(holder, data, opts) {
        opts = opts || {};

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

        // Nobody to ask: the sentence alone, no box.
        if (!assistant) {
            talkBox.appendChild(el("p", "pg-text-2 pg-assistant-none", words.none));
            foot.hidden = true;
            aboutBox.hidden = true;
            return null;
        }

        var lines = data.lines || [];
        var earlier = !!data.earlier;
        var running = !!data.running;
        // The running request's work list (pg_assistant_cards.js).
        var work = data.work || [];
        var cards = window.pgAssistantCards || null;
        var about = data.about || null;
        var aboutOn = !!about;
        // When the last line was asked, and the text kept for "Try again"
        // with the server's sentence, if it gave one.
        var askedAt = 0;
        var failed = false;
        var failedText = "";
        var failedSay = "";
        // The file "+" picked for the next line (a File of this device, or
        // {library: id, name} of the file manager), and the folds opened
        // (the first line's id), kept across redraws.
        var staged = null;
        var opened = {};
        var here = opts.here || "";
        var live = true;
        var timer = 0;
        var screen = opts.screen || "";
        var viewLine = opts.view || "";
        // The conversations before the last New conversation: their count
        // and mark (the server's), their lines once the fold is opened.
        var previous = data.previous || null;
        var past = [];
        var pastEarlier = false;
        var pastOpen = false;
        var pastRead = false;
        // A command's answers: quiet lines after the line they followed,
        // kept until the next load.
        var notes = [];
        var context = null;

        var log = el("div", "pg-assistant-log");
        log.setAttribute("role", "log");
        log.setAttribute("aria-live", "off");
        var say = el("div", "visually-hidden");
        say.setAttribute("aria-live", "polite");
        talkBox.appendChild(log);
        talkBox.appendChild(say);

        // The about line: the tag, what the screen names, and a close
        // button that takes it off the lines sent after.
        function drawAbout() {
            aboutBox.textContent = "";
            aboutBox.hidden = !aboutOn;

            if (!aboutOn) {
                return;
            }

            var tag = el("span", "pg-assistant-about-tag");
            tag.appendChild(icon(about.icon || "bi-tag"));
            tag.appendChild(document.createTextNode(words.about));
            var name = el("span", "pg-assistant-about-name", about.view ? viewLine : about.label);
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
            aboutBox.appendChild(tag);
            aboutBox.appendChild(name);
            aboutBox.appendChild(off);
        }

        function line(item) {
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

            // Under an answer: its work list, its proposals' cards, its
            // pictures, its link buttons.
            if (cards && !item.mine && !item.quiet) {
                node.appendChild(cards.under(item, words, decide, decideAll, {leave: leave, goOn: goOn, again: again}));
            }

            return node;
        }

        // Apply, Dismiss or Undo on a card: the card as it stands after
        // is kept on its line, so a redraw shows it decided.
        function decide(id, decision) {
            return new Promise(function (resolve, reject) {
                send({action: "assistant_talk_decide", assistant: assistant.key, change_id: id, decision: decision}).done(function (answer) {
                    var after = (answer && answer.status === "success" && answer.data) ? answer.data.card : null;

                    if (!after) {
                        reject((answer && answer.message) || "");
                        return;
                    }

                    lines.forEach(function (item) {
                        (item.cards || []).forEach(function (one, index) {
                            if (one.id === id) {
                                item.cards[index] = after;
                                // A design proposal's answer carries no row.
                                if ("bulk" in answer.data) {
                                    item.bulk = answer.data.bulk || null;
                                }
                            }
                        });
                    });
                    resolve(after);
                }).fail(function () {
                    reject("");
                });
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

                    lines = merge(got.lines || [], lines);
                    draw(false);
                    resolve();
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

                    lines.forEach(function (item) {
                        if (item.id === messageId) {
                            item.cards = data.cards;
                            item.bulk = data.bulk || null;
                        }
                    });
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

        // "Go on" under an answer: a line that carries on its job.
        function goOn(request) {
            if (running) {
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
                box.appendChild(line(item));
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

        // "Previous conversation · n lines", opened in place, and the mark
        // row "New conversation · day and time".
        function previousRows() {
            if (previous.count > 0) {
                var button = el("button", "pg-text-meta pg-assistant-place pg-assistant-fold");
                var chevron = icon(pastOpen ? "bi-chevron-up" : "bi-chevron-down");
                var what = el("span", "");
                button.type = "button";
                button.setAttribute("aria-expanded", pastOpen ? "true" : "false");
                what.appendChild(icon("bi-clock-history"));
                what.appendChild(document.createTextNode(" "));
                what.appendChild(el("span", "pg-assistant-fold-place", words.previous));
                what.appendChild(document.createTextNode(" · " + ((previous.count === 1) ? words.fold_one : String(words.fold || "").replace("{n}", previous.count))));
                button.appendChild(what);
                button.appendChild(chevron);
                button.addEventListener("click", function () {
                    pastOpen = !pastOpen;
                    if (pastOpen && !pastRead) {
                        readPast();
                    }
                    draw(true);
                });
                log.appendChild(button);

                if (pastOpen) {
                    var box = el("div", "pg-assistant-folded");
                    if (pastEarlier) {
                        var more = el("button", "pg-button pg-button-quiet pg-button-sm pg-assistant-earlier", words.earlier);
                        more.type = "button";
                        more.addEventListener("click", readPast);
                        box.appendChild(more);
                    }
                    past.forEach(function (item) {
                        box.appendChild(line(item));
                    });
                    log.appendChild(box);
                }
            }

            var mark = el("div", "pg-text-meta pg-assistant-mark");
            mark.setAttribute("role", "separator");
            mark.appendChild(el("span", "", previous.label));
            log.appendChild(mark);
        }

        // The lines of the previous conversations, newest first read, then
        // those before the oldest read.
        function readPast() {
            pastRead = true;
            send({action: "assistant_talk_open", assistant: assistant.key, past: 1, before_id: past.length ? past[0].id : 0}).done(function (answer) {
                var got = (answer && answer.status === "success" && answer.data) ? answer.data : null;

                if (got) {
                    past = merge(got.lines || [], past);
                    pastEarlier = !!got.earlier;
                    draw(true);
                }
            });
        }

        function draw(keepPlace) {
            var fromFoot = talkBox.scrollHeight - talkBox.scrollTop;
            log.textContent = "";

            if (earlier) {
                var more = el("button", "pg-button pg-button-quiet pg-button-sm pg-assistant-earlier", words.earlier);
                more.type = "button";
                more.addEventListener("click", showEarlier);
                log.appendChild(more);
            }

            if (!lines.length && !running && !failed) {
                var empty = el("div", "pg-assistant-empty");
                empty.appendChild(picture(assistant, "pg-assistant-face pg-assistant-face-lg"));
                empty.appendChild(el("p", "pg-title-status", words.empty));
                empty.appendChild(el("p", "pg-text-2", words.empty_line));
                log.appendChild(empty);
            }

            var day = "";
            var place = "";
            var marked = false;

            rows(lines, here).forEach(function (item) {
                // The line that marks a New conversation is drawn as its
                // row, with the conversations before it folded above.
                if (previous && !item.fold && (item.id === previous.mark_id)) {
                    marked = true;
                    previousRows();
                    noteRows(item.id);
                    return;
                }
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
                log.appendChild(line(item));
                noteRows(item.id);
            });

            if (previous && !marked && !earlier) {
                previousRows();
            }
            noteRows(-1);

            if (running) {
                var steps = cards ? cards.steps(work, words, false) : null;
                if (steps) {
                    log.appendChild(steps);
                }
                var wait = el("p", "pg-text-meta pg-assistant-wait");
                var late = askedAt && (Date.now() - askedAt > LATE);
                if (!late) {
                    var spin = el("span", "spinner-border spinner-border-sm");
                    spin.setAttribute("aria-hidden", "true");
                    wait.appendChild(spin);
                }
                wait.appendChild(el("span", "", late ? words.late : words.working));
                log.appendChild(wait);
            }

            if (failed) {
                var trouble = el("div", "pg-assistant-failed");
                trouble.setAttribute("role", "alert");
                trouble.appendChild(el("p", "pg-text-2", failedSay || words.failed));
                var again = el("button", "pg-button pg-button-quiet pg-button-sm", words.again);
                again.type = "button";
                again.addEventListener("click", function () {
                    var text = failedText;
                    failed = false;
                    failedText = "";
                    ask(text);
                });
                trouble.appendChild(again);
                log.appendChild(trouble);
            }

            // The newest line stays in sight; earlier lines put above keep
            // the one that was in sight where it was.
            talkBox.scrollTop = keepPlace ? (talkBox.scrollHeight - fromFoot) : talkBox.scrollHeight;
            drawBox();
        }

        // The writing box: the field, then "+", the assistant's picture and
        // name and the round Send, which is Stop while a request runs.
        var form = el("form", "pg-assistant-box");
        var label = el("label", "visually-hidden", words.field);
        var field = el("textarea", "pg-assistant-field");
        field.id = (opts.id || "pg_assistant") + "_field";
        label.htmlFor = field.id;
        field.rows = 2;
        field.placeholder = words.field;
        field.maxLength = data.max || 4000;
        var row = el("div", "pg-assistant-box-row");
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
        // The assistant's picture and name; with two, the picker.
        var who = cards ? cards.picker(data.assistants || [assistant], assistant, words, picture, opts.onPick || function () {}) : el("span", "pg-assistant-who", assistant.name);
        var ring = el("span", "pg-assistant-ring-slot");
        var go = el("button", "pg-assistant-send no-popover");
        go.type = "submit";
        row.appendChild(who);
        row.appendChild(ring);
        row.appendChild(go);
        form.appendChild(chip);
        form.appendChild(label);
        form.appendChild(field);
        form.appendChild(row);
        form.appendChild(picker);
        var hint = el("p", "pg-text-meta pg-assistant-hint");
        hint.appendChild(icon("bi-lock"));
        hint.appendChild(el("span", "", words.hint));
        foot.textContent = "";
        foot.appendChild(form);
        foot.appendChild(hint);
        foot.hidden = false;

        if (window.pgAssistantContext) {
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
                run: command
            });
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
            send(screenRequest({action: "assistant_talk_command", assistant: assistant.key, line: text})).done(function (answer) {
                var got = (answer && answer.status === "success" && answer.data) ? answer.data : null;

                if (!got) {
                    context.problem((answer && answer.message) || words.failed);
                    return;
                }

                field.value = "";
                context.set(got.context);

                if (got.command === "clear") {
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

        // After New conversation: the talk read again, its mark row and
        // the fold above it the server's; a request that ran was stopped.
        function reopen() {
            send({action: "assistant_talk_open", assistant: assistant.key}).done(function (answer) {
                var got = (answer && answer.status === "success" && answer.data) ? answer.data : null;

                if (!got) {
                    return;
                }

                lines = got.lines || [];
                earlier = !!got.earlier;
                running = !!got.running;
                previous = got.previous || null;
                past = [];
                pastRead = false;
                pastOpen = false;
                notes = [];
                if (context) {
                    context.set(got.context);
                }
                draw(false);
                later();
            });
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

        picker.addEventListener("change", function () {
            var file = (picker.files && picker.files[0]) ? picker.files[0] : null;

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
            field.focus();
        });

        function drawBox() {
            var stop = running;
            go.textContent = "";
            go.appendChild(icon(stop ? "bi-stop-fill" : "bi-arrow-up"));
            go.classList.toggle("is-stop", stop);
            go.setAttribute("aria-label", stop ? words.stop : words.send);
            go.title = stop ? words.stop : words.send;
        }

        function later() {
            if (timer) {
                window.clearTimeout(timer);
            }
            timer = 0;

            if (live && running) {
                timer = window.setTimeout(read, (askedAt && (Date.now() - askedAt > LATE)) ? EVERY_LATE : EVERY);
            }
        }

        function newest() {
            return lines.length ? lines[lines.length - 1].id : 0;
        }

        // The lines after the newest drawn; an answer is said once.
        function read() {
            timer = 0;

            // A holder taken off the page (the Workspace moved to another
            // view) asks nothing more.
            if (!live || !holder.isConnected) {
                return;
            }

            // Pinegrap AI goes on a step at a time, carried on by a screen
            // that waits for it.
            if (assistant.key === "ai") {
                send({action: "ws_ai_kick"});
            }

            send(screenRequest({action: "assistant_talk_sync", assistant: assistant.key, after_id: newest()})).done(function (answer) {
                var got = (answer && answer.status === "success" && answer.data) ? answer.data : null;

                if (!got) {
                    return;
                }

                var fresh = (got.lines || []).filter(function (item) {
                    return !item.mine && (item.id > newest());
                });

                lines = merge(lines, got.lines || []);
                running = !!got.running;
                work = got.work || [];
                if (context && got.context) {
                    context.set(got.context);
                }

                if (fresh.length) {
                    say.textContent = fresh[fresh.length - 1].html.replace(/<[^>]*>/g, " ").replace(/\s+/g, " ").trim();
                }
                draw(false);
            }).always(later);
        }

        function showEarlier() {
            send({action: "assistant_talk_open", assistant: assistant.key, before_id: lines.length ? lines[0].id : 0}).done(function (answer) {
                var got = (answer && answer.status === "success" && answer.data) ? answer.data : null;

                if (got) {
                    lines = merge(got.lines || [], lines);
                    earlier = !!got.earlier;
                    draw(true);
                }
            });
        }

        // continues: the answered request "Go on" takes up.
        function ask(text, continues) {
            var file = continues ? null : staged;
            var request = {action: file ? "assistant_talk_attach" : "assistant_talk_send", assistant: assistant.key, body: text, place_screen: screen};

            if (continues) {
                request.continues = continues;
            }

            // A file of the file manager goes by its id; the server posts
            // the copy.
            if (file && file.library) {
                request.file_id = file.library;
            }

            // A holder with no screen behind it names its own place (the
            // Workspace's talk: "workspace").
            if (opts.place) {
                request.place = opts.place;
            }

            // The record the about line names goes as the line's place; a
            // list's or report's line, the server's words, after the text.
            if (aboutOn && about.view && viewLine) {
                request.body = text + " (" + viewLine + ")";
            } else if (aboutOn && about.kind) {
                request.place_kind = about.kind;
                request.place_id = about.id;
            }

            running = true;
            askedAt = Date.now();
            go.disabled = true;
            plus.disabled = true;
            draw(false);

            ((file && !file.library) ? sendFile(request, file) : send(request)).done(function (answer) {
                var sent = (answer && answer.status === "success" && answer.data) ? answer.data : null;

                if (!sent || !sent.message_id) {
                    running = false;
                    failed = true;
                    failedText = text;
                    failedSay = (answer && answer.message) || "";
                    draw(false);
                    return;
                }

                // "Go on" leaves what the field holds.
                if (!continues) {
                    field.value = "";
                }
                if (file && (staged === file)) {
                    staged = null;
                    drawFile("");
                }
                if (sent.claude) {
                    send({action: "ws_claude_kick"});
                }
                read();
            }).fail(function () {
                running = false;
                failed = true;
                failedText = text;
                failedSay = "";
                draw(false);
            }).always(function () {
                go.disabled = false;
                plus.disabled = false;
            });
        }

        form.addEventListener("submit", function (event) {
            event.preventDefault();

            if (running) {
                send({action: "assistant_talk_stop", assistant: assistant.key}).always(read);
                return;
            }

            var text = field.value.trim();

            // A command runs here and is never sent; a file stays picked.
            if (context && context.command(text)) {
                command(text);
                return;
            }

            if (text || staged) {
                failed = false;
                failedText = "";
                ask(text);
            }
        });

        // Enter sends; Shift+Enter starts a new line.
        field.addEventListener("keydown", function (event) {
            // The command list's keys first.
            if (context && context.key(event)) {
                return;
            }
            if ((event.key === "Enter") && !event.shiftKey && !event.isComposing) {
                event.preventDefault();
                // A command runs while a request runs too (/clear stops it).
                if (context && context.command(field.value.trim())) {
                    command(field.value.trim());
                } else if (!running) {
                    form.requestSubmit ? form.requestSubmit() : form.dispatchEvent(new Event("submit", {cancelable: true}));
                }
            }
        });

        drawAbout();
        draw(false);
        later();

        return {
            focus: function () {
                field.focus();
            },
            pause: function () {
                live = false;
                if (timer) {
                    window.clearTimeout(timer);
                    timer = 0;
                }
            },
            resume: function () {
                live = true;
                if (running) {
                    read();
                }
            }
        };
    }

    window.pgAssistantTalk = {mount: mount, send: send, rows: rows};
})();
