/**
 * Pinegrap - Enterprise Website Platform
 *
 * The new dashboard's personal cards and the Performance card
 * (assets/js/pg_dash.js draws the frames): My goals, Pinned, My notes and
 * Performance. The data is what includes/dashboard/v2/cards/<id>.php
 * returns; every text comes from it. Goals and pins are saved one part at a
 * time through api.php's dashboard_personal_save action; My notes adds to
 * My Notes through the workspace's own ws_note_save action.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    "use strict";

    var pgDash = window.pgDash = window.pgDash || {};

    pgDash.renderers = pgDash.renderers || {};

    function fill(text, value) {
        return String(text || "").replace("{var:1}", value);
    }

    function button(className, text, label) {
        var node = pgDash.el("button", className, text);
        node.type = "button";
        if (label) {
            node.setAttribute("aria-label", label);
        }
        return node;
    }

    function icon(name) {
        var node = pgDash.el("i", "bi " + name);
        node.setAttribute("aria-hidden", "true");
        return node;
    }

    function link(body, url, text) {
        if (!url || !text) {
            return;
        }
        var more = pgDash.el("a", "pg-dash-card-more", text);
        more.href = url;
        body.appendChild(more);
    }

    // A status line read out when it changes.
    function status(className) {
        var node = pgDash.el("p", "pg-dash-personal-status " + (className || ""));
        node.setAttribute("role", "status");
        return node;
    }

    // Save one personal part. done(value) runs on success, failed(message)
    // on any other answer.
    function save(part, value, done, failed) {
        $.ajax({
            contentType: "application/json",
            url: "api.php",
            data: JSON.stringify({
                action: "dashboard_personal_save",
                token: (typeof software_token !== "undefined") ? software_token : "",
                part: part,
                value: value
            }),
            type: "POST",
            dataType: "json"
        }).done(function (answer) {
            if (answer && answer.status === "success") {
                done(answer.value);
                return;
            }
            failed(answer && answer.message);
        }).fail(function () {
            failed("");
        });
    }

    // One arc from the top, as long as its share, drawn by the stylesheet
    // from --pg-dash-ring-share; the figure in the middle. The dial is the
    // image and its label says what the ring shows; the figure is also text.
    // A ring under 70 % ends in another colour.
    function ring(share, label, value, tone) {
        var part = Math.max(0, Math.min(1, share || 0)) * 100;
        var box = pgDash.el("span", "pg-dash-goal-ring");
        var dial = pgDash.el("span", "pg-dash-goal-ring-dial");
        dial.setAttribute("role", "img");
        dial.setAttribute("aria-label", label);
        dial.style.setProperty("--pg-dash-ring-share", part.toFixed(2) + "%");

        box.setAttribute("data-tone", tone || "");
        if (part < 70) {
            box.setAttribute("data-low", "");
        }
        box.appendChild(dial);
        var figure = pgDash.el("span", "pg-dash-goal-ring-value", value);
        // A long figure ("%6.866") is set smaller so it stays inside the ring.
        var length = String(value || "").length;
        if (length > 3) {
            figure.style.setProperty("--pg-dash-ring-fit", length > 5 ? ".6" : (length > 4 ? ".7" : ".85"));
        }
        box.appendChild(figure);
        return box;
    }

    // ── My goals ───────────────────────────────────────────────────────────

    function announce(text) {
        if (typeof window.pgAnnounce === "function") {
            window.pgAnnounce(text);
        }
    }

    function goalForm(body, data, entry, list) {
        var el = pgDash.el;
        var L = data.labels;
        var form = el("form", "pg-dash-goal-form");
        var note = status();

        function field(name, label, control) {
            var row = el("div", "pg-dash-goal-field");
            var id = "pg_dash_goal_" + name;
            var text = el("label", "form-label", label);
            text.setAttribute("for", id);
            control.id = id;
            row.appendChild(text);
            row.appendChild(control);
            form.appendChild(row);
            return control;
        }

        function select(choices) {
            var node = el("select", "form-control form-control-sm");
            Object.keys(choices).forEach(function (key) {
                var option = el("option", "", choices[key]);
                option.value = key;
                node.appendChild(option);
            });
            return node;
        }

        // The span as a segmented control: one pressed button, month first.
        function segment(choices, picked) {
            var row = el("div", "pg-dash-goal-field pg-dash-goal-span");
            var text = el("span", "form-label", L.span);
            text.id = "pg_dash_goal_span_label";
            var group = el("div", "pg-seg pg-seg-wrap pg-dash-goal-spans");
            group.setAttribute("role", "group");
            group.setAttribute("aria-labelledby", text.id);
            var value = {key: picked};
            Object.keys(choices).forEach(function (key) {
                var pick = button("pg-seg-item", choices[key]);
                pick.setAttribute("data-span", key);
                pick.setAttribute("aria-pressed", key === picked ? "true" : "false");
                pick.addEventListener("click", function () {
                    value.key = key;
                    group.querySelectorAll("[data-span]").forEach(function (other) {
                        other.setAttribute("aria-pressed", other === pick ? "true" : "false");
                    });
                });
                group.appendChild(pick);
            });
            row.appendChild(text);
            row.appendChild(group);
            form.appendChild(row);
            return value;
        }

        // "Only for": one record of the kind the picked metric narrows to
        // (data.narrow), found through the panel's search as "+ Pin" finds
        // one; hidden while the metric counts everything.
        function narrowField() {
            var row = el("div", "pg-dash-goal-field pg-dash-goal-only");
            var text = el("label", "form-label", L.only);
            text.setAttribute("for", "pg_dash_goal_only");
            var input = el("input", "form-control form-control-sm");
            input.type = "search";
            input.id = "pg_dash_goal_only";
            input.autocomplete = "off";
            var found = el("ul", "pg-dash-pin-found");
            var chosen = el("div", "pg-dash-goal-only-chosen");
            var chosenText = el("span", "pg-dash-item-text");
            var every = button("pg-button pg-button-ghost pg-button-sm", L.every);
            var said = status();
            var value = {id: 0};
            var timer = null;
            var asked = 0;

            chosen.appendChild(chosenText);
            chosen.appendChild(every);
            chosen.hidden = true;

            function kind() {
                return (data.narrow || {})[metric.value] || "";
            }

            function pick(id, name) {
                value.id = id;
                chosenText.textContent = name;
                chosen.hidden = !id;
                input.hidden = !!id;
                found.textContent = "";
                said.textContent = "";
                if (!id) {
                    input.value = "";
                }
            }

            function redraw() {
                var k = kind();
                row.hidden = !k;
                input.placeholder = (L.find || {})[k] || "";
                pick(0, "");
            }

            every.addEventListener("click", function () {
                pick(0, "");
                input.focus();
            });

            input.addEventListener("input", function () {
                window.clearTimeout(timer);
                var query = input.value.trim();
                found.textContent = "";
                said.textContent = "";
                if (query.length < 2) {
                    return;
                }
                timer = window.setTimeout(function () {
                    var mine = ++asked;
                    var k = kind();
                    $.ajax({
                        contentType: "application/json",
                        url: "api.php",
                        data: JSON.stringify({action: "backend_search", search: query, offset: 0}),
                        type: "POST",
                        dataType: "json"
                    }).done(function (answer) {
                        if (mine !== asked) {
                            return;
                        }
                        var results = ((answer && answer.results) || []).filter(function (result) {
                            return result.type === k;
                        });
                        if (!results.length) {
                            said.textContent = L.nothing;
                            return;
                        }
                        results.slice(0, 8).forEach(function (result) {
                            var item = el("li");
                            var choice = button("pg-dash-pin-choice", "");
                            choice.appendChild(el("span", "pg-dash-pin-choice-text", result.name));
                            if (result.sub) {
                                choice.appendChild(el("span", "pg-dash-pin-choice-note", result.sub));
                            }
                            choice.addEventListener("click", function () {
                                pick(parseInt(result.id, 10) || 0, result.name);
                            });
                            item.appendChild(choice);
                            found.appendChild(item);
                        });
                    }).fail(function () {
                        if (mine === asked) {
                            said.textContent = L.failed;
                        }
                    });
                }, 250);
            });

            metric.addEventListener("change", redraw);

            row.appendChild(text);
            row.appendChild(input);
            row.appendChild(chosen);
            row.appendChild(found);
            row.appendChild(said);
            form.appendChild(row);
            redraw();
            return value;
        }

        var name = field("name", L.name, el("input", "form-control form-control-sm"));
        name.type = "text";
        name.maxLength = 60;
        name.required = true;
        var metric = field("metric", L.metric, select(data.metrics));
        var only = narrowField();
        var target = field("target", L.target, el("input", "form-control form-control-sm"));
        target.type = "number";
        target.min = "1";
        // The server drops a goal above this target (pg_dashboard_v2_goals_clean()).
        target.max = "1000000000";
        target.step = "1";
        target.required = true;
        var span = segment(data.spans || {}, "month");

        var actions = el("div", "pg-dash-goal-actions");
        var keep = el("button", "pg-button pg-button-fill pg-button-sm", L.save);
        keep.type = "submit";
        var stop = button("pg-button pg-button-quiet pg-button-sm", L.cancel);
        actions.appendChild(keep);
        actions.appendChild(stop);
        form.appendChild(actions);
        form.appendChild(note);

        stop.addEventListener("click", function () {
            pgDash.reload(entry);
        });

        // A name of spaces only passes "required" but the server drops the
        // goal, so it is refused here with a message.
        name.addEventListener("input", function () {
            name.setCustomValidity("");
        });

        form.addEventListener("submit", function (event) {
            event.preventDefault();
            if (name.value.trim() === "") {
                name.setCustomValidity(L.named || "");
                name.reportValidity();
                return;
            }
            var goal = {
                name: name.value.trim(),
                metric: metric.value,
                target: parseInt(target.value, 10) || 0,
                span: span.key
            };
            if (only.id && (data.narrow || {})[metric.value]) {
                goal.only = only.id;
            }
            var goals = list.concat([goal]);
            keep.disabled = true;
            save("goals", goals, function () {
                pgDash.reload(entry);
            }, function (message) {
                keep.disabled = false;
                note.textContent = message || L.failed;
            });
        });

        body.appendChild(form);
        name.focus();
    }

    // The goals list after the drawn goals were put in a new order: order
    // holds their indexes in the list as it was. Pure.
    function goalsReordered(stored, order) {
        return order.map(function (index) {
            return stored[index];
        });
    }

    // Reordering the goals of one list: a drag on a grip (a hold first on a
    // touch screen) or the arrow keys on it, Left and Up earlier, Right and
    // Down later. moved(item, grip) runs after each move; until(item) tells
    // how many items from the start a move may reach.
    function goalSorter(list, moved, until) {
        function items() {
            return Array.prototype.slice.call(list.querySelectorAll(":scope > [data-goal]"));
        }

        function step(item, by, grip) {
            var all = items();
            var at = all.indexOf(item);
            var to = at + by;
            var last = Math.min(all.length, until ? until() : all.length) - 1;
            if ((at < 0) || (to < 0) || (to > last)) {
                return;
            }
            list.insertBefore(item, (by > 0) ? all[to].nextSibling : all[to]);
            grip.focus();
            moved(item, grip);
        }

        function drag(event, item, grip) {
            if ((event.pointerType === "mouse") && (event.button !== 0)) {
                return;
            }

            var touch = event.pointerType !== "mouse";
            var x = event.clientX;
            var y = event.clientY;
            var active = false;
            var target = null;
            var timer = touch ? window.setTimeout(begin, 200) : null;

            grip.setPointerCapture(event.pointerId);

            function begin() {
                active = true;
                item.classList.add("pg-dash-goal-dragging");
            }

            function over(next) {
                if (target) {
                    target.classList.remove("pg-dash-goal-drop");
                }
                target = next;
                if (target) {
                    target.classList.add("pg-dash-goal-drop");
                }
            }

            function onMove(e) {
                var far = Math.abs(e.clientX - x) + Math.abs(e.clientY - y) > 5;
                if (!active) {
                    if (far && touch) {
                        end(false);
                    } else if (far) {
                        begin();
                    }
                    return;
                }
                e.preventDefault();
                var under = document.elementFromPoint(e.clientX, e.clientY);
                var box = under && under.closest("[data-goal]");
                over((box && (box !== item) && (box.parentNode === list) && !box.hidden) ? box : null);
            }

            function end(drop) {
                window.clearTimeout(timer);
                grip.removeEventListener("pointermove", onMove);
                grip.removeEventListener("pointerup", onUp);
                grip.removeEventListener("pointercancel", onCancel);
                item.classList.remove("pg-dash-goal-dragging");
                if (drop && active && target) {
                    var all = items();
                    var later = all.indexOf(item) < all.indexOf(target);
                    list.insertBefore(item, later ? target.nextSibling : target);
                    moved(item, grip);
                }
                over(null);
            }

            function onUp() {
                end(true);
            }

            function onCancel() {
                end(false);
            }

            grip.addEventListener("pointermove", onMove);
            grip.addEventListener("pointerup", onUp);
            grip.addEventListener("pointercancel", onCancel);
        }

        return function (item, grip) {
            grip.addEventListener("keydown", function (event) {
                var by = {ArrowLeft: -1, ArrowUp: -1, ArrowRight: 1, ArrowDown: 1}[event.key];
                if (by) {
                    event.preventDefault();
                    step(item, by, grip);
                }
            });
            grip.addEventListener("pointerdown", function (event) {
                drag(event, item, grip);
            });
        };
    }

    // One goal: its ring over its name, figure and toned state; with the
    // grip and Remove when the dashboard is not locked.
    function goalItem(goal, data, state, className) {
        var el = pgDash.el;
        var L = data.labels;
        var item = el("li", className);
        item.setAttribute("data-goal", String(goal.index));
        item.appendChild(ring(goal.ring, goal.label, goal.pct, goal.tone));

        var main = el("div", "pg-dash-goal-main");
        main.appendChild(el("span", "pg-dash-goal-name", goal.name));
        main.appendChild(el("span", "pg-dash-goal-figure", goal.value + " " + goal.of));
        if (goal.only) {
            main.appendChild(el("span", "pg-dash-item-note pg-dash-goal-only-note", goal.only));
        }
        var tone = el("span", "pg-dash-item-note", goal.note);
        tone.setAttribute("data-tone", goal.tone);
        main.appendChild(tone);
        item.appendChild(main);

        if (data.locked) {
            return item;
        }

        var grip = button("pg-icon-button pg-dash-goal-grip", "", fill(L.move, goal.name));
        grip.setAttribute("aria-describedby", state.hintId);
        grip.appendChild(icon("bi-grip-vertical"));
        item.appendChild(grip);

        var remove = button("btn btn-icon btn-sm pg-dash-goal-remove", "", fill(L.remove, goal.name));
        remove.appendChild(icon("bi-x-lg"));
        remove.addEventListener("click", function () {
            var index = parseInt(item.getAttribute("data-goal"), 10);
            remove.disabled = true;
            state.write(state.stored.filter(function (_goal, i) {
                return i !== index;
            }), function () {
                state.removed(item, index);
            }, function () {
                remove.disabled = false;
            });
        });
        item.appendChild(remove);

        return {item: item, grip: grip};
    }

    pgDash.renderers.goals = function (body, data, entry) {
        var el = pgDash.el;
        var L = data.labels || {};
        var goals = data.goals || [];
        var note = status();
        var hint = el("span", "visually-hidden", L.hint);
        // The list the card edits holds the drawn goals only, each at its
        // drawn place: a save drops a goal the person can no longer count
        // anyway (pg_dashboard_v2_goals_clean()).
        var state = {
            stored: goals.map(function (goal) {
                return (data.stored || [])[goal.index];
            }).filter(Boolean),
            hintId: "pg_dash_goals_hint_" + entry.id,
            busy: false,
            queue: []
        };

        hint.id = state.hintId;

        // Saves go one at a time, in the order made. The list is taken at
        // once, so a second move reads the order the first one made; a
        // refused one puts back the list before it.
        state.write = function (value, done, failed) {
            state.queue.push({value: value, before: state.stored, done: done, failed: failed});
            state.stored = value;
            if (!state.busy) {
                next();
            }
        };

        function next() {
            var job = state.queue.shift();
            if (!job) {
                return;
            }
            state.busy = true;
            note.textContent = "";
            save("goals", job.value, function () {
                state.busy = false;
                job.done();
                next();
            }, function (message) {
                // A refused list ends the ones made after it.
                state.busy = false;
                state.stored = job.before;
                state.queue = [];
                note.textContent = message || L.failed;
                if (job.failed) {
                    job.failed();
                }
                next();
            });
        }

        state.removed = function () {
            pgDash.reload(entry);
        };

        if (!goals.length) {
            body.appendChild(el("p", "pg-dash-item-none", L.none));
        }

        var list = el("ul", "pg-dash-goals");
        var more = el("li", "pg-dash-goal-more");
        var moreButton = button("pg-button pg-button-ghost pg-button-sm pg-dash-goal-more-btn", "");
        more.appendChild(moreButton);
        var shown = goals.length;

        // How many goals the card holds: two rows of as many rings as its
        // width takes (the stylesheet sizes the ring by the card's width).
        // Past that the last place says "+{n} more" and opens the list.
        function fit() {
            if (!list.isConnected) {
                return;
            }
            var columns = window.getComputedStyle(list).gridTemplateColumns.split(" ").filter(Boolean).length || 1;
            var room = columns * 2;
            var items = list.querySelectorAll(":scope > [data-goal]");
            shown = (items.length > room) ? room - 1 : items.length;
            items.forEach(function (item, i) {
                item.hidden = i >= shown;
            });
            more.hidden = items.length <= room;
            moreButton.textContent = fill(L.more, String(items.length - shown));
            moreButton.setAttribute("aria-label", fill(L.all, String(items.length)));
        }

        // After a move: the new place is read out and the order saved.
        function moved(drawnList) {
            return function (item) {
                var all = Array.prototype.slice.call(drawnList.querySelectorAll(":scope > [data-goal]"));
                var order = all.map(function (node) {
                    return parseInt(node.getAttribute("data-goal"), 10);
                });
                var next = goalsReordered(state.stored, order);
                announce(String(L.place || "").replace("{position}", String(all.indexOf(item) + 1)).replace("{total}", String(all.length)));
                all.forEach(function (node, i) {
                    node.setAttribute("data-goal", String(i));
                });
                state.write(next, function () {}, function () {
                    pgDash.reload(entry);
                });
            };
        }

        var sortCard = goalSorter(list, moved(list), function () {
            return shown;
        });

        goals.forEach(function (goal, i) {
            goal = Object.assign({}, goal, {index: i});
            var made = goalItem(goal, data, state, "pg-dash-goal");
            (made.item || made).pgGoal = goal;
            if (made.item) {
                sortCard(made.item, made.grip);
                list.appendChild(made.item);
            } else {
                list.appendChild(made);
            }
        });
        more.hidden = true;
        list.appendChild(more);
        body.appendChild(list);
        body.appendChild(hint);

        moreButton.addEventListener("click", function () {
            goalsDrawer(data, entry, state, moved, moreButton);
        });

        if (typeof window.ResizeObserver === "function") {
            var watch = new window.ResizeObserver(function () {
                if (!list.isConnected) {
                    watch.disconnect();
                    return;
                }
                fit();
            });
            watch.observe(list);
        }
        window.requestAnimationFrame(fit);

        if (!data.locked && (state.stored.length < (data.most || 12)) && Object.keys(data.metrics || {}).length) {
            var add = button("btn btn-outline theme-secondary btn-sm pg-dash-personal-add", " " + L.add);
            add.insertBefore(icon("bi-plus-lg"), add.firstChild);
            add.addEventListener("click", function () {
                add.remove();
                goalForm(body, data, entry, state.stored);
            });
            body.appendChild(add);
        }
        body.appendChild(note);
    };

    // Every goal as a list in the dashboard's drawer, from the side (a
    // sheet from the bottom on a phone): moved and removed as on the card;
    // the card is drawn again when it closes.
    function goalsDrawer(data, entry, state, moved, opener) {
        var el = pgDash.el;
        var L = data.labels;
        var old = document.getElementById("pg_dash_goals_all");
        if (old) {
            old.remove();
        }

        var phone = window.matchMedia("(max-width: 575.98px)").matches;
        var root = el("dialog", "drawer pg-dash-goals-drawer " + (phone ? "drawer-bottom" : "drawer-end"));
        root.id = "pg_dash_goals_all";
        root.style.width = "min(420px,100%)";
        root.style.setProperty("--pg-drawer-height", "88vh");
        root.setAttribute("aria-labelledby", "pg_dash_goals_all_title");

        var header = el("div", "drawer-header");
        var title = el("h5", "drawer-title mb-0 flex-grow-1", L.title);
        title.id = "pg_dash_goals_all_title";
        header.appendChild(title);
        var close = el("button", "btn-close ms-auto");
        close.type = "button";
        close.setAttribute("data-bs-dismiss", "drawer");
        close.setAttribute("aria-label", L.close);
        header.appendChild(close);
        root.appendChild(header);

        var body = el("div", "drawer-body flex-grow-1 overflow-auto");
        var list = el("ul", "pg-dash-goals-all");
        var drawerState = {
            hintId: state.hintId + "_all",
            write: state.write,
            removed: function (item, index) {
                item.remove();
                list.querySelectorAll(":scope > [data-goal]").forEach(function (node) {
                    var at = parseInt(node.getAttribute("data-goal"), 10);
                    if (at > index) {
                        node.setAttribute("data-goal", String(at - 1));
                    }
                });
            },
            get stored() {
                return state.stored;
            }
        };
        var hint = el("span", "visually-hidden", L.hint);
        hint.id = drawerState.hintId;
        var sortAll = goalSorter(list, moved(list));

        // In the card's order, which a move on the card may have changed:
        // each card item carries its goal and its stored index now.
        opener.closest(".pg-dash-goals").querySelectorAll(":scope > [data-goal]").forEach(function (node) {
            var goal = Object.assign({}, node.pgGoal, {index: parseInt(node.getAttribute("data-goal"), 10)});
            var made = goalItem(goal, data, drawerState, "pg-dash-goal pg-dash-goal-row");
            if (made.item) {
                sortAll(made.item, made.grip);
                list.appendChild(made.item);
            } else {
                list.appendChild(made);
            }
        });
        body.appendChild(list);
        body.appendChild(hint);
        root.appendChild(body);

        pgUI.drawer.on(root, "hidden", function () {
            root.remove();
            pgDash.reload(entry);
        });

        document.body.appendChild(root);
        pgUI.drawer.show(root);
    }

    // ── Pinned ─────────────────────────────────────────────────────────────

    // Folds text as the header search does (pgFoldTR in backend.js).
    function fold(text) {
        return (typeof window.pgFoldTR === "function") ? window.pgFoldTR(text) : String(text).toLowerCase();
    }

    // Whether a screen shortcut answers the query. The search sends the
    // role's whole shortcut list unfiltered; the header search keeps those
    // whose keys start with the query (or the query with them), and so does
    // this, the label read as one more key and searched anywhere.
    function pinActionMatches(query, action) {
        var q = fold(query);
        if (fold(action.label || "").indexOf(q) !== -1) {
            return true;
        }
        return (action.keys || []).some(function (word) {
            var k = fold(word);
            return (k !== "") && ((k.indexOf(q) === 0) || (q.indexOf(k) === 0));
        });
    }

    // Whether a pin is already stored, so it is not offered again.
    function pinStored(stored, pin) {
        return (stored || []).some(function (old) {
            return old && (old.t === pin.t) && ((pin.t === "screen") ? (old.u === pin.u) : (String(old.id) === String(pin.id)));
        });
    }

    // What the panel's search found, as pins: the screen shortcuts that match
    // the query (three at most, so records keep their place) and the records
    // of a type a pin may open, none of them already pinned.
    function pinChoices(answer, types, query, stored) {
        var out = [];
        ((answer && answer.actions) || []).forEach(function (action) {
            var url = String(action.url || "").split("/").pop();
            var pin = {t: "screen", u: url, l: action.label, i: action.icon};
            if (url && (out.length < 3) && pinActionMatches(query, action) && !pinStored(stored, pin)) {
                out.push({pin: pin, text: action.label, icon: action.icon || "bi-window"});
            }
        });
        ((answer && answer.results) || []).forEach(function (result) {
            var pin = {t: result.type, id: result.id, l: result.name};
            if ((types.indexOf(result.type) !== -1) && !pinStored(stored, pin)) {
                out.push({pin: pin, text: result.name, note: result.sub || "", icon: ""});
            }
        });
        return out;
    }

    function pinSearch(body, data, entry) {
        var el = pgDash.el;
        var L = data.labels;
        var box = el("div", "pg-dash-pin-search");
        var label = el("label", "visually-hidden", L.search);
        label.setAttribute("for", "pg_dash_pin_search");
        var input = el("input", "form-control form-control-sm");
        input.type = "search";
        input.id = "pg_dash_pin_search";
        input.placeholder = L.search;
        input.autocomplete = "off";
        var found = el("ul", "pg-dash-pin-found");
        var note = status();
        var stop = button("btn btn-outline theme-secondary btn-sm", L.cancel);
        var timer = null;
        var asked = 0;

        stop.addEventListener("click", function () {
            pgDash.reload(entry);
        });

        function show(choices) {
            found.textContent = "";
            if (!choices.length) {
                note.textContent = L.nothing;
                return;
            }
            note.textContent = "";
            choices.slice(0, 8).forEach(function (choice) {
                var item = el("li");
                var pick = button("pg-dash-pin-choice", "");
                if (choice.icon) {
                    pick.appendChild(icon(choice.icon));
                }
                pick.appendChild(el("span", "pg-dash-pin-choice-text", choice.text));
                if (choice.note) {
                    pick.appendChild(el("span", "pg-dash-pin-choice-note", choice.note));
                }
                pick.addEventListener("click", function () {
                    pick.disabled = true;
                    save("pins", (data.stored || []).concat([choice.pin]), function () {
                        pgDash.reload(entry);
                    }, function (message) {
                        pick.disabled = false;
                        note.textContent = message || L.failed;
                    });
                });
                item.appendChild(pick);
                found.appendChild(item);
            });
        }

        input.addEventListener("input", function () {
            window.clearTimeout(timer);
            var query = input.value.trim();
            if (query.length < 2) {
                found.textContent = "";
                note.textContent = "";
                return;
            }
            timer = window.setTimeout(function () {
                var mine = ++asked;
                $.ajax({
                    contentType: "application/json",
                    url: "api.php",
                    data: JSON.stringify({action: "backend_search", search: query, offset: 0}),
                    type: "POST",
                    dataType: "json"
                }).done(function (answer) {
                    if (mine === asked) {
                        show(pinChoices(answer, data.types || [], query, data.stored));
                    }
                }).fail(function () {
                    if (mine === asked) {
                        note.textContent = L.failed;
                    }
                });
            }, 250);
        });

        box.appendChild(label);
        box.appendChild(input);
        box.appendChild(found);
        box.appendChild(note);
        box.appendChild(stop);
        body.appendChild(box);
        input.focus();
    }

    pgDash.renderers.pins = function (body, data, entry) {
        var el = pgDash.el;
        var L = data.labels || {};
        var stored = data.stored || [];
        var note = status();

        if (!(data.pins || []).length) {
            body.appendChild(el("p", "pg-dash-item-none", L.none));
        }

        var list = el("ul", "pg-dash-pins");
        (data.pins || []).forEach(function (pin, index) {
            var item = el("li", "pg-dash-pin");
            var open = el("a", "pg-dash-pin-link");
            open.href = pin.url;
            open.appendChild(icon(pin.icon));
            open.appendChild(el("span", "pg-dash-pin-text", pin.text));
            open.title = pin.text;
            item.appendChild(open);

            if (!data.locked) {
                var remove = button("btn btn-icon btn-sm pg-dash-pin-remove", "", fill(L.remove, pin.text));
                remove.appendChild(icon("bi-x-lg"));
                remove.addEventListener("click", function () {
                    remove.disabled = true;
                    save("pins", stored.filter(function (_pin, i) {
                        return i !== index;
                    }), function () {
                        pgDash.reload(entry);
                    }, function (message) {
                        remove.disabled = false;
                        note.textContent = message || L.failed;
                    });
                });
                item.appendChild(remove);
            }
            list.appendChild(item);
        });
        body.appendChild(list);

        if (!data.locked) {
            if (stored.length < (data.most || 8)) {
                var add = button("btn btn-outline theme-secondary btn-sm pg-dash-personal-add", " " + L.add);
                add.insertBefore(icon("bi-plus-lg"), add.firstChild);
                // Beside pins the button is the grid's last, dashed tile.
                var slot = (data.pins || []).length ? el("li", "pg-dash-pin-adder") : null;
                add.addEventListener("click", function () {
                    (slot || add).remove();
                    pinSearch(body, data, entry);
                });
                if (slot) {
                    slot.appendChild(add);
                    list.appendChild(slot);
                } else {
                    body.appendChild(add);
                }
            } else {
                body.appendChild(el("p", "pg-dash-personal-hint", L.full));
            }
        }
        body.appendChild(note);
    };

    // ── My notes ───────────────────────────────────────────────────────────

    // A shortcut to My Notes: the box adds a note there through the notes'
    // own save (the ws_note_save action, as the header's quick note does),
    // and the latest notes, title and date, open on the My Notes screen.
    function noteRow(row, L) {
        var el = pgDash.el;
        var item = el("li", "pg-dash-item");
        var open = el("a", "pg-dash-item-link");
        open.href = row.url;
        if (row.locked) {
            var lock = el("i", "bi bi-lock pg-dash-notes-lock");
            lock.setAttribute("role", "img");
            lock.setAttribute("aria-label", L.locked);
            open.appendChild(lock);
        }
        var main = el("span", "pg-dash-item-main");
        main.appendChild(el("span", "pg-dash-item-text", row.text));
        main.appendChild(el("span", "pg-dash-item-note", row.note));
        open.appendChild(main);
        open.title = row.text;
        item.appendChild(open);
        return item;
    }

    pgDash.renderers.notes = function (body, data, entry) {
        var el = pgDash.el;
        var L = data.labels || {};
        var shown = data.shown || 5;
        var id = "pg_dash_notes_" + entry.id;
        var form = el("form", "pg-dash-notes-add");
        var box = el("textarea", "form-control pg-dash-notes");
        var hint = el("p", "pg-dash-personal-hint pg-dash-notes-hint", L.hint);
        var tools = el("div", "pg-dash-notes-tools");
        var keep = el("button", "btn btn-solid theme-primary btn-sm", L.save);
        var stop = button("btn btn-outline theme-secondary btn-sm", L.cancel);
        var note = status("pg-dash-notes-status");
        var list = el("ul", "pg-dash-items pg-dash-notes-list");
        var none = el("p", "pg-dash-item-none", L.none);
        var saving = false;

        form.noValidate = true;
        box.id = id;
        box.name = "body";
        box.rows = 1;
        box.maxLength = data.most || 60000;
        box.placeholder = L.label;
        box.setAttribute("aria-label", L.label);
        hint.id = id + "_hint";
        box.setAttribute("aria-describedby", hint.id);
        keep.type = "submit";

        // One line until it is used; it grows to room enough to write in,
        // and an empty box left goes back to one line.
        function grow(open) {
            form.classList.toggle("is-open", open);
            box.rows = open ? 4 : 1;
        }

        function say(message, noteId) {
            note.textContent = message || "";
            if (noteId) {
                var link = el("a", "", L.open);
                link.href = data.note_url + encodeURIComponent(noteId);
                note.appendChild(document.createTextNode(" "));
                note.appendChild(link);
            }
        }

        function add(made) {
            list.insertBefore(noteRow({
                id: made.id,
                text: made.name,
                note: made.updated,
                url: data.note_url + encodeURIComponent(made.id),
                locked: false
            }, L), list.firstChild);
            while (list.children.length > shown) {
                list.removeChild(list.lastChild);
            }
            none.remove();
        }

        function save() {
            var text = box.value.replace(/\s+$/, "");
            if (saving) {
                return;
            }
            if (text.trim() === "") {
                box.focus();
                return;
            }
            saving = true;
            keep.disabled = true;
            say("");
            $.ajax({
                contentType: "application/json",
                url: data.api || "api.php",
                data: JSON.stringify({
                    action: "ws_note_save",
                    token: (typeof software_token !== "undefined") ? software_token : "",
                    title: "",
                    body: text
                }),
                type: "POST",
                dataType: "json"
            }).done(function (answer) {
                var made = (answer && answer.status === "success" && answer.data) ? answer.data.note : null;
                if (made && made.id) {
                    box.value = "";
                    grow(false);
                    add(made);
                    say(L.saved, made.id);
                    return;
                }
                say((answer && answer.message) || L.failed);
            }).fail(function () {
                say(L.failed);
            }).always(function () {
                saving = false;
                keep.disabled = false;
            });
        }

        box.addEventListener("focus", function () {
            grow(true);
        });
        box.addEventListener("input", function () {
            if (note.textContent !== "") {
                say("");
            }
        });
        box.addEventListener("keydown", function (event) {
            if ((event.ctrlKey || event.metaKey) && (event.key === "Enter")) {
                event.preventDefault();
                save();
            }
        });
        form.addEventListener("focusout", function (event) {
            if (!form.contains(event.relatedTarget) && (box.value.trim() === "")) {
                grow(false);
            }
        });
        form.addEventListener("submit", function (event) {
            event.preventDefault();
            save();
        });
        stop.addEventListener("click", function () {
            box.value = "";
            grow(false);
            say("");
        });

        tools.appendChild(keep);
        tools.appendChild(stop);
        tools.appendChild(hint);
        form.appendChild(box);
        form.appendChild(tools);
        form.appendChild(note);
        body.appendChild(form);

        (data.rows || []).forEach(function (row) {
            list.appendChild(noteRow(row, L));
        });
        body.appendChild(list);
        if (!(data.rows || []).length) {
            body.appendChild(none);
        }
        link(body, data.url, data.link);
    };

    // ── Performance ────────────────────────────────────────────────────────

    pgDash.renderers.perf = function (body, data) {
        var el = pgDash.el;
        var top = el("div", "pg-dash-perf");
        top.appendChild(ring(data.ring, data.ring_label, data.ring_text, data.grade_tone));

        var main = el("div", "pg-dash-perf-main");
        var grade = el("span", "pg-dash-perf-grade", data.grade);
        grade.setAttribute("data-tone", data.grade_tone || "");
        main.appendChild(grade);
        main.appendChild(el("span", "pg-dash-perf-note", data.grade_note));
        main.appendChild(el("span", "pg-dash-perf-note", data.ring_label));
        top.appendChild(main);
        body.appendChild(top);

        body.appendChild(pgDash.tiles(data.tiles));
        body.appendChild(pgDash.rows(data.rows_title, data.rows));
        link(body, data.url, data.link);
    };
})();
