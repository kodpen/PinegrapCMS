/**
 * Pinegrap - Enterprise Website Platform
 *
 * The card of a chain of changes an assistant proposes
 * (window.pgAssistantChain.card()): the record it is about, a numbered line
 * a step with its values and marks, a tick on each, then one button that
 * applies the ticked ones in order. Every window draws it here: the talk,
 * the panel's column, the Studio's tab and the dashboard through
 * pg_assistant_cards.js, a channel and a task through workspace.js.
 *
 * The data is ws_change_chain_talk_card(), its words with it. A press is the
 * panel action ws_ai_chain_step, one request a step: the steps left out
 * first (the last one first, as a later step may wait on an earlier one),
 * then the ticked ones until one fails. Each answer carries the chain as it
 * stands, which is written back into the data the card was drawn from.
 * What is ticked and running is kept by chain, so a card drawn anew while
 * its steps run goes on where it was.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function () {
    "use strict";

    if (window.pgAssistantChain) {
        return;
    }

    var TONES = {lasting: "rose", mail: "blue", carrier: "amber", provider: "violet"};
    var INKS = {running: " fg-primary", done: " fg-success", failed: " fg-danger"};
    var SIGNS = {waiting: "bi-hourglass-split", running: "bi-arrow-repeat", done: "bi-check2", failed: "bi-exclamation-triangle", left: "bi-dash", undone: "bi-arrow-counterclockwise"};
    var held = {};
    var fileRows = 0;

    function el(tag, className, text) {
        var node = document.createElement(tag);

        node.className = className || "";
        node.textContent = text || "";

        return node;
    }

    // The server's own markup of a record's tag (ws_render_inline()).
    function markup(html) {
        var node = el("span", "");

        node.innerHTML = html;

        return node;
    }

    function open(step) {
        return step.state === "waiting" || step.state === "failed";
    }

    // Left out by the person, or its record is gone.
    function isOut(one, step) {
        return step.gone || !!one.off[step.position];
    }

    // The steps the press applies: waiting and ticked.
    function ticked(one) {
        return one.data.chain.steps.filter(function (step) {
            return open(step) && !isOut(one, step);
        });
    }

    // A later step that is still ticked and waits on this one.
    function needed(one, step) {
        return ticked(one).some(function (later) {
            return later.after.indexOf(step.position) >= 0;
        });
    }

    function applyWords(one) {
        var n = ticked(one).length;

        return (n === 1) ? one.data.words.apply_one : one.data.words.apply.replace("{n}", n);
    }

    // The word of a step's state: none before the first press.
    function stateOf(one, step) {
        var words = one.data.words;
        var chain = one.data.chain;

        if (step.state === "waiting") {
            if (one.at === step.position) {
                return {key: "running", text: words.running};
            }
            if (isOut(one, step) || chain.state === "stopped") {
                return {key: "left", text: words.left};
            }

            return {key: "waiting", text: (one.running || chain.applied > 0) ? words.waiting : ""};
        }

        return {key: step.state, text: (step.state === "done" && step.already) ? words.already : (words[step.state] || "")};
    }

    function paintState(node, state) {
        node.textContent = "";
        node.className = "pg-text-meta pg-assistant-chain-state" + (INKS[state.key] || "");
        node.hidden = !state.text;
        if (state.text) {
            var sign = node.appendChild(el("i", "bi " + (SIGNS[state.key] || "bi-dot")));

            sign.setAttribute("aria-hidden", "true");
            node.appendChild(document.createTextNode(" " + state.text));
        }
    }

    function fieldRow(field) {
        var line = el("div", "pg-assistant-card-row");

        if (field.label) {
            line.appendChild(el("span", "pg-assistant-card-label", field.label + ": "));
        }
        if (field.from && field.to) {
            line.appendChild(el("s", "pg-text-meta", field.from));
            line.appendChild(document.createTextNode(" → "));
        }
        line.appendChild(field.html ? markup(field.html) : document.createTextNode(field.to || field.from || ""));

        return line;
    }

    // What the person sets for a step as they press: a switch or a tick, its
    // sentence following it. A tick the step needs is an answer to its
    // sentence, so beside other words it is asked again. The card may stand in
    // several places: what is set in one shows in all.
    function choiceRow(one, step, choice, drawn) {
        var set = one.set[step.position] = one.set[step.position] || {};
        var row = el("div", "ws-change-choice");
        var said = el("p", "ws-change-warning mb-0");
        var label = el("label", "d-inline-flex align-items-center gap-2 mt-2");
        var box = el("input", choice.form === "tick" ? "pg-checkbox" : "pg-switch");
        var name = step.position + "." + choice.key;
        var words = choice.off + "\n" + choice.on;

        // The other places' boxes follow this one.
        function follow() {
            one.drawn.forEach(function (other) {
                if (other !== drawn && other.shown[name]) {
                    other.shown[name]();
                }
            });
        }

        function tell() {
            said.textContent = set[choice.key] ? choice.on : choice.off;
        }

        said.id = "pg_chain_said_" + step.change_id + "_" + choice.key;
        // A text the step needs, filled in until the person writes in it.
        if (choice.form === "text") {
            var typed = one.typed[step.position] = one.typed[step.position] || {};
            box = el("input", "pg-input");
            box.type = "email";
            box.multiple = true;
            box.required = true;
            box.maxLength = 500;
            box.id = said.id + "_box";
            box.disabled = one.running || !!one.off[step.position];
            box.value = set[choice.key] = typed[choice.key] ? set[choice.key] : choice.value;
            box.setAttribute("autocomplete", "off");
            box.setAttribute("aria-describedby", said.id);
            box.addEventListener("input", function () {
                typed[choice.key] = true;
                set[choice.key] = box.value;
                follow();
            });
            drawn.shown[name] = function () { box.value = set[choice.key]; };
            said.textContent = choice.on;
            label = el("label", "pg-text-2 d-block mt-2 mb-1", choice.label);
            label.htmlFor = box.id;
            [said, label, box].forEach(function (part) { row.appendChild(part); });
            if (!one.off[step.position]) {
                drawn.ticks.push(box);
            }

            return row;
        }
        said.setAttribute("aria-live", "polite");
        if (choice.form === "tick" && one.words[name] !== words) {
            set[choice.key] = false;
        }
        box.type = "checkbox";
        box.checked = !!set[choice.key];
        box.disabled = one.running || !!one.off[step.position];
        box.required = (choice.form === "tick");
        box.setAttribute("autocomplete", "off");
        box.setAttribute("aria-describedby", said.id);
        box.addEventListener("change", function () {
            set[choice.key] = box.checked;
            one.words[name] = words;
            tell();
            follow();
        });
        drawn.shown[name] = function () {
            box.checked = !!set[choice.key];
            tell();
        };
        tell();
        label.appendChild(box);
        label.appendChild(el("span", "pg-text-2", choice.label));
        row.appendChild(said);
        row.appendChild(label);
        if (box.required && !one.off[step.position]) {
            drawn.ticks.push(box);
        }

        return row;
    }

    // A step's line: its number (box: the tick before it), its title, the
    // record where it is not the card's own, and its state after rest.
    function lineOf(one, step, box, title, record, rest) {
        var node = el("li", "d-flex align-items-start gap-2");
        var side = el("span", "d-inline-flex align-items-center gap-2 pg-assistant-chain-top");
        var body = el("div", "pg-assistant-chain-body");
        var top = el("div", "d-flex flex-wrap align-items-center pg-assistant-chain-top");
        var state = el("span", "");

        if (box) {
            side.appendChild(box);
        }
        side.appendChild(el("span", "fg-2 pg-assistant-chain-number", step.position + "."));
        top.appendChild(title);
        if (record && record !== one.data.chain.head.html) {
            top.appendChild(markup(record));
        }
        rest.forEach(function (part) {
            top.appendChild(part);
        });
        paintState(state, stateOf(one, step));
        top.appendChild(state);
        body.appendChild(top);
        node.appendChild(side);
        node.appendChild(body);

        return {node: node, body: body, top: top, state: state};
    }

    // What applying a step said, or undoing it, as the server gives it to this
    // reader (change_said.php), with what the person chose for it.
    function saidOf(step) {
        return (step.chosen || []).map(function (text) { return {text: text}; }).concat(step.beside || []);
    }

    function saidList(step) {
        var list = el("ul", "pg-text-meta text-break mb-0");

        saidOf(step).forEach(function (said) {
            var line = list.appendChild(el("li", "", said.text));

            if (said.url) {
                var link = el("a", "", said.label);

                link.href = said.url;
                line.appendChild(document.createTextNode(" "));
                line.appendChild(link);
            }
        });

        return list;
    }

    function stepLine(one, step, drawn) {
        var words = one.data.words;
        var chain = one.data.chain;
        var rest = step.marks.map(function (mark) {
            return el("span", "pg-pill pg-tone-" + (TONES[mark.key] || "gray"), mark.text);
        });
        var box = null;

        if (chain.can_apply && step.state === "waiting") {
            box = el("input", "pg-checkbox");
            var locked = needed(one, step);

            box.type = "checkbox";
            box.checked = !isOut(one, step);
            box.disabled = one.running || locked || !!step.gone;
            box.title = locked ? words.needed : "";
            box.setAttribute("autocomplete", "off");
            box.setAttribute("aria-label", words.include.replace("{n}", step.position) + (locked ? ". " + words.needed : ""));
            box.addEventListener("change", function () {
                one.off[step.position] = !box.checked;
                one.focus = "step:" + step.position;
                paintAll(one);
            });
            drawn.keys["step:" + step.position] = box;
        }
        if (step.record_label && !step.record_html) {
            rest.unshift(el("span", "", step.record_label));
        }
        if (step.after_text) {
            rest.push(el("span", "pg-text-meta", step.after_text));
        }

        var line = lineOf(one, step, box, el("strong", "", step.title), step.record_html, rest);
        var body = line.body;

        line.state.setAttribute("role", "status");
        drawn.states[step.position] = line.state;
        step.fields.forEach(function (field) {
            body.appendChild(fieldRow(field));
        });
        if (step.reason) {
            body.appendChild(el("p", "pg-text-meta", step.reason));
        }
        if (step.warning && open(step)) {
            body.appendChild(el("p", "ws-change-warning", step.warning));
        }
        if (chain.state !== "done") {
            step.choices.forEach(function (choice) {
                body.appendChild(choiceRow(one, step, choice, drawn));
            });
            if (step.state === "failed" && step.error) {
                body.appendChild(el("p", "pg-text-meta fg-danger", step.error));
            }
            if (step.made_html && step.made_html !== chain.head.html) {
                var made = body.appendChild(fieldRow({html: step.made_html}));
                var file = fileOf(step);

                if (file) {
                    made.appendChild(document.createTextNode(" "));
                    made.appendChild(file);
                }
            }
            // Money a cancelled order still owes is said while later steps wait.
            if (step.found && step.found.owed && drawn.given.found) {
                body.appendChild(drawn.given.found(step.found));
            }
            if (saidOf(step).length) {
                body.appendChild(saidList(step));
            }
        }

        return line.node;
    }

    // The document a step made: its own screen in a new tab, or why there is
    // no file.
    function fileOf(step) {
        var file = step.file;

        if (!file) {
            return null;
        }
        if (!file.url) {
            return el("span", "pg-text-meta", file.note);
        }
        var link = el("a", "pg-link-secondary d-inline-flex align-items-center gap-1");
        var sign = link.appendChild(el("i", "bi " + (file.word === "PDF" ? "bi-file-earmark-pdf" : "bi-upc-scan")));

        sign.setAttribute("aria-hidden", "true");
        link.appendChild(el("span", "", file.word));
        link.href = file.url;
        link.target = "_blank";
        link.rel = "noopener";
        link.setAttribute("aria-label", file.word + ": " + step.position + ". " + step.title);

        return link;
    }

    // Whether the documents go into the channel, and who will open them there.
    function filesRow(one) {
        var offer = one.data.chain.files;
        var row = el("div", "ws-change-choice");
        var label = el("label", "d-inline-flex align-items-center gap-2");
        var box = el("input", "pg-checkbox");
        var said = el("p", "pg-text-meta mb-0", offer.text);

        // A page may show one chain twice: the id counts the rows drawn.
        fileRows++;
        said.id = "pg_chain_files_" + one.data.chain.id + "_" + fileRows;
        box.type = "checkbox";
        box.checked = (one.files === undefined) ? offer.chosen : one.files;
        box.disabled = one.running;
        box.setAttribute("autocomplete", "off");
        box.setAttribute("aria-describedby", said.id);
        box.addEventListener("change", function () {
            one.files = box.checked;
        });
        label.appendChild(box);
        label.appendChild(el("span", "pg-text-2", offer.label));
        row.appendChild(label);
        row.appendChild(said);

        return row;
    }

    // What came of it, a line a step under the folded card: its record as a
    // link, why it was not done, what was found, and Undo.
    function results(one, given) {
        var words = one.data.words;
        var list = el("ol", "pg-assistant-chain-steps");

        one.data.chain.steps.forEach(function (step) {
            var line = lineOf(one, step, null, el("span", "", step.title), step.made_html || step.record_html, [fileOf(step)].filter(Boolean));

            if (step.can_undo) {
                var undo = el("button", "pg-assistant-card-undo", words.undo);

                undo.type = "button";
                undo.disabled = one.running;
                undo.setAttribute("aria-label", words.undo + ": " + step.position + ". " + step.title);
                undo.addEventListener("click", function () {
                    takeBack(one, step);
                });
                line.top.appendChild(undo);
            }
            if (step.error) {
                line.body.appendChild(el("p", "pg-text-meta fg-danger", step.error));
            }
            if (step.found && given.found) {
                line.body.appendChild(given.found(step.found));
            }
            if (saidOf(step).length) {
                line.body.appendChild(saidList(step));
            }
            list.appendChild(line.node);
        });

        return list;
    }

    function buttons(one, drawn) {
        var words = one.data.words;
        var chain = one.data.chain;
        var list = [];

        function add(key, rank, text, disabled, run) {
            list.push({key: key, rank: rank, text: text, disabled: one.running || disabled, run: run});
        }

        if (chain.state === "waiting" && chain.can_apply) {
            add("apply", "yes", applyWords(one), !ticked(one).length, function () { press(one, "step", drawn); });
        }
        if (chain.state === "stopped" && chain.can_try) {
            add("again", "yes", words.again, false, function () { press(one, "again", drawn); });
        }
        if (chain.can_leave) {
            add("leave", "no", (chain.applied > 0 || chain.state === "stopped") ? words.leave : words.dismiss, false, function () { leave(one); });
        }

        return list;
    }

    function paint(one, drawn) {
        var data = one.data;
        var chain = data.chain;
        var over = (chain.state === "done") && !one.running;
        var title = el("span", "");
        var list = el("ol", "pg-assistant-chain-steps");
        var notes = [];
        var foot = buttons(one, drawn);

        drawn.states = {};
        drawn.keys = {};
        drawn.ticks = [];
        drawn.shown = {};
        title.appendChild(chain.head.html ? markup(chain.head.html) : document.createTextNode(data.name || data.action));
        if (chain.head.meta) {
            title.appendChild(el("span", "pg-text-meta", " · " + chain.head.meta));
        }
        chain.steps.forEach(function (step) {
            list.appendChild(stepLine(one, step, drawn));
        });
        if (over && chain.applied + chain.steps.filter(function (step) { return step.state === "undone" || step.error; }).length > 0) {
            notes.push(results(one, drawn.given));
        }
        if (chain.files) {
            notes.push(filesRow(one));
        }
        one.warnings.filter(function (text) {
            // Said on its step already.
            return !chain.steps.some(function (step) {
                return (step.found && step.found.lines.indexOf(text) >= 0) || saidOf(step).some(function (said) { return said.text === text; });
            });
        }).forEach(function (text) {
            notes.push(el("p", "ws-change-warning", text));
        });

        window.pgAssistantAsk.paint(drawn.node, {
            kind: "chain",
            id: chain.id,
            icon: data.icon,
            title: title,
            does: data.does,
            facts: [list],
            notes: notes,
            why: data.why,
            trouble: one.error ? window.pgAssistantAsk.trouble(one.error) : null,
            buttons: foot,
            open: data.words.open,
            decided: over ? {icon: (chain.applied > 0) ? "bi-check2-circle" : "bi-x-circle", name: data.name, text: data.line} : null
        });
        foot.forEach(function (button) { drawn.keys[button.key] = button.node; });
        drawn.node.setAttribute("aria-busy", one.running ? "true" : "false");
    }

    // What is drawn no longer needs no telling.
    function gone(one) {
        one.drawn = one.drawn.filter(function (drawn) { return drawn.node.isConnected; });
    }

    // Every place the card stands in, and the keyboard where it was.
    function paintAll(one) {
        gone(one);
        one.drawn.forEach(function (drawn) {
            var inside = drawn.node.contains && drawn.node.contains(document.activeElement);

            paint(one, drawn);
            if (inside && !one.running) {
                var key = drawn.keys[one.focus] || drawn.keys.again || drawn.keys.apply || drawn.keys.leave;

                (key || drawn.node.querySelector("button") || drawn.node).focus();
            }
        });
    }

    // One step's word in place, while they run.
    function paintStates(one) {
        one.drawn.forEach(function (drawn) {
            one.data.chain.steps.forEach(function (step) {
                paintState(drawn.states[step.position], stateOf(one, step));
            });
        });
    }

    // Its own road: a refusal carries the chain as it stands too.
    // A sample (the Design examples screen) reaches no server.
    function send(one, request) {
        if (one.data.sample) {
            return Promise.resolve({message: one.data.sample});
        }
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
        });
    }

    // The state after a press, into every copy of the data; whether the
    // server took it.
    function take(one, answer) {
        var ok = !!answer && answer.status === "success";
        var said = ok ? (answer.data || {}) : (answer || {});

        if (said.chain) {
            one.holders.forEach(function (data) {
                Object.assign(data, said.card, {chain: said.chain});
            });
        }
        one.warnings = one.warnings.concat(said.warnings || []);
        if (said.changed && said.changed.length && window.pgRecordsChanged) {
            window.pgRecordsChanged(said.changed);
        }
        if (!ok) {
            // A failed step says it on its own line.
            one.error = (said.chain && said.chain.steps.some(function (step) { return step.state === "failed" && step.error === said.message; }))
                ? "" : (said.message || one.data.words.retry);
        }

        return ok;
    }

    function act(one, what, position) {
        var set = one.set[position] || {};

        return send(one, {
            action: "ws_ai_chain_step",
            chain_id: one.data.chain.id,
            "do": what,
            position: position,
            files: one.files,
            choices: Object.keys(set).filter(function (key) { return set[key]; }).map(function (key) {
                return typeof set[key] === "string" ? key + "=" + set[key] : key;
            })
        }).then(function (answer) {
            return take(one, answer);
        });
    }

    function start(one) {
        one.running = true;
        one.error = "";
        one.warnings = [];
        paintAll(one);
    }

    function finish(one) {
        var dones = one.drawn.map(function (drawn) { return drawn.given.done; });

        one.running = false;
        one.at = 0;
        one.focus = "";
        paintAll(one);
        dones.filter(function (done, index) { return done && dones.indexOf(done) === index; }).forEach(function (done) { done(); });
    }

    // The steps left out, one by one, then the next step after the one that
    // ran, until none is left or one fails.
    function runOn(one, what, out) {
        var next = out.length ? out[0] : one.data.chain.next;

        if (!next || (!out.length && what === "step" && one.data.chain.state !== "waiting")) {
            finish(one);
            return;
        }
        one.at = out.length ? 0 : next;
        paintStates(one);
        act(one, out.length ? "skip" : what, next).then(function (ok) {
            one.at = 0;
            paintStates(one);
            if (ok) {
                runOn(one, out.length ? what : "step", out.slice(1));
            } else {
                finish(one);
            }
        });
    }

    // The money the press gives back is named, and where it goes, first. A
    // line can hold only beside another step, or only without it.
    function askMoney(one, steps) {
        var words = one.data.words;
        var runs = function (position) {
            return steps.some(function (step) { return step.position === position; });
        };
        var going = one.data.chain.money.filter(function (money) {
            return runs(money.position) && (!money.with || runs(money.with)) && (!money.instead || !runs(money.instead));
        }).map(function (money) {
            return money.position + ". " + (money.amount ? money.amount + " – " : "") + money.where;
        }).join(" ");

        if (!going) {
            return Promise.resolve(true);
        }

        return window.pgConfirm({title: words.money_ask, message: going, confirmText: applyWords(one), cancelText: words.cancel, variant: "danger", look: "a"});
    }

    function press(one, what, drawn) {
        var steps = ticked(one);
        var missing = drawn.ticks.filter(function (box) { return !box.checkValidity(); })[0];

        if (one.running) {
            return;
        }
        if (missing) {
            missing.reportValidity();
            return;
        }
        askMoney(one, steps).then(function (yes) {
            if (!yes || one.running) {
                return;
            }
            var out = (what === "step") ? one.data.chain.steps.filter(function (step) {
                return step.state === "waiting" && isOut(one, step);
            }).map(function (step) { return step.position; }).reverse() : [];

            start(one);
            runOn(one, what, out);
        });
    }

    function leave(one) {
        if (!one.running) {
            start(one);
            act(one, "leave", one.data.chain.next).then(function () { finish(one); });
        }
    }

    function takeBack(one, step) {
        if (!one.running) {
            start(one);
            send(one, {action: "ws_agent_change_undo", change_id: step.change_id}).then(function (answer) {
                take(one, answer);
                finish(one);
            });
        }
    }

    // data: ws_change_chain_talk_card(). given: done(), called once a press
    // is over, and found(data), the drawing of what was found on a step.
    function card(data, given) {
        var one = held[data.chain.id];
        var drawn = {node: el("div", ""), given: given || {}};

        if (!one) {
            one = held[data.chain.id] = {off: {}, set: {}, typed: {}, words: {}, drawn: [], holders: [], warnings: [], error: "", at: 0, running: false};
        }
        if (one.running && one.data) {
            // Read before the steps that ran meanwhile.
            Object.assign(data, one.data);
        }
        gone(one);
        if (one.holders.indexOf(data) < 0) {
            one.holders = one.holders.slice(-7).concat([data]);
        }
        one.data = data;
        one.drawn.push(drawn);
        drawn.node.tabIndex = -1;
        paint(one, drawn);

        return drawn.node;
    }

    window.pgAssistantChain = {card: card};
}());
