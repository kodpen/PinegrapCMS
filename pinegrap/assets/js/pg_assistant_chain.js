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
 *
 * What is ticked, what is running and the newest state are kept by chain,
 * so a card drawn anew while its steps run goes on where it was.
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
    var SIGNS = {waiting: "bi-hourglass-split", running: "bi-arrow-repeat", done: "bi-check2", failed: "bi-exclamation-triangle", left: "bi-dash", undone: "bi-arrow-counterclockwise"};
    var held = {};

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

    // The server's own markup of a record's tag (ws_render_inline()).
    function markup(html) {
        var node = el("span", "");

        node.innerHTML = html;

        return node;
    }

    function open(step) {
        return step.state === "waiting" || step.state === "failed";
    }

    // The steps the press applies: waiting and ticked.
    function ticked(one) {
        return one.data.chain.steps.filter(function (step) {
            return open(step) && !one.off[step.position];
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
            if (one.off[step.position] || chain.state === "stopped") {
                return {key: "left", text: words.left};
            }

            return {key: "waiting", text: (one.running || chain.applied > 0) ? words.waiting : ""};
        }

        return {key: step.state, text: (step.state === "done" && step.already) ? words.already : (words[step.state] || "")};
    }

    function paintState(node, state) {
        node.textContent = "";
        node.className = "pg-text-meta pg-assistant-chain-state is-" + state.key;
        node.hidden = !state.text;
        if (state.text) {
            node.appendChild(icon(SIGNS[state.key] || "bi-dot"));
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
    // sentence following it.
    function choiceRow(one, step, choice) {
        var set = one.set[step.position] = one.set[step.position] || {};
        var row = el("div", "ws-change-choice");
        var said = el("p", "ws-change-warning mb-0");
        var label = el("label", "d-inline-flex align-items-center gap-2 mt-2");
        var box = el("input", choice.form === "tick" ? "pg-checkbox" : "pg-switch");

        function tell() {
            said.textContent = set[choice.key] ? choice.on : choice.off;
        }

        said.id = "pg_chain_said_" + step.change_id + "_" + choice.key;
        said.setAttribute("aria-live", "polite");
        box.type = "checkbox";
        box.checked = !!set[choice.key];
        box.disabled = one.running || !!one.off[step.position];
        box.required = (choice.form === "tick");
        box.setAttribute("autocomplete", "off");
        box.setAttribute("aria-describedby", said.id);
        box.addEventListener("change", function () {
            set[choice.key] = box.checked;
            tell();
        });
        tell();
        label.appendChild(box);
        label.appendChild(el("span", "pg-text-2", choice.label));
        row.appendChild(said);
        row.appendChild(label);
        if (box.required && !one.off[step.position]) {
            one.ticks.push(box);
        }

        return row;
    }

    function stepLine(one, step, drawn) {
        var words = one.data.words;
        var chain = one.data.chain;
        var line = el("li", "pg-assistant-chain-step");
        var side = el("span", "pg-assistant-chain-side");
        var body = el("div", "pg-assistant-chain-body");
        var top = el("div", "pg-assistant-chain-top");
        var state = el("span", "");

        if (chain.can_apply && step.state === "waiting") {
            var box = el("input", "pg-checkbox");
            var locked = needed(one, step);

            box.type = "checkbox";
            box.checked = !one.off[step.position];
            box.disabled = one.running || locked;
            box.title = locked ? words.needed : "";
            box.setAttribute("autocomplete", "off");
            box.setAttribute("aria-label", words.include.replace("{n}", step.position) + (locked ? ". " + words.needed : ""));
            box.addEventListener("change", function () {
                one.off[step.position] = !box.checked;
                one.focus = "step:" + step.position;
                paintAll(one);
            });
            drawn.keys["step:" + step.position] = box;
            side.appendChild(box);
        }
        side.appendChild(el("span", "pg-assistant-chain-number", step.position + "."));
        line.appendChild(side);

        top.appendChild(el("strong", "", step.title));
        if (step.record_html && step.record_html !== chain.head.html) {
            top.appendChild(markup(step.record_html));
        } else if (step.record_label && !step.record_html) {
            top.appendChild(el("span", "", step.record_label));
        }
        step.marks.forEach(function (mark) {
            top.appendChild(el("span", "pg-pill pg-tone-" + (TONES[mark.key] || "gray"), mark.text));
        });
        if (step.after_text) {
            top.appendChild(el("span", "pg-text-meta", step.after_text));
        }
        state.setAttribute("role", "status");
        paintState(state, stateOf(one, step));
        drawn.states[step.position] = state;
        top.appendChild(state);
        body.appendChild(top);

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
                body.appendChild(choiceRow(one, step, choice));
            });
            if (step.state === "failed" && step.error) {
                body.appendChild(el("p", "pg-text-meta fg-danger", step.error));
            }
            if (step.made_html && step.made_html !== chain.head.html) {
                body.appendChild(made(step));
            }
        }
        line.appendChild(body);

        return line;
    }

    function made(step) {
        var row = el("div", "pg-assistant-card-row");

        row.appendChild(markup(step.made_html));

        return row;
    }

    // What came of it, a line a step under the folded card: its record as a
    // link, why it was not done, what was found, and Undo.
    function results(one, given) {
        var words = one.data.words;
        var list = el("ol", "pg-assistant-chain-steps");

        one.data.chain.steps.forEach(function (step) {
            var line = el("li", "pg-assistant-chain-step");
            var side = el("span", "pg-assistant-chain-side");
            var body = el("div", "pg-assistant-chain-body");
            var top = el("div", "pg-assistant-chain-top");
            var state = el("span", "");
            var record = step.made_html || step.record_html;

            side.appendChild(el("span", "pg-assistant-chain-number", step.position + "."));
            top.appendChild(el("span", "", step.title));
            if (record && record !== one.data.chain.head.html) {
                top.appendChild(markup(record));
            }
            paintState(state, stateOf(one, step));
            top.appendChild(state);
            if (step.can_undo) {
                var undo = el("button", "pg-assistant-card-undo", words.undo);

                undo.type = "button";
                undo.disabled = one.running;
                undo.setAttribute("aria-label", words.undo + ": " + step.position + ". " + step.title);
                undo.addEventListener("click", function () {
                    takeBack(one, step);
                });
                top.appendChild(undo);
            }
            body.appendChild(top);
            if (step.error) {
                body.appendChild(el("p", "pg-text-meta fg-danger", step.error));
            }
            if (step.found && given.found) {
                body.appendChild(given.found(step.found));
            }
            line.appendChild(side);
            line.appendChild(body);
            list.appendChild(line);
        });

        return list;
    }

    function buttons(one) {
        var words = one.data.words;
        var chain = one.data.chain;
        var list = [];

        if (chain.state === "waiting" && chain.can_apply) {
            list.push({key: "apply", rank: "yes", text: applyWords(one), disabled: one.running || !ticked(one).length, run: function () {
                press(one, "step");
            }});
        }
        if (chain.state === "stopped" && chain.can_try) {
            list.push({key: "again", rank: "yes", text: words.again, disabled: one.running, run: function () {
                press(one, "again");
            }});
        }
        if (chain.can_leave) {
            list.push({key: "leave", rank: "no", text: (chain.applied > 0 || chain.state === "stopped") ? words.leave : words.dismiss, disabled: one.running, run: function () {
                leave(one);
            }});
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
        var foot = buttons(one);

        drawn.states = {};
        drawn.keys = {};
        one.ticks = [];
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
        one.warnings.forEach(function (text) {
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
        foot.forEach(function (button) {
            drawn.keys[button.key] = button.node;
        });
        if (one.running) {
            drawn.node.setAttribute("aria-busy", "true");
        } else if (drawn.node.removeAttribute) {
            drawn.node.removeAttribute("aria-busy");
        }
    }

    // Every place the card stands in, and the keyboard where it was.
    function paintAll(one) {
        one.drawn = one.drawn.filter(function (drawn) {
            return drawn.node.isConnected;
        });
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
                if (drawn.states[step.position]) {
                    paintState(drawn.states[step.position], stateOf(one, step));
                }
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
                Object.keys(said.card || {}).forEach(function (key) {
                    data[key] = said.card[key];
                });
                data.chain = said.chain;
            });
        }
        one.warnings = one.warnings.concat(said.warnings || []);
        if (said.changed && said.changed.length && window.pgRecordsChanged) {
            window.pgRecordsChanged(said.changed);
        }
        if (!ok) {
            var failed = said.chain && said.chain.steps.some(function (step) {
                return step.state === "failed" && step.error === said.message;
            });
            // A failed step says it on its own line.
            one.error = failed ? "" : (said.message || one.data.words.retry);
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
            choices: Object.keys(set).filter(function (key) { return set[key]; })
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
        var given = one.drawn.map(function (drawn) { return drawn.given.done; });

        one.running = false;
        one.at = 0;
        one.focus = "";
        paintAll(one);
        given.forEach(function (done, index) {
            if (done && given.indexOf(done) === index) {
                done();
            }
        });
    }

    // The next step after the one that ran, until none is left or one fails.
    function runOn(one, what) {
        var next = one.data.chain.next;

        if (!next || (what === "step" && one.data.chain.state !== "waiting")) {
            finish(one);
            return;
        }
        one.at = next;
        paintStates(one);
        act(one, what, next).then(function (ok) {
            one.at = 0;
            paintStates(one);
            if (ok) {
                runOn(one, "step");
            } else {
                finish(one);
            }
        });
    }

    function leaveOut(one, positions, then) {
        if (!positions.length) {
            then();
            return;
        }
        act(one, "skip", positions[0]).then(function (ok) {
            if (ok) {
                leaveOut(one, positions.slice(1), then);
            } else {
                finish(one);
            }
        });
    }

    // The money the press gives back is named, and where it goes, first.
    function askMoney(one, steps) {
        var words = one.data.words;
        var going = one.data.chain.money.filter(function (money) {
            return steps.some(function (step) { return step.position === money.position; });
        }).map(function (money) {
            return money.position + ". " + money.amount + " – " + money.where;
        }).join(" ");

        if (!going) {
            return Promise.resolve(true);
        }
        if (!window.pgConfirm) {
            return Promise.resolve(window.confirm(words.money_ask + "\n" + going));
        }

        return window.pgConfirm({title: words.money_ask, message: going, confirmText: applyWords(one), cancelText: words.cancel, variant: "danger", look: "a"});
    }

    function press(one, what) {
        var steps = ticked(one);
        var missing = one.ticks.filter(function (box) { return !box.checked; })[0];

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
                return step.state === "waiting" && one.off[step.position];
            }).map(function (step) { return step.position; }).reverse() : [];

            start(one);
            leaveOut(one, out, function () {
                runOn(one, what);
            });
        });
    }

    function leave(one) {
        if (one.running) {
            return;
        }
        start(one);
        act(one, "leave", one.data.chain.next).then(function () {
            finish(one);
        });
    }

    function takeBack(one, step) {
        if (one.running) {
            return;
        }
        start(one);
        send(one, {action: "ws_agent_change_undo", change_id: step.change_id}).then(function (answer) {
            take(one, answer);
            finish(one);
        });
    }

    // data: ws_change_chain_talk_card(). given: done(), called once a press
    // is over, and found(data), the drawing of what was found on a step.
    function card(data, given) {
        var one = held[data.chain.id];
        var drawn = {node: el("div", ""), given: given || {}};

        if (!one) {
            one = held[data.chain.id] = {off: {}, set: {}, drawn: [], holders: [], warnings: [], error: "", at: 0, running: false, ticks: []};
        }
        if (one.running && one.data) {
            // Read before the steps that ran meanwhile.
            Object.keys(one.data).forEach(function (key) {
                data[key] = one.data[key];
            });
        }
        // What is drawn no longer needs no telling.
        one.drawn = one.drawn.filter(function (old) { return old.node.isConnected; });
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
