/**
 * Pinegrap - Enterprise Website Platform
 *
 * The one frame of every card on which an assistant asks a person for a yes
 * (window.pgAssistantAsk.card()): the icon and the title that say what is
 * asked, one sentence on what a yes does, the facts, what is to be known
 * before it, then the buttons: the yes first and filled, the other ways
 * quiet, the no last. A decided card is one quiet line that says what was
 * chosen and by whom, with an arrow that opens the title, the sentence and
 * the facts again to read; it has no yes and no no.
 *
 * KINDS is the register of the cards. A new one takes a line there and hands
 * this builder its parts; it never lays out a title, a foot or a decided line
 * of its own (tests/assistant_ask_cards_test.php walks the register).
 *
 * Used by pg_assistant_cards.js (change, design, setting, flow, task, leave,
 * bulk), pg_assistant_permission.js, pg_assistant_feedback.js,
 * pg_assistant_fill.js (values waiting to be written into the form),
 * pg_assistant_setup.js (a named assistant that is not set up),
 * pg_assistant_chain.js (steps applied together, in order) and
 * workspace_agent_door.js (an agent's push door at a routine's address). What a
 * button does, and what is drawn anew after it, stays with them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function () {
    "use strict";

    // More than one bundle carries this file (the panel's assistant, the
    // Studio's, the Workspace's): a page with two keeps the first, and the
    // cards opened in it.
    if (window.pgAssistantAsk) {
        return;
    }

    var KINDS = ["change", "design", "setting", "flow", "task", "leave", "permission", "bulk", "feedback", "fill", "setup", "chain", "door"];
    var RANKS = ["yes", "other", "no"];

    // The classes of the panel's and the Workspace's cards; a window with a
    // stylesheet of its own hands in its own, with titleTag and lineTag
    // where that stylesheet styles the elements themselves.
    var LOOK = {
        card: "pg-card-inner pg-assistant-card",
        decided: "pg-assistant-card is-decided",
        body: "pg-card-inner pg-assistant-card-body",
        title: "pg-assistant-card-title",
        does: "pg-assistant-card-does",
        why: "pg-text-meta",
        foot: "pg-assistant-card-foot",
        yes: "pg-button pg-button-sm pg-button-fill",
        other: "pg-button pg-button-sm pg-button-quiet",
        no: "pg-button pg-button-sm pg-button-ghost pg-assistant-card-dismiss",
        line: "pg-text-meta pg-assistant-card-done",
        way: "pg-assistant-card-undo",
        arrow: "pg-icon-button pg-icon-button-sm pg-assistant-card-arrow",
        error: "pg-text-meta fg-danger pg-assistant-card-error",
        field: "pg-assistant-card-field"
    };

    // The decided cards the reader opened, by kind and id: a talk is drawn
    // anew while an answer runs.
    var opened = {};
    var seq = 0;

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

    function add(node, parts) {
        (parts || []).forEach(function (part) {
            if (part) {
                node.appendChild(part);
            }
        });
    }

    // A button of the foot or of the decided line; one with an address is a
    // link. Its node is kept on it, for the press that disables it.
    function control(one, className) {
        var node = el(one.href ? "a" : "button", className, one.text);

        if (one.href) {
            node.href = one.href;
        } else {
            node.type = "button";
            node.disabled = !!one.disabled;
            node.addEventListener("click", one.run);
        }
        one.node = node;

        return node;
    }

    function rank(one) {
        var at = RANKS.indexOf(one.rank);

        return (at < 0) ? 1 : at;
    }

    // The buttons in their one order, whatever order they were handed in.
    function foot(buttons, look) {
        var node = el("div", look.foot);

        RANKS.forEach(function (name, at) {
            buttons.forEach(function (one) {
                if (rank(one) === at) {
                    node.appendChild(control(one, look[name]));
                }
            });
        });

        return node;
    }

    // What is asked, what a yes does and the facts: the open card's upper
    // part, and all that a decided card opens.
    function asked(node, spec, look) {
        var title = el(look.titleTag || "div", look.title);

        title.appendChild(icon(spec.icon));
        if (typeof spec.title === "string") {
            title.appendChild(el("span", "", spec.title));
        } else {
            title.appendChild(spec.title);
        }
        node.appendChild(title);

        if (spec.does) {
            node.appendChild(el("p", look.does, spec.does));
        }
        add(node, spec.facts);
    }

    function line(spec, look) {
        var decided = spec.decided;
        var node = el(look.lineTag || "p", look.line + (decided.trouble ? " is-trouble" : ""));
        var text = el("span", "", ((decided.name && !decided.record ? decided.name + " · " : "") + decided.text).replace(/ · /g, "\u00A0· "));

        // A memory record by its title, opened in place where the page has
        // the Memory screen (workspace_memory.js), else in a tab of its own.
        if (decided.name && decided.record) {
            var name = el("a", look.way, decided.name);

            name.href = decided.record;
            name.target = "_blank";
            name.rel = "noopener";
            name.setAttribute("data-pg-memory", "");
            text.insertBefore(document.createTextNode("\u00A0· "), text.firstChild);
            text.insertBefore(name, text.firstChild);
        }

        node.appendChild(icon(decided.icon));
        node.appendChild(document.createTextNode(" "));
        // The ways run on in the sentence. Every dot holds on to the word
        // before it, so no line begins with one.
        (decided.ways || []).forEach(function (one) {
            text.appendChild(document.createTextNode("\u00A0· "));
            text.appendChild(one.quiet ? el("span", "", one.text) : control(one, look.way));
        });
        node.appendChild(text);

        return node;
    }

    // The arrow at the end of a decided card's line, and what it opens.
    function fold(node, row, spec, look) {
        var key = spec.kind + ":" + spec.id;
        var body = el("div", look.body);
        var arrow = el("button", look.arrow);
        var sign = icon("bi-chevron-down");

        asked(body, spec, look);
        body.id = "pg_assistant_ask_" + (seq += 1);
        arrow.type = "button";
        arrow.title = spec.open || "";
        arrow.setAttribute("aria-label", spec.open || "");
        arrow.setAttribute("aria-controls", body.id);
        arrow.appendChild(sign);

        function tell() {
            body.hidden = !opened[key];
            arrow.setAttribute("aria-expanded", opened[key] ? "true" : "false");
            sign.className = "bi " + (opened[key] ? "bi-chevron-up" : "bi-chevron-down");
        }

        arrow.addEventListener("click", function () {
            opened[key] = !opened[key];
            tell();
        });
        tell();
        row.appendChild(arrow);
        node.appendChild(row);
        node.appendChild(body);
    }

    // The one field a card may ask with: a label bound to it, its help and
    // its error. What is typed lives in the input alone: the spec names no
    // value and nothing here keeps one. tell() says an error, busy() locks
    // it, take() gives what was typed and empties it. Marked for the
    // browser and its helpers as no place for a password they keep.
    function field(spec, look) {
        var node = el("div", look.field || LOOK.field);
        var label = el("label", "pg-field-label", spec.label);
        var input = el("input", "pg-input");
        var error = el("div", "pg-field-help pg-field-error");
        var help = spec.help ? el("div", "pg-field-help", spec.help) : null;

        input.type = spec.type || "text";
        input.id = "pg_assistant_ask_field_" + (seq += 1);
        label.htmlFor = input.id;
        error.id = input.id + "_error";
        error.setAttribute("role", "alert");
        error.hidden = true;
        if (help) {
            help.id = input.id + "_help";
        }
        [["autocomplete", (input.type === "password") ? "new-password" : "off"], ["spellcheck", "false"], ["autocapitalize", "off"],
            ["data-lpignore", "true"], ["data-1p-ignore", ""], ["data-bwignore", "true"], ["data-form-type", "other"]].forEach(function (one) {
            input.setAttribute(one[0], one[1]);
        });
        if (input.type === "password") {
            input.setAttribute("data-pg-secret", "");
        }

        var part = {
            node: node,
            input: input,
            enter: null,
            tell: function (text) {
                error.textContent = text || "";
                error.hidden = !text;
                input.setAttribute("aria-invalid", text ? "true" : "false");
                input.setAttribute("aria-describedby", (text ? error.id + " " : "") + (help ? help.id : ""));
            },
            busy: function (on) {
                input.disabled = !!on;
            },
            take: function () {
                var typed = input.value;

                input.value = "";

                return typed;
            }
        };

        input.addEventListener("keydown", function (event) {
            if (event.key === "Enter" && !event.isComposing && !event.repeat && part.enter) {
                event.preventDefault();
                part.enter();
            }
        });
        part.tell("");
        add(node, [label, input, help, error]);

        return part;
    }

    // The card's field, the same node however often the card is drawn while
    // it waits: what is being typed is neither lost nor copied. Decided, it
    // is emptied and gone; the opened card never shows it.
    function fieldOf(node, spec, look) {
        if (spec.decided || !spec.field) {
            if (node.askField) {
                node.askField.take();
                node.askField = null;
            }
            return null;
        }

        node.askField = node.askField || field(spec.field, look);
        node.askField.enter = function () {
            (spec.buttons || []).some(function (one) {
                if (one.rank === "yes" && one.node && !one.node.disabled) {
                    one.run();
                    return true;
                }
                return false;
            });
        };

        return node.askField.node;
    }

    // Draws a card into its node, over what the node held. spec: kind (of
    // KINDS; "" for a card that asks nothing: its line stands under its
    // facts, never folded), id, icon, title (a text or a node), does, facts,
    // field (id, label, type, help: the one thing typed on it, after the
    // facts; the node's askField is its part), notes (what is to be known before a yes, and still after it), why (no
    // button, and the reason), trouble (a node), buttons (rank, text, run or
    // href, disabled), open (the arrow's words); once decided: decided
    // (icon, name, record: the address the name opens, text, trouble, ways).
    function paint(node, spec, look) {
        look = look || LOOK;

        var typed = fieldOf(node, spec, look);

        node.textContent = "";
        node.className = (spec.decided && spec.kind) ? (look.decided || look.card) : look.card;
        node.setAttribute("data-ask", spec.kind);

        if (spec.decided && spec.kind) {
            fold(node, line(spec, look), spec, look);
            add(node, spec.notes);
            add(node, [spec.trouble]);
            return;
        }

        asked(node, spec, look);
        add(node, [typed]);
        add(node, spec.notes);
        if (spec.decided) {
            node.appendChild(line(spec, look));
        } else if (spec.why && spec.why !== spec.does) {
            node.appendChild(el("p", look.why, spec.why));
        }
        add(node, [spec.trouble]);
        if (!spec.decided && spec.buttons && spec.buttons.length) {
            node.appendChild(foot(spec.buttons, look));
        }
    }

    function card(spec, look) {
        var node = el("div", "");

        paint(node, spec, look);

        return node;
    }

    // A refusal under a card's facts: said to a screen reader, hidden while
    // there is none.
    function trouble(text, look) {
        var node = el("p", (look || LOOK).error, text);

        node.setAttribute("role", "alert");
        node.hidden = !text;

        return node;
    }

    window.pgAssistantAsk = {kinds: KINDS, card: card, paint: paint, trouble: trouble};
}());
