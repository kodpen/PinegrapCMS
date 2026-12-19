/**
 * Pinegrap - Enterprise Website Platform
 *
 * The new dashboard's set-up card (assets/js/pg_dash.js draws the frame):
 * the steps before going live, blockers first, "Do it" opening the screen
 * where each is done, "Not for this site" on a step's menu, "Change
 * purpose", "Agency summary" and "Hide set-up" on the card's menu, the
 * purpose dialog ("What is this site for?") and the agency summary's
 * drawer: its "What we need from you" lines and the customer's signed link
 * (panel action launch_summary); under the steps, "Make your site from a
 * description" opens the New design window's "Describe it" start; the
 * foot "Ready to go live?" opens the
 * go-live check ("Must be fixed", "Worth a look", "Go live"). The data is what
 * includes/dashboard/v2/cards/launch.php returns; every text in it was
 * translated on the server. Choices are saved through the panel action
 * launch_journey_save, then the card is drawn anew from the server. The
 * "First week" and "Start here" cards are drawn here too.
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

    // The purpose dialog opens by itself once per page, not on every redraw.
    var asked = false;
    var summaryOpened = false;
    var current = null;

    // The bell line of a customer's answer leads to
    // welcome.php#launch-summary; on the dashboard itself only the hash
    // changes, so the drawer opens here as well as when the card is drawn.
    if (window.addEventListener) {
        window.addEventListener("hashchange", function () {
            if (current && window.pgUI && window.location.hash === "#launch-summary") {
                summaryOpened = true;
                summaryDrawer(current.data);
            }
        });
    }

    function save(request, done, failed) {
        request.action = "launch_journey_save";
        request.token = (typeof software_token !== "undefined") ? software_token : "";

        $.ajax({
            contentType: "application/json",
            url: "api.php",
            data: JSON.stringify(request),
            type: "POST",
            dataType: "json"
        }).done(function (answer) {
            if (answer && answer.status === "success") {
                done();
            } else {
                failed((answer && answer.message) || "");
            }
        }).fail(function () {
            failed("");
        });
    }

    function redraw() {
        // A card taken off the dashboard (closed, or every step done) is not
        // asked for again.
        if (current && pgDash.reload && pgDash.frame && pgDash.frame(current.entry.id)) {
            pgDash.reload(current.entry);
        }
    }

    function failedNote(body, text) {
        var note = body.querySelector(".pg-dash-launch-note");
        if (note) {
            note.textContent = text;
            note.hidden = false;
        }
    }

    // Another dialog keeps the question back: Site Settings opened from a
    // #settings address (open, or its fragment still loading) or any other
    // open dialog. Closing Site Settings redraws the card, which asks then.
    function dialogInTheWay() {
        var hash = String(window.location.hash || "");
        return (hash === "#settings") || (hash.indexOf("#settings/") === 0)
            || !!(pgUI.anyOpen && pgUI.anyOpen("dialog"));
    }

    // "What is this site for?": eight choice cards (the Design examples'
    // radio group: ring and mark on the chosen one), two a row (one on a
    // phone), "Choose" the fill and "Later" quiet.
    function purposeDialog(data) {
        var el = pgDash.el;
        var labels = data.labels;
        var parts = pgUI.dialog.build({
            id: "pg_dash_launch_purpose",
            title: labels.ask,
            size: "lg",
            scrollable: true,
            closeLabel: labels.close
        });

        parts.body.appendChild(el("p", "fg-2 mb-4", labels.ask_line));

        var grid = el("div", "pg-start pg-start-choice pg-dash-launch-purposes");
        grid.setAttribute("role", "radiogroup");
        grid.setAttribute("aria-labelledby", parts.title.id);

        data.purposes.forEach(function (choice) {
            var id = "pg_dash_launch_purpose_" + choice.key;
            var field = el("div", "form-field form-field-card");
            var input = el("input", "radio");
            input.type = "radio";
            input.name = "pg_dash_launch_purpose";
            input.value = choice.key;
            input.id = id;
            input.checked = (choice.key === data.purpose);
            input.setAttribute("aria-describedby", id + "_help");
            field.appendChild(input);

            var head = el("label", "pg-start-head");
            head.setAttribute("for", id);
            var tile = el("span", "pg-icon-tile pg-tone-" + choice.tone);
            tile.setAttribute("aria-hidden", "true");
            tile.appendChild(el("i", "bi " + choice.icon));
            head.appendChild(tile);
            head.appendChild(el("strong", "", choice.name));
            var mark = el("span", "pg-start-mark");
            mark.setAttribute("aria-hidden", "true");
            mark.appendChild(el("i", "bi bi-check"));
            head.appendChild(mark);
            field.appendChild(head);

            var help = el("div", "form-text", choice.line);
            help.id = id + "_help";
            field.appendChild(help);
            grid.appendChild(field);
        });

        parts.body.appendChild(grid);

        var note = el("p", "pg-dash-launch-note fg-emphasis-danger mt-3 mb-0");
        note.setAttribute("role", "status");
        note.hidden = true;
        parts.body.appendChild(note);

        var later = el("button", "pg-button pg-button-quiet", labels.later);
        later.type = "button";
        later.addEventListener("click", function () {
            pgUI.dialog.hide(parts.root);
        });

        var choose = el("button", "pg-button pg-button-fill", labels.choose);
        choose.type = "button";
        choose.addEventListener("click", function () {
            var picked = grid.querySelector("input:checked");
            // Nothing picked: the radios are drawn by their marks, so a
            // focus alone shows nothing after a click; the note says why.
            if (!picked) {
                note.textContent = labels.pick;
                note.hidden = false;
                grid.querySelector("input").focus();
                // On a phone the note sits below the scrolled cards.
                note.scrollIntoView({block: "nearest"});
                return;
            }
            note.hidden = true;
            choose.disabled = true;
            save({purpose: picked.value}, function () {
                // The card is drawn anew once the dialog has closed.
                pgUI.dialog.hide(parts.root).then(redraw);
            }, function (text) {
                choose.disabled = false;
                note.textContent = text || labels.failed;
                note.hidden = false;
                note.scrollIntoView({block: "nearest"});
            });
        });

        parts.footer.appendChild(later);
        parts.footer.appendChild(choose);

        pgUI.dialog.on(parts.root, "hidden", function () {
            parts.root.remove();
        }, {once: true});

        document.body.appendChild(parts.root);
        pgUI.dialog.show(parts.root);
    }

    // One group of the go-live check: a heading and its gathered lines,
    // each with "Fix" or its own action, or "Nothing to fix". A "Fix" to a
    // Site Settings section (a #settings address) leaves the dialog first.
    function golivegroup(title, rows, labels, leave) {
        var el = pgDash.el;
        var group = el("section", "pg-dash-golive-group");
        group.appendChild(el("h3", "pg-dash-golive-title", title));

        if (!rows.length) {
            group.appendChild(el("p", "pg-text-meta mb-0", labels.nothing));
            return group;
        }

        var gather = el("div", "pg-gather");
        rows.forEach(function (step) {
            var line = el("div", "pg-gather-line");
            line.appendChild(el("b", "", step.name));
            line.appendChild(el("span", "", step.line));
            var end = el("span", "pg-gather-line-end");
            // A row may name its own action (run the SEO check) in place of "Fix".
            var words = step.action || labels.fix;
            var fix = el("a", "pg-button pg-button-quiet pg-button-sm", words);
            fix.href = step.url;
            fix.setAttribute("aria-label", words + ": " + step.name);
            if (step.url.charAt(0) === "#") {
                fix.addEventListener("click", function (event) {
                    event.preventDefault();
                    leave(step.url);
                });
            }
            end.appendChild(fix);
            line.appendChild(end);
            gather.appendChild(line);
        });
        group.appendChild(gather);

        return group;
    }

    // The go-live check: "Must be fixed" and "Worth a look", then "Go live".
    // A second press shows what "Go live" changes itself and, with a blocker
    // left, names each and asks for "I know, go live anyway".
    function goliveDialog(data) {
        var el = pgDash.el;
        var labels = data.labels;
        var golive = data.golive;
        var parts = pgUI.dialog.build({
            id: "pg_dash_launch_golive",
            title: labels.check,
            size: "lg",
            scrollable: true,
            closeLabel: labels.close
        });

        // Site Settings opened over the check left it open behind them with
        // the step still listed once fixed: the check closes, then the
        // settings open; closing them draws the card, and its check, anew.
        var leave = function (url) {
            pgUI.dialog.hide(parts.root).then(function () {
                window.location.hash = url;
            });
        };

        var check = el("div", "pg-dash-golive");
        check.appendChild(golivegroup(labels.must, golive.must, labels, leave));
        check.appendChild(golivegroup(labels.worth, golive.worth, labels, leave));
        parts.body.appendChild(check);

        var confirm = el("div", "pg-dash-golive-confirm");
        confirm.hidden = true;
        var anyway = null;

        if (golive.changes.length) {
            confirm.appendChild(el("p", "fw-bold mb-1", labels.changes));
            var changes = el("ul", "mb-3");
            golive.changes.forEach(function (text) {
                changes.appendChild(el("li", "", text));
            });
            confirm.appendChild(changes);
        }

        if (golive.left.length) {
            confirm.appendChild(el("p", "fw-bold mb-1", labels.left));
            var left = el("ul", "mb-3");
            golive.left.forEach(function (step) {
                left.appendChild(el("li", "", step.name + ": " + step.line));
            });
            confirm.appendChild(left);

            var field = el("div", "d-flex align-items-center gap-2");
            anyway = el("input", "pg-checkbox");
            anyway.type = "checkbox";
            anyway.id = "pg_dash_launch_golive_anyway";
            field.appendChild(anyway);
            var label = el("label", "pg-text-2", labels.anyway);
            label.setAttribute("for", anyway.id);
            field.appendChild(label);
            confirm.appendChild(field);
        }
        parts.body.appendChild(confirm);

        var note = el("p", "pg-dash-launch-note fg-emphasis-danger mt-3 mb-0");
        note.setAttribute("role", "status");
        note.hidden = true;
        parts.body.appendChild(note);

        var cancel = el("button", "pg-button pg-button-quiet", labels.cancel);
        cancel.type = "button";
        cancel.addEventListener("click", function () {
            pgUI.dialog.hide(parts.root);
        });

        var go = el("button", "pg-button pg-button-fill", labels.go_live);
        go.type = "button";
        go.addEventListener("click", function () {
            // The first press shows the confirmation when there is anything
            // to name; nothing to name goes live at once.
            if (confirm.hidden && (golive.changes.length || golive.left.length)) {
                confirm.hidden = false;
                (anyway || go).focus();
                return;
            }
            // Unticked, the box's focus alone shows nothing on a phone.
            if (anyway && !anyway.checked) {
                note.textContent = labels.confirm;
                note.hidden = false;
                anyway.focus();
                return;
            }
            go.disabled = true;
            save({go_live: 1, anyway: anyway && anyway.checked ? 1 : 0}, function () {
                pgUI.dialog.hide(parts.root).then(redraw);
            }, function (text) {
                go.disabled = false;
                note.textContent = text || labels.failed;
                note.hidden = false;
            });
        });

        parts.footer.appendChild(cancel);
        parts.footer.appendChild(go);

        pgUI.dialog.on(parts.root, "hidden", function () {
            parts.root.remove();
        }, {once: true});

        document.body.appendChild(parts.root);
        pgUI.dialog.show(parts.root);
    }

    // The agency summary: "What we need from you" lines with the customer's
    // answers or the files they sent, "Add a line", each with its remove and
    // its "Answer" select (Text, One file, Several files); the customer's link with
    // Copy and "Withdraw link", or the expiry and "Make a new link". Every
    // answer of launch_summary is the drawer's data after the change.
    function summaryCall(request, done, failed) {
        request.action = "launch_summary";
        request.token = (typeof software_token !== "undefined") ? software_token : "";

        $.ajax({
            contentType: "application/json",
            url: "api.php",
            data: JSON.stringify(request),
            type: "POST",
            dataType: "json"
        }).done(function (answer) {
            if (answer && answer.status === "success" && answer.summary) {
                done(answer.summary);
            } else {
                failed((answer && answer.message) || "");
            }
        }).fail(function () {
            failed("");
        });
    }

    function summaryDrawer(data) {
        var el = pgDash.el;
        var labels = data.labels;
        var old = document.getElementById("pg_dash_launch_summary");
        if (old) {
            old.remove();
        }

        var phone = window.matchMedia("(max-width: 575.98px)").matches;
        var root = el("dialog", "drawer " + (phone ? "drawer-bottom" : "drawer-end"));
        root.id = "pg_dash_launch_summary";
        root.style.width = "min(480px,100%)";
        // A sheet from the bottom on a phone: Bootstrap's 30vh showed one row of the steps.
        root.style.setProperty("--pg-drawer-height", "88vh");
        root.setAttribute("aria-labelledby", "pg_dash_launch_summary_title");

        var header = el("div", "drawer-header");
        var heading = el("div", "flex-grow-1 min-w-0");
        var title = el("h5", "drawer-title mb-0", labels.summary);
        title.id = "pg_dash_launch_summary_title";
        heading.appendChild(title);
        heading.appendChild(el("p", "small fg-2 mb-0 mt-1", labels.summary_line));
        header.appendChild(heading);
        var close = el("button", "btn-close ms-auto");
        close.type = "button";
        close.setAttribute("data-bs-dismiss", "drawer");
        close.setAttribute("aria-label", labels.close);
        header.appendChild(close);
        root.appendChild(header);

        var body = el("div", "drawer-body flex-grow-1 overflow-auto");
        root.appendChild(body);

        var note = el("p", "pg-dash-launch-note fg-emphasis-danger mb-3");
        note.setAttribute("role", "status");
        note.hidden = true;

        function failed(text) {
            note.textContent = text || labels.failed;
            note.hidden = false;
        }

        // undo, when given, puts back what a field shows once the change
        // was refused.
        function call(request, button, undo) {
            if (button) {
                button.disabled = true;
            }
            note.hidden = true;
            summaryCall(request, draw, function (text) {
                if (button) {
                    button.disabled = false;
                }
                if (undo) {
                    undo();
                }
                failed(text);
            });
        }

        function draw(summary) {
            body.textContent = "";
            body.appendChild(note);

            if (!summary.ready) {
                body.appendChild(el("p", "fg-2 mb-0", labels.no_key));
                return;
            }

            body.appendChild(el("h6", "pg-field-label mb-2", labels.need));
            var list = el("ul", "list-unstyled mb-3");
            summary.lines.forEach(function (line) {
                var files = line.files || [];
                var item = el("li", "pg-list-row" + ((line.answer || files.length) ? "" : " is-read"));
                var main = el("div", "pg-list-row-main");
                var head = el("div", "pg-list-row-head pg-list-row-head-wrap");
                head.appendChild(el("span", "pg-list-row-title", line.text));
                main.appendChild(head);
                main.appendChild(el("div", "pg-list-row-text", line.answered));
                if (line.answer) {
                    var gather = el("div", "pg-gather");
                    var answer = el("div", "pg-gather-line", line.answer);
                    // The customer's line breaks are kept.
                    answer.style.whiteSpace = "pre-wrap";
                    gather.appendChild(answer);
                    main.appendChild(gather);
                }
                if (files.length) {
                    // The files the customer sent, each opened through
                    // get_file.php, which serves the private folder only
                    // to a signed-in panel user.
                    var sent = el("div", "pg-gather");
                    files.forEach(function (file) {
                        var fileLine = el("div", "pg-gather-line");
                        var link = el("a", "text-truncate min-w-0", file.name);
                        link.href = file.url;
                        link.target = "_blank";
                        link.rel = "noopener";
                        fileLine.appendChild(link);
                        fileLine.appendChild(el("span", "pg-gather-line-end", file.size));
                        sent.appendChild(fileLine);
                    });
                    main.appendChild(sent);
                }
                if (summary.kinds) {
                    var kindField = el("div", "form-field mt-2 mb-0");
                    var kindId = "pg_dash_launch_summary_kind_" + line.id;
                    var kindLabel = el("label", "form-label pg-field-label", labels.answer_kind);
                    kindLabel.setAttribute("for", kindId);
                    kindField.appendChild(kindLabel);
                    var kind = el("select", "pg-input");
                    kind.id = kindId;
                    [[0, labels.kind_text], [1, labels.kind_one], [2, labels.kind_several]].forEach(function (pair) {
                        var option = el("option", "", pair[1]);
                        option.value = pair[0];
                        option.selected = (pair[0] === line.kind);
                        kind.appendChild(option);
                    });
                    kind.addEventListener("change", function () {
                        var chosen = parseInt(kind.value, 10);
                        // A changed kind clears what was sent for the line.
                        var ask = !(line.answer || files.length) ? Promise.resolve(true) : (window.pgConfirm ? window.pgConfirm({
                            title: labels.answer_kind,
                            message: labels.kind_ask,
                            confirmText: labels.kind_change,
                            cancelText: labels.cancel
                        }) : Promise.resolve(window.confirm(labels.kind_ask)));
                        ask.then(function (yes) {
                            if (yes) {
                                call({op: "kind", id: line.id, kind: chosen}, kind, function () {
                                    kind.value = line.kind;
                                });
                            } else {
                                kind.value = line.kind;
                            }
                        });
                    });
                    kindField.appendChild(kind);
                    main.appendChild(kindField);
                }
                item.appendChild(main);

                var side = el("div", "pg-list-row-side");
                var remove = el("button", "pg-icon-button pg-icon-button-sm");
                remove.type = "button";
                remove.setAttribute("aria-label", labels.remove + ": " + line.text);
                var icon = el("i", "bi bi-x-lg");
                icon.setAttribute("aria-hidden", "true");
                remove.appendChild(icon);
                remove.addEventListener("click", function () {
                    // The customer's answer goes with the line, for good.
                    var ask = !(line.answer || files.length) ? Promise.resolve(true) : (window.pgConfirm ? window.pgConfirm({
                        title: labels.remove,
                        message: labels.remove_ask,
                        confirmText: labels.remove,
                        cancelText: labels.cancel,
                        variant: "danger"
                    }) : Promise.resolve(window.confirm(labels.remove_ask)));
                    ask.then(function (yes) {
                        if (yes) {
                            call({op: "remove", id: line.id}, remove);
                        }
                    });
                });
                side.appendChild(remove);
                item.appendChild(side);
                list.appendChild(item);
            });
            if (!summary.lines.length) {
                body.appendChild(el("p", "fg-2 mb-3", labels.no_lines));
            } else {
                body.appendChild(list);
            }

            if (!summary.full) {
                var add = el("div", "d-flex gap-2 mb-6");
                var input = el("input", "pg-input flex-grow-1");
                input.type = "text";
                input.maxLength = 500;
                input.id = "pg_dash_launch_summary_new";
                input.placeholder = labels.add_hint;
                input.setAttribute("aria-label", labels.add);
                var addButton = el("button", "pg-button pg-button-quiet", labels.add);
                addButton.type = "button";
                var addLine = function () {
                    if (input.value.trim() === "") {
                        input.focus();
                        return;
                    }
                    call({op: "add", text: input.value}, addButton);
                };
                addButton.addEventListener("click", addLine);
                input.addEventListener("keydown", function (event) {
                    if (event.key === "Enter") {
                        event.preventDefault();
                        addLine();
                    }
                });
                add.appendChild(input);
                add.appendChild(addButton);
                body.appendChild(add);
            }

            body.appendChild(el("h6", "pg-field-label mb-2", labels.link));
            body.appendChild(el("p", "fg-2 mb-3", summary.link.text));

            if (summary.link.state === "open") {
                var field = el("input", "pg-input mb-3");
                field.type = "text";
                field.readOnly = true;
                field.value = summary.link.url;
                field.setAttribute("aria-label", labels.link);
                body.appendChild(field);

                var row = el("div", "d-flex gap-2");
                var copy = el("button", "pg-button pg-button-quiet", labels.copy);
                copy.type = "button";
                copy.setAttribute("data-pg-copy", summary.link.url);
                row.appendChild(copy);
                var withdraw = el("button", "pg-button pg-button-danger", labels.withdraw);
                withdraw.type = "button";
                withdraw.addEventListener("click", function () {
                    var ask = window.pgConfirm ? window.pgConfirm({
                        title: labels.withdraw,
                        message: labels.withdraw_ask,
                        confirmText: labels.withdraw,
                        cancelText: labels.cancel,
                        variant: "danger"
                    }) : Promise.resolve(window.confirm(labels.withdraw_ask));
                    ask.then(function (yes) {
                        if (yes) {
                            call({op: "withdraw"}, withdraw);
                        }
                    });
                });
                row.appendChild(withdraw);
                body.appendChild(row);
            } else {
                var wrap = el("div", "form-field mb-3");
                var label = el("label", "form-label pg-field-label", labels.expiry);
                label.setAttribute("for", "pg_dash_launch_summary_days");
                wrap.appendChild(label);
                var select = el("select", "pg-input");
                select.id = "pg_dash_launch_summary_days";
                summary.days.forEach(function (days) {
                    var option = el("option", "", labels.days.replace("{var:1}", days));
                    option.value = days;
                    select.appendChild(option);
                });
                wrap.appendChild(select);
                body.appendChild(wrap);

                var make = el("button", "pg-button pg-button-fill", labels.make);
                make.type = "button";
                make.addEventListener("click", function () {
                    call({op: "link", days: parseInt(select.value, 10)}, make);
                });
                body.appendChild(make);
            }
        }

        pgUI.drawer.on(root, "hidden", function () {
            root.remove();
            // The bell line's address is taken off, so the next bell line
            // changes the hash again and opens the drawer.
            if (window.location.hash === "#launch-summary" && window.history && window.history.replaceState) {
                window.history.replaceState(null, "", window.location.pathname + window.location.search);
            }
        });

        document.body.appendChild(root);
        body.appendChild(el("p", "fg-2 mb-0", labels.loading));
        pgUI.drawer.show(root);
        summaryCall({op: "get"}, draw, failed);
    }

    // "Make your site from a description": a row of its own under the
    // steps, never counted in "N of M", leading to the New design window's
    // "Describe it" start.
    function describeLine(line) {
        var el = pgDash.el;
        var list = el("ul", "pg-dash-launch-rows pg-dash-launch-describe");
        var item = el("li", "pg-list-row pg-dash-launch-row");

        var tile = el("span", "pg-icon-tile pg-tone-" + line.tone);
        tile.setAttribute("aria-hidden", "true");
        tile.appendChild(el("i", "bi " + line.icon));
        item.appendChild(tile);

        var main = el("div", "pg-list-row-main");
        var head = el("div", "pg-list-row-head pg-list-row-head-wrap");
        head.appendChild(el("span", "pg-list-row-title", line.name));
        main.appendChild(head);
        main.appendChild(el("div", "pg-list-row-text", line.line));
        item.appendChild(main);

        var side = el("div", "pg-list-row-side pg-dash-launch-side");
        var link = el("a", "pg-button pg-button-quiet pg-button-sm", line.go);
        link.href = line.url;
        link.setAttribute("aria-label", line.go + ": " + line.name);
        side.appendChild(link);
        item.appendChild(side);

        list.appendChild(item);
        return list;
    }

    function row(step, data, body) {
        var el = pgDash.el;
        var labels = data.labels;
        var item = el("li", "pg-list-row pg-dash-launch-row" + (step.done ? " is-read" : ""));
        item.setAttribute("data-level", step.level);

        var tile = el("span", "pg-icon-tile pg-tone-" + step.tone);
        tile.setAttribute("aria-hidden", "true");
        tile.appendChild(el("i", "bi " + step.icon));
        item.appendChild(tile);

        var main = el("div", "pg-list-row-main");
        // The head wraps: a pill inside the one-line title was cut off by its
        // ellipsis on a phone, and a long name now breaks instead.
        var head = el("div", "pg-list-row-head pg-list-row-head-wrap");
        var title = el("span", "pg-list-row-title", step.name);
        head.appendChild(title);
        // A blocker says so in words, never by its colour alone.
        if (step.level === "blocker") {
            head.appendChild(el("span", "pg-pill pg-tone-rose text-nowrap", labels.blocker));
        }
        main.appendChild(head);
        main.appendChild(el("div", "pg-list-row-text", step.line));
        item.appendChild(main);

        var side = el("div", "pg-list-row-side pg-dash-launch-side");

        if (step.done) {
            var check = el("i", "bi bi-check-circle-fill pg-dash-launch-done");
            check.setAttribute("role", "img");
            check.setAttribute("aria-label", labels.done);
            side.appendChild(check);
        } else {
            var link = el("a", "pg-button pg-button-quiet pg-button-sm", labels.do_it);
            link.href = step.url;
            link.setAttribute("aria-label", labels.do_it + ": " + step.name);
            side.appendChild(link);

            if (step.hide) {
                side.appendChild(pgDash.menu(labels.more.replace("{var:1}", step.name), [{
                    text: labels.not_here,
                    run: function () {
                        save({hide: step.key}, redraw, function (text) {
                            failedNote(body, text || labels.failed);
                        });
                    }
                }]));
            } else if ((data.rows || []).some(function (other) { return !other.done && other.hide; })) {
                // The menu's place stays empty, so "Do it" lines up with
                // the steps that have one.
                var slot = el("span", "pg-dash-launch-menu-slot");
                slot.setAttribute("aria-hidden", "true");
                side.appendChild(slot);
            }
        }

        item.appendChild(side);
        return item;
    }

    pgDash.renderers.launch = function (body, data, entry) {
        var el = pgDash.el;
        var labels = data.labels || {};
        current = {entry: entry, data: data};

        var top = el("div", "pg-dash-launch-top");
        top.appendChild(el("span", "pg-dash-launch-head", data.head));
        top.appendChild(el("span", "pg-pill pg-tone-" + data.status.tone, data.status.text));
        // The card's menu is the head's "…": one menu, not a second one here.
        pgDash.cardMenu(entry.id, labels.menu, [
            {text: labels.purpose, run: function () { purposeDialog(data); }},
            {text: labels.summary, run: function () { summaryDrawer(data); }},
            {text: labels.hide, run: function () {
                save({close: 1}, redraw, function (text) {
                    failedNote(body, text || labels.failed);
                });
            }}
        ]);
        body.appendChild(top);

        var note = el("p", "pg-dash-launch-note fg-emphasis-danger mb-2");
        note.setAttribute("role", "status");
        note.hidden = true;
        body.appendChild(note);

        var list = el("ul", "pg-dash-launch-rows");
        (data.rows || []).forEach(function (step) {
            list.appendChild(row(step, data, body));
        });
        body.appendChild(list);

        if (data.describe) {
            body.appendChild(describeLine(data.describe));
        }

        // The foot: "Ready to go live?" opens the go-live check; once the
        // site went live, the time it did.
        if (data.golive) {
            var foot = el("div", "pg-dash-launch-foot");
            if (data.live_at) {
                foot.appendChild(el("span", "pg-text-meta", labels.live.replace("{var:1}", data.live_at)));
            } else if (window.pgUI) {
                var ready = el("button", "pg-button pg-button-fill pg-button-sm", labels.ready);
                ready.type = "button";
                ready.addEventListener("click", function () { goliveDialog(data); });
                foot.appendChild(ready);
            }
            body.appendChild(foot);
        }

        if (data.ask && !asked && window.pgUI && !dialogInTheWay()) {
            asked = true;
            purposeDialog(data);
        } else if (!summaryOpened && window.pgUI && window.location.hash === "#launch-summary") {
            // The bell line of a customer's answer opens the drawer.
            summaryOpened = true;
            summaryDrawer(data);
        }
    };

    // "First week": "Day 3 of 7" in the head, then four rows (the first
    // order or form entry, visitors, the first e-mail delivered, alerts),
    // each with its pill Waiting, Seen or Problem. Data from
    // includes/dashboard/v2/cards/firstweek.php.
    pgDash.renderers.firstweek = function (body, data) {
        var el = pgDash.el;

        var top = el("div", "pg-dash-launch-top");
        top.appendChild(el("span", "pg-dash-launch-head", data.head));
        body.appendChild(top);

        var list = el("ul", "pg-dash-launch-rows");
        (data.rows || []).forEach(function (step) {
            var item = el("li", "pg-list-row pg-dash-launch-row");
            var tile = el("span", "pg-icon-tile pg-tone-" + step.tone);
            tile.setAttribute("aria-hidden", "true");
            tile.appendChild(el("i", "bi " + step.icon));
            item.appendChild(tile);

            var main = el("div", "pg-list-row-main");
            var head = el("div", "pg-list-row-head pg-list-row-head-wrap");
            head.appendChild(el("span", "pg-list-row-title", step.name));
            main.appendChild(head);
            main.appendChild(el("div", "pg-list-row-text", step.line));
            item.appendChild(main);

            var side = el("div", "pg-list-row-side pg-dash-launch-side");
            side.appendChild(el("span", "pg-pill pg-tone-" + step.pill_tone, step.pill));
            item.appendChild(side);
            list.appendChild(item);
        });
        body.appendChild(list);
    };

    // "Start here": a new team member's three to five screens, each a link
    // with a line of what it is for; "Hide" on the card's menu marks the
    // card's key through the panel action tour_seen. Data from
    // includes/dashboard/v2/cards/starthere.php.
    pgDash.renderers.starthere = function (body, data, entry) {
        var el = pgDash.el;
        var labels = data.labels || {};

        var note = el("p", "pg-dash-launch-note fg-emphasis-danger mb-2");
        note.setAttribute("role", "status");
        note.hidden = true;
        // "Hide" sits under the head's "…", the card's one menu.
        pgDash.cardMenu(entry.id, labels.menu, [{
            text: labels.hide,
            run: function () {
                $.ajax({
                    contentType: "application/json",
                    url: "api.php",
                    data: JSON.stringify({
                        action: "tour_seen",
                        key: data.key,
                        token: (typeof software_token !== "undefined") ? software_token : ""
                    }),
                    type: "POST",
                    dataType: "json"
                }).done(function (answer) {
                    if (answer && answer.status === "success") {
                        // The gate is closed now: the card answers denied.
                        if (pgDash.reload && pgDash.frame && pgDash.frame(entry.id)) {
                            pgDash.reload(entry);
                        }
                    } else {
                        failedNote(body, labels.failed);
                    }
                }).fail(function () {
                    failedNote(body, labels.failed);
                });
            }
        }]);
        body.appendChild(note);

        var list = el("ul", "pg-dash-launch-rows");
        (data.rows || []).forEach(function (screen) {
            var item = el("li", "pg-list-row pg-dash-launch-row");
            var tile = el("span", "pg-icon-tile pg-tone-" + screen.tone);
            tile.setAttribute("aria-hidden", "true");
            tile.appendChild(el("i", "bi " + screen.icon));
            item.appendChild(tile);

            var main = el("div", "pg-list-row-main");
            var head = el("div", "pg-list-row-head pg-list-row-head-wrap");
            var link = el("a", "pg-list-row-title", screen.name);
            link.href = screen.url;
            head.appendChild(link);
            main.appendChild(head);
            main.appendChild(el("div", "pg-list-row-text", screen.line));
            item.appendChild(main);
            list.appendChild(item);
        });
        body.appendChild(list);
    };

    // The states are read again when the tab is shown again and when the
    // Site Settings dialog closes, where most steps are done.
    document.addEventListener("visibilitychange", function () {
        if (document.visibilityState === "visible") {
            redraw();
        }
    });
    document.addEventListener("close", function (event) {
        if (event.target && event.target.id === "pg_settings_modal") {
            redraw();
        }
    }, true);
})();
