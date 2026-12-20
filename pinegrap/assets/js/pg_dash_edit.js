/**
 * Pinegrap - Enterprise Website Platform
 *
 * The new dashboard's edit mode (includes/dashboard/v2/page.php). "Edit
 * dashboard" in the switch row, or a card's "…" button, opens it: the edit
 * bar (presets, Back to default, Cancel, Save), a grip, a tool row and
 * settings on every card, the greeting's shortcuts and tiles and the System
 * Status card's Hide. Cancel puts back the state taken on entry; Save sends
 * the layout to api.php's dashboard_layout_save. Leaving the page with
 * changes not saved asks first. Every text comes from the page's config.
 *
 * Outside edit mode a card's period pill, and Card settings from its menu
 * (a popover on the card, a sheet on a phone), save the layout at once.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    "use strict";

    var pgDash = window.pgDash = window.pgDash || {};
    var el = pgDash.el;

    var config = null;
    var S = {};
    var root = null;
    var grid = null;
    var bar = null;
    // The preset row: inside the bar, or a row of the page under it on a
    // phone, where only the band with Cancel and Save sticks.
    var presetRow = null;
    var barEnd = null;
    var watchers = [];

    // What is saved besides the cards: the preset, the top-section
    // switches, the shortcuts and the tiles.
    var state = null;
    var editing = false;
    // Taken on entry: the layout as saved and the grid's own entries.
    var snapshot = null;
    var entries = null;
    var greetingCopy = null;
    var greetingDirty = false;

    function fmt(text, one, two) {
        return String(text || "").replace("{var:1}", one).replace("{var:2}", two);
    }

    function copy(value) {
        return JSON.parse(JSON.stringify(value));
    }

    // The side panel (pg_dash_panel.js) follows the edit mode through
    // pgDash.panel: opened, closed, cancel, saved and changed (the grid or
    // the top section changed here).
    function hook(name) {
        if (name === "changed") {
            showStatus();
        }
        if (pgDash.panel && (typeof pgDash.panel[name] === "function")) {
            pgDash.panel[name]();
        }
    }

    // The look the panel changed, or null when it is untouched.
    function panelLook() {
        return (pgDash.panel && (typeof pgDash.panel.look === "function")) ? pgDash.panel.look() : null;
    }

    function announce(text) {
        if (typeof window.pgAnnounce === "function") {
            window.pgAnnounce(text);
        }
    }

    function button(className, text, label) {
        var node = el("button", className, text);
        node.type = "button";
        if (label) {
            node.setAttribute("aria-label", label);
        }
        return node;
    }

    function icon(name) {
        var node = el("i", "bi " + name);
        node.setAttribute("aria-hidden", "true");
        return node;
    }

    // ── The layout ─────────────────────────────────────────────────────────

    function current() {
        return {
            v: 1,
            preset: state.preset,
            cards: pgDash.layout().map(function (entry) {
                var out = {id: entry.id, w: entry.w, per: entry.per === null ? 0 : entry.per, cmp: entry.cmp, badge: entry.badge ? 1 : 0};
                // Only the parts the person switched (pg_dashboard_v2_layout_clean()).
                if (entry.parts && Object.keys(entry.parts).length) {
                    out.parts = copy(entry.parts);
                }
                return out;
            }),
            top: state.top,
            actions: state.actions,
            tiles: state.tiles
        };
    }

    function dirty() {
        return editing && (greetingDirty || (panelLook() !== null) || (JSON.stringify(current()) !== JSON.stringify(snapshot)));
    }

    // The saves in the order they were made: a second choice sent while
    // the first is under way waits for its answer, so the server never
    // stores the earlier one last.
    var saving = null;

    function post(data) {
        var send = function () {
            return $.ajax({
                contentType: "application/json",
                url: "api.php",
                data: JSON.stringify(data),
                type: "POST",
                dataType: "json"
            });
        };
        var request = saving ? saving.then(send, send) : send();
        saving = request;
        request.always(function () {
            if (saving === request) {
                saving = null;
            }
        });
        return request;
    }

    // card: the one card whose settings changed outside edit mode (its
    // period, Card settings, Remove, Undo). The server then changes only
    // that card in the stored layout, so a tab opened before another one
    // saved never puts its old arrangement back.
    function save(quiet, saveButton, onFail, onDone, card) {
        // Save rests while its request runs, which drops the focus to the
        // page; a failed save gives it back.
        var had = !!saveButton && (document.activeElement === saveButton);

        if (saveButton) {
            saveButton.disabled = true;
        }

        var data = {action: "dashboard_layout_save", token: software_token, layout: current()};
        var look = editing ? panelLook() : null;

        if (card && !editing) {
            data.card = card;
        }

        // The look is sent only once the person picked one; until then the
        // site's Appearance values keep reaching them.
        if (look) {
            data.look = look;
        }

        post(data).done(function (answer) {
            if (!answer || answer.status !== "success") {
                failed(answer && answer.message);
                if (onFail) {
                    onFail();
                }
            } else if (!quiet) {
                saved();
            } else if (onDone) {
                onDone();
            }
        }).fail(function () {
            failed();
            if (onFail) {
                onFail();
            }
        }).always(function () {
            if (saveButton) {
                saveButton.disabled = false;
                if (had && saveButton.isConnected && (!document.activeElement || (document.activeElement === document.body))) {
                    saveButton.focus();
                }
            }
        });
    }

    function failed(message) {
        if (typeof window.pgToast === "function") {
            window.pgToast({variant: "danger", message: message || S.failed});
        }
    }

    // The greeting's figures and counts are drawn by the server, so a
    // changed greeting is shown by loading the page again.
    function saved() {
        hook("saved");

        if (greetingDirty) {
            editing = false;
            window.location.reload();
            return;
        }

        leave();
        config.edit.actions = state.actions;
        config.edit.tiles = state.tiles;

        var row = document.getElementById("pg_dash_switch_row");
        var chip = el("span", "pg-dash-saved", S.saved);
        chip.setAttribute("role", "status");
        chip.prepend(icon("bi-check2"));
        (row.querySelector(".pg-dash-switch-end") || row).prepend(chip);
        window.setTimeout(function () {
            chip.remove();
        }, 4000);
    }

    // ── Entering and leaving ───────────────────────────────────────────────

    function enter(cardId, keepInView) {
        if (config.edit.locked) {
            return;
        }

        // An Undo left from a removal would put a card back into the
        // layout being edited; a card's settings popover gives way to the
        // settings under its tool row.
        undoClose();
        popClose(true);

        if (!editing) {
            editing = true;
            snapshot = copy(current());
            entries = copy(pgDash.layout());
            greetingDirty = false;

            var greeting = root.querySelector(".pg-dash-greeting");
            greetingCopy = greeting ? greeting.cloneNode(true) : null;

            root.classList.add("pg-dash-editing");
            root.querySelector(".pg-dash-top").before(drawBar());
            editButton(true);
            decorateAll();
            drawGreeting();
            drawStatus();
            hook("opened");
            watch();
        }

        if (cardId && pgDash.frame(cardId) && keepInView) {
            // The card's grip takes the focus; the card stays in view under
            // the bar (its scroll-margin-top in edit mode).
            var item = pgDash.frame(cardId);
            var grip = item.box.querySelector(".pg-dash-grip");
            if (grip) {
                grip.focus({preventScroll: true});
            }
            item.box.scrollIntoView({block: "start"});
        } else if (cardId && pgDash.frame(cardId)) {
            openSettings(pgDash.frame(cardId), true);
        } else {
            bar.querySelector(".pg-dash-bar-title").focus();
        }
    }

    function leave() {
        hook("closed");
        editing = false;
        snapshot = null;
        root.classList.remove("pg-dash-editing");
        unwatch();

        if (bar) {
            bar.remove();
            presetRow.remove();
            bar = null;
            presetRow = null;
            barEnd = null;
        }

        pgDash.layout().forEach(function (entry) {
            var item = pgDash.frame(entry.id);
            item.box.querySelectorAll(".pg-dash-grip, .pg-dash-tools, .pg-dash-settings").forEach(function (node) {
                node.remove();
            });
            item.body.inert = false;
        });

        var greeting = root.querySelector(".pg-dash-greeting");
        if (greeting && greetingCopy) {
            greeting.replaceWith(greetingCopy);
        }
        greetingCopy = null;

        drawStatus();
        editButton(false);
        document.getElementById("pg_dash_edit_btn").focus();
    }

    function cancel() {
        state.preset = snapshot.preset;
        state.top = copy(snapshot.top);
        state.actions = copy(snapshot.actions);
        state.tiles = copy(snapshot.tiles);
        pgDash.place(entries);
        hook("cancel");
        leave();
    }

    function editButton(hidden) {
        var node = document.getElementById("pg_dash_edit_btn");
        if (node) {
            node.hidden = hidden;
        }

        // The new/old switch would reload the page and drop the unsaved
        // layout, so it rests while the dashboard is edited.
        var toggle = document.getElementById("pg_dash_switch");
        if (toggle) {
            toggle.disabled = hidden;
        }
    }

    // ── The edit bar ───────────────────────────────────────────────────────

    function drawBar() {
        bar = el("section", "card pg-dash-bar");
        bar.setAttribute("aria-labelledby", "pg_dash_bar_title");

        var mark = el("span", "pg-dash-bar-icon");
        mark.setAttribute("aria-hidden", "true");
        mark.appendChild(icon("bi-pencil"));
        bar.appendChild(mark);

        var text = el("div", "pg-dash-bar-text");
        // The phone band shows the short title; the long one stays the
        // heading's name for a screen reader.
        var title = el("h2", "pg-dash-bar-title");
        title.id = "pg_dash_bar_title";
        title.tabIndex = -1;
        title.appendChild(el("span", "pg-dash-bar-title-long", S.editing));
        title.appendChild(el("span", "pg-dash-bar-title-short", S.editing_short)).setAttribute("aria-hidden", "true");
        text.appendChild(title);
        var hint = el("p", "pg-dash-bar-hint", S.hint);
        hint.id = "pg_dash_edit_hint";
        text.appendChild(hint);
        var status = el("p", "pg-dash-bar-status", S.unsaved);
        status.setAttribute("role", "status");
        status.hidden = true;
        text.appendChild(status);
        bar.appendChild(text);

        var presets = presetRow = el("div", "pg-dash-bar-presets");
        var presetId = "pg_dash_preset_label";
        presets.appendChild(el("span", "pg-dash-bar-label", S.preset)).id = presetId;
        var group = el("div", "btn-group btn-group-sm pg-dash-segment");
        group.setAttribute("role", "group");
        group.setAttribute("aria-labelledby", presetId);

        Object.keys(config.edit.presets).forEach(function (key) {
            var pick = button("btn btn-outline theme-secondary", config.edit.presets[key].title);
            pick.setAttribute("data-preset", key);
            pick.setAttribute("aria-pressed", key === state.preset ? "true" : "false");
            pick.addEventListener("click", function () {
                usePreset(key);
            });
            group.appendChild(pick);
        });
        presets.appendChild(group);
        var reset = button("pg-dash-btn", S["default"]);
        reset.addEventListener("click", backToDefault);
        presets.appendChild(reset);
        bar.appendChild(presets);

        var end = barEnd = el("div", "pg-dash-bar-end");
        var stop = button("pg-dash-btn", S.cancel);
        stop.addEventListener("click", cancel);
        var keep = button("pg-dash-btn pg-dash-btn-main", S.save);
        keep.addEventListener("click", function () {
            save(false, keep);
        });
        end.appendChild(stop);
        end.appendChild(keep);
        bar.appendChild(end);

        return bar;
    }

    // Under the title: the hint until something differs from what was
    // saved (the test the leave warning uses), then "Unsaved changes".
    function showStatus() {
        if (!bar) {
            return;
        }
        var changed = dirty();
        bar.querySelector(".pg-dash-bar-hint").hidden = changed;
        bar.querySelector(".pg-dash-bar-status").hidden = !changed;
    }

    // The bar sticks under the top bar; its height places the side panel
    // under it, the stuck state gives it its shadow, and a dashboard as
    // narrow as a phone takes the preset row out of the band.
    function watch() {
        var measure = function () {
            if (bar) {
                root.style.setProperty("--pg-dash-bar-h", bar.offsetHeight + "px");
            }
        };
        var stuck = function () {
            if (bar) {
                var top = parseFloat(window.getComputedStyle(bar).top) || 0;
                bar.classList.toggle("is-stuck", (window.scrollY > 0) && (bar.getBoundingClientRect().top <= top + 1));
            }
        };
        var rows = function () {
            if (!bar) {
                return;
            }
            var rem = parseFloat(window.getComputedStyle(document.documentElement).fontSize) || 16;
            var style = window.getComputedStyle(root);
            var width = root.clientWidth - (parseFloat(style.paddingLeft) || 0) - (parseFloat(style.paddingRight) || 0);
            var phone = width < 38 * rem;
            if (phone && presetRow.parentNode !== root) {
                bar.after(presetRow);
            } else if (!phone && presetRow.parentNode !== bar) {
                bar.insertBefore(presetRow, barEnd);
            }
            presetRow.classList.toggle("pg-dash-bar-row", phone);
            measure();
        };

        rows();
        stuck();
        window.addEventListener("scroll", stuck, {passive: true});
        watchers.push(function () {
            window.removeEventListener("scroll", stuck);
        });

        if (typeof window.ResizeObserver === "function") {
            var sizes = new window.ResizeObserver(function () {
                rows();
                stuck();
            });
            sizes.observe(root);
            sizes.observe(bar);
            watchers.push(function () {
                sizes.disconnect();
            });
        }
    }

    function unwatch() {
        watchers.forEach(function (stop) {
            stop();
        });
        watchers = [];
        root.style.removeProperty("--pg-dash-bar-h");
    }

    function drawPresetPicks() {
        presetRow.querySelectorAll("[data-preset]").forEach(function (pick) {
            pick.setAttribute("aria-pressed", pick.getAttribute("data-preset") === state.preset ? "true" : "false");
        });
    }

    // A preset replaces the cards, the shortcuts and the tiles.
    function usePreset(key) {
        var preset = config.edit.presets[key];

        state.preset = key;
        state.actions = preset.actions.filter(function (action) {
            return !!config.edit.shortcuts[action];
        }).slice(0, 6);
        state.tiles = tilesFrom(preset.tiles);
        greetingDirty = true;

        pgDash.place(copy(preset.cards));
        decorateAll();
        drawGreeting();
        drawPresetPicks();
        hook("changed");
        announce(preset.title);
    }

    // The preset's cards at their defaults, every top-section part on.
    function backToDefault() {
        var top = {since: 1, actions: 1, tiles: 1, status: 1, brief: 1};

        if (JSON.stringify(top) !== JSON.stringify(state.top)) {
            greetingDirty = true;
        }

        state.top = top;
        pgDash.place(copy(config.edit.presets[state.preset].cards));
        decorateAll();
        drawGreeting();
        drawStatus();
        hook("changed");
        announce(S["default"]);
    }

    // Four tiles from the allowed figures, the wished ones first.
    function tilesFrom(wished) {
        var allowed = Object.keys(config.edit.figures);
        var tiles = wished.filter(function (key, i) {
            return (allowed.indexOf(key) !== -1) && (wished.indexOf(key) === i);
        });

        allowed.forEach(function (key) {
            if ((tiles.length < 4) && (tiles.indexOf(key) === -1)) {
                tiles.push(key);
            }
        });

        return tiles.slice(0, 4);
    }

    // ── Cards ──────────────────────────────────────────────────────────────

    function decorateAll() {
        pgDash.layout().forEach(function (entry) {
            var item = pgDash.frame(entry.id);
            if (!item.box.querySelector(".pg-dash-tools")) {
                decorate(item);
            }
        });
        refreshTools();
    }

    function decorate(item) {
        var meta = config.cards[item.entry.id];
        var head = item.box.querySelector(".pg-dash-card-head");

        var grip = button("pg-dash-grip", "", fmt(S.move, meta.title));
        grip.setAttribute("aria-describedby", "pg_dash_edit_hint");
        grip.appendChild(icon("bi-grip-vertical"));
        grip.addEventListener("keydown", function (event) {
            var step = {ArrowLeft: -1, ArrowUp: -1, ArrowRight: 1, ArrowDown: 1}[event.key];
            if (step) {
                event.preventDefault();
                move(item, step, grip);
            }
        });
        grip.addEventListener("pointerdown", function (event) {
            drag(event, item, grip);
        });
        head.appendChild(grip);

        var tools = el("div", "pg-dash-tools");

        var widths = el("div", "btn-group btn-group-sm pg-dash-segment");
        widths.setAttribute("role", "group");
        widths.setAttribute("aria-label", S.width);
        [["S", S.narrow], ["M", S.medium], ["L", S.full]].forEach(function (pair) {
            var pick = button("btn btn-outline theme-secondary", pair[1]);
            pick.setAttribute("data-w", pair[0]);
            pick.addEventListener("click", function () {
                item.entry.w = pair[0];
                item.box.setAttribute("data-width", pair[0]);
                refreshTools();
            });
            widths.appendChild(pick);
        });
        tools.appendChild(widths);

        var gear = button("btn btn-outline theme-secondary btn-sm pg-dash-tool-settings", "", S.settings);
        gear.appendChild(icon("bi-sliders"));
        gear.setAttribute("aria-expanded", "false");
        gear.addEventListener("click", function () {
            openSettings(item, gear.getAttribute("aria-expanded") !== "true");
        });
        tools.appendChild(gear);

        var forward = button("btn btn-outline theme-secondary btn-sm pg-dash-tool-forward", "", S.forward);
        forward.appendChild(icon("bi-chevron-left"));
        forward.addEventListener("click", function () {
            move(item, -1, forward);
        });
        tools.appendChild(forward);

        var back = button("btn btn-outline theme-secondary btn-sm pg-dash-tool-back", "", S.back);
        back.appendChild(icon("bi-chevron-right"));
        back.addEventListener("click", function () {
            move(item, 1, back);
        });
        tools.appendChild(back);

        var remove = button("btn btn-outline theme-danger btn-sm pg-dash-tool-remove", "", fmt(S.remove_item, meta.title));
        remove.appendChild(icon("bi-x-lg"));
        remove.addEventListener("click", function () {
            removeCard(item);
        });
        tools.appendChild(remove);

        head.after(tools);
        item.body.inert = true;
    }

    // Width pressed states, and Bring forward / Move back off at the ends.
    function refreshTools() {
        var entries = pgDash.layout();
        entries.forEach(function (entry, i) {
            var box = pgDash.frame(entry.id).box;
            box.querySelectorAll("[data-w]").forEach(function (pick) {
                pick.setAttribute("aria-pressed", pick.getAttribute("data-w") === entry.w ? "true" : "false");
            });
            var forward = box.querySelector(".pg-dash-tool-forward");
            var back = box.querySelector(".pg-dash-tool-back");
            if (forward) {
                forward.disabled = (i === 0);
                back.disabled = (i === entries.length - 1);
            }
        });
    }

    function move(item, step, focus) {
        var boxes = Array.prototype.slice.call(grid.querySelectorAll(".pg-dash-cardbox"));
        var from = boxes.indexOf(item.box);
        var to = Math.max(0, Math.min(boxes.length - 1, from + step));

        if (to === from) {
            return;
        }

        grid.insertBefore(item.box, step < 0 ? boxes[to] : boxes[to].nextSibling);
        moved(item, focus);
    }

    function moved(item, focus) {
        var boxes = Array.prototype.slice.call(grid.querySelectorAll(".pg-dash-cardbox"));
        refreshTools();
        if (focus) {
            (focus.disabled ? item.box.querySelector(".pg-dash-grip") : focus).focus({preventScroll: false});
        }
        announce(fmt(S.moved, boxes.indexOf(item.box) + 1, boxes.length));
    }

    // keepFocus: the gallery removed it and keeps focus itself.
    function removeCard(item, keepFocus) {
        var entries = pgDash.layout();
        var index = entries.indexOf(item.entry);
        var title = config.cards[item.entry.id].title;

        entries.splice(index, 1);
        pgDash.place(entries);
        refreshTools();
        hook("changed");
        announce(fmt(S.removed, title));

        if (keepFocus) {
            return;
        }

        var next = entries[Math.min(index, entries.length - 1)];
        (next ? pgDash.frame(next.id).box.querySelector(".pg-dash-grip") : bar.querySelector(".pg-dash-bar-title")).focus();
    }

    // Remove from dashboard in a card's menu, outside edit mode: nothing is
    // asked, the layout without the card is saved at once and a chip at
    // the foot of the screen offers Undo. A save that fails puts the card
    // back.
    function drop(id) {
        var item = pgDash.frame(id);
        if (!item || config.edit.locked) {
            return;
        }
        if (editing) {
            removeCard(item);
            return;
        }

        var kept = pgDash.layout();
        var index = kept.indexOf(item.entry);
        var rest = kept.filter(function (entry) {
            return entry !== item.entry;
        });
        var title = config.cards[id].title;
        var back = function () {
            undoClose();
            pgDash.place(kept);
            var again = pgDash.frame(id);
            if (again) {
                again.box.querySelector(".pg-dash-card-title").focus();
            }
        };

        pgDash.place(rest);
        save(true, null, back, null, id);

        var next = rest[Math.min(index, rest.length - 1)];
        var target = next ? pgDash.frame(next.id).box.querySelector(".pg-dash-card-title") : document.getElementById("pg_dash_edit_btn");
        if (target) {
            target.focus();
        }

        announce(fmt(S.removed, title));
        undoShow(fmt(S.removed, title), function () {
            back();
            save(true, null, function () {
                pgDash.place(rest);
            }, null, id);
        });
    }

    // The Undo chip: eight seconds, kept while the pointer or the focus is
    // on it and eight seconds again after they leave. It follows the grid
    // in the page, so Tab reaches it after the cards.
    var undoChip = null;
    var undoTimer = null;

    function undoClose() {
        window.clearTimeout(undoTimer);
        undoTimer = null;
        if (undoChip) {
            undoChip.remove();
            undoChip = null;
        }
    }

    function undoShow(text, run) {
        undoClose();

        var chip = el("div", "pg-dash-undo");
        chip.appendChild(icon("bi-check2-circle"));
        var said = el("span", "pg-dash-undo-text", text);
        said.id = "pg_dash_undo_text";
        chip.appendChild(said);
        var undo = button("pg-dash-undo-btn", S.undo);
        undo.setAttribute("aria-describedby", said.id);
        chip.appendChild(undo);

        var held = function () {
            return chip.matches(":hover") || chip.contains(document.activeElement);
        };
        var later = function () {
            window.clearTimeout(undoTimer);
            undoTimer = window.setTimeout(function () {
                if (!held()) {
                    undoClose();
                }
            }, 8000);
        };

        chip.addEventListener("focusin", function () {
            window.clearTimeout(undoTimer);
        });
        chip.addEventListener("pointerenter", function () {
            window.clearTimeout(undoTimer);
        });
        chip.addEventListener("focusout", later);
        chip.addEventListener("pointerleave", later);
        undo.addEventListener("click", run);

        grid.after(chip);
        undoChip = chip;
        later();
    }

    // Dragging by the grip: the mouse picks the card up once it moves a few
    // pixels, a finger after a short hold, so scrolling past does not.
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
            item.box.classList.add("pg-dash-dragging");
        }

        function over(next) {
            if (target) {
                target.classList.remove("pg-dash-drop");
            }
            target = next;
            if (target) {
                target.classList.add("pg-dash-drop");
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
            var box = under && under.closest(".pg-dash-cardbox");
            over((box && (box !== item.box) && grid.contains(box)) ? box : null);
        }

        function end(drop) {
            window.clearTimeout(timer);
            grip.removeEventListener("pointermove", onMove);
            grip.removeEventListener("pointerup", onUp);
            grip.removeEventListener("pointercancel", onCancel);
            item.box.classList.remove("pg-dash-dragging");

            if (drop && active && target) {
                var boxes = Array.prototype.slice.call(grid.querySelectorAll(".pg-dash-cardbox"));
                var later = boxes.indexOf(item.box) < boxes.indexOf(target);
                grid.insertBefore(item.box, later ? target.nextSibling : target);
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

    // ── Card settings ──────────────────────────────────────────────────────

    // The settings groups of a card drawn into holder: Width (asked for by
    // the popover; edit mode has it in the tool row), Period, Compare,
    // Card parts and the "New" badge, each only where the card has it.
    // changed() runs after every choice, once the entry holds it.
    function settingsGroups(item, holder, withWidth, changed) {
        var meta = config.cards[item.entry.id];
        changed = changed || function () {};

        if (withWidth) {
            holder.appendChild(segment(S.width, {0: S.narrow, 1: S.medium, 2: S.full}, function () {
                return ["S", "M", "L"].indexOf(item.entry.w);
            }, function (value) {
                item.entry.w = ["S", "M", "L"][value];
                item.box.setAttribute("data-width", item.entry.w);
                changed("w");
            }));
        }

        if (meta.period !== null) {
            holder.appendChild(segment(S.per_title, meta.periods || config.periods, function () {
                return item.entry.per;
            }, function (value) {
                item.entry.per = value;
                pgDash.reload(item.entry);
                changed("per");
            }));
            // Only a card that reads the compare offers it.
            if (meta.compare) {
                holder.appendChild(segment(S.cmp_title, S.cmp, function () {
                    return item.entry.cmp;
                }, function (value) {
                    item.entry.cmp = value;
                    pgDash.reload(item.entry);
                    changed("cmp");
                }));
            }
        }

        if ((meta.parts || []).length) {
            holder.appendChild(partsGroup(item, changed));
        }

        var check = el("div", "pg-dash-check pg-dash-settings-badge");
        var box = el("input");
        box.type = "checkbox";
        box.id = "pg_dash_badge_" + item.entry.id + (withWidth ? "_pop" : "");
        box.checked = !!item.entry.badge;
        box.addEventListener("change", function () {
            item.entry.badge = box.checked ? 1 : 0;
            item.box.setAttribute("data-badge", String(item.entry.badge));
            changed("badge");
        });
        check.appendChild(box);
        var label = el("label", "", S.badge);
        label.setAttribute("for", box.id);
        check.appendChild(label);
        holder.appendChild(check);
    }

    // Edit mode: the settings under the card's tool row, kept until Save.
    function openSettings(item, open) {
        var gear = item.box.querySelector(".pg-dash-tool-settings");
        var panel = item.box.querySelector(".pg-dash-settings");

        if (!open) {
            if (panel) {
                panel.remove();
            }
            gear.setAttribute("aria-expanded", "false");
            gear.focus();
            return;
        }

        if (panel) {
            panel.querySelector("button, input").focus();
            return;
        }

        panel = el("div", "pg-dash-settings");
        panel.id = "pg_dash_settings_" + item.entry.id;
        gear.setAttribute("aria-controls", panel.id);
        gear.setAttribute("aria-expanded", "true");

        settingsGroups(item, panel, false);

        var done = button("btn btn-outline theme-secondary btn-sm pg-dash-settings-done", S.done);
        done.addEventListener("click", function () {
            openSettings(item, false);
        });
        panel.appendChild(done);

        panel.addEventListener("keydown", function (event) {
            if (event.key === "Escape") {
                event.stopPropagation();
                openSettings(item, false);
            }
        });

        item.box.querySelector(".pg-dash-tools").after(panel);
        panel.querySelector("button, input").focus();
    }

    // Outside edit mode: Card settings from the card's menu opens on the
    // card, 312 px under the three dots, or as a sheet from the foot of the
    // screen when the dashboard is phone-narrow. Every choice saves the
    // layout at once, as the period pill does; the foot then says "Saved".
    var pop = null;

    // The phone look's own test: the dashboard's content box under 38rem
    // (its container query), or a window under 640 px.
    function phoneNarrow() {
        var rem = parseFloat(window.getComputedStyle(document.documentElement).fontSize) || 16;
        var dash = grid.closest(".pg-dash") || grid;
        var style = window.getComputedStyle(dash);
        var inner = dash.clientWidth - (parseFloat(style.paddingLeft) || 0) - (parseFloat(style.paddingRight) || 0);
        return (inner < 38 * rem) || window.matchMedia("(max-width: 639.98px)").matches;
    }

    function popClose(keepFocus) {
        if (!pop) {
            return;
        }
        var was = pop;
        pop = null;
        document.removeEventListener("pointerdown", was.outside, true);
        was.node.remove();
        if (was.scrim) {
            was.scrim.remove();
        }
        was.item.box.classList.remove("pg-dash-popping");
        // A renderer may have drawn the menu again meanwhile: the three
        // dots are looked up now.
        var dots = was.item.box.querySelector(".pg-dash-card-edit");
        if (!keepFocus && dots) {
            dots.focus();
        }
    }

    function popOpen(id) {
        var item = pgDash.frame(id);
        if (!item || editing || config.edit.locked) {
            return;
        }
        popClose(true);
        undoClose();

        var meta = config.cards[id];
        var sheet = phoneNarrow();
        var node = el("div", "pg-dash-pop" + (sheet ? " pg-dash-pop-sheet" : ""));
        node.id = "pg_dash_pop_" + id;
        node.setAttribute("role", "dialog");
        node.setAttribute("aria-modal", sheet ? "true" : "false");

        var head = el("div", "pg-dash-pop-head");
        // The title the card's head shows: a renderer may name the card
        // for this site (Sales pipeline on a shop).
        var shown = item.box.querySelector(".pg-dash-card-title");
        var title = el("h3", "pg-dash-pop-title", (shown && shown.textContent) || meta.title);
        title.id = node.id + "_title";
        node.setAttribute("aria-labelledby", title.id);
        head.appendChild(title);
        var close = button("pg-dash-pop-close", "", S.close);
        close.appendChild(icon("bi-x-lg"));
        close.addEventListener("click", function () {
            popClose();
        });
        head.appendChild(close);
        node.appendChild(head);

        var groups = el("div", "pg-dash-pop-groups");
        node.appendChild(groups);

        var foot = el("div", "pg-dash-pop-foot");
        var status = el("span", "pg-dash-pop-status");
        status.setAttribute("role", "status");
        foot.appendChild(status);
        var done = button("pg-dash-settings-done", S.done);
        done.addEventListener("click", function () {
            popClose();
        });
        foot.appendChild(done);
        node.appendChild(foot);

        settingsGroups(item, groups, true, function () {
            status.textContent = "";
            save(true, null, null, function () {
                status.textContent = "";
                status.appendChild(icon("bi-check2"));
                status.appendChild(document.createTextNode(S.saved));
            }, item.entry.id);
        });

        node.addEventListener("keydown", function (event) {
            if (event.key === "Escape") {
                event.stopPropagation();
                popClose();
                return;
            }
            // Focus stays inside: Tab past the last control comes back to
            // the first, Shift+Tab before the first goes to the last.
            if (event.key === "Tab") {
                var all = Array.prototype.filter.call(node.querySelectorAll("button, input"), function (one) {
                    return !one.disabled;
                });
                var first = all[0];
                var last = all[all.length - 1];
                if (event.shiftKey && document.activeElement === first) {
                    event.preventDefault();
                    last.focus();
                } else if (!event.shiftKey && document.activeElement === last) {
                    event.preventDefault();
                    first.focus();
                }
            }
        });

        var opened = {item: item, node: node, scrim: null, outside: null};

        if (sheet) {
            // Fixed to the screen from the dashboard, not the card: a card
            // style with a backdrop blur would hold a fixed child inside it.
            var scrim = el("div", "pg-dash-pop-scrim");
            scrim.addEventListener("click", function () {
                popClose();
            });
            opened.scrim = scrim;
            grid.after(scrim, node);
        } else {
            var dots = item.box.querySelector(".pg-dash-card-edit");
            var boxTop = item.box.getBoundingClientRect().top;
            var under = dots ? dots.getBoundingClientRect().bottom - boxTop : 0;
            node.style.top = (under + 6) + "px";
            item.box.classList.add("pg-dash-popping");
            item.box.appendChild(node);
        }

        opened.outside = function (event) {
            if (!node.contains(event.target) && (!opened.scrim || event.target !== opened.scrim)) {
                popClose(true);
            }
        };
        document.addEventListener("pointerdown", opened.outside, true);
        pop = opened;

        node.querySelector(".pg-dash-segment button, input").focus();
    }

    // The card's parts under the kicker "Parts", one check a part. A change
    // is written into the entry's parts and the card is drawn again at once.
    function partsGroup(item, changed) {
        var row = el("div", "pg-dash-settings-row pg-dash-settings-parts");
        var kicker = el("span", "pg-dash-settings-label", S.parts);
        kicker.id = "pg_dash_parts_" + item.entry.id;
        row.appendChild(kicker);
        row.setAttribute("role", "group");
        row.setAttribute("aria-labelledby", kicker.id);

        var now = pgDash.partsNow(item.entry);

        config.cards[item.entry.id].parts.forEach(function (part) {
            var check = el("div", "pg-dash-check");
            var input = el("input");
            input.type = "checkbox";
            input.id = "pg_dash_part_" + item.entry.id + "_" + part.key;
            input.checked = !!now[part.key];
            input.addEventListener("change", function () {
                item.entry.parts = item.entry.parts || {};
                item.entry.parts[part.key] = input.checked ? 1 : 0;
                pgDash.reload(item.entry);
                changed("parts");
            });
            check.appendChild(input);
            var label = el("label", "", part.label);
            label.setAttribute("for", input.id);
            check.appendChild(label);
            row.appendChild(check);
        });

        return row;
    }

    // A labelled row of pressed buttons; values are the list's indexes.
    function segment(title, names, read, write) {
        var box = el("div", "pg-dash-settings-row");
        var label = el("span", "pg-dash-settings-label", title);
        label.id = "pg_dash_seg_" + Math.random().toString(36).slice(2);
        box.appendChild(label);

        var group = el("div", "btn-group btn-group-sm pg-dash-segment");
        group.setAttribute("role", "group");
        group.setAttribute("aria-labelledby", label.id);

        Object.keys(names).forEach(function (key) {
            var value = parseInt(key, 10);
            var pick = button("btn btn-outline theme-secondary", names[key]);
            pick.setAttribute("aria-pressed", read() === value ? "true" : "false");
            pick.addEventListener("click", function () {
                write(value);
                group.querySelectorAll("button").forEach(function (other) {
                    other.setAttribute("aria-pressed", other === pick ? "true" : "false");
                });
            });
            group.appendChild(pick);
        });

        box.appendChild(group);
        return box;
    }

    // ── Greeting and System Status ─────────────────────────────────────────

    // The shortcuts with a remove button each and "Add shortcut", and the
    // tiles with a figure select each. A shortcut keeps the label the
    // server drew (with its count); one added here shows its plain label.
    function drawGreeting() {
        var greeting = root.querySelector(".pg-dash-greeting");

        if (!greeting || !greetingCopy) {
            return;
        }

        if (state.top.actions) {
            var nav = part(greeting, "nav", "pg-dash-actions", "pg-dash-tiles");
            nav.textContent = "";

            state.actions.forEach(function (key, i) {
                var drawn = greetingCopy.querySelector('[data-shortcut="' + key + '"]');
                var label = drawn ? drawn.textContent : config.edit.shortcuts[key].label;
                var chip = el("span", "pg-dash-btn pg-dash-action-edit" + (i === 0 ? " pg-dash-btn-main" : ""));
                chip.appendChild(el("span", "pg-dash-action-label", label));
                // The remove label names the shortcut without its live count.
                var plain = config.edit.shortcuts[key] ? config.edit.shortcuts[key].label : label;
                var drop = button("pg-dash-action-remove", "", fmt(S.remove_item, plain));
                drop.appendChild(icon("bi-x-lg"));
                drop.addEventListener("click", function () {
                    state.actions.splice(i, 1);
                    greetingDirty = true;
                    drawGreeting();
                    focusIn(".pg-dash-action-remove", i, ".pg-dash-action-add");
                });
                chip.appendChild(drop);
                nav.appendChild(chip);
            });

            var spare = config.edit.offer.concat(Object.keys(config.edit.shortcuts)).filter(function (key) {
                return config.edit.shortcuts[key] && (state.actions.indexOf(key) === -1);
            });

            if ((state.actions.length < 6) && spare.length) {
                var add = button("pg-dash-btn pg-dash-action-add", "+ " + S.add_action);
                add.addEventListener("click", function () {
                    state.actions.push(spare[0]);
                    greetingDirty = true;
                    drawGreeting();
                    focusIn(".pg-dash-action-remove", state.actions.length - 1, ".pg-dash-action-add");
                });
                nav.appendChild(add);
            }
        }

        if (state.top.tiles) {
            var list = part(greeting, "ul", "pg-dash-tiles", null);
            list.textContent = "";

            state.tiles.forEach(function (key, i) {
                var drawn = greetingCopy.querySelector('[data-figure="' + key + '"]');
                var item = el("li", "pg-dash-tile pg-dash-tile-edit");
                var id = "pg_dash_tile_" + i;
                var label = el("label", "pg-dash-tile-label", fmt(S.tile, i + 1));
                label.setAttribute("for", id);
                item.appendChild(label);

                var select = el("select", "form-control form-control-sm");
                select.id = id;
                Object.keys(config.edit.figures).forEach(function (figure) {
                    var option = el("option", "", config.edit.figures[figure]);
                    option.value = figure;
                    option.selected = figure === key;
                    select.appendChild(option);
                });
                select.addEventListener("change", function () {
                    // A figure already on another tile swaps places with it.
                    var other = state.tiles.indexOf(select.value);
                    if (other !== -1) {
                        state.tiles[other] = key;
                    }
                    state.tiles[i] = select.value;
                    greetingDirty = true;
                    drawGreeting();
                    document.getElementById(id).focus();
                });
                item.appendChild(select);

                var value = drawn && drawn.querySelector(".pg-dash-tile-value");
                item.appendChild(el("span", "pg-dash-tile-value", value ? value.textContent : "—"));
                list.appendChild(item);
            });
        }

        // A part switched off in the top section stays drawn, hidden, so
        // switching it on again shows it as it was.
        [["since", ".pg-dash-since"], ["actions", ".pg-dash-actions"], ["tiles", ".pg-dash-tiles"]].forEach(function (pair) {
            var node = greeting.querySelector(pair[1]);
            if (node) {
                node.hidden = !state.top[pair[0]];
            }
        });

        // The brief has two parts: the next meeting by the date and the
        // sentence under the title.
        greeting.querySelectorAll("[data-top-part=\"brief\"]").forEach(function (node) {
            node.hidden = !state.top.brief;
        });
    }

    // The greeting's nav or list, made where the server drew none.
    function part(greeting, tag, className, before) {
        var node = greeting.querySelector("." + className);
        if (!node) {
            node = el(tag, className);
            var next = before ? greeting.querySelector("." + before) : null;
            greeting.insertBefore(node, next);
        }
        return node;
    }

    function focusIn(selector, index, fallback) {
        var greeting = root.querySelector(".pg-dash-greeting");
        var all = greeting.querySelectorAll(selector);
        var node = all[Math.min(index, all.length - 1)] || greeting.querySelector(fallback);
        if (node) {
            node.focus();
        }
    }

    // In edit mode a hidden System Status card shows dimmed with Show.
    function drawStatus() {
        var card = document.getElementById("pg_dash_status");

        if (!card) {
            return;
        }

        var head = card.querySelector(".pg-dash-status-head");
        var toggle = head.querySelector(".pg-dash-status-toggle");
        var note = head.querySelector(".pg-dash-status-off");
        var off = !state.top.status;

        card.toggleAttribute("data-off", off);
        card.hidden = off && !editing;

        if (!editing) {
            if (toggle) {
                toggle.remove();
            }
            if (note) {
                note.remove();
            }
            return;
        }

        if (!note) {
            note = el("span", "pg-dash-status-off", S.status_hidden);
            head.prepend(note);
        }

        if (!toggle) {
            toggle = button("btn btn-outline theme-secondary btn-sm pg-dash-status-toggle", "");
            toggle.addEventListener("click", function () {
                state.top.status = state.top.status ? 0 : 1;
                drawStatus();
                toggle.focus();
            });
            head.appendChild(toggle);
        }

        toggle.textContent = off ? S.show : S.hide;
        toggle.setAttribute("aria-pressed", off ? "true" : "false");
        hook("changed");
    }

    // ── Start ──────────────────────────────────────────────────────────────

    function start() {
        config = pgDash.config;
        root = document.getElementById("content");
        grid = document.getElementById("pg_dash_grid");

        if (!config || !config.edit || !root || !grid) {
            return;
        }

        S = config.strings;
        state = {
            preset: config.edit.preset,
            top: copy(config.edit.top),
            actions: copy(config.edit.actions),
            tiles: copy(config.edit.tiles)
        };

        // What the side panel uses: the state it edits, and the redraws a
        // change of it needs.
        pgDash.edit = {
            enter: enter,
            // Edit dashboard from a card's menu: edit mode without the
            // card's settings, the card kept in view.
            editAt: function (id) {
                enter(id, true);
            },
            drop: drop,
            // Card settings from a card's menu: on the card outside edit
            // mode, under its tool row in edit mode.
            settings: function (id) {
                if (editing) {
                    enter(id);
                } else {
                    popOpen(id);
                }
            },
            editing: function () {
                return editing;
            },
            state: function () {
                return state;
            },
            // The layout as it stands on screen, in the form Save sends.
            layout: current,
            greetingChanged: function () {
                greetingDirty = true;
                drawGreeting();
                showStatus();
            },
            statusChanged: function () {
                drawStatus();
                showStatus();
            },
            cardsChanged: function () {
                decorateAll();
                hook("changed");
            },
            remove: function (id) {
                if (pgDash.frame(id)) {
                    removeCard(pgDash.frame(id), true);
                }
            }
        };

        // Outside edit mode a changed period is kept at once.
        pgDash.periodChanged = function (entry) {
            if (!editing && !config.edit.locked) {
                save(true, null, null, null, entry && entry.id);
            }
        };

        // A look pick in the side panel or a drag ending changes nothing
        // the hooks hear of; the status line is read again after any of them.
        ["click", "change", "input", "keyup", "pointerup"].forEach(function (type) {
            root.addEventListener(type, function () {
                if (editing) {
                    window.setTimeout(showStatus, 0);
                }
            });
        });

        var open = document.getElementById("pg_dash_edit_btn");
        if (open) {
            open.addEventListener("click", function () {
                enter(null);
            });
        }

        window.addEventListener("beforeunload", function (event) {
            if (dirty()) {
                event.preventDefault();
                event.returnValue = S.leave;
                return S.leave;
            }
        });
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", start);
    } else {
        start();
    }
})();
