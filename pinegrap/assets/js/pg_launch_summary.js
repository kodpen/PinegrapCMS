/**
 * Pinegrap - Enterprise Website Platform
 *
 * The agency summary's drawer, on every panel screen (backend.min.js): its
 * "What we need from you" lines with the customer's answers or the files
 * they sent, and the customer's signed link (panel action launch_summary,
 * includes/fn/launch_summary.php). Opened from the "Set up your site"
 * card's menu (assets/js/pg_dash_cards_launch.js), from the "Agency
 * summary" button in Site Settings > General > Organization
 * ([data-pg-launch-summary]), and by the address #launch-summary, where the
 * bell line of a customer's answer leads, whether the card is drawn or not.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    "use strict";

    function el(tag, className, text) {
        var node = document.createElement(tag);
        if (className) {
            node.className = className;
        }
        if ((text !== undefined) && (text !== null)) {
            node.textContent = String(text);
        }
        return node;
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
                done(answer.summary, answer.labels || null);
                // Opening the drawer read its bell rows: the bell counts again.
                if (request.op === "get" && typeof check_unread_notifications === "function") {
                    check_unread_notifications("seen_check");
                }
            } else {
                failed((answer && answer.message) || "");
            }
        }).fail(function () {
            failed("");
        });
    }

    // first, when given, is the drawer's data already read: drawn at once
    // instead of asked for again.
    function summaryDrawer(labels, first) {
        var old = document.getElementById("pg_launch_summary");
        if (old) {
            old.remove();
        }

        var phone = window.matchMedia("(max-width: 575.98px)").matches;
        var root = el("dialog", "drawer " + (phone ? "drawer-bottom" : "drawer-end"));
        root.id = "pg_launch_summary";
        root.style.width = "min(480px,100%)";
        // A sheet from the bottom on a phone: Bootstrap's 30vh showed one row of the steps.
        root.style.setProperty("--pg-drawer-height", "88vh");
        root.setAttribute("aria-labelledby", "pg_launch_summary_title");

        var header = el("div", "drawer-header");
        var heading = el("div", "flex-grow-1 min-w-0");
        var title = el("h5", "drawer-title mb-0", labels.summary);
        title.id = "pg_launch_summary_title";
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
                    var kindId = "pg_launch_summary_kind_" + line.id;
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
                input.id = "pg_launch_summary_new";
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
                label.setAttribute("for", "pg_launch_summary_days");
                wrap.appendChild(label);
                var select = el("select", "pg-input");
                select.id = "pg_launch_summary_days";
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
        pgUI.drawer.show(root);
        if (first) {
            draw(first);
        } else {
            body.appendChild(el("p", "fg-2 mb-0", labels.loading));
            summaryCall({op: "get"}, draw, failed);
        }
    }


    // Opens the drawer. labels are the drawer's texts when the caller holds
    // them (the set-up card); without them the drawer's data is read first
    // and its labels come with it. done, when given, runs once the drawer
    // is open or could not be.
    window.pgLaunchSummary = function (labels, done) {
        if (!window.pgUI) {
            return;
        }
        if (labels) {
            summaryDrawer(labels);
            if (done) {
                done();
            }
            return;
        }
        summaryCall({op: "get"}, function (summary, read) {
            if (read) {
                summaryDrawer(read, summary);
            }
            if (done) {
                done();
            }
        }, function (text) {
            if (window.pgToast) {
                window.pgToast({message: text || window.pgLang("The change could not be saved."), variant: "danger"});
            }
            if (done) {
                done();
            }
        });
    };

    // The "Agency summary" button in Site Settings: the drawer opens over
    // the dialog. The button is disabled only while the data is read.
    document.addEventListener("click", function (event) {
        var button = (event.target && event.target.closest) ? event.target.closest("[data-pg-launch-summary]") : null;
        if (!button || button.disabled) {
            return;
        }
        event.preventDefault();
        button.disabled = true;
        window.pgLaunchSummary(null, function () {
            button.disabled = false;
        });
    });

    // The bell line of a customer's answer leads to
    // welcome.php#launch-summary: the drawer opens on arrival, and on a hash
    // change when the bell is clicked on the dashboard itself. A closed
    // drawer takes the hash off, so the next bell line changes it again.
    function fromHash() {
        if (window.location.hash === "#launch-summary" && !document.getElementById("pg_launch_summary")) {
            window.pgLaunchSummary();
        }
    }

    window.addEventListener("hashchange", fromHash);
    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", fromHash);
    } else {
        fromHash();
    }
})();
