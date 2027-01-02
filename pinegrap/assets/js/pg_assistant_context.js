/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Context of a person's talk with an assistant, for the holder
 * pgAssistantTalk.mount() draws (pg_assistant_talk.js):
 *
 * - the Context row under the head (.pg-assistant-context): "Context", a
 *   bar, the percentage of what the assistant can read and a chevron,
 *   amber from 80 %; opened, the tokens of Conversation (of the size at
 *   which it is shortened), This screen, Tools and Instructions, "Older
 *   turns were shortened" when they were, and Compress and New conversation;
 * - the 20 px ring in the writing box, the fullest of Today, This month
 *   and Context (Context alone with Claude), red once an allowance is used
 *   up; its popover says which one filled it, holds the three and the
 *   conversation's own limit, closes on Escape and gives the focus back;
 * - the head's More menu: New conversation, Compress, Context;
 *   where a window has no such menu, opts.more(box) adds to the opened row;
 * - the list of commands above the box while the line starts with "/"
 *   (a listbox the field points into with aria-activedescendant).
 *
 * Every figure is the server's (the context of assistant_talk_open,
 * _sync and _command answers); nothing is counted here. A command is run
 * by the talk's own run(line), never sent to the assistant.
 *
 * window.pgAssistantContext.attach(opts) returns {set, key, update,
 * command, card, problem}; parse(text) reads a line as the server does.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function () {
    "use strict";

    var KNOWN = ["compact", "clear", "history", "resume", "delete", "autocompact", "context", "usage"];
    var WARN = 80;

    // A line read as a command, as pg_assistant_panel_command() reads it:
    // null for none, else {name, value}; an unknown word is "unknown". Pure.
    function parse(text) {
        var match = /^\s*\/([A-Za-z]*)(?:\s+([\s\S]*))?\s*$/.exec(String(text || ""));

        if (!match) {
            return null;
        }

        var name = match[1].toLowerCase();

        return {name: (KNOWN.indexOf(name) >= 0) ? name : "unknown", value: String(match[2] || "").trim()};
    }

    // The commands the list shows for what is typed: those whose name
    // starts with the word after "/". Pure.
    function filter(commands, text) {
        var match = /^\s*\/([A-Za-z]*)$/.exec(String(text || ""));

        if (!match) {
            return [];
        }

        var word = match[1].toLowerCase();

        return (commands || []).filter(function (one) {
            return one.name.indexOf(word) === 0;
        });
    }

    function pct(n) {
        return Math.max(0, Math.min(100, Math.round(Number(n) || 0)));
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

    function bar(percent, tone) {
        var outer = el("span", "pg-assistant-bar" + (tone ? " is-" + tone : ""));
        var fill = el("i", "");
        fill.style.width = pct(percent) + "%";
        outer.setAttribute("aria-hidden", "true");
        outer.appendChild(fill);

        return outer;
    }

    function toneOf(percent, spent) {
        return spent ? "danger" : ((pct(percent) >= WARN) ? "warning" : "");
    }

    // The ring: the fullest of Context, Today and This month and which one
    // that is; an allowance used up comes first. One without a limit is a
    // share of nothing and never fills it. Pure.
    function ringOf(percent, usage) {
        var out = {percent: pct(percent), spent: false, which: "context"};

        ["today", "month"].forEach(function (key) {
            var one = (usage && usage[key]) || {};

            if (out.spent || !((Number(one.limit) || 0) > 0)) {
                return;
            }
            if (one.tone === "danger") {
                out = {percent: 100, spent: true, which: key};
            } else if (pct(one.percent) > out.percent) {
                out = {percent: pct(one.percent), spent: false, which: key};
            }
        });

        return out;
    }

    function attach(opts) {
        var words = opts.words || {};
        var holder = opts.holder;
        var field = opts.field;
        var context = opts.context || null;
        var claude = opts.assistant === "claude";
        var commands = opts.commands || [];
        var rowBox = holder.querySelector(".pg-assistant-context");
        var moreSlot = holder.querySelector(".pg-assistant-more");
        var rowOpen = false;
        var popOpen = false;
        var chosen = 0;
        var shown = [];
        var listId = (opts.id || "pg_assistant") + "_commands";

        // The Context row: a button that opens the kinds under it.
        var rowButton = el("button", "pg-assistant-context-row no-popover");
        rowButton.type = "button";
        rowButton.setAttribute("aria-expanded", "false");
        rowButton.setAttribute("aria-controls", listId + "_kinds");
        var kinds = el("div", "pg-assistant-context-open");
        kinds.id = listId + "_kinds";
        kinds.hidden = true;

        if (rowBox) {
            rowBox.textContent = "";
            rowBox.appendChild(rowButton);
            rowBox.appendChild(kinds);
            rowBox.hidden = false;
        }

        rowButton.addEventListener("click", function () {
            rowOpen = !rowOpen;
            draw();
            if (rowOpen) {
                askLeaves(0);
            }
        });

        // What the person allowed this assistant for good: read each time the
        // row opens, and again as one is taken back.
        var leaves = [];
        var leaveTrouble = "";

        function askLeaves(back) {
            if (!context || !context.leaves) {
                return;
            }

            leaveTrouble = "";
            window.fetch((window.path || "/") + (window.software_directory || "pinegrap") + "/api.php", {
                method: "POST",
                credentials: "same-origin",
                headers: {"Content-Type": "application/json", "X-Requested-With": "XMLHttpRequest", "Accept": "application/json"},
                body: JSON.stringify({action: "assistant_leaves", assistant: opts.assistant, take_back: back, token: window.software_token || ""})
            }).then(function (answer) {
                return answer.json();
            }).catch(function () {
                return null;
            }).then(function (answer) {
                if (answer && answer.status === "success" && answer.data) {
                    leaves = answer.data.items || [];
                } else {
                    leaveTrouble = (answer && answer.message) || words.standing_failed || "";
                }
                draw();
                if (back) {
                    (kinds.querySelector(".pg-assistant-leaves button") || rowButton).focus();
                }
            });
        }

        function leaveRows(box) {
            if (!leaves.length && !leaveTrouble) {
                return;
            }

            var list = el("div", "pg-assistant-leaves");
            list.setAttribute("role", "group");
            list.setAttribute("aria-label", words.standing || "");
            list.appendChild(el("p", "pg-assistant-leaves-title", words.standing));
            leaves.forEach(function (leave) {
                var row = el("div", "pg-assistant-leaves-row");
                var text = el("div", "pg-assistant-leaves-text");
                var button = el("button", "pg-button pg-button-quiet pg-button-sm", words.standing_back);

                text.appendChild(el("span", "", leave.text));
                text.appendChild(el("small", "pg-text-meta", leave.given));
                if (!leave.holds) {
                    text.appendChild(el("small", "pg-text-meta", leave.rests));
                }
                button.type = "button";
                button.setAttribute("aria-label", words.standing_back + ": " + leave.text);
                button.addEventListener("click", function () {
                    button.disabled = true;
                    askLeaves(leave.id);
                });
                row.appendChild(text);
                row.appendChild(button);
                list.appendChild(row);
            });
            if (leaveTrouble) {
                var trouble = el("p", "pg-text-meta fg-danger", leaveTrouble);
                trouble.setAttribute("role", "alert");
                list.appendChild(trouble);
            }
            box.appendChild(list);
        }

        // The ring beside Send, and its popover above it.
        var ring = el("button", "pg-assistant-ring no-popover");
        ring.type = "button";
        ring.setAttribute("aria-haspopup", "dialog");
        ring.setAttribute("aria-expanded", "false");
        var pop = el("div", "pg-assistant-pop");
        pop.setAttribute("role", "dialog");
        pop.setAttribute("aria-label", words.usage_hint || "");
        pop.tabIndex = -1;
        pop.hidden = true;

        // The popover stands above the writing box, never over it.
        if (opts.ring) {
            opts.ring.textContent = "";
            opts.ring.appendChild(ring);
            ((opts.form && opts.form.parentNode) || opts.ring).appendChild(pop);
        }

        function shutPop(focus) {
            if (!popOpen) {
                return;
            }
            popOpen = false;
            draw();
            if (focus) {
                ring.focus();
            }
        }

        ring.addEventListener("click", function () {
            popOpen = !popOpen;
            draw();
            if (popOpen) {
                pop.focus();
            }
        });
        pop.addEventListener("keydown", function (event) {
            if (event.key === "Escape") {
                event.preventDefault();
                event.stopPropagation();
                shutPop(true);
            }
        });
        document.addEventListener("click", function (event) {
            if (popOpen && !ring.contains(event.target) && !pop.contains(event.target)) {
                shutPop(false);
            }
        });

        // The head's More menu (the look's menu, as pgDash.menu builds it).
        if (moreSlot) {
            moreSlot.textContent = "";
            var wrap = el("span", "pg-menu-wrap");
            var more = el("button", "pg-icon-button pg-icon-button-sm no-popover");
            more.type = "button";
            more.setAttribute("data-bs-toggle", "menu");
            more.setAttribute("aria-expanded", "false");
            more.setAttribute("aria-label", words.more_actions || "");
            more.title = words.more_actions || "";
            more.appendChild(icon("bi-three-dots"));
            var menu = el("div", "menu pg-menu-end");
            [[words["new"], "/clear"], [words.compress, "/compact"], [words.context, ""]].forEach(function (item) {
                var entry = el("button", "menu-item", item[0]);
                entry.type = "button";
                entry.addEventListener("click", function () {
                    if (item[1]) {
                        opts.run(item[1]);
                        return;
                    }
                    rowOpen = true;
                    draw();
                    askLeaves(0);
                    rowButton.focus();
                });
                menu.appendChild(entry);
            });
            wrap.appendChild(more);
            wrap.appendChild(menu);
            moreSlot.appendChild(wrap);
        }

        // Compress and New conversation, as text buttons.
        function actions(box) {
            var foot = el("div", "pg-assistant-context-actions");
            [[words.compress, "/compact"], [words["new"], "/clear"]].forEach(function (item) {
                var button = el("button", "pg-button pg-button-quiet pg-button-sm", item[0]);
                button.type = "button";
                button.addEventListener("click", function () {
                    shutPop(false);
                    opts.run(item[1]);
                });
                foot.appendChild(button);
            });
            box.appendChild(foot);
        }

        function tokens(n) {
            // The usage's figures come written out by the server.
            var figure = (typeof n === "string") ? n : Number(n || 0).toLocaleString();

            return String(words.tokens || "{n}").replace("{n}", figure);
        }

        // "812 / 32,768 tokens".
        function share(n, of) {
            return tokens(Number(n || 0).toLocaleString() + " / " + Number(of || 0).toLocaleString());
        }

        // The conversation against the size at which it is shortened.
        function told() {
            var n = (context && context.kinds && context.kinds.conversation) || 0;

            return (context && context.limit) ? share(n, context.limit) : tokens(n);
        }

        // The kinds of the Context, as the row's opened part and /context's card.
        function kindRows(box) {
            var list = el("dl", "pg-assistant-kinds");
            var k = (context && context.kinds) || {};
            [["conversation", words.conversation], ["screen", words.screen], ["tools", words.tools], ["rules", words.rules]].forEach(function (one) {
                list.appendChild(el("dt", "", one[1]));
                list.appendChild(el("dd", "", (one[0] === "conversation") ? told() : tokens(k[one[0]])));
            });
            // What the provider read from its cache, once an answer counted it.
            if (context && context.cache) {
                var cacheName = el("dt", "", words.cache);
                cacheName.title = words.cache_hint || "";
                list.appendChild(cacheName);
                list.appendChild(el("dd", "", String(words.cache_figure || "{n}")
                    .replace("{n}", Number(context.cache.tokens || 0).toLocaleString())
                    .replace("{p}", String(pct(context.cache.percent)))));
            }
            box.appendChild(list);
            if (context && context.shortened) {
                box.appendChild(el("p", "pg-text-meta pg-assistant-shortened", words.shortened));
            }
        }

        // One meter: name and figure, a bar, the line under it.
        function meter(name, figure, percent, tone, sub, withBar) {
            var box = el("div", "pg-assistant-meter");
            var top = el("div", "pg-assistant-meter-head");
            top.appendChild(el("b", "", name));
            top.appendChild(el("span", "", figure));
            box.appendChild(top);
            if (withBar) {
                box.appendChild(bar(percent, tone));
            }
            if (sub) {
                box.appendChild(el("small", "pg-text-meta", sub));
            }

            return box;
        }

        // Today, This month (Pinegrap AI), Context and the conversation's
        // own limit, as the popover and /usage's card show them; the ring's
        // figure, whether an allowance is used up and which one it is.
        function meters(box) {
            var u = claude ? null : ((context && context.usage) || null);
            var ringed = ringOf(context && context.percent, u);

            if (box) {
                box.appendChild(el("p", "pg-text-meta pg-assistant-pop-ring", ringText(ringed)));
            }

            if (box && u && u.today) {
                [[words.today, u.today], [words.month, u.month]].forEach(function (one) {
                    var limited = (Number(one[1].limit) || 0) > 0;
                    var used = limited && (one[1].tone === "danger");

                    box.appendChild(meter(one[0], limited ? pct(one[1].percent) + "%" : tokens(one[1].figure), one[1].percent, toneOf(one[1].percent, used), one[1].restart || "", limited));
                });
            }

            if (box) {
                box.appendChild(meter(words.context, context ? share(context.tokens, context.window) : "", context && context.percent, toneOf(context && context.percent, false), words.ctx_next, true));
                box.appendChild(meter(words.conversation, told(), context && context.told, "", words.ctx_sub, true));
                if (u && u.today && (Number(u.today.limit) || 0) > 0) {
                    box.appendChild(el("p", "pg-text-meta pg-assistant-pop-foot", words.usage_foot));
                }
            }

            return ringed;
        }

        // "The ring shows the fullest: This month 84%".
        function ringText(ringed) {
            return String(words.ring_shows || "{k}").replace("{k}", (words[ringed.which] || "") + " " + ringed.percent + "%");
        }

        // The open row and the popover are written again, with an answer too:
        // what comes back puts the focus on the button that held it, or on
        // the one that opens them where that button is gone.
        function focusKept() {
            var at = document.activeElement;
            var box = kinds.contains(at) ? kinds : (pop.contains(at) ? pop : null);
            var place = box ? Array.prototype.indexOf.call(box.querySelectorAll("button"), at) : -1;

            return function () {
                if (box) {
                    (box.hidden ? ((box === pop) ? ring : rowButton) : (box.querySelectorAll("button")[place] || ((box === pop) ? pop : rowButton))).focus({preventScroll: true});
                }
            };
        }

        function draw() {
            var percent = pct(context && context.percent);
            var tone = toneOf(percent, false);
            var back = focusKept();

            rowButton.textContent = "";
            rowButton.className = "pg-assistant-context-row no-popover" + (tone ? " is-" + tone : "");
            rowButton.appendChild(el("span", "pg-assistant-context-name", words.context));
            rowButton.appendChild(bar(percent, tone));
            rowButton.appendChild(el("span", "pg-assistant-context-figure", percent + "%"));
            rowButton.appendChild(icon(rowOpen ? "bi-chevron-up" : "bi-chevron-down"));
            rowButton.title = words.context_hint || "";
            rowButton.setAttribute("aria-expanded", rowOpen ? "true" : "false");
            kinds.textContent = "";
            kinds.hidden = !rowOpen;
            if (rowOpen) {
                kindRows(kinds);
                leaveRows(kinds);
                if (!moreSlot && opts.more) {
                    opts.more(kinds);
                }
                actions(kinds);
            }

            var figure = meters(null);
            var ringTone = toneOf(figure.percent, figure.spent);
            ring.className = "pg-assistant-ring no-popover" + (ringTone ? " is-" + ringTone : "");
            ring.style.setProperty("--p", figure.percent);
            ring.setAttribute("aria-label", (words.usage_hint || "") + ": " + (words[figure.which] || "") + " " + figure.percent + "%");
            ring.title = ringText(figure);
            ring.setAttribute("aria-expanded", popOpen ? "true" : "false");
            pop.textContent = "";
            pop.hidden = !popOpen;
            if (popOpen) {
                meters(pop);
                actions(pop);
            }
            back();
        }

        // The command list, above the box while the line is "/" and a word.
        var list = el("div", "pg-assistant-commands");
        list.id = listId;
        list.setAttribute("role", "listbox");
        list.setAttribute("aria-label", words.commands || "");
        list.hidden = true;
        var problemLine = el("p", "pg-text-meta pg-assistant-problem");
        problemLine.setAttribute("role", "alert");
        problemLine.hidden = true;

        if (opts.form) {
            opts.form.parentNode.insertBefore(list, opts.form);
            opts.form.parentNode.insertBefore(problemLine, opts.form.nextSibling);
        }

        field.setAttribute("aria-autocomplete", "list");
        field.setAttribute("aria-controls", listId);
        field.setAttribute("aria-expanded", "false");

        function drawList() {
            list.textContent = "";
            list.hidden = !shown.length;
            field.setAttribute("aria-expanded", shown.length ? "true" : "false");

            if (!shown.length) {
                field.removeAttribute("aria-activedescendant");
                return;
            }

            chosen = Math.max(0, Math.min(chosen, shown.length - 1));
            shown.forEach(function (one, i) {
                var option = el("div", "pg-assistant-command" + ((i === chosen) ? " is-chosen" : ""));
                option.id = listId + "_" + one.name;
                option.setAttribute("role", "option");
                option.setAttribute("aria-selected", (i === chosen) ? "true" : "false");
                option.appendChild(el("code", "", one.example));
                option.appendChild(el("span", "", one.label));
                option.addEventListener("mousedown", function (event) {
                    event.preventDefault();
                    choose(one);
                });
                list.appendChild(option);
            });
            field.setAttribute("aria-activedescendant", listId + "_" + shown[chosen].name);
        }

        // A command chosen in the list: one that takes a value is written
        // into the field to be finished; the others run at once.
        function choose(one) {
            shown = [];
            drawList();
            if (one.name === "autocompact") {
                field.value = "/autocompact ";
                field.focus();
                return;
            }
            field.value = "";
            opts.run("/" + one.name);
        }

        function update() {
            problem("");
            shown = filter(commands, field.value);
            drawList();
        }

        function problem(text) {
            problemLine.textContent = text || "";
            problemLine.hidden = !text;
        }

        field.addEventListener("input", update);
        field.addEventListener("blur", function () {
            shown = [];
            drawList();
        });

        // The field's keys while the list is open: arrows move, Enter
        // chooses, Escape closes. True when the key was the list's.
        function key(event) {
            if (!shown.length) {
                return false;
            }
            // A command written out whole runs on Enter ("/autocompact"
            // alone says the value).
            if ((event.key === "Enter") && !event.shiftKey && parse(field.value) && (parse(field.value).name !== "unknown")) {
                shown = [];
                drawList();

                return false;
            }
            if (event.key === "ArrowDown" || event.key === "ArrowUp") {
                chosen = (chosen + ((event.key === "ArrowDown") ? 1 : shown.length - 1)) % shown.length;
                drawList();
            } else if ((event.key === "Enter" || event.key === "Tab") && !event.shiftKey) {
                choose(shown[chosen]);
            } else if (event.key === "Escape") {
                shown = [];
                drawList();
                event.stopPropagation();
            } else {
                return false;
            }
            event.preventDefault();

            return true;
        }

        // A small card of the row's or the popover's figures, for /context
        // and /usage.
        function card(kind) {
            var box = el("div", "pg-assistant-figures");
            box.appendChild(el("b", "", (kind === "usage") ? words.usage_hint : words.context));
            if (kind === "usage") {
                meters(box);
            } else {
                kindRows(box);
            }

            return box;
        }

        draw();

        return {
            set: function (fresh) {
                if (fresh) {
                    context = fresh;
                    draw();
                }
            },
            key: key,
            update: update,
            command: parse,
            card: card,
            problem: problem
        };
    }

    window.pgAssistantContext = {attach: attach, parse: parse, filter: filter, ring: ringOf};
})();
