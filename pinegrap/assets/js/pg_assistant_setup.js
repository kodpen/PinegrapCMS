/**
 * Pinegrap - Enterprise Website Platform
 *
 * The assistants a person can name after "@" that are not set up on this
 * site (window.pgAssistantSetup): which of them the typed word means, and
 * the card "… is not set up on this site" that stands above the field when
 * one is picked, for that person alone. Picking writes nothing and sends
 * nothing.
 *
 * One place for every @ list: the Workspace's boxes (workspace.js
 * withSetup()) add its rows to their own list; the talk in the Assistant
 * column has no @ list, so attach() gives it one with these rows alone.
 *
 * The server says what is not set up and who may set it up
 * (includes/workspace/assistant_setup.php), asked the first time an @ list
 * opens and kept a channel at a time until the settings dialog closes. A
 * card standing then, or when the window comes back to the front, is asked
 * again and goes once its assistant is set up.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function () {
    "use strict";

    // Two bundles carry this file, the Workspace's and the assistant
    // column's: a page with both keeps the first, and its answers.
    if (window.pgAssistantSetup) {
        return;
    }

    var NONE = {items: [], words: {}};
    // A provider's name is offered from its third letter, as a shorter word
    // is the start of too many.
    var LEAST = 3;
    // By channel id (0: a note, a task or a talk): the answer, and the
    // request that brings it.
    var kept = {};
    var asked = {};
    var standing = [];

    function ask(place) {
        return window.fetch((window.path || "/") + (window.software_directory || "pinegrap") + "/api.php", {
            method: "POST",
            credentials: "same-origin",
            headers: {"Content-Type": "application/json", "X-Requested-With": "XMLHttpRequest", "Accept": "application/json"},
            body: JSON.stringify({action: "assistant_setup", channel_id: place, token: window.software_token || ""})
        }).then(function (answer) {
            return answer.json();
        }).then(function (answer) {
            return (answer && answer.status === "success" && answer.data) || null;
        }).catch(function () {
            return null;
        });
    }

    // The answer for a place once it is here, else null.
    function cached(place) {
        return kept[place || 0] || null;
    }

    // Never refused: a list without these rows is what a failure leaves.
    function load(place) {
        var at = place || 0;
        var mine = asked[at];

        if (!mine) {
            mine = asked[at] = ask(at).then(function (data) {
                if (asked[at] === mine) {
                    kept[at] = data || NONE;
                }

                return data || NONE;
            });
        }

        return mine;
    }

    // As ws_model_name_plain() writes a name: small letters and digits.
    function plain(name) {
        return String(name || "").toLowerCase().replace(/\u0131/g, "i").replace(/[^a-z0-9]+/g, "");
    }

    // The rows for a typed word: {item, label, note}. present: the keys
    // ("claude", "ai") and tags of the rows the list has already, whose
    // place an assistant that is not set up takes. Pure.
    function match(data, typed, present) {
        var word = plain(typed);
        var here = present || [];
        var rows = [];

        ((data && data.items) || []).forEach(function (item) {
            var house = (item.key === "claude") || (item.key === "ai");
            var found = "";

            if ((word.length >= LEAST) || (house && (word || !typed))) {
                item.names.some(function (name) {
                    if (plain(name) && plain(name).indexOf(word) === 0) {
                        found = name;
                    }

                    return !!found;
                });
            }

            if (!found && ((here.indexOf(item.key) >= 0) || (item.token && here.indexOf(item.token) >= 0))) {
                found = item.name;
            }

            if (found) {
                rows.push({item: item, label: item.name || found, note: (item.notes && item.notes[found]) || ""});
            }
        });

        return rows;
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

    function fact(label, value) {
        var row = el("div", "pg-assistant-card-row");

        row.appendChild(el("span", "pg-assistant-card-label", label));
        row.appendChild(el("span", "", value));

        return row;
    }

    function title(row, words) {
        return String(words.title || "{name}").replace("{name}", function () { return row.label; });
    }

    // The card of a row, drawn in the frame of every asking card.
    function card(row, words, close) {
        var item = row.item;
        var facts = [];
        var buttons = [];

        if (item.provider) {
            facts.push(fact(words.provider, item.provider));
        }
        facts.push(fact(words.missing, item.missing));
        if (item.href) {
            buttons.push({rank: "yes", text: words.set_up, href: item.href});
        }
        buttons.push({rank: "no", text: words.close, run: close});

        return window.pgAssistantAsk.card({
            kind: "setup",
            id: item.key,
            icon: item.icon || "bi-stars",
            title: title(row, words),
            does: item.does,
            facts: facts,
            notes: row.note ? [el("p", "pg-text-meta mb-0", row.note)] : [],
            why: item.href ? "" : words.admin,
            buttons: buttons
        });
    }

    // The card above a field: before the given node, one at a time there.
    // back: gives the focus back to the field.
    function show(before, place, row, back) {
        var node = el("div", "pg-assistant-setup");
        var said = cached(place);
        var one = {node: node, place: place || 0, row: row, back: back};

        // Kept with the card: the answers are emptied while it stands.
        function words() {
            return (cached(one.place) || said).words;
        }

        function close() {
            drop(one);
            back();
        }

        one.draw = function () {
            node.textContent = "";
            node.appendChild(card(one.row, words(), close));
            one.button = node.querySelector(".pg-assistant-card-foot > *");
        };

        standing.slice().forEach(function (other) {
            if (other.node.parentNode === before.parentNode) {
                drop(other);
            }
        });

        node.setAttribute("role", "group");
        node.setAttribute("aria-label", title(row, said.words));
        node.addEventListener("keydown", function (event) {
            if (event.key === "Escape") {
                event.preventDefault();
                event.stopPropagation();
                close();
            }
        });
        one.draw();
        before.parentNode.insertBefore(node, before);
        standing.push(one);
        one.button.focus({preventScroll: true});
        if (node.scrollIntoView) {
            node.scrollIntoView({block: "nearest"});
        }

        return node;
    }

    function drop(one) {
        standing = standing.filter(function (other) { return other !== one; });
        if (one.node.parentNode) {
            one.node.parentNode.removeChild(one.node);
        }
    }

    // What was answered is asked again: the cards that stand go with their
    // assistant set up, or say what is missing now.
    function again() {
        kept = {};
        asked = {};
        standing = standing.filter(function (one) { return document.contains(one.node); });

        standing.slice().forEach(function (one) {
            load(one.place).then(function (data) {
                var held = document.activeElement && one.node.contains(document.activeElement);
                var item = data.items.filter(function (other) { return other.key === one.row.item.key; })[0];

                // No answer came: the card keeps what it says.
                if (data === NONE || standing.indexOf(one) < 0) {
                    return;
                }
                if (!item) {
                    drop(one);
                    if (held) {
                        one.back();
                    }
                    return;
                }
                if (JSON.stringify(item) !== JSON.stringify(one.row.item)) {
                    one.row = {item: item, label: one.row.label, note: one.row.note};
                    one.draw();
                    if (held) {
                        one.button.focus({preventScroll: true});
                    }
                }
            });
        });
    }

    document.addEventListener("hidden.bs.dialog", function (event) {
        if (event.target && event.target.id === "pg_settings_modal") {
            again();
        }
    });
    window.addEventListener("focus", function () {
        if (standing.length) {
            again();
        }
    });

    // The @ list of a field that has none (the talk): these rows alone, and
    // no list where the word means none of them. opts: id, field (a
    // textarea), form (the box the list and the card stand above). Returns
    // {key(event)}, true for a key the open list took.
    function attach(opts) {
        var field = opts.field;
        var form = opts.form;
        var list = el("div", "pg-assistant-commands pg-assistant-names");
        var rows = [];
        var chosen = 0;
        var start = 0;
        var own = null;

        list.id = (opts.id || "pg_assistant") + "_names";
        list.setAttribute("role", "listbox");
        list.hidden = true;
        form.parentNode.insertBefore(list, form);

        function typed() {
            var found = /(^|\s)@([^\s@]{0,30})$/.exec(field.value.slice(0, field.selectionStart));

            return found ? found[2] : null;
        }

        function shut() {
            if (rows.length) {
                rows = [];
                draw();
            }
        }

        function draw() {
            var words = (cached(0) || NONE).words;

            list.textContent = "";
            list.hidden = !rows.length;
            list.setAttribute("aria-label", words.mark || "");

            // The field points to one list at a time; the list of commands
            // gets its pointer back.
            if (!rows.length) {
                if (own !== null) {
                    field.setAttribute("aria-controls", own);
                    field.setAttribute("aria-expanded", "false");
                    field.removeAttribute("aria-activedescendant");
                    own = null;
                }
                return;
            }
            if (own === null) {
                own = field.getAttribute("aria-controls") || "";
            }
            field.setAttribute("aria-controls", list.id);
            field.setAttribute("aria-expanded", "true");

            rows.forEach(function (row, at) {
                var node = el("div", "pg-assistant-command" + ((at === chosen) ? " is-chosen" : ""));
                var face = row.item.face || {};
                var sign = el("img", "pg-assistant-face" + ((face.avatar_kind === "agent") ? " ws-hexagon-cut" : ""));

                sign.src = face.avatar || "";
                sign.alt = "";
                node.id = list.id + "_" + at;
                node.setAttribute("role", "option");
                node.setAttribute("aria-selected", (at === chosen) ? "true" : "false");
                node.appendChild(sign);
                node.appendChild(el("b", "", row.label));
                node.appendChild(el("span", "pg-pill pg-tone-amber", words.mark));
                node.addEventListener("mousedown", function (event) {
                    event.preventDefault();
                    pick(row);
                });
                list.appendChild(node);
            });
            field.setAttribute("aria-activedescendant", list.id + "_" + chosen);
        }

        function pick(row) {
            var at = field.selectionStart;

            field.value = field.value.slice(0, start) + field.value.slice(at);
            field.selectionStart = field.selectionEnd = start;
            shut();
            // The box fits itself to what is left of the text.
            field.dispatchEvent(new Event("input", {bubbles: true}));
            show(form, 0, row, function () { field.focus(); });
        }

        function update() {
            var word = typed();

            if (word === null) {
                shut();
                return;
            }
            if (!cached(0)) {
                load(0).then(function () {
                    if (document.activeElement === field) {
                        update();
                    }
                });
                return;
            }
            start = field.selectionStart - word.length - 1;
            rows = match(cached(0), word, []);
            chosen = 0;
            draw();
        }

        function key(event) {
            if (!rows.length || event.isComposing) {
                return false;
            }
            if (event.key === "ArrowDown" || event.key === "ArrowUp") {
                chosen = (chosen + ((event.key === "ArrowDown") ? 1 : rows.length - 1)) % rows.length;
                draw();
            } else if (event.key === "Enter" || event.key === "Tab") {
                pick(rows[chosen]);
            } else if (event.key === "Escape") {
                event.stopPropagation();
                shut();
            } else {
                return false;
            }
            event.preventDefault();

            return true;
        }

        field.addEventListener("input", update);
        field.addEventListener("blur", shut);

        return {key: key};
    }

    window.pgAssistantSetup = {load: load, cached: cached, match: match, title: title, card: card, show: show, attach: attach};
}());
