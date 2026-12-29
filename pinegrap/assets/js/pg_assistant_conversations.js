/**
 * Pinegrap - Enterprise Website Platform
 *
 * The list "Conversations" of a person's talk with an assistant, and one of
 * them opened to read (window.pgAssistantConversations). It takes the
 * talk's body in the window the talk stands in, never a window of its own:
 * the holder is marked .is-past, whose rule hides the talk's own parts, and
 * the talk goes on behind it.
 *
 * attach(opts) puts the button in its place (opts.button, else before the
 * head's More with an entry in its menu, else at the end of the Context
 * row) and returns {open(from, assistant, words), close(), remove(what)
 * (asks, then deletes: {key, assistant, begins} or {all}), above(continued,
 * scroller)}, the last a node for the top of a talk that goes on from one of
 * them: its lines to read and the row "Continued" under them. opts: holder, before (the child
 * the view is put before, or null), assistant (the key of the talk shown),
 * title ("Conversations"), post(request) as a Promise of the action's data
 * that is refused with the server's sentence, closed() (the talk stands
 * again: draw it at its newest line), field (takes the focus when the list
 * was opened by a command), went(assistant) (a conversation goes on in the
 * talk with this assistant: draw that talk), gone(assistants) (their
 * conversations of now were deleted), blank (every link opens a tab of its own: the
 * Studio). detach(holder) takes everything of a talk drawn before away.
 *
 * The rows, their headings and every word come from the server
 * (assistant_conversations, includes/workspace/assistant_conversations_view.php);
 * a page more is read with "Show earlier". Nothing is asked before the list
 * is opened, and nothing again by itself. The search field asks for those
 * that hold its words, from two characters on; a row then shows the line that
 * holds them and opens there. A row opens the conversation
 * (assistant_conversation): its lines as they were, its cards with their
 * state and nothing to press, "Back to now" in the writing box's place. The
 * row of the talk behind the list goes back to it. Its "…" goes on with it,
 * with the same assistant or another one, renames, pins,
 * saves it as a note and deletes it for good; the head's deletes all. Escape and the arrow go one step back: from the lines
 * to the list, from the list to the talk; Escape in the search field empties
 * it first.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function () {
    "use strict";

    // Two bundles of one page may carry this file.
    if (window.pgAssistantConversations) {
        return;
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

    function iconButton(name, label) {
        var node = el("button", "pg-icon-button pg-icon-button-sm no-popover");
        node.type = "button";
        node.title = label;
        node.setAttribute("aria-label", label);
        node.appendChild(icon(name));

        return node;
    }

    function textButton(label, act) {
        var node = el("button", "pg-button pg-button-quiet pg-button-sm", label);
        node.type = "button";
        node.addEventListener("click", act);

        return node;
    }

    // What the search field asks for: under two characters nothing, but for
    // one sign of a script written without blanks, a word there. Pure.
    function sought(text) {
        var words = String(text || "").replace(/\s+/g, " ").trim();

        return ((Array.from(words).length > 1) || /[\u0e00-\u0eff\u1000-\u109f\u1780-\u17ff\u3040-\u30ff\u3400-\u9fff\uac00-\ud7af]/.test(words)) ? words : "";
    }

    // The rows under their headings: a heading before each first row that
    // stands under another than the row before it. after: the heading the
    // page before ended under. Pure.
    function headed(rows, after) {
        var last = after || "";
        var out = [];

        rows.forEach(function (row) {
            if (row.heading && (row.heading !== last)) {
                out.push({heading: row.heading});
            }
            last = row.heading || last;
            out.push({row: row});
        });

        return out;
    }

    function detach(holder) {
        holder.classList.remove("is-past");
        Array.prototype.forEach.call(holder.querySelectorAll("[data-pg-assistant-past]"), function (node) {
            node.remove();
        });
    }

    function attach(opts) {
        var holder = opts.holder;
        var words = {title: opts.title};
        var view = null;
        var opener = null;
        var shown = "";
        // The newest question asked of the server, for the list and for the
        // conversation read: an older answer is dropped. Two counts, so a
        // page of the list still comes in while a conversation is read.
        var listed = 0;
        var asked = 0;
        // The words the list drawn was asked with, "" for the whole list.
        var query = "";
        var typing = 0;
        // The assistants a conversation may go on with (ws_talk_continue_with()).
        var withs = [];
        var aboveOf = {key: "", node: null};
        var part = {};

        // A line of the past conversation, as the talk draws it, without
        // its bar.
        function line(item) {
            var node = el("div", item.quiet ? "pg-text-meta pg-assistant-quiet" : (item.mine ? "pg-assistant-me" : "pg-assistant-answer"));

            // The server's markup of the line (ws_render_body()).
            node.innerHTML = item.html;

            if (item.file && item.file.name) {
                node.appendChild(fileLink({name: item.file.name, url: item.file.url}));
            }
            (item.files || []).forEach(function (one) {
                node.appendChild(one.picture ? picture(one) : fileLink(one));
            });
            (item.documents || []).forEach(function (one) {
                var box = el("details", "pg-card-inner pg-assistant-past-card");
                var text = el("div", "");

                box.appendChild(el("summary", "", one.title));
                text.innerHTML = one.html;
                box.appendChild(text);
                node.appendChild(box);
            });
            (item.cards || []).forEach(function (one) {
                node.appendChild(card(one));
            });

            if (item.quiet) {
                return node;
            }
            if (item.edited) {
                node.appendChild(el("span", "pg-assistant-edited", words.edited));
            }

            var wrap = el("div", "pg-assistant-line " + (item.mine ? "pg-assistant-line-me" : "pg-assistant-line-answer"));
            wrap.setAttribute("role", "article");
            wrap.setAttribute("data-line", item.id);
            wrap.appendChild(node);

            return wrap;
        }

        function fileLink(one) {
            var node = el(one.url ? "a" : "span", "pg-assistant-line-file");

            if (one.url) {
                node.href = one.url;
                node.target = "_blank";
                node.rel = "noopener";
            }
            node.appendChild(icon("bi-paperclip"));
            node.appendChild(el("span", "", one.name + (one.meta ? " · " + one.meta : "")));

            return node;
        }

        function picture(one) {
            var node = el("a", "pg-assistant-past-picture");
            var image = el("img", "");

            node.href = one.url;
            node.target = "_blank";
            node.rel = "noopener";
            image.src = one.url;
            image.alt = "";
            image.loading = "lazy";
            node.appendChild(image);
            node.appendChild(el("span", "pg-text-meta", one.name));

            return node;
        }

        function card(one) {
            var node = el("div", "pg-card-inner pg-assistant-past-card");
            var list = el("ul", "");

            node.appendChild(el("strong", "", one.title));
            one.rows.forEach(function (text) {
                list.appendChild(el("li", "", text));
            });
            if (one.rows.length) {
                node.appendChild(list);
            }
            if (one.state) {
                node.appendChild(el("p", "pg-text-meta", one.state));
            }

            return node;
        }

        // The view's frame, once: the head with its arrow, the list, the
        // lines, the foot of a conversation read.
        function build() {
            view = el("section", "pg-assistant-past");
            view.setAttribute("data-pg-assistant-past", "");
            view.setAttribute("aria-label", opts.title);

            var head = el("div", "pg-assistant-past-head");
            part.back = iconButton("bi-arrow-left", opts.title);
            part.back.addEventListener("click", back);
            part.title = el("h3", "pg-title-status pg-assistant-past-title", opts.title);
            part.title.tabIndex = -1;
            part.meta = el("p", "pg-text-meta");
            var text = el("div", "pg-assistant-past-heads");
            text.appendChild(part.title);
            text.appendChild(part.meta);
            head.appendChild(part.back);
            head.appendChild(text);
            part.all = el("span", "");
            head.appendChild(part.all);

            part.find = el("label", "pg-input pg-input-sm pg-assistant-past-find");
            part.words = el("input", "");
            part.words.type = "search";
            part.words.maxLength = 200;
            part.words.autocomplete = "off";
            part.words.enterKeyHint = "search";
            part.find.appendChild(icon("bi-search"));
            part.find.appendChild(part.words);
            part.words.addEventListener("input", function () {
                window.clearTimeout(typing);
                typing = window.setTimeout(seek, 250);
            });
            part.words.addEventListener("keydown", function (event) {
                if (event.key === "Enter") {
                    event.preventDefault();
                    seek();
                } else if ((event.key === "Escape") && part.words.value) {
                    event.preventDefault();
                    event.stopPropagation();
                    part.words.value = "";
                    seek();
                }
            });
            name();

            // What "Save as note" came to, with the way to the note.
            part.told = el("div", "pg-text-meta pg-assistant-past-told");
            part.told.setAttribute("role", "status");

            part.list = el("div", "pg-assistant-past-body");
            part.lines = el("div", "pg-assistant-past-body");
            part.foot = el("div", "pg-assistant-past-foot");
            part.say = el("div", "visually-hidden");
            part.say.setAttribute("role", "status");
            [head, part.find, part.told, part.list, part.lines, part.foot, part.say].forEach(function (node) {
                view.appendChild(node);
            });

            view.addEventListener("keydown", function (event) {
                if ((event.key === "Escape") && !event.defaultPrevented) {
                    // The window the talk stands in keeps open.
                    event.preventDefault();
                    event.stopPropagation();
                    back();
                }
            });
            holder.insertBefore(view, opts.before || null);
        }

        // What the server says once: the words, who a conversation goes on with.
        function take(data) {
            Object.keys(data.words || {}).forEach(function (key) {
                words[key] = data.words[key];
            });
            withs = data["with"] || withs;
        }

        // The search field's words, once the server gave them.
        function name() {
            part.words.placeholder = words.search || "";
            part.words.setAttribute("aria-label", words.search || opts.title);
        }

        // The list again for what the field holds now.
        function seek() {
            window.clearTimeout(typing);
            if (!view || (sought(part.words.value) === query)) {
                return;
            }
            query = sought(part.words.value);
            part.told.textContent = "";
            list("", "");
        }

        function reading() {
            return !part.lines.hidden;
        }

        // Which of the two stands: the list, or the conversation of row.
        function stand(row) {
            part.find.hidden = !!row;
            part.told.hidden = !!row;
            part.list.hidden = !!row;
            part.all.hidden = !!row;
            part.lines.hidden = !row;
            part.foot.hidden = !row;
            part.title.textContent = row ? row.title : (words.title || opts.title);
            part.meta.textContent = row ? row.assistant + " · " + row.meta : "";
            part.meta.hidden = !row;
        }

        function back() {
            if (reading()) {
                var from = part.lines.getAttribute("data-key");
                asked += 1;
                stand(null);
                var there = Array.prototype.some.call(part.list.querySelectorAll("[data-key]"), function (node) {
                    if (node.getAttribute("data-key") === from) {
                        node.querySelector("button").focus();
                        return true;
                    }
                    return false;
                });
                // The list was drawn anew without it meanwhile.
                if (!there) {
                    part.title.focus();
                }
                return;
            }
            close();
        }

        function close() {
            asked += 1;
            listed += 1;
            window.clearTimeout(typing);
            view.remove();
            view = null;
            holder.classList.remove("is-past");
            opts.closed();

            if (opener && opener.isConnected && opener.getClientRects().length) {
                opener.focus();
            } else if (opts.field) {
                opts.field.focus();
            }
        }

        function wait(box) {
            var node = el("p", "pg-text-meta pg-assistant-past-wait");
            var spin = el("span", "spinner-border spinner-border-sm");

            spin.setAttribute("aria-hidden", "true");
            node.appendChild(spin);
            box.appendChild(node);

            return node;
        }

        // The server's sentence and "Try again", in place of what was asked.
        function trouble(box, message, again) {
            var node = el("div", "pg-assistant-failed");

            node.setAttribute("role", "alert");
            node.appendChild(el("p", "pg-text-2", message || words.failed || ""));
            if (words.again) {
                node.appendChild(textButton(words.again, function () {
                    node.remove();
                    again();
                }));
            }
            box.appendChild(node);
        }

        // A page of the list; before: the page before's next. key: the row
        // whose menu takes the focus, after it moved.
        function list(before, heading, key) {
            var mine = listed += 1;
            var waiting = wait(part.list);

            if (!before) {
                part.list.insertBefore(waiting, part.list.firstChild);
            }

            opts.post({action: "assistant_conversations", assistant: shown, before: before, query: query}).then(function (data) {
                waiting.remove();
                if (mine !== listed) {
                    return;
                }
                if (!before) {
                    part.list.textContent = "";
                }
                take(data);
                part.back.title = words.back;
                part.back.setAttribute("aria-label", words.back);
                name();
                if (!before && !query && !reading()) {
                    part.all.hidden = !data.rows.length;
                }
                if (!part.all.firstChild && data.rows.length && words.delete_all) {
                    part.all.appendChild(menuOf({title: opts.title}, [[words.delete_all, function () { remove({all: 1}); }, "fg-emphasis-danger"]]));
                }

                var first = null;

                headed(data.rows, heading).forEach(function (one) {
                    var node = one.row ? rowOf(one.row) : el("h4", "pg-group-label pg-assistant-past-group", one.heading);
                    first = first || (one.row ? node : null);
                    part.list.appendChild(node);
                });
                if (!data.rows.length && !before && !data.next) {
                    part.list.appendChild(el("p", "pg-text-2 pg-assistant-past-none", query ? words.nothing : words.empty));
                    part.say.textContent = query ? words.nothing : words.empty;
                } else if (query && !before) {
                    // More than a page: the number is not known.
                    part.say.textContent = data.next ? "" : ((data.rows.length === 1) ? words.found_one : words.found.replace("{n}", data.rows.length));
                } else if (!before) {
                    part.say.textContent = (key && data.rows.some(function (row) { return (row.key === key) && row.pinned; })) ? words.pinned : "";
                }
                if (data.next) {
                    var more = textButton(words.earlier, function () {
                        more.remove();
                        list(data.next, data.rows.length ? data.rows[data.rows.length - 1].heading : heading);
                    });
                    more.classList.add("pg-assistant-earlier");
                    part.list.appendChild(more);
                }
                // "Show earlier" was pressed: the focus goes on to its rows.
                if (before && first && !reading()) {
                    first.querySelector("button").focus();
                }
                if (key && !reading()) {
                    (rowNode(key) || part.title).focus();
                }
            }, function (message) {
                waiting.remove();
                if (mine === listed) {
                    if (!before) {
                        part.list.textContent = "";
                    }
                    trouble(part.list, message, function () {
                        list(before, heading, key);
                    });
                }
            });
        }

        // The "…" of the row with this key, null when it is on no page drawn.
        function rowNode(key) {
            return Array.prototype.reduce.call(part.list.querySelectorAll("[data-key]"), function (found, node) {
                return (node.getAttribute("data-key") === key) ? node.querySelector(".pg-assistant-past-menu > button") : found;
            }, null);
        }

        // A found line's words, those looked for marked.
        function excerpt(hit) {
            var node = el("span", "pg-list-row-text pg-assistant-past-hit");

            hit.pieces.forEach(function (piece) {
                node.appendChild(piece.mark ? el("mark", "", piece.text) : document.createTextNode(piece.text));
            });

            return node;
        }

        function rowOf(row) {
            var node = el("div", "pg-list-row pg-assistant-past-row");
            var open = el("button", "pg-assistant-past-open no-popover");
            var face = el("img", "pg-assistant-face" + (row.avatar_kind === "agent" ? " ws-hexagon-cut" : ""));
            var main = el("span", "pg-list-row-main");
            var head = el("span", "pg-list-row-head");
            var title = el("span", "pg-list-row-title", row.title);

            node.setAttribute("data-key", row.key);
            open.type = "button";
            face.src = row.avatar;
            face.alt = row.assistant;
            face.title = row.assistant;
            title.title = row.title;
            head.appendChild(title);
            if (row.now) {
                head.appendChild(el("span", "pg-pill pg-tone-teal", words.now));
            }
            main.appendChild(head);
            if (row.hit) {
                main.appendChild(excerpt(row.hit));
            }
            main.appendChild(el("span", "pg-list-row-text", row.meta));
            open.appendChild(face);
            open.appendChild(main);
            open.addEventListener("click", function () {
                if (row.own && !row.hit) {
                    close();
                    return;
                }
                read(row, row.hit ? {at_id: row.hit.id} : {});
            });
            node.appendChild(open);

            // One of now is no kept row yet: it has no name and no pin. The
            // talk behind the list goes on by itself.
            var entries = [
                [!row.own && goesOn(row.by) && words.go_on, function () { goOn(row, goesOn(row.by)); }]
            ].concat(withs.filter(function (one) {
                return one.key !== row.by;
            }).map(function (one) {
                return [one["with"], function () { goOn(row, one); }];
            }), [
                [!row.now && words.rename, function () { rename(row, node, open); }],
                [!row.now && (row.pinned ? words.unpin : words.pin), function () { pin(row, node); }],
                [words.note, function () { keep(row, node); }],
                [words["delete"], function () { remove(named({key: row.key}, row), node); }, "fg-emphasis-danger"]
            ]).filter(function (item) { return item[0]; });

            if (entries.length) {
                node.appendChild(menuOf(row, entries));
            }

            return node;
        }

        // The row's "…": its button and the menu under it.
        function menuOf(row, entries) {
            var wrap = el("span", "pg-menu-wrap pg-assistant-past-menu");
            var more = iconButton("bi-three-dots", words.more);
            var menu = null;

            function shut(focus) {
                if (!menu) {
                    return;
                }
                menu.remove();
                menu = null;
                more.setAttribute("aria-expanded", "false");
                document.removeEventListener("pointerdown", beside, true);
                if (focus) {
                    more.focus();
                }
            }

            function beside(event) {
                if (!wrap.contains(event.target)) {
                    shut(false);
                }
            }

            more.setAttribute("aria-haspopup", "menu");
            more.setAttribute("aria-expanded", "false");
            more.setAttribute("aria-label", words.more + ": " + row.title);
            more.addEventListener("click", function () {
                if (menu) {
                    shut(true);
                    return;
                }
                menu = el("div", "menu show");
                menu.setAttribute("role", "menu");
                entries.forEach(function (item) {
                    var entry = el("button", "menu-item" + (item[2] ? " " + item[2] : ""), item[0]);
                    entry.type = "button";
                    entry.setAttribute("role", "menuitem");
                    entry.addEventListener("click", function () {
                        shut(false);
                        item[1]();
                    });
                    menu.appendChild(entry);
                });
                wrap.appendChild(menu);
                more.setAttribute("aria-expanded", "true");
                document.addEventListener("pointerdown", beside, true);
                menu.scrollIntoView({block: "nearest"});
                menu.querySelector("button").focus();
            });
            wrap.addEventListener("keydown", function (event) {
                if (!menu || (["Escape", "Tab", "ArrowDown", "ArrowUp", "Home", "End"].indexOf(event.key) === -1)) {
                    return;
                }
                event.preventDefault();
                event.stopPropagation();
                if ((event.key === "Escape") || (event.key === "Tab")) {
                    shut(true);
                    return;
                }
                var all = Array.prototype.slice.call(menu.querySelectorAll("button"));
                var at = all.indexOf(document.activeElement);
                var next = {ArrowDown: at + 1, ArrowUp: at - 1, Home: 0, End: all.length - 1}[event.key];
                all[(next + all.length) % all.length].focus();
            });
            wrap.appendChild(more);

            return wrap;
        }

        // Kept at the top, or back among its day: the list is read again.
        function pin(row, node) {
            node.querySelector(".pg-assistant-past-menu > button").focus();
            opts.post({action: "assistant_conversation_pin", key: row.key, pinned: row.pinned ? 0 : 1}).then(function () {
                if (view) {
                    tell("");
                    list("", "", row.key);
                }
            }, function (message) {
                tell(message || words.failed);
            });
        }

        // "Save as note": what was done and the way to the note stand above
        // the list. A second press while the first runs is none.
        function keep(row, node) {
            node.querySelector(".pg-assistant-past-menu > button").focus();
            if (row.keeping) {
                return;
            }
            row.keeping = true;
            opts.post(named({action: "assistant_conversation_note", key: row.key}, row)).then(function (data) {
                row.keeping = false;
                tell(data.text, data.url);
            }, function (message) {
                row.keeping = false;
                tell(message || words.failed);
            });
        }

        // A request about a row: one of now says where it begins, so another
        // that took its place in another window is left alone.
        function named(request, row) {
            if (row.begins) {
                request.begins = row.begins;
            }

            return request;
        }

        // Deletes for good what the server's question names, after a yes. node:
        // the row whose neighbour takes the focus.
        function remove(what, node) {
            var request = {action: "assistant_conversation_delete"};
            var beside = node && (node.nextElementSibling || node.previousElementSibling);
            var next = beside && beside.getAttribute("data-key");

            function back() {
                var from = node ? node.querySelector(".pg-assistant-past-menu > button") : (view && part.all.querySelector("button"));
                (from || opts.field).focus();
            }

            Object.keys(what).forEach(function (key) {
                request[key] = what[key];
            });

            function failed(message) {
                if (view) {
                    tell(message || words.failed);
                } else if (window.pgToast) {
                    window.pgToast({message: message || opts.title, variant: "danger"});
                }
            }

            opts.post(request).then(function (data) {
                return window.pgConfirm ? window.pgConfirm({
                    title: data.ask.question, message: data.ask.line, confirmText: data.ask.go, variant: "danger", look: "a", afterClose: true
                }) : window.confirm(data.ask.question + "\n" + data.ask.line);
            }).then(function (yes) {
                if (!yes) {
                    back();
                    return;
                }
                request.yes = 1;
                return opts.post(request).then(function (data) {
                    aboveOf = {key: "", node: null};
                    if (window.pgToast) {
                        window.pgToast({message: data.text, variant: "success"});
                    }
                    if (view) {
                        tell(window.pgToast ? "" : data.text);
                        list("", "", next || "none");
                    } else {
                        back();
                    }
                    opts.gone(data.began);
                });
            }).then(null, failed);
        }

        // The assistant with this key, when a conversation may go on with it.
        function goesOn(key) {
            return withs.filter(function (one) {
                return one.key === key;
            })[0] || null;
        }

        // The conversation goes on in the talk with one. Where another service
        // is to read it the server has the person asked first.
        function goOn(row, one, sent) {
            opts.post(named({action: "assistant_conversation_continue", key: row.key, assistant: one.key, sent: sent ? 1 : 0}, row)).then(function (data) {
                var ask = data.ask;

                if (ask && view) {
                    (window.pgConfirm ? window.pgConfirm({
                        title: ask.question, message: ask.line, confirmText: ask.go, cancelText: words.cancel, variant: "primary", look: "a"
                    }) : Promise.resolve(window.confirm(ask.question + "\n" + ask.line))).then(function (yes) {
                        if (yes && view) {
                            goOn(row, one, true);
                        }
                    });
                }
                if (ask) {
                    return;
                }
                if (view) {
                    opener = null;
                    close();
                }
                aboveOf = {key: "", node: null};
                opts.went(data.assistant);
            }, function (message) {
                if (view) {
                    tell(message || words.failed);
                }
            });
        }

        function tell(text, url) {
            part.told.hidden = false;
            part.told.textContent = "";
            if (text) {
                part.told.appendChild(el("span", "", text));
            }
            if (url) {
                var link = el("a", "", words.note_open);
                link.href = url;
                // The screen behind may hold something not saved yet.
                link.target = "_blank";
                link.rel = "noopener";
                part.told.appendChild(link);
            }
        }

        // The name in place: Enter or leaving the field saves it, Escape
        // leaves it as it was; emptied, the first words name it again.
        function rename(row, node, open) {
            var form = el("form", "pg-assistant-past-name");
            var field = el("input", "pg-input");
            var done = false;

            field.type = "text";
            field.maxLength = 80;
            field.value = row.title;
            field.setAttribute("aria-label", words.name);
            form.appendChild(field);
            node.replaceChild(form, open);
            field.focus();
            field.select();

            // A phone's keyboard makes the window shorter: the field stays
            // in its sight.
            var seen = window.visualViewport || window;
            function keepSeen() {
                field.scrollIntoView({block: "nearest"});
            }
            seen.addEventListener("resize", keepSeen);

            // The row as the server names it now, in the old one's place.
            function put(fresh, focus) {
                var next = rowOf(fresh);
                seen.removeEventListener("resize", keepSeen);
                node.parentNode.replaceChild(next, node);
                if (focus) {
                    next.querySelector("button").focus();
                }
            }

            function save(focus) {
                var name = field.value.trim();

                if (done) {
                    return;
                }
                done = true;
                // Words the server put together of a record's name are kept
                // as a name only when the person wrote something else.
                if (name === row.title) {
                    put(row, focus);
                    return;
                }
                field.disabled = true;
                opts.post({action: "assistant_conversation_rename", key: row.key, title: name}).then(function (data) {
                    put(data.conversation, focus);
                    part.say.textContent = data.conversation.title;
                }, function (message) {
                    done = false;
                    field.disabled = false;
                    field.setAttribute("aria-invalid", "true");
                    part.say.textContent = message || words.unsaved;
                    field.title = part.say.textContent;
                    if (!form.querySelector("p")) {
                        form.appendChild(el("p", "pg-text-meta pg-assistant-past-problem"));
                    }
                    form.querySelector("p").textContent = part.say.textContent;
                });
            }

            form.addEventListener("submit", function (event) {
                event.preventDefault();
                save(true);
            });
            field.addEventListener("blur", function () {
                save(false);
            });
            field.addEventListener("keydown", function (event) {
                if (event.key === "Escape") {
                    event.preventDefault();
                    event.stopPropagation();
                    done = true;
                    put(row, true);
                }
            });
        }

        // A page of lines under their days and places; earlier() reads the
        // page before, where there is one.
        function logOf(data, earlier) {
            var log = el("div", "pg-assistant-log pg-assistant-past-log");
            var day = "";
            var place = "";

            if (data.earlier && data.lines.length && earlier) {
                var more = textButton(words.earlier, function () {
                    more.remove();
                    earlier();
                });
                more.classList.add("pg-assistant-earlier");
                log.appendChild(more);
            }
            data.lines.forEach(function (item) {
                if (item.day !== day) {
                    day = item.day;
                    place = "";
                    log.appendChild(el("div", "pg-text-meta pg-assistant-day", item.day_label));
                }
                if (item.place && (item.place !== place)) {
                    place = item.place;
                    var where = el("div", "pg-text-meta pg-assistant-place");
                    where.appendChild(el("span", "", item.place));
                    log.appendChild(where);
                }
                log.appendChild(line(item));
            });
            if (opts.blank) {
                Array.prototype.forEach.call(log.querySelectorAll("a[href]"), function (link) {
                    link.target = "_blank";
                    link.rel = "noopener";
                });
            }

            return log;
        }

        // The conversation a talk goes on from, for the top of the talk: one
        // node however often the talk is drawn, read once.
        function above(continued, scroller) {
            if (aboveOf.key === continued.key) {
                return aboveOf.node;
            }

            var node = el("section", "pg-assistant-past-above");
            var lines = el("div", "");

            node.setAttribute("aria-label", continued.label);
            node.appendChild(lines);
            node.appendChild(el("div", "pg-text-meta pg-assistant-day", continued.label));
            aboveOf = {key: continued.key, node: node};

            // What is read comes in above what is seen, which stays in place.
            function put(fresh) {
                var fromFoot = scroller.scrollHeight - scroller.scrollTop;
                lines.insertBefore(fresh, lines.firstChild);
                scroller.scrollTop = scroller.scrollHeight - fromFoot;
            }

            function page(before) {
                var waiting = wait(lines);

                lines.insertBefore(waiting, lines.firstChild);
                opts.post({action: "assistant_conversation", key: continued.key, before_id: before, words: 1}).then(function (data) {
                    waiting.remove();
                    take(data);
                    put(logOf(data, function () {
                        page(data.lines[0].id);
                    }));
                }, function (message) {
                    waiting.remove();
                    trouble(lines, message, function () {
                        page(before);
                    });
                });
            }

            page(0);

            return node;
        }

        // One conversation opened to read. from: {} at its newest line,
        // {at_id} at a found one; {before_id} and {after_id} read on from the
        // lines drawn, up or down.
        function read(row, from) {
            var mine = asked += 1;
            var before = from.before_id;
            var after = from.after_id;
            var request = named({action: "assistant_conversation", key: row.key}, row);

            Object.keys(from).forEach(function (key) {
                request[key] = from[key];
            });

            if (!before && !after) {
                part.lines.textContent = "";
                part.lines.setAttribute("data-key", row.key);
                part.foot.textContent = "";
                if (!row.own && goesOn(row.by)) {
                    var on = textButton(words.go_on_this, function () {
                        goOn(row, goesOn(row.by));
                    });
                    on.className = "pg-button pg-button-fill pg-button-sm";
                    part.foot.appendChild(on);
                }
                part.foot.appendChild(textButton(words.back_now, close));
                stand(row);
                part.title.focus();
            }

            var waiting = wait(part.lines);
            part.lines.insertBefore(waiting, after ? null : part.lines.firstChild);

            opts.post(request).then(function (data) {
                waiting.remove();
                if (mine !== asked) {
                    return;
                }

                var fromFoot = part.lines.scrollHeight - part.lines.scrollTop;
                var log = logOf(data, after ? null : function () {
                    read(row, {before_id: data.lines[0].id});
                });

                if (data.later && !before) {
                    var on = textButton(words.later, function () {
                        on.remove();
                        read(row, {after_id: data.later});
                    });
                    on.classList.add("pg-assistant-earlier");
                    log.appendChild(on);
                }
                part.lines.insertBefore(log, after ? null : part.lines.firstChild);
                stand(data.conversation);

                var at = from.at_id ? log.querySelector("[data-line=\"" + Number(from.at_id) + "\"]") : (after ? log.querySelector("[data-line]") : null);
                if (at) {
                    // The line found, or the first one read on to.
                    at.tabIndex = -1;
                    at.classList.toggle("is-found", !after);
                    at.focus({preventScroll: true});
                    at.scrollIntoView({block: after ? "nearest" : "center"});
                    return;
                }
                if (after) {
                    return;
                }
                // The newest line in sight, as in the talk; earlier lines come
                // in above the one that was.
                part.lines.scrollTop = part.lines.scrollHeight - (before ? fromFoot : 0);
                if (before) {
                    part.title.focus({preventScroll: true});
                }
            }, function (message) {
                waiting.remove();
                if (mine === asked) {
                    trouble(part.lines, message, function () {
                        read(row, from);
                    });
                }
            });
        }

        // assistant: whose talk stands behind the list, when the holder
        // changes it without attaching again. sentence: what is searched
        // from the start; a text, an empty one too, puts the focus there.
        function open(from, assistant, sentence) {
            if (view) {
                return;
            }
            shown = assistant || opts.assistant;
            opener = from || null;
            build();
            stand(null);
            holder.classList.add("is-past");
            part.words.value = sentence || "";
            query = sought(sentence);
            ((typeof sentence === "string") ? part.words : part.title).focus();
            list("", "");
        }

        // The button, where the holder has a place for it.
        var button = opts.button || iconButton("bi-clock-history", opts.title);
        var more = holder.querySelector(".pg-assistant-more");
        var row = holder.querySelector(".pg-assistant-context");

        // A holder's own button is the holder's to listen to.
        if (!opts.button) {
            button.setAttribute("data-pg-assistant-past", "");
            button.addEventListener("click", function () {
                open(button);
            });
        }
        if (!opts.button && more) {
            more.insertBefore(button, more.firstChild);

            var menu = more.querySelector(".menu");
            if (menu) {
                var entry = el("button", "menu-item", opts.title);
                entry.type = "button";
                entry.setAttribute("data-pg-assistant-past", "");
                entry.addEventListener("click", function () {
                    open(button);
                });
                menu.insertBefore(entry, menu.firstChild);
            }
        } else if (!opts.button && row) {
            row.classList.add("has-past");
            row.insertBefore(button, row.querySelector(".pg-assistant-context-open"));
        }

        return {
            open: open,
            above: above,
            remove: remove,
            // The talk is wanted: the list goes, wherever it stands.
            close: function () {
                if (view) {
                    close();
                }
            }
        };
    }

    window.pgAssistantConversations = {attach: attach, detach: detach, headed: headed, sought: sought};
})();
