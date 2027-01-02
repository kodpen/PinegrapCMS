/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the talk with an assistant draws under an answer besides its words,
 * and the assistant picker (window.pgAssistantCards, used by
 * pg_assistant_talk.js in the same bundle):
 *
 * - steps(): the work list of the request: one row a step, a check on a
 *   done one and an x on a refused one; a piece drawn in the background a
 *   spinner while it is drawn ("The server is drawing · 124 / 300 frames")
 *   or an hourglass while it waits for a tab, and a quiet note under it. While the request runs the rows
 *   stand open above the "Working…" line; under an answer they fold into
 *   one row "3 steps" that opens them.
 * - card(): what the answer proposes (the answer's line.cards), in the
 *   frame every asking card has (pgAssistantAsk, pg_assistant_ask.js), its
 *   kind in data.ask: a change and a setting (ws_talk_change_card()), a page
 *   design (pg_design_ai_talk_card()), a drafted flow, a task
 *   (ws_talk_task_card()). Its rows are at most six and "2 more" (a new
 *   task's: every row, folded past the sixth, its steps a list of their
 *   own). The yes is "Apply", "Open as a flow" or "Open the task"; the quiet
 *   ones "Compare" (the before and after in a dialog) and "Open in the
 *   Studio"; the no "Dismiss". They call the api.php action
 *   assistant_talk_decide, which decides through the Workspace card's own
 *   actions; the decided line has "Undo" where the change can be undone, or
 *   the link of the flow or the task it was opened as. A card of pictures
 *   for many products holds every row, folded past the first six ("Show all
 *   12"), each with a button that takes its product out. The Apply of a
 *   card with a warning asks once more with that sentence, a bulk change's
 *   naming how many records it reaches; once applied a bulk change's
 *   card asks for the next slice while it is drawn ("Being applied… 40 of
 *   120 done"). An MCP call's card names the account it runs with, or what
 *   is missing before it can run. On the Flows screen an opened flow is
 *   shown on the canvas there, without a reload (PGWsFlow.drafts).
 *   A card with no data.ask asks nothing (a drafted post, ws_ai_posts_card()).
 * - leave(): above the first proposal of a job of several steps, the card
 *   that asks "May the assistant apply this job's steps without asking?"
 *   with "For this job", "This time" and "No"; once given, its line has
 *   "Take it back". A card the leave does not reach (it cannot be undone, or
 *   it sends something out of the site) says so under its sentence.
 * - goOn(): "Go on" under an answer that says more steps follow; its line
 *   carries on the same job.
 * - bulk row: under the last card of an answer with two or more cards
 *   still waiting with a button (the answer's line.bulk, ws_talk_bulk()),
 *   a card with "Apply all (9)" (asked first) and "Dismiss all": one request for the answer; then each card is drawn as it
 *   stands after and one sentence says how it went. A card decided in the
 *   Workspace is neither counted nor touched.
 * - pictures(): a picture the assistant drew in the talk (the answer's
 *   line.pictures, built by ws_talk_picture_card()): the picture, its name
 *   and size, then "Edit in Artifact Canvas" (filled) and "Send to
 *   channel" (quiet), which open the File Manager on the file, and "Draw
 *   again" (ghost, at the right), which puts its words in the writing box.
 * - results(): a video drawn in the background (line.videos, built by
 *   ws_talk_video_card()): its first frame, name, length and size, then
 *   "Open" (filled, the canvas it was made of in the Artifact Canvas),
 *   "Send to channel" (quiet) and "Draw again" (ghost); a document the
 *   assistant wrote (line.documents, ws_talk_document_card()): its title
 *   and first lines, then "Save as note" (filled), "Send to channel"
 *   (quiet), "Save as a draft post" (quiet: one home of the reader's posts,
 *   or a menu of them; data.post, ws_ai_posts_document_offer()) and "Open"
 *   (ghost, reads it in a window). Save, Send and the post open a window
 *   whose last button writes it (ws_note_save, ws_note_channel_write,
 *   ws_talk_post_draft); nothing is written before. A voice message
 *   the person asked for (line.voices, ws_voice_talk_cards()): its player,
 *   what it says and "Download". A video's card
 *   also has "Download" (the file as drawn), a document's "Download as
 *   PDF" (written by the server).
 * - design(): a canvas the assistant drew in the talk (line.designs,
 *   ws_talk_design_card()): the first scene's picture, the name, the
 *   board's size and its pages, then "Open" (filled, the Artifact
 *   Canvas), "Download" (quiet, a menu of the rows the server lists:
 *   picture, PDF, presentation, video) and "Send to channel" (ghost). A
 *   row's file is drawn by this tab (pgAssistantPieces.download()); the
 *   card's status line counts the pages or frames, or says it failed.
 * - livePage(): a live page of the talk (line.pages, ws_talk_page_cards()):
 *   its name and "Open page", which runs it in the card in the guarded
 *   frame (live_page.php) until it is closed.
 * - made(): what an answer in a channel made: the same picture, video and
 *   document cards with the buttons this reader may press, "Draw again" for
 *   the person who asked (action assistant_channel_again). On a task what a
 *   run made, its canvases too; the holder is told when a piece is done and
 *   when a new run started (hooks.done(), hooks.again()).
 * - links(): the records and reports the answer names, as small quiet
 *   buttons that open them in the same tab.
 * - picker(): the assistant's picture and name in the writing box; with two
 *   assistants a caret, and a list (a listbox) that opens upward: each one's
 *   picture, name and the time of its talk's newest line (or the line it
 *   came with), a check on the chosen one; one that is off stands in the
 *   list and is never chosen.
 *
 * The words come translated from the server (pg_assistant_panel_words()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function () {
    "use strict";

    // The panel's talk and the Studio's Assistant tab both bring it.
    if (window.pgAssistantCards) {
        return;
    }

    var seq = 0;
    // The frame every card that asks for a yes is drawn in.
    var ask = window.pgAssistantAsk;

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

    function button(className, text, iconName) {
        var node = el("button", "pg-button pg-button-sm " + className);
        node.type = "button";
        if (iconName) {
            node.appendChild(icon(iconName));
        }
        node.appendChild(document.createTextNode(text));

        return node;
    }

    function count(words, one, many, n) {
        return (n === 1) ? words[one] : String(words[many] || "").replace("{n}", n);
    }

    // The rows of a work list.
    function stepRows(rows) {
        var list = el("ul", "pg-assistant-steps");

        rows.forEach(function (row) {
            var item = el("li", row.ok ? "" : "is-refused");
            // A piece drawn in the background: a spinner while it is drawn,
            // an hourglass while it waits for a tab.
            if (row.run) {
                var spin = el("span", "spinner-border spinner-border-sm");
                spin.setAttribute("aria-hidden", "true");
                item.appendChild(spin);
            } else {
                item.appendChild(icon(row.wait ? "bi-hourglass-split" : (row.warn ? "bi-exclamation-triangle" : (row.ok ? "bi-check2" : "bi-x-lg"))));
            }
            item.appendChild(el("span", "", row.text));
            list.appendChild(item);
            if (row.note) {
                list.appendChild(el("li", "pg-text-meta pg-assistant-steps-note", row.note));
            }
        });

        return list;
    }

    // A request's work list: open while it runs, folded under its answer.
    function steps(rows, words, folded) {
        if (!rows || !rows.length) {
            return null;
        }
        if (!folded) {
            return stepRows(rows);
        }

        var box = el("div", "pg-assistant-work");
        var toggle = el("button", "pg-text-meta pg-assistant-work-fold");
        var list = stepRows(rows);
        var chevron = icon("bi-chevron-down");

        seq += 1;
        list.id = "pg_assistant_steps_" + seq;
        list.hidden = true;
        toggle.type = "button";
        toggle.setAttribute("aria-expanded", "false");
        toggle.setAttribute("aria-controls", list.id);
        toggle.appendChild(icon("bi-list-check"));
        toggle.appendChild(el("span", "", count(words, "steps_one", "steps", rows.length)));
        toggle.appendChild(chevron);
        toggle.addEventListener("click", function () {
            list.hidden = !list.hidden;
            toggle.setAttribute("aria-expanded", list.hidden ? "false" : "true");
            chevron.className = "bi " + (list.hidden ? "bi-chevron-down" : "bi-chevron-up");
        });
        box.appendChild(toggle);
        box.appendChild(list);

        return box;
    }

    // The before and after of a change, in a dialog built once.
    var compareDialog = null;

    // A list of rows as a table: head, rows (text cells, the first one the
    // row's name) and an empty cell's words; keep, the columns whose cells
    // stay on one line (a product code, a price).
    function table(head, rows, words, keep) {
        var node = el("table", "table pg-assistant-compare");
        var line = el("tr", "");
        head.forEach(function (text) {
            var cell = el("th", "", text);
            cell.scope = "col";
            line.appendChild(cell);
        });
        var thead = el("thead", "");
        thead.appendChild(line);
        node.appendChild(thead);
        var body = el("tbody", "");
        rows.forEach(function (row) {
            var tr = el("tr", "");
            row.forEach(function (text, index) {
                var cell = el(index ? "td" : "th", (index && !text) ? "pg-text-meta" : "", text || (index ? words.nothing : ""));
                if (!index) {
                    cell.scope = "row";
                }
                if (keep && keep.indexOf(index) !== -1) {
                    cell.classList.add("text-nowrap");
                }
                tr.appendChild(cell);
            });
            body.appendChild(tr);
        });
        node.appendChild(body);

        return node;
    }

    // One side of a compared value: its words, those that differ marked
    // (ws_change_compare_rows()). Text alone, markup in it is read, not drawn.
    function side(parts, words, said) {
        var cell = el("td", parts.length ? "" : "pg-text-meta", parts.length ? "" : (said || words.nothing));
        parts.forEach(function (part) {
            cell.appendChild((part.kind === "same") ? document.createTextNode(part.text) : el(part.kind, "", part.text));
        });

        return cell;
    }

    // The compared fields of a change; a new record has one column of values.
    function compared(answer, words) {
        var node = table(answer.create ? [words.field_name, words.field_value] : [words.field_name, words.before, words.after], [], words);
        node.classList.add("is-marked");
        (answer.rows || []).forEach(function (row) {
            var line = el("tr", "");
            var name = el("th", "", row.label);
            name.scope = "row";
            line.appendChild(name);
            if (!answer.create) {
                line.appendChild(side(row.from, words));
            }
            line.appendChild(side(row.to, words));
            node.tBodies[0].appendChild(line);
        });

        return node;
    }

    // A record of a change of many: its name over every field it changes, the
    // field's name in each cell where there are several.
    function recordLines(row, answer, words) {
        var parts = row.parts.length ? row.parts : [null];

        return parts.map(function (part, index) {
            var line = el("tr", "");
            if (!index) {
                var name = el("th", "", row.label);
                name.scope = "row";
                name.rowSpan = parts.length;
                if (row.over) {
                    name.appendChild(el("span", "ws-bulk-mark is-over", row.over));
                }
                if (row.note) {
                    name.appendChild(el("span", "ws-bulk-mark", row.note));
                }
                line.appendChild(name);
            }
            if (answer.gone) {
                return line;
            }
            (answer.create ? ["to"] : ["from", "to"]).forEach(function (key) {
                var cell = part ? side(part[key], words, row.said[key]) : el("td", "");
                if (part && part.name) {
                    cell.insertBefore(el("span", "ws-bulk-mark", part.name), cell.firstChild);
                }
                line.appendChild(cell);
            });

            return line;
        });
    }

    // Every record of a change of many, a part at a time: the next one is
    // asked for as the end of the list comes into view, or with the button.
    function records(box, data, words) {
        var body = null;
        var keys = null;
        var done = 0;
        var busy = false;
        var foot = el("div", "pg-assistant-compare-foot");
        var said = el("p", "pg-text-meta", words.working);
        var next = button("pg-button-quiet", words.list_next, "bi-chevron-down");
        said.setAttribute("role", "status");
        next.hidden = true;
        foot.appendChild(said);
        foot.appendChild(next);
        box.parentNode.appendChild(foot);

        function load() {
            if (busy || !foot.isConnected) {
                return;
            }
            busy = true;
            next.disabled = true;
            var asks = {action: "ws_change_compare", change_id: data.id};
            if (keys) {
                asks.keys = keys.slice(done, done + 50).join(",");
            }
            post(asks).then(function (answer) {
                if (!foot.isConnected) {
                    return;
                }
                if (!keys) {
                    keys = answer.keys || [];
                    var node = table(answer.gone ? [words.record] : (answer.create ? [words.record, words.field_value] : [words.record, words.before, words.after]), [], words);
                    node.classList.add("is-marked");
                    body = node.tBodies[0];
                    box.appendChild(node);
                    if (answer.note) {
                        foot.appendChild(el("p", "pg-text-meta", answer.note));
                    }
                }
                (answer.rows || []).forEach(function (row) {
                    recordLines(row, answer, words).forEach(function (line) {
                        body.appendChild(line);
                    });
                });
                // One that left the list meanwhile answers nothing: passed by.
                done += answer.read || Math.min(50, keys.length - done);
                said.textContent = String(words.list_read || "").replace("{shown}", done).replace("{n}", keys.length);
                over();
            }, function (message) {
                said.textContent = message || words.failed;
                over(true);
            });
        }

        function over(failed) {
            var held = (document.activeElement === next);
            busy = false;
            next.disabled = false;
            next.hidden = !failed && !!keys && (done >= keys.length);
            if (held) {
                (next.hidden ? foot : next).focus();
            }
            if (watch) {
                watch.unobserve(next);
                if (!failed && !next.hidden) {
                    watch.observe(next);
                }
            }
        }

        var watch = window.IntersectionObserver ? new window.IntersectionObserver(function (seen) {
            if (seen.some(function (one) { return one.isIntersecting; })) {
                load();
            }
        }, {rootMargin: "200px"}) : null;
        foot.tabIndex = -1;
        next.addEventListener("click", load);
        load();
    }

    var keptChoices = {};

    // What a person set beside "Apply" (ws_change_choices_html()) is set
    // again when its card is drawn again: the server's HTML is always off.
    // Kept by the change's id and the choice's key until the page is left,
    // and the same on every card of that change. A tick a step needs is an
    // answer to its sentence, so beside other words it is asked again.
    // Called on the holder, right after the HTML is put into it.
    function keepChoices(holder) {
        Array.prototype.forEach.call(holder.querySelectorAll("[data-ws-choice]"), function (box) {
            var name = box.getAttribute("aria-describedby");
            if (keptChoices[name]) {
                setChoice(box, keptChoices[name]);
            }
            box.addEventListener("change", function () {
                keptChoices[name] = box.checked ? choiceWords(box) : "";
                Array.prototype.forEach.call(document.querySelectorAll("[data-ws-choice]"), function (other) {
                    if ((other !== box) && (other.getAttribute("aria-describedby") === name)) {
                        setChoice(other, keptChoices[name]);
                    }
                });
            });
        });
    }

    function setChoice(box, words) {
        box.checked = !!words && (!box.required || (words === choiceWords(box)));
        // The sentence beside it is worded by the box's own handler.
        if (box.onchange) {
            box.onchange();
        }
    }

    function choiceWords(box) {
        var said = box.closest(".ws-change-choice").firstElementChild;
        return said.getAttribute("data-off") + "\n" + said.getAttribute("data-on");
    }

    // End of the kept choices.

    // A change's fields before and after, or every row of a card that holds
    // a list (data.table: a variant set, a new record's lines; data.list: a
    // change of many records, whose list is asked for).
    // The card holds its values cut: the whole ones are asked for here, but
    // for a card that carries them (data.whole).
    function compare(data, words) {
        if (!window.pgUI) {
            return;
        }
        if (!compareDialog) {
            compareDialog = pgUI.dialog.build({
                id: "pg_assistant_compare",
                title: words.compare_title,
                size: "lg",
                footer: false,
                closeLabel: words.close
            });
            document.body.appendChild(compareDialog.root);
        }

        var list = data.table;

        compareDialog.title.textContent = (list || data.list) ? words.rows_title : words.compare_title;
        compareDialog.body.textContent = "";
        if (data.name) {
            compareDialog.body.appendChild(el("p", "pg-text-2", data.name));
        }
        // A variant set's columns are its attributes: a wide one scrolls in
        // its own box, never the window.
        var box = el("div", "table-responsive");
        compareDialog.body.appendChild(box);
        if (data.list) {
            if (data.reach) {
                compareDialog.body.insertBefore(el("p", "", data.reach), box);
            }
            records(box, data, words);
        } else if (list) {
            box.appendChild(table(list.head, list.rows, words, list.keep));
        } else if (data.whole) {
            box.appendChild(compared(data.whole, words));
        } else {
            box.appendChild(el("p", "pg-text-meta", words.working));
            post({action: "ws_change_compare", change_id: data.id}).then(function (answer) {
                box.textContent = "";
                box.appendChild(compared(answer, words));
                // A long text opens at what changed in it.
                var first = box.querySelector("del, ins");
                if (first) {
                    first.scrollIntoView({block: "nearest"});
                }
            }, function (message) {
                // Not read: what the card says stands in its place.
                box.textContent = "";
                box.appendChild(el("p", "pg-text-meta", message || words.failed));
                box.appendChild(table([words.field_name, words.before, words.after], (data.compare || []).map(function (row) {
                    return [row.label, row.from, row.to];
                }), words));
            });
        }
        if (list && list.note) {
            compareDialog.body.appendChild(el("p", "pg-text-meta", list.note));
        }
        pgUI.dialog.show(compareDialog.root);
    }

    // The cards whose folded rows the reader opened, by id.
    var unfolded = {};

    // The old and the new file of a record's upload field or a page's share
    // picture, side by side with their names (changePictures() in
    // workspace.js draws them in a channel).
    function fileChange(files) {
        var box = el("div", "ws-change-pictures");
        [["from", "ws-change-from"], ["to", "ws-change-to"]].forEach(function (side) {
            var file = files[side[0]];
            if (!file) {
                return;
            }
            if (box.firstChild) {
                box.appendChild(icon("bi-arrow-right"));
            }
            var figure = el("figure", "ws-change-picture");
            if (file.url) {
                var picture = el("img", "");
                picture.alt = "";
                picture.addEventListener("error", function () { picture.remove(); });
                picture.src = file.url;
                figure.appendChild(picture);
            }
            figure.appendChild(el("figcaption", side[1], file.name));
            box.appendChild(figure);
        });
        return box;
    }

    // A task's steps under their row: a box each, ticked where the change
    // ticks it, those past the sixth folded; they stay open once opened.
    function taskSteps(row, words, key) {
        var box = el("div", "pg-assistant-card-steps");
        var list = el("ul", "ws-change-steps");
        var folded = [];

        row.steps.forEach(function (step, index) {
            var item = el("li", "");
            item.appendChild(icon(step.done ? "bi-check-square" : "bi-square"));
            item.appendChild(el("span", "", step.text));
            if (index >= 6) {
                folded.push(item);
            }
            list.appendChild(item);
        });
        box.appendChild(list);

        if (folded.length) {
            var more = el("button", "pg-assistant-card-undo pg-assistant-card-fold");
            more.type = "button";
            var tell = function () {
                folded.forEach(function (item) {
                    item.hidden = !unfolded[key];
                });
                more.textContent = unfolded[key] ? words.rows_fewer : String(words.rows_all || "").replace("{n}", row.steps.length);
                more.setAttribute("aria-expanded", unfolded[key] ? "true" : "false");
            };
            more.addEventListener("click", function () {
                unfolded[key] = !unfolded[key];
                tell();
            });
            tell();
            box.appendChild(more);
        }

        return box;
    }

    // The presses on their way, by what they decide ("card:12", "all:480",
    // "leave:7"). The talk may be drawn again before one is answered, so its
    // answer goes to what stands on the page then, not to the pressed node.
    var presses = {};

    // A press begins (run() sends it): what stands for the same decision
    // beside the pressed node waits for the answer too.
    function begin(key, run, node) {
        var held = document.activeElement;
        var way = run();
        var over = function () {
            if (presses[key] === way) {
                delete presses[key];
            }
        };

        presses[key] = way;
        // The pressed button, which waits disabled and loses the focus.
        way.pressed = (held && node.contains(held)) ? held : null;
        way.then(over, over);
        Array.prototype.forEach.call(document.querySelectorAll('[data-press="' + key + '"]'), function (one) {
            if (one !== node && one.pgFollow) {
                one.pgFollow(way);
            }
        });

        return way;
    }

    // A node just drawn stands for a decision: follow(press) takes the
    // answer of a press under way and of the ones to come.
    function stands(key, node, follow) {
        node.setAttribute("data-press", key);
        node.pgFollow = follow;
        if (presses[key]) {
            follow(presses[key]);
        }
    }

    // What the write of an applied change had to say, by the change: a card
    // drawn again without it keeps it while the page is open. An undone card
    // says what undoing it did alone.
    var heard = {};

    function hear(data) {
        if (!data || data.status !== "applied") {
            return (data && data.status === "undone" && data.said) || null;
        }

        if (data.said) {
            heard[data.id] = data.said;
        }

        return heard[data.id] || null;
    }

    // Whether the focus is nowhere: the button that held it was drawn over.
    function focusLost() {
        return !document.activeElement || (document.activeElement === document.body);
    }

    // Why a press did nothing. The sentence takes room in the card: what it
    // pushes under the writing box, the buttons too, comes back in sight, and
    // the button pressed has the focus again, to be pressed once more.
    function refused(trouble, sentence, buttons, pressed) {
        trouble.textContent = sentence;
        trouble.hidden = false;
        [trouble].concat(buttons).forEach(function (one) {
            one.scrollIntoView({block: "nearest"});
        });
        if (pressed && pressed.isConnected && focusLost()) {
            pressed.focus();
        }
    }

    // A proposal's card. decide(id, decision) answers with the card as it
    // stands after, or rejects with the server's sentence.
    // mend(request) asks for what was found on an applied card to be mended.
    function card(data, words, decide, mend) {
        var pending = (data.status === "pending");
        var facts = [];
        var notes = [];
        var what = el("span", "");
        var kind = data.action ? data.action + " · " + data.kind : data.kind;
        // How a decided card's line names it.
        var called = data.name;
        what.appendChild(document.createTextNode(kind + ((data.name || data.record_html) ? ": " : "")));
        if (data.name) {
            what.appendChild(el("strong", "", data.name));
        } else if (data.record_html) {
            var tag = el("span", "");
            // The server's markup of the record's tag (ws_render_inline()).
            tag.innerHTML = data.record_html;
            called = tag.textContent;
            what.appendChild(tag);
        }

        // A card of pictures for many products holds every row; the ones
        // past the first few are folded, and stay open once opened.
        var folded = [];
        var takes = [];

        // How many of its records write over a filled field.
        if (data.reach) {
            facts.push(el("div", "pg-assistant-card-row", data.reach));
        }

        data.rows.forEach(function (row, index) {
            var line = el("div", "pg-assistant-card-row");
            var drawn = line;
            // The words about a picture stand beside it.
            if (row.picture) {
                line.className += " ws-change-beside";
                if (row.picture.url) {
                    var small = el("img", "");
                    small.alt = "";
                    small.addEventListener("error", function () { small.remove(); });
                    small.src = row.picture.url;
                    line.appendChild(small);
                }
                line = line.appendChild(el("div", ""));
            }
            if (row.label) {
                line.appendChild(el("span", "pg-assistant-card-label", row.label + ": "));
            }
            if (row.from && row.to && !row.pictures) {
                line.appendChild(el("s", "pg-text-meta", row.from));
                line.appendChild(document.createTextNode(" → "));
            }
            if (row.steps) {
                line.appendChild(taskSteps(row, words, data.id + ":" + index));
            } else if (row.pictures) {
                line.appendChild(fileChange(row.pictures));
            } else if (row.html) {
                var value = el("span", "");
                // A list of records, as tags (ws_render_inline()).
                value.innerHTML = row.html;
                line.appendChild(value);
            } else if (row.state !== "refused") {
                line.appendChild(document.createTextNode(row.to || row.from));
            }
            if (row.about) {
                line.appendChild(el("div", "pg-text-meta", row.about));
            }
            line = drawn;
            if (row.over) {
                line.appendChild(el("span", "ws-bulk-mark is-over", row.over));
            }
            // What a row of a card of work came to (bulk_work.php).
            if (row.mark) {
                line.appendChild(el("span", "ws-bulk-mark is-" + row.state, row.mark + (row.why ? ": " + row.why : "")));
            }
            if (pending && data.take_out && row.row && !row.state) {
                var held = el("div", "pg-assistant-card-take");
                held.appendChild(line);
                (data.each ? ["apply_row", "take_out"] : ["take_out"]).forEach(function (what) {
                    var one = el("button", "pg-icon-button pg-icon-button-sm");
                    one.type = "button";
                    one.title = String(words[what] || "").replace("{name}", function () { return row.label; });
                    one.setAttribute("aria-label", one.title);
                    one.appendChild(icon(what === "take_out" ? "bi-x-lg" : "bi-check2"));
                    one.addEventListener("click", function () {
                        // A step that is not undone asks with its own sentence.
                        var go = (what === "apply_row" && row.asks) ? askQuestion(row.asks, words, "", true) : null;

                        if (!go) {
                            act(what + ":" + row.row, takes, takes.indexOf(one));
                            return;
                        }
                        go.then(function (yes) {
                            if (yes) {
                                act(what + ":" + row.row, takes, takes.indexOf(one));
                            }
                        });
                    });
                    takes.push(one);
                    held.appendChild(one);
                });
                line = held;
            }
            if (data.fold && index >= data.fold) {
                line.hidden = !unfolded[data.id];
                folded.push(line);
            }
            facts.push(line);
        });

        if (folded.length) {
            var fold = el("button", "pg-assistant-card-undo pg-assistant-card-fold");
            fold.type = "button";
            var tellFold = function () {
                fold.textContent = unfolded[data.id] ? words.rows_fewer : String(words.rows_all || "").replace("{n}", data.rows.length);
                fold.setAttribute("aria-expanded", unfolded[data.id] ? "true" : "false");
            };
            fold.addEventListener("click", function () {
                unfolded[data.id] = !unfolded[data.id];
                folded.forEach(function (line) {
                    line.hidden = !unfolded[data.id];
                });
                tellFold();
            });
            tellFold();
            facts.push(fold);
        }

        if (data.more) {
            facts.push(el("div", "pg-text-meta pg-assistant-card-row", count(words, "more_one", "more", data.more)));
        }
        // A quiet line under the rows. What a bulk change came to stands
        // under its folded line.
        if (data.note && data.note !== data.does) {
            ((!pending && data.outcome) ? notes : facts).push(el("p", "pg-text-meta pg-assistant-card-row", data.note));
        }
        if (data.warning && pending && data.warning !== data.does) {
            notes.push(el("p", "pg-text-meta pg-assistant-card-warning", data.warning));
        }
        // A product goes on sale without a picture: said, never asked.
        if (data.picture && pending) {
            var bare = el("p", "pg-text-meta pg-assistant-card-warning", data.picture.text);
            if (data.picture.url) {
                var way = el("a", "", data.picture.link);
                way.href = data.picture.url;
                bare.appendChild(document.createTextNode(" "));
                bare.appendChild(way);
            }
            notes.push(bare);
        }
        // A product switched off goes on being sold, an account keeps its
        // other ways in when its e-mail changes: said before Apply and after
        // it. Words and links in turn, the links to lists last.
        [data.off_sale, data.ways_in].forEach(function (said) {
            if (!said) {
                return;
            }

            var line = el("p", "pg-text-meta pg-assistant-card-warning");
            var lists = 0;
            said.pieces.forEach(function (piece) {
                if (piece.list) {
                    line.appendChild(document.createTextNode(lists ? " · " : " "));
                    lists += 1;
                }
                if (piece.url) {
                    var place = el("a", "", piece.text);
                    place.href = piece.url;
                    line.appendChild(place);
                } else {
                    line.appendChild(document.createTextNode(piece.text));
                }
            });
            // Set aside or undone, it is no longer so.
            ((pending || data.status === "applied") ? notes : facts).push(line);
        });
        // What the person sets as they press Apply, drawn and escaped by the
        // server; on an applied card, what was chosen (change_choices.php).
        var choices = null;
        if (data.choices_html && pending) {
            choices = el("div");
            choices.innerHTML = data.choices_html;
            keepChoices(choices);
            notes.push(choices);
        }
        (data.chosen || []).forEach(function (line) {
            notes.push(el("p", "pg-text-meta", line));
        });

        // A leave stands for the job, and this one is asked all the same.
        if (data.asks && pending) {
            notes.unshift(el("p", "pg-text-meta pg-assistant-card-asks", data.asks));
        }

        // What "Apply all" could not do to this card, which still waits.
        var trouble = ask.trouble(pending ? data.trouble : "");

        // place: the row a button took out, whose place the focus keeps.
        function act(decision, buttons, place) {
            // On the Flows screen a new flow is shown on the canvas there;
            // what the canvas holds unsaved is asked about first, and a no
            // makes no flow.
            var canvas = (decision === "open" && data.opens_here && window.PGWsFlow) ? window.PGWsFlow.drafts : null;
            canvas = (canvas && canvas.here()) ? canvas : null;

            follow(begin("card:" + data.id, function () {
                return canvas ? canvas.leave().then(function (go) {
                    return go ? decide(data.id, decision) : null;
                }) : decide(data.id, decision);
            }, node), buttons, {canvas: canvas, place: place});
        }

        // The answer of a press on this card, or on the one that stood here
        // before (own is null): what an answer does once is the pressed
        // card's.
        function follow(way, buttons, own) {
            buttons.forEach(function (one) {
                one.disabled = true;
            });
            trouble.hidden = true;

            way.then(function (after) {
                hear(after);
                if (!after) {
                    buttons.forEach(function (one) {
                        one.disabled = false;
                    });
                    if (own) {
                        buttons[0].focus();
                    }
                    return;
                }
                if (own && own.canvas && after.flow) {
                    if (node.parentNode) {
                        node.parentNode.replaceChild(card(after, words, decide, mend), node);
                    }
                    own.canvas.show(after.flow.id, after.flow.notes).catch(function () {
                        window.location.href = after.go;
                    });
                    return;
                }
                // A flow draft opened as a flow: its editor, unless what the
                // flow did not keep is to be read on the card first.
                if (own && after.go && !(after.left && after.left.length)) {
                    // The canvas there says of a new flow what the draft's card
                    // said.
                    try {
                        if (data.opens_here && after.flow) {
                            window.sessionStorage.setItem("pg_flow_drafted", JSON.stringify({flow: after.flow.id, notes: after.flow.notes}));
                        }
                    } catch (ignore) { /* a browser that keeps nothing: no strip */ }
                    window.location.href = after.go;
                    return;
                }
                if (!node.parentNode) {
                    return;
                }
                var fresh = card(after, words, decide, mend);
                node.parentNode.replaceChild(fresh, node);
                if (!own && !focusLost()) {
                    return;
                }
                var next = (!own || own.place === undefined) ? [] : Array.prototype.filter.call(fresh.querySelectorAll(".pg-assistant-card-take button"), function (one) {
                    return !one.parentNode.hidden;
                });
                var focus = next.length ? next[Math.min(own.place, next.length - 1)] : (fresh.querySelector(".pg-assistant-card-foot button") || fresh.querySelector("button") || fresh);
                if (focus === fresh) {
                    fresh.tabIndex = -1;
                }
                // Read out with what now holds the focus.
                if (hear(after)) {
                    focus.setAttribute("aria-describedby", "pg_assistant_told_" + after.id);
                }
                focus.focus();
            }, function (message) {
                buttons.forEach(function (one) {
                    one.disabled = false;
                });
                refused(trouble, message || words.failed, buttons, way.pressed);
            });
        }

        var buttons = [];
        var ways = [];
        var deciding = function () {
            return buttons.filter(function (one) {
                return one.rank !== "other" || one.decides;
            }).map(function (one) {
                return one.node;
            });
        };

        if (data.can_apply) {
            var applying = function (word) {
                var missing = choices ? choices.querySelector("[data-ws-choice]:invalid") : null;
                if (missing) {
                    missing.reportValidity();
                    return;
                }
                var set = Array.prototype.map.call(choices ? choices.querySelectorAll("[data-ws-choice]:checked, [data-ws-choice][type=email]") : [], function (box) {
                    return box.getAttribute("data-ws-choice") + (box.type === "email" ? "=" + encodeURIComponent(box.value) : "");
                });
                var apply = word + (set.length ? ":" + set.join(",") : "");
                // A card with a warning asks once more with that sentence and
                // what was chosen under it, a bulk change with its number.
                if (!data.confirm) {
                    act(apply, deciding());
                    return;
                }
                askQuestion([data.confirm].concat(chosenWords(choices)).join(" "), words, data.yes, data.confirm === data.warning).then(function (yes) {
                    if (yes) {
                        act(apply, deciding());
                    }
                });
            };
            buttons.push({rank: "yes", text: data.yes || words.apply, run: function () {
                applying("apply");
            }});
            // Applied, and not asked again; the line above the buttons says
            // what that means.
            if (data.for_good) {
                notes.push(el("p", "pg-text-meta", data.for_good.help));
                buttons.push({rank: "other", decides: true, text: data.for_good.text, run: function () {
                    applying("for_good");
                }});
            }
        }
        // A flow draft is opened as a new flow and a proposed task as a task:
        // neither is applied.
        if (data.can_open) {
            buttons.push({rank: "yes", text: data.open_flow, run: function () {
                act("open", deciding());
            }});
        }
        if ((data.compare && data.compare.length) || data.table || data.list) {
            buttons.push({rank: "other", text: words.compare, run: function () {
                compare(data, words);
            }});
        }
        // The Studio on the proposal: the server's address only.
        if (data.open_url) {
            buttons.push({rank: "other", text: data.open, href: data.open_url});
        }
        if (data.can_dismiss) {
            buttons.push({rank: "no", text: data.no || words.dismiss, run: function () {
                act("dismiss", deciding());
            }});
        }

        // The document it made, by its name to who may open it.
        if (data.made) {
            ways.push({text: data.made.text, href: data.made.url, quiet: !data.made.url});
        }
        if (data.can_undo) {
            var undo = {text: words.undo, run: function () {
                // A record with no Recycle Bin asks first.
                (data.undo_asks ? askQuestion(data.undo_asks, words, words.undo, true) : Promise.resolve(true)).then(function (yes) {
                    if (yes) {
                        act("undo", [undo.node]);
                    }
                });
            }};
            ways.push(undo);
        }
        // The flow a draft was opened as: the server's address only.
        if (data.flow_url) {
            ways.push({text: data.flow_link, href: data.flow_url});
        }
        // What the flow did not keep of a drafted scheduled action, said
        // once, right after it was opened.
        if (!pending && data.left && data.left.length) {
            var left = el("ul", "pg-text-meta pg-assistant-card-row");
            data.left.forEach(function (one) {
                left.appendChild(el("li", "", one));
            });
            notes.push(left);
        }

        var said = hear(data);
        if (said) {
            var told = el("ul", "pg-text-meta pg-assistant-card-row pg-assistant-card-told");
            told.id = "pg_assistant_told_" + data.id;
            said.forEach(function (one) {
                var line = told.appendChild(el("li", "", one.text));
                if (one.url) {
                    var link = el("a", "", one.label);
                    link.href = one.url;
                    line.appendChild(document.createTextNode(" "));
                    line.appendChild(link);
                }
            });
            notes.push(told);
        }

        if (data.found) {
            notes.push(found(data.found, words, mend));
        }

        var failed = (data.status === "failed") || (data.status === "stale");
        var node = ask.card({
            kind: data.ask || "",
            id: data.id,
            icon: data.icon || "bi-pencil-square",
            title: what,
            does: data.does,
            facts: facts,
            notes: notes,
            why: data.no_right || data.blocked || data.elsewhere,
            trouble: trouble,
            buttons: buttons,
            open: words.card_open,
            decided: pending ? null : {
                icon: (data.status === "applied" && !data.nothing) ? "bi-check2" : (failed ? "bi-exclamation-triangle" : ((data.status === "applying") ? "bi-hourglass-split" : "bi-dash-circle")),
                name: data.ask ? (called ? (data.did ? data.did + " · " : "") + called : kind) : "",
                record: data.record_url || "",
                text: data.line + (data.found ? " · " + data.found.line : ""),
                trouble: failed,
                ways: ways
            }
        });
        node.setAttribute("data-change", data.id);

        stands("card:" + data.id, node, function (way) {
            follow(way, deciding().concat(takes, ways.filter(function (one) {
                return one.run;
            }).map(function (one) {
                return one.node;
            })), null);
        });

        // A bulk change the reader applied: its next slice, one at a time,
        // while the card stands on the screen; the card is drawn anew each
        // time with how far it has got. Drawn again meanwhile, it takes the
        // answer of the slice under way.
        if (data.step) {
            window.setTimeout(function () {
                if (!node.isConnected) {
                    return;
                }
                if (!stepping[data.id]) {
                    var over = function () {
                        delete stepping[data.id];
                    };
                    stepping[data.id] = decide(data.id, "step");
                    stepping[data.id].then(over, over);
                }
                stepping[data.id].then(function (after) {
                    if (node.parentNode) {
                        node.parentNode.replaceChild(card(after || data, words, decide, mend), node);
                    }
                }, function () {});
            }, 800);
        }

        return node;
    }

    // What was found on a card once it was applied, and its button.
    function found(data, words, mend) {
        var box = el("div", "pg-assistant-card-row");
        var list = el("ul", "pg-text-meta");

        data.lines.forEach(function (one) {
            list.appendChild(el("li", "", one));
        });
        box.appendChild(list);
        // The order whose money is still to be given back.
        if (data.link) {
            var link = el("a", "", data.link.text);
            link.href = data.link.url;
            box.appendChild(link);
        }
        if (data.fix && mend) {
            var fix = button("pg-button-quiet", words.found_fix, "bi-magic");
            fix.addEventListener("click", function () {
                fix.disabled = true;
                // Asked for: the card drawn again offers it no more.
                data.fix = false;
                mend(data.request);
            });
            box.appendChild(fix);
        }

        return box;
    }

    // The slices of bulk changes under way, by the change's id.
    var stepping = {};

    // The leave card of a job: ask, given or taken back (the server's
    // state). choose(choice) answers once the talk is drawn again, or
    // rejects with the server's sentence.
    function leave(data, words, choose) {
        if (!data || !data.state) {
            return null;
        }

        var trouble = ask.trouble("");

        function act(choice) {
            follow(begin("leave:" + data.request, function () {
                return choose(data.request, choice);
            }, node));
        }

        function follow(way) {
            var buttons = (given ? [back] : all).map(function (one) {
                return one.node;
            }).filter(Boolean);

            buttons.forEach(function (one) {
                one.disabled = true;
            });
            trouble.hidden = true;
            way.then(null, function (message) {
                buttons.forEach(function (one) {
                    one.disabled = false;
                });
                refused(trouble, message || words.failed, buttons, way.pressed);
            });
        }

        function press(choice) {
            return function () {
                act(choice);
            };
        }

        var given = (data.state === "given");
        var decided = given || (data.state === "back");
        var back = {text: words.leave_back, run: press("back")};
        var all = [{rank: "yes", text: words.leave_job, run: press("job")}, {rank: "no", text: words.leave_no, run: press("no")}];

        if (data.once) {
            all.push({rank: "other", text: words.leave_once, run: press("once")});
        }

        var node = ask.card({
            kind: "leave",
            id: data.request,
            icon: "bi-shield-check",
            title: words.leave_ask,
            does: words.leave_line,
            trouble: trouble,
            buttons: all,
            open: words.card_open,
            decided: decided ? {
                icon: given ? "bi-shield-check" : "bi-shield",
                text: given ? words.leave_given : words.leave_taken,
                ways: given ? [back] : []
            } : null
        });
        node.className += " pg-assistant-leave";
        stands("leave:" + data.request, node, follow);

        return node;
    }

    // "Go on" under an answer that says more steps follow, under the
    // sentence that says why the job did not go on by itself (item.stopped).
    function goOn(item, words, go) {
        if (!item.go_on || !go) {
            return null;
        }

        var out = el("div", "");
        var row = el("div", "pg-assistant-links");

        if (item.stopped) {
            var why = el("p", "pg-text-meta pg-assistant-leave-line pg-assistant-card-done is-trouble");
            why.appendChild(icon("bi-pause-circle"));
            why.appendChild(el("span", "", item.stopped));
            out.appendChild(why);
        }
        var next = button("pg-button-quiet", words.go_on, "bi-arrow-return-right");
        next.addEventListener("click", function () {
            next.disabled = true;
            go(item.go_on);
        });
        row.appendChild(next);
        out.appendChild(row);

        return out;
    }

    // The two parts of an answer that its job decides, each in a place of
    // its own: a decision on any card of the job draws them again there
    // without the cards beside them (marks()).
    function mark(name, node) {
        var place = el("div", "");
        place.setAttribute("data-job", name);
        if (node) {
            place.appendChild(node);
        }

        return place;
    }

    // The leave card and "Go on" of a drawn answer (holder), drawn again
    // from its line as it stands now.
    function marks(holder, item, words, job) {
        [["leave", leave(item.leave, words, job.leave)], ["go", goOn(item, words, job.goOn)]].forEach(function (one) {
            var place = holder.querySelector('[data-job="' + one[0] + '"]');
            if (place) {
                place.textContent = "";
                if (one[1]) {
                    place.appendChild(one[1]);
                }
            }
        });
    }

    // The link buttons under an answer: the server's addresses only.
    function links(items) {
        if (!items || !items.length) {
            return null;
        }

        var row = el("div", "pg-assistant-links");

        items.forEach(function (item) {
            var link = el("a", "pg-button pg-button-quiet pg-button-sm");
            link.href = item.url;
            // A long record name is cut at the line's end.
            link.title = item.text;
            link.appendChild(icon(item.icon || "bi-box-arrow-up-right"));
            link.appendChild(el("span", "", item.text));
            row.appendChild(link);
        });

        return row;
    }

    // One picture's card. again() puts "Draw again"'s words in the
    // writing box; the other two are the server's addresses only.
    function picture(data, words, again) {
        var node = el("div", "pg-card-inner pg-assistant-card pg-assistant-picture");
        var frame = el("div", "pg-assistant-picture-frame");
        var image = el("img", "");

        image.src = data.url;
        image.alt = "";
        image.loading = "lazy";
        if (data.width && data.height) {
            image.width = data.width;
            image.height = data.height;
        }
        frame.appendChild(image);
        node.appendChild(frame);
        node.appendChild(el("div", "pg-assistant-card-title", data.name));
        node.appendChild(el("p", "pg-text-meta", data.pending ? (data.said || words.drawing) : data.size));
        // In a channel a reader without the right on the file is told so.
        if (data.no_edit) {
            node.appendChild(el("p", "pg-text-meta", words.no_edit));
        }

        var foot = el("div", "pg-assistant-card-foot");
        var edit = el("a", "pg-button pg-button-sm pg-button-fill", words.edit_canvas);
        var send = el("a", "pg-button pg-button-sm pg-button-quiet", words.send_channel);

        if (data.edit) {
            edit.href = data.edit;
            foot.appendChild(edit);
        }
        if (data.send) {
            send.href = data.send;
            foot.appendChild(send);
        }

        if (again) {
            var redraw = button("pg-button-ghost pg-assistant-card-dismiss", words.draw_again);
            redraw.addEventListener("click", function () {
                again(words.draw_again_text);
            });
            foot.appendChild(redraw);
        }

        if (foot.firstChild) {
            node.appendChild(foot);
        }

        return node;
    }

    function pictures(items, words, again) {
        if (!items || !items.length) {
            return null;
        }

        var box = el("div", "pg-assistant-pictures");

        items.forEach(function (one) {
            box.appendChild(picture(one, words, again));
        });

        return box;
    }

    // One video's card: its first frame, name, length and size; "Open"
    // and "Send to channel" are the server's addresses, "Draw again" puts
    // its words in the writing box.
    function video(data, words, again) {
        var node = el("div", "pg-card-inner pg-assistant-card pg-assistant-picture pg-assistant-video");
        var frame = el("div", "pg-assistant-picture-frame");
        var player = el("video", "");

        // The metadata alone: the first frame shows, nothing plays.
        player.preload = "metadata";
        player.controls = true;
        player.muted = true;
        player.playsInline = true;
        player.src = data.url + "#t=0.001";
        player.setAttribute("aria-label", data.name);
        if (data.width && data.height) {
            player.width = data.width;
            player.height = data.height;
        }
        frame.appendChild(player);
        node.appendChild(frame);
        node.appendChild(el("div", "pg-assistant-card-title", data.name));
        node.appendChild(el("p", "pg-text-meta", data.meta));

        var foot = el("div", "pg-assistant-card-foot");
        var open = el("a", "pg-button pg-button-sm pg-button-fill", words.open);
        var send = el("a", "pg-button pg-button-sm pg-button-quiet", words.send_channel);

        var save = el("a", "pg-button pg-button-sm pg-button-quiet", words.download);

        open.href = data.open;
        save.href = data.url;
        save.download = data.name;
        foot.appendChild(open);
        foot.appendChild(save);
        if (data.send) {
            send.href = data.send;
            foot.appendChild(send);
        }

        if (again) {
            var redraw = button("pg-button-ghost pg-assistant-card-dismiss", words.draw_again);
            redraw.addEventListener("click", function () {
                again(words.draw_again_video_text);
            });
            foot.appendChild(redraw);
        }

        node.appendChild(foot);

        return node;
    }

    // A window of the talk's documents, built once and filled each time:
    // its body and, unless it only reads, a foot of Cancel and the button
    // that does the work.
    var docDialogs = {};

    function docDialog(kind, title, words) {
        if (!docDialogs[kind]) {
            docDialogs[kind] = pgUI.dialog.build({
                id: "pg_assistant_doc_" + kind,
                title: "",
                size: (kind === "read") ? "lg" : "",
                footer: kind !== "read",
                closeLabel: words.close
            });
            docDialogs[kind].root.classList.add("pg-assistant-doc-dialog");
            document.body.appendChild(docDialogs[kind].root);
        }

        var parts = docDialogs[kind];

        parts.title.textContent = title;
        parts.body.textContent = "";
        if (parts.footer) {
            parts.footer.textContent = "";
        }

        return parts;
    }

    // "Open": the document to read, as the Workspace draws a note.
    function readDocument(data, words) {
        var parts = docDialog("read", data.title, words);
        var text = el("div", "pg-assistant-doc-text");

        // The server's markup of the text (ws_render_body()).
        text.innerHTML = data.html;
        parts.body.appendChild(text);
        pgUI.dialog.show(parts.root);
    }

    // The foot of a window that writes: Cancel and its button, which is
    // pressed once; a refusal says why under the fields and lets it be
    // pressed again. run() answers a Promise of the toast's words.
    function docFoot(parts, words, label, iconName, run) {
        var cancel = button("pg-button-ghost", words.cancel);
        var go = button("pg-button-fill", label, iconName);
        var trouble = el("p", "pg-text-meta pg-assistant-card-error");

        trouble.setAttribute("role", "alert");
        trouble.hidden = true;
        parts.body.appendChild(trouble);
        cancel.setAttribute("data-bs-dismiss", "dialog");
        parts.footer.appendChild(cancel);
        parts.footer.appendChild(go);

        go.addEventListener("click", function () {
            go.disabled = true;
            trouble.hidden = true;
            run().then(function (done) {
                pgUI.dialog.hide(parts.root).then(function () {
                    if (window.pgToast) {
                        window.pgToast({message: done.text, variant: "success", link: done.link});
                    }
                });
            }, function (message) {
                go.disabled = false;
                trouble.textContent = message || words.failed;
                trouble.hidden = false;
            });
        });

        return go;
    }

    function field(labelText, control) {
        var wrap = el("div", "pg-assistant-doc-field");
        var label = el("label", "pg-field-label", labelText);

        seq += 1;
        control.id = "pg-assistant-doc-" + seq;
        label.htmlFor = control.id;
        wrap.appendChild(label);
        wrap.appendChild(control);

        return wrap;
    }

    // "Save as note": its title to change, the first lines; the note is
    // made only by the window's "Save as note" (ws_note_save).
    function saveDocument(data, words, post) {
        var parts = docDialog("note", words.save_note, words);
        var title = el("input", "pg-input");

        title.type = "text";
        title.maxLength = 200;
        title.value = data.title;
        parts.body.appendChild(el("p", "pg-text-meta", words.doc_note_line));
        parts.body.appendChild(field(words.doc_title, title));
        parts.body.appendChild(el("p", "pg-assistant-doc-lines", data.lines));
        docFoot(parts, words, words.save_note, "bi-journal-plus", function () {
            return post({action: "ws_note_save", note_id: 0, title: title.value.trim() || data.title, body: data.text}).then(function (got) {
                var id = (got.note && got.note.id) ? got.note.id : 0;

                return {text: words.doc_saved, link: id ? {label: words.doc_open_note, url: data.notes + id} : null};
            });
        });
        pgUI.dialog.show(parts.root);
    }

    // "Send to channel": the channels the person may write in, the title;
    // the channel gets the document as a note card only by the window's
    // "Send" (ws_note_channel_write), as the Workspace's own "Write a note".
    function sendDocument(data, words, post) {
        var parts = docDialog("send", words.send_channel, words);
        var channel = el("select", "pg-input");
        var title = el("input", "pg-input");
        var go;

        title.type = "text";
        title.maxLength = 200;
        title.value = data.title;
        channel.disabled = true;
        parts.body.appendChild(el("p", "pg-text-meta", words.doc_send_line));
        parts.body.appendChild(field(words.doc_channel, channel));
        parts.body.appendChild(field(words.doc_title, title));
        go = docFoot(parts, words, words.send, "bi-send", function () {
            return post({action: "ws_note_channel_write", channel_id: Number(channel.value) || 0, title: title.value.trim() || data.title, body: data.text}).then(function () {
                return {text: words.doc_sent, link: null};
            });
        });
        go.disabled = true;
        pgUI.dialog.show(parts.root);

        post({action: "ws_library_channels"}).then(function (got) {
            var list = got.channels || [];

            list.forEach(function (one) {
                var option = el("option", "", one.name);
                option.value = one.id;
                channel.appendChild(option);
            });
            if (list.length) {
                channel.disabled = false;
                go.disabled = false;
            } else {
                channel.appendChild(el("option", "", words.doc_no_channel));
            }
        }, function (message) {
            // Not read is not "no channel"; the window opened again asks again.
            channel.appendChild(el("option", "", message || words.failed));
        });
    }

    // "Save as a draft post": the home it goes to, its title to change; the
    // post is written as a draft, never live, only by the window's button
    // (ws_talk_post_draft, the writer of draft_post).
    function postDocument(data, words, post, home) {
        var said = data.post.words;
        var parts = docDialog("post", said.save, words);
        var title = el("input", "pg-input");
        var where = el("input", "pg-input");

        title.type = "text";
        title.maxLength = 200;
        title.value = data.title;
        where.type = "text";
        where.value = home.name;
        where.readOnly = true;
        parts.body.appendChild(el("p", "pg-text-meta", said.line));
        parts.body.appendChild(field(said.where, where));
        parts.body.appendChild(field(said.title, title));
        parts.body.appendChild(el("p", "pg-assistant-doc-lines", data.lines));
        docFoot(parts, words, said.go, "bi-journal-text", function () {
            return post({action: "ws_talk_post_draft", home: home.id, title: title.value.trim() || data.title, text: data.text}).then(function (got) {
                var url = (got.post && got.post.url) ? got.post.url : "";

                return {text: said.done, link: url ? {label: said.open, url: url} : null};
            });
        });
        pgUI.dialog.show(parts.root);
    }

    // "Save as a draft post" on a document's card: a button where the
    // reader has one home for posts, a menu of the homes where more.
    function postButton(data, words, post) {
        var homes = data.post.homes;
        var said = data.post.words;

        if (homes.length === 1) {
            var one = button("pg-button-quiet", said.save, "bi-journal-text");

            one.addEventListener("click", function () {
                postDocument(data, words, post, homes[0]);
            });

            return one;
        }

        var wrap = el("span", "pg-menu-wrap");
        var toggle = button("pg-button-quiet", said.save, "bi-journal-text");
        var menu = el("ul", "menu");

        toggle.setAttribute("data-bs-toggle", "menu");
        toggle.setAttribute("aria-expanded", "false");
        toggle.appendChild(icon("bi-chevron-down"));
        homes.forEach(function (home) {
            var li = el("li", "");
            var item = el("button", "menu-item", home.name);

            item.type = "button";
            item.addEventListener("click", function () {
                postDocument(data, words, post, home);
            });
            li.appendChild(item);
            menu.appendChild(li);
        });
        wrap.appendChild(toggle);
        wrap.appendChild(menu);

        return wrap;
    }

    // One document's card: its title and first lines; "Save as note"
    // (filled), "Send to channel" (quiet), "Save as a draft post" (quiet,
    // where the reader has a home for posts) and "Open" (ghost, at the
    // right). post(request) answers a Promise of the action's data.
    function documentCard(data, words, post, pdf) {
        var node = el("div", "pg-card-inner pg-assistant-card pg-assistant-doc");
        var title = el("div", "pg-assistant-card-title");

        title.appendChild(icon("bi-file-earmark-text"));
        title.appendChild(el("span", "", data.title));
        node.appendChild(title);
        node.appendChild(el("p", "pg-assistant-doc-lines", data.lines));

        var foot = el("div", "pg-assistant-card-foot");
        var open = button("pg-button-ghost pg-assistant-card-dismiss", words.open);

        if (post && window.pgUI) {
            var save = button("pg-button-fill", words.save_note);
            var send = button("pg-button-quiet", words.send_channel);

            save.addEventListener("click", function () {
                saveDocument(data, words, post);
            });
            send.addEventListener("click", function () {
                sendDocument(data, words, post);
            });
            foot.appendChild(save);
            foot.appendChild(send);
            if (data.post && (data.post.homes || []).length) {
                foot.appendChild(postButton(data, words, post));
            }
        }
        if (pdf) {
            var status = el("p", "pg-text-meta pg-assistant-download-status");
            var take = button("pg-button-quiet", words.download_pdf, "bi-filetype-pdf");

            status.setAttribute("role", "status");
            take.addEventListener("click", function () {
                take.disabled = true;
                status.textContent = words.download_busy;
                pdf().then(function () {
                    status.textContent = "";
                }, function () {
                    status.textContent = words.download_failed;
                }).then(function () {
                    take.disabled = false;
                });
            });
            foot.appendChild(take);
            node.appendChild(status);
        }
        if (window.pgUI) {
            open.addEventListener("click", function () {
                readDocument(data, words);
            });
            foot.appendChild(open);
        }

        node.appendChild(foot);

        return node;
    }

    // A design's card. Its Download menu's rows come from the server; a
    // row's file is drawn by this tab and handed to the browser.
    // The page runs only once it is opened, and stops when it is closed; the
    // panel takes nothing from its frame but its height.
    function livePage(data, words) {
        var node = el("div", "pg-card-inner pg-assistant-card pg-assistant-picture");
        var holder = el("div", "pg-assistant-page-frame");
        var foot = el("div", "pg-assistant-card-foot");
        var toggle = button("pg-button-fill", words.page_open);
        var frame = null;

        function sized(event) {
            if (!frame || !document.contains(frame)) {
                window.removeEventListener("message", sized);
                return;
            }
            if ((event.source === frame.contentWindow) && event.data && (event.data.pg === "guarded-frame") && isFinite(event.data.height)) {
                frame.style.height = Math.max(120, Math.min(480, Math.round(event.data.height))) + "px";
            }
        }

        toggle.setAttribute("aria-expanded", "false");
        toggle.addEventListener("click", function () {
            if (frame) {
                frame.remove();
                frame = null;
                window.removeEventListener("message", sized);
            } else {
                frame = document.createElement("iframe");
                frame.setAttribute("sandbox", data.sandbox);
                frame.setAttribute("referrerpolicy", "no-referrer");
                frame.title = data.name;
                frame.src = data.frame;
                window.addEventListener("message", sized);
                holder.appendChild(frame);
            }
            toggle.textContent = frame ? words.close : words.page_open;
            toggle.setAttribute("aria-expanded", frame ? "true" : "false");
        });

        node.appendChild(holder);
        node.appendChild(el("div", "pg-assistant-card-title", data.name));
        node.appendChild(el("p", "pg-text-meta", words.page));
        foot.appendChild(toggle);
        node.appendChild(foot);

        return node;
    }

    function design(data, words) {
        var node = el("div", "pg-card-inner pg-assistant-card pg-assistant-picture pg-assistant-design");
        var frame = el("div", "pg-assistant-picture-frame");
        var image = el("img", "");
        var status = el("p", "pg-text-meta pg-assistant-download-status");
        var pieces = window.pgAssistantPieces;

        image.src = data.url;
        image.alt = "";
        image.loading = "lazy";
        frame.appendChild(image);
        node.appendChild(frame);
        node.appendChild(el("div", "pg-assistant-card-title", data.name));
        node.appendChild(el("p", "pg-text-meta", data.pending ? (data.said || words.drawing) : data.size));
        // What the assistant's own look left open.
        if (data.left) {
            node.appendChild(el("p", "pg-text-meta pg-assistant-card-warning", data.left));
        }

        var foot = el("div", "pg-assistant-card-foot");
        var open = el("a", "pg-button pg-button-sm pg-button-fill", words.open);
        var send = el("a", "pg-button pg-button-sm pg-button-ghost", words.send_channel);

        open.href = data.open;
        foot.appendChild(open);

        if (pieces && pieces.download && (data.rows || []).length) {
            var wrap = el("span", "pg-menu-wrap");
            var toggle = button("pg-button-quiet", words.download, "bi-download");
            var menu = el("ul", "menu");
            var busy = false;

            toggle.setAttribute("data-bs-toggle", "menu");
            toggle.setAttribute("aria-expanded", "false");
            toggle.appendChild(icon("bi-chevron-down"));
            data.rows.forEach(function (row) {
                var li = el("li", "");
                var item = el("button", "menu-item pg-assistant-download-row");

                item.type = "button";
                item.appendChild(el("span", "", row.label));
                if (row.hint) {
                    item.appendChild(el("small", "pg-text-meta", row.hint));
                }
                item.addEventListener("click", function () {
                    if (busy) {
                        return;
                    }
                    busy = true;
                    toggle.disabled = true;
                    status.textContent = words.download_busy;
                    pieces.download(data.file_id, row.kind, function (done, total) {
                        status.textContent = String(words.download_done || "").replace("{n}", done).replace("{t}", total);
                    }).then(function () {
                        status.textContent = "";
                    }, function () {
                        status.textContent = words.download_failed;
                    }).then(function () {
                        busy = false;
                        toggle.disabled = false;
                    });
                });
                li.appendChild(item);
                menu.appendChild(li);
            });
            wrap.appendChild(toggle);
            wrap.appendChild(menu);
            foot.appendChild(wrap);
        }

        if (data.send) {
            send.href = data.send;
            foot.appendChild(send);
        }
        node.appendChild(foot);
        status.setAttribute("role", "status");
        node.appendChild(status);

        return node;
    }

    // A voice message the person asked for (line.voices, ws_voice_talk_cards()):
    // its player and what it says, folded when it is long.
    function voice(data, words) {
        var node = el("div", "pg-card-inner pg-assistant-card pg-assistant-doc pg-assistant-voice");
        var title = el("div", "pg-assistant-card-title");
        var player = el("audio", "");

        title.appendChild(icon("bi-mic"));
        title.appendChild(el("span", "", words.voice));
        node.appendChild(title);

        player.preload = "metadata";
        player.controls = true;
        // Its own menu does not fit the narrowest column; Download stands below.
        player.setAttribute("controlslist", "nodownload noplaybackrate");
        player.src = data.url;
        player.setAttribute("aria-label", words.voice);
        node.appendChild(player);

        if (data.text && (data.text.length <= 160)) {
            node.appendChild(el("p", "pg-text-meta pg-assistant-voice-text", data.text));
        } else if (data.text) {
            var fold = el("details", "pg-text-meta");

            fold.appendChild(el("summary", "", words.voice_text));
            fold.appendChild(el("p", "pg-assistant-voice-text", data.text));
            node.appendChild(fold);
        }

        var foot = el("div", "pg-assistant-card-foot");
        var save = el("a", "pg-button pg-button-sm pg-button-quiet", words.download);

        save.href = data.url;
        save.download = data.name;
        foot.appendChild(save);
        node.appendChild(foot);

        return node;
    }

    // The designs, videos, voice messages and documents of an answer, under its pictures.
    function results(item, words, job) {
        var designs = item.designs || [];
        var videos = item.videos || [];
        var documents = item.documents || [];
        var voices = item.voices || [];
        // A task draws its live pages itself, with the channel's card.
        var pages = item.task ? [] : (item.pages || []);
        var pieces = window.pgAssistantPieces;

        if (!designs.length && !videos.length && !documents.length && !pages.length && !voices.length) {
            return null;
        }

        var box = el("div", "pg-assistant-pictures");

        designs.forEach(function (one) {
            box.appendChild(design(one, words));
        });
        pages.forEach(function (one) {
            box.appendChild(livePage(one, words));
        });
        videos.forEach(function (one) {
            box.appendChild(video(one, words, job.again));
        });
        voices.forEach(function (one) {
            box.appendChild(voice(one, words));
        });
        documents.forEach(function (one, index) {
            box.appendChild(documentCard(one, words, job.post, (pieces && pieces.documentPdf && (item.id || item.request) && (job.pdf !== false)) ? function () {
                return pieces.documentPdf(item.id || {request_id: item.request}, index);
            } : null));
        });

        return box;
    }

    // The question before "Apply all": the look's confirm where the
    // panel has it.
    // "Apply all" carries no choice, so one that is set on a card is said to
    // stay behind; the deletions among them that nothing brings back are
    // counted.
    function askApply(words, bulk, cards) {
        var set = cards.querySelector("[data-ws-choice]:checked");
        var gone = (bulk.gone > 0) ? " " + String(((bulk.gone > 1) ? words.apply_gone : words.apply_gone_one) || "").replace("{n}", bulk.gone) : "";

        return askQuestion(String(words.apply_ask || "").replace("{n}", bulk.apply) + gone + (set ? " " + set.getAttribute("data-alone") : ""), words);
    }

    // What the choices beside "Apply" come to, a sentence each: the address
    // typed into a box, else the line that says what the tick does.
    function chosenWords(choices) {
        return Array.prototype.map.call(choices ? choices.querySelectorAll(".ws-change-choice") : [], function (row) {
            var typed = row.querySelector("[data-ws-choice][type=email]");

            return typed ? row.querySelector("label").textContent + ": " + typed.value + "." : row.querySelector(".ws-change-warning").textContent;
        });
    }

    // yes: the word on the button of the card that asks, "Apply" without one.
    // warns: the question is a card's warning. It can be several sentences,
    // so it stands under that word and not in the title, and its button is
    // the danger one, as in a channel.
    function askQuestion(question, words, yes, warns) {
        if (window.pgConfirm) {
            return window.pgConfirm({
                title: warns ? (yes || words.apply) : question,
                message: warns ? question : "",
                confirmText: yes || words.apply,
                cancelText: words.cancel,
                variant: warns ? "danger" : "primary",
                look: "a"
            });
        }

        return Promise.resolve(window.confirm(question));
    }

    // An answer's cards and, under the last, "Apply all (9)" and "Dismiss
    // all" while two or more wait. decideAll(answer id, decision) answers
    // with the cards as they stand after, the row and the sentence.
    function cardList(item, words, decide, decideAll, mend, asked) {
        var box = el("div", "pg-assistant-cards");
        var list = el("div", "pg-assistant-cards-list");
        var foot = el("div", "pg-assistant-bulk");
        var said = el("p", "pg-text-meta pg-assistant-bulk-said");
        var trouble = el("p", "pg-text-meta pg-assistant-card-error");

        said.setAttribute("role", "status");
        said.hidden = true;
        trouble.setAttribute("role", "alert");
        trouble.hidden = true;

        // A single card's decision redraws the row from the line's bulk,
        // which the decision keeps up.
        function decideOne(id, decision) {
            return decide(id, decision).then(function (after) {
                rowAgain();

                return after;
            });
        }

        function rowAgain() {
            said.hidden = true;
            drawRow(item.bulk);
        }

        function drawCards(cards) {
            list.textContent = "";
            cards.forEach(function (one) {
                // Steps applied together: one card with its own press.
                list.appendChild((one.ask === "chain") ? window.pgAssistantChain.card(one, {done: asked, found: function (data) {
                    return found(data, words, mend);
                }}) : card(one, words, decideOne, mend));
                // Pressed before it was drawn again: the row follows here.
                if (presses["card:" + one.id]) {
                    presses["card:" + one.id].then(rowAgain, function () {});
                }
            });
        }

        function busy(on) {
            box.querySelectorAll("button").forEach(function (one) {
                one.disabled = on;
            });
        }

        function run(decision) {
            follow(begin("all:" + item.id, function () {
                return decideAll(item.id, decision);
            }, box), true);
        }

        // own: the press was made on this very list.
        function follow(way, own) {
            busy(true);
            trouble.hidden = true;
            said.hidden = true;

            way.then(function (data) {
                drawCards(data.cards || []);
                drawRow(data.bulk || null);
                said.textContent = data.sentence || "";
                said.hidden = !data.sentence;
                // The job goes on: its line is being sent, and draws the
                // talk again.
                if (data.goes || (!own && !focusLost())) {
                    return;
                }
                var focus = list.querySelector("button") || said;
                if (focus === said) {
                    said.tabIndex = -1;
                }
                focus.focus();
            }, function (message) {
                busy(false);
                refused(trouble, message || words.failed, [], way.pressed);
            });
        }

        function drawRow(bulk) {
            foot.textContent = "";
            foot.hidden = !bulk;

            if (!bulk) {
                return;
            }

            var buttons = [];

            if (bulk.apply > 0) {
                buttons.push({rank: "yes", text: String(words.apply_all || "").replace("{n}", bulk.apply), run: function () {
                    askApply(words, bulk, list).then(function (yes) {
                        if (yes) {
                            run("apply");
                        }
                    });
                }});
            }
            if (bulk.dismiss > 0) {
                buttons.push({rank: "no", text: words.dismiss_all, run: function () {
                    run("dismiss");
                }});
            }
            foot.appendChild(ask.card({
                kind: "bulk",
                id: item.id,
                icon: "bi-ui-checks",
                title: String(words.bulk_title || "").replace("{n}", Math.max(bulk.apply, bulk.dismiss)),
                does: (bulk.apply > 0) ? words.bulk_does : words.bulk_dismiss,
                buttons: buttons
            }));
        }

        drawCards(item.cards || []);
        drawRow(decideAll ? (item.bulk || null) : null);
        box.appendChild(list);
        box.appendChild(foot);
        box.appendChild(trouble);
        box.appendChild(said);
        if (decideAll) {
            stands("all:" + item.id, box, function (way) {
                follow(way, false);
            });
        }

        return box;
    }

    // What stands under an answer: its folded work list, the job's leave
    // card above its first proposal, its cards with their "Apply all" row,
    // "Go on", its link buttons. job: {leave: choose(request, choice),
    // goOn: go(request), mend: go(request) where it is not goOn,
    // again: put(text) in the writing box,
    // post: send(request) as a Promise of the action's data}.
    function under(item, words, decide, decideAll, job) {
        var out = document.createDocumentFragment();
        var work = steps(item.steps, words, true);

        job = job || {};
        if (work) {
            out.appendChild(work);
        }

        out.appendChild(mark("leave", job.leave ? leave(item.leave, words, job.leave) : null));
        // The pictures first: a proposal below may carry one of them.
        var drawn = pictures(item.pictures, words, job.again);

        if (drawn) {
            out.appendChild(drawn);
        }
        var made = results(item, words, job);

        if (made) {
            out.appendChild(made);
        }
        if (item.cards && item.cards.length) {
            out.appendChild(cardList(item, words, decide, decideAll, job.mend || job.goOn, job.asked));
        }

        // A drafted message to Kodpen (pg_assistant_feedback.js).
        var feedback = (item.feedback && window.pgAssistantFeedback) ? window.pgAssistantFeedback.card(item.feedback, job.post) : null;

        if (feedback) {
            out.appendChild(feedback);
        }

        // A permission the application lacks (pg_assistant_permission.js).
        var permission = (item.permission && window.pgAssistantPermission) ? window.pgAssistantPermission.card(item.permission, job.post, job.asked) : null;

        if (permission) {
            out.appendChild(permission);
        }

        out.appendChild(mark("go", goOn(item, words, job.goOn)));

        var row = links(item.links);

        if (row) {
            out.appendChild(row);
        }

        return out;
    }

    // The assistant's picture and name in the writing box; with more than
    // one assistant it opens a listbox upward, and choosing another calls
    // pick(key).
    function picker(assistants, current, words, picture, pick) {
        var wrap = el("span", "pg-assistant-who");
        var face = picture(current, "pg-assistant-face");

        if (assistants.length < 2) {
            wrap.appendChild(face);
            wrap.appendChild(el("span", "", current.name));
            return wrap;
        }

        seq += 1;
        var id = "pg_assistant_pick_" + seq;
        var open = el("button", "pg-assistant-pick no-popover");
        var list = el("ul", "pg-assistant-pick-list");
        var active = 0;

        open.type = "button";
        open.setAttribute("aria-haspopup", "listbox");
        open.setAttribute("aria-expanded", "false");
        open.setAttribute("aria-controls", id);
        open.title = words.pick;
        open.appendChild(face);
        open.appendChild(el("span", "", current.name));
        open.appendChild(icon("bi-chevron-down"));
        list.id = id;
        list.hidden = true;
        list.tabIndex = -1;
        list.setAttribute("role", "listbox");
        list.setAttribute("aria-label", words.pick);

        var options = assistants.map(function (one, index) {
            var option = el("li", "pg-assistant-pick-option");
            option.id = id + "_" + one.key;
            option.setAttribute("role", "option");
            option.setAttribute("aria-selected", (one.key === current.key) ? "true" : "false");
            option.appendChild(picture(one, "pg-assistant-face"));
            var text = el("span", "pg-assistant-pick-text");
            text.appendChild(el("span", "", one.name));
            if (one.line || one.last) {
                text.appendChild(el("small", "pg-text-meta", one.line || String(words.last || "").replace("{t}", one.last)));
            }
            if (one.off) {
                option.setAttribute("aria-disabled", "true");
            }
            option.appendChild(text);
            if (one.key === current.key) {
                option.appendChild(icon("bi-check2"));
                active = index;
            }
            option.addEventListener("click", function () {
                choose(index);
            });
            list.appendChild(option);

            return option;
        });

        function mark(index) {
            active = (index + options.length) % options.length;
            options.forEach(function (option, at) {
                option.classList.toggle("is-active", at === active);
            });
            list.setAttribute("aria-activedescendant", options[active].id);
            // A long list scrolls: the chosen row is in sight.
            options[active].scrollIntoView({block: "nearest"});
        }

        // The canvas's stage keeps the focus where it is, so a press there
        // brings the list no focusout.
        function beside(event) {
            if (!wrap.contains(event.target)) {
                hide(false);
            }
        }

        function show() {
            window.addEventListener("pointerdown", beside, true);
            list.hidden = false;
            open.setAttribute("aria-expanded", "true");
            mark(active);
            list.focus();
        }

        function hide(back) {
            window.removeEventListener("pointerdown", beside, true);
            list.hidden = true;
            open.setAttribute("aria-expanded", "false");
            if (back) {
                open.focus();
            }
        }

        function choose(index) {
            var key = assistants[index].key;
            if (assistants[index].off) {
                return;
            }
            hide(true);
            if (key !== current.key) {
                pick(key);
            }
        }

        open.addEventListener("click", function () {
            if (list.hidden) {
                show();
            } else {
                hide(false);
            }
        });

        open.addEventListener("keydown", function (event) {
            if ((event.key === "ArrowUp") || (event.key === "ArrowDown")) {
                event.preventDefault();
                show();
            }
        });

        list.addEventListener("keydown", function (event) {
            var keys = {ArrowDown: 1, ArrowUp: -1};

            if (keys[event.key]) {
                event.preventDefault();
                mark(active + keys[event.key]);
            } else if (event.key === "Home") {
                event.preventDefault();
                mark(0);
            } else if (event.key === "End") {
                event.preventDefault();
                mark(options.length - 1);
            } else if ((event.key === "Enter") || (event.key === " ")) {
                event.preventDefault();
                choose(active);
            } else if (event.key === "Escape") {
                // Taken here, so the column does not shut with it.
                event.preventDefault();
                event.stopPropagation();
                hide(true);
            } else if (event.key === "Tab") {
                hide(false);
            }
        });

        list.addEventListener("focusout", function (event) {
            if (!wrap.contains(event.relatedTarget)) {
                hide(false);
            }
        });

        wrap.appendChild(open);
        wrap.appendChild(list);

        return wrap;
    }

    // A panel action from a window with no road of its own: a Promise of its
    // data, refused with the server's sentence.
    function post(request) {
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

    // The records of the cards decided between two states of a talk, told to
    // the open screens (pg_record_follow.js): a card that was not known, or
    // stood otherwise, and is applied or taken back now. before, after:
    // the cards then and now.
    function told(before, after) {
        var stood = {};
        var records = [];

        (before || []).forEach(function (one) {
            stood[one.id] = one.status;
        });
        (after || []).forEach(function (one) {
            if (one.changed && (stood[one.id] !== one.status)) {
                records = records.concat(one.changed);
            }
        });
        if (records.length && window.pgRecordsChanged) {
            window.pgRecordsChanged(records);
        }
    }

    // The cards of a talk's lines, one list.
    function cardsOf(lines) {
        return (lines || []).reduce(function (list, line) {
            return list.concat(line.cards || []);
        }, []);
    }

    // An answer of this person in an open channel, or a run of theirs on a
    // task, waits for a piece: the server is asked every four seconds until
    // nothing waits there, and pg_assistant_pieces.js draws what it offers.
    // In a channel the finished card comes with the conversation's own poll;
    // a task's holder is told by done(), the newest one that asked. The
    // Studio's tab is told by came(), too, when one is in and another waits.
    var watched = {};

    function watch(place, done, came) {
        var pieces = window.pgAssistantPieces;
        var key = place.task_id ? "task:" + place.task_id : "channel:" + place.channel_id;

        if (!pieces) {
            return;
        }
        if (watched[key]) {
            watched[key].done = done;
            return;
        }
        watched[key] = {done: done, rows: 0};

        (function ask() {
            var request = {action: "assistant_channel_sync", drawing: pieces.drawing()};

            if (place.task_id) {
                request.task_id = place.task_id;
            } else {
                request.channel_id = place.channel_id;
            }

            post(request).then(function (data) {
                if (!data.waiting) {
                    var tell = watched[key].done;

                    delete watched[key];
                    if (tell) {
                        tell();
                    }
                    return;
                }

                pieces.take(data.offered);
                if (came && ((data.rows || []).length < watched[key].rows)) {
                    came();
                }
                watched[key].rows = (data.rows || []).length;
                window.setTimeout(ask, 4000);
            }, function () {
                window.setTimeout(ask, 15000);
            });
        })();
    }

    // "Draw again" pressed under a channel's answer or a task's run, by its
    // id: the screen draws them anew, and the press outlives that.
    var pressed = {};

    // What an answer in a channel made (assistant_channel_cards.php): the
    // talk's cards with the reader's buttons, a line for each video still
    // to be drawn, and what a press of "Draw again" came to. hooks, on a
    // task: done(), again().
    function made(data, hooks) {
        var words = data.words;
        var key = data.request ? "request:" + data.request : data.id;
        var box = el("div", "pg-assistant-made");
        var state = el("p", "pg-text-meta pg-assistant-download-status");

        function show() {
            var now = pressed[key] || {};

            state.textContent = now.said || "";
            state.classList.toggle("fg-danger", !!now.failed);
            box.querySelectorAll(".pg-assistant-picture button.pg-assistant-card-dismiss").forEach(function (one) {
                one.disabled = !!(now.busy || now.done);
            });
        }

        function again() {
            if (pressed[key] && (pressed[key].busy || pressed[key].done)) {
                return;
            }
            pressed[key] = {busy: true};
            show();
            post(data.request ? {action: "assistant_channel_again", request_id: data.request} : {action: "assistant_channel_again", message_id: data.id}).then(function () {
                pressed[key] = {done: true, said: words.again_done};
                if (hooks && hooks.again) {
                    hooks.again();
                }
            }, function (message) {
                pressed[key] = {failed: true, said: message || words.failed};
            }).then(show);
        }

        var redraw = data.again ? again : null;
        var drawn = pictures(data.pictures, words, redraw);
        var rest = results(data, words, {again: redraw, post: data.member ? post : null, pdf: data.member});

        if (drawn) {
            box.appendChild(drawn);
        }
        if (rest) {
            box.appendChild(rest);
        }
        (data.lines || []).forEach(function (line) {
            box.appendChild(el("p", "pg-text-meta", line));
        });
        if ((data.looks || []).length) {
            box.appendChild(stepRows(data.looks));
        }
        state.setAttribute("role", "status");
        box.appendChild(state);
        show();

        if (data.watch) {
            watch(data.task ? {task_id: data.task} : {channel_id: data.channel}, hooks && hooks.done);
        }

        return box;
    }

    window.pgAssistantCards = {steps: steps, card: card, leave: leave, goOn: goOn, marks: marks, links: links, pictures: pictures, results: results, made: made, under: under, picker: picker, post: post, compare: compare, told: told, cardsOf: cardsOf, choices: keepChoices, watch: watch};
})();
