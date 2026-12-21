/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Watch my screen" as text: what the panel screen shows, read for the
 * Assistant column while the person's own switch is on
 * (includes/workspace/assistant_talk_screen_view.php tells it). One value
 * a line, in this order: the screen's name, the open dialog or drawer, then
 * the screen's headings, a table's visible rows, each field's label and
 * value as typed (unsaved too), buttons and links by label, notices, and
 * last the focused element.
 *
 * Never read: a password field, a field or part marked data-pg-secret (a
 * part's text and fields alike), a field whose name says it holds a key,
 * token, secret or password, a hidden input, anything hidden, the
 * Assistant column itself, a frame (another origin's or not). A screen
 * marked data-pg-secret="screen" gives its name only.
 *
 * window.pgAssistantWatch.read(column) returns the text, at most MAX
 * characters with "N more" where it is cut; nothing is sent from here.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function () {
    "use strict";

    // The server's ceiling (WS_TALK_SCREEN_VIEW_MAX), a value's length,
    // and the rows read of one table.
    var MAX = 12000;
    var VALUE = 300;
    var ROWS = 50;
    // A field named for a key, token, secret or password is never read,
    // marked or not (a safety net beside data-pg-secret).
    var SECRET_NAME = /(secret|token|api[_-]?key|private[_-]?key|access[_-]?key|passw|passcode|otp|cvv|cvc|iban|card[_-]?number)/i;
    // The last element outside the column that had the focus: typing in the
    // column moves it there.
    var lastFocus = null;

    document.addEventListener("focusin", function (event) {
        var target = event.target;

        if (target && target.closest && !target.closest("#assistant_panel")) {
            lastFocus = target;
        }
    });

    function clean(text, max) {
        text = String(text || "").replace(/\s+/g, " ").trim();
        max = max || VALUE;

        return (text.length > max) ? text.slice(0, max - 1).trim() + "\u2026" : text;
    }

    function shown(node) {
        if (!node || node.hidden || (node.getAttribute && node.getAttribute("aria-hidden") === "true")) {
            return false;
        }
        // Inert by the column itself where it covers the screen on a phone:
        // the screen behind it is still the one asked about.
        if (node.closest && node.closest("[hidden], [aria-hidden='true'], [inert]:not([data-pg-assistant-inert])")) {
            return false;
        }

        return !!(node.getClientRects && node.getClientRects().length);
    }

    function secretPart(node) {
        return !!(node.closest && node.closest("[data-pg-secret]"));
    }

    function secretField(field) {
        var type = String(field.type || "").toLowerCase();
        var named = [field.name, field.id, field.getAttribute("autocomplete")].join(" ");

        return (type === "password") || secretPart(field) || SECRET_NAME.test(named);
    }

    function labelOf(field) {
        var label = "";
        var by = field.getAttribute("aria-labelledby");

        if (field.labels && field.labels.length) {
            label = field.labels[0].textContent;
        }
        if (!clean(label) && by) {
            label = by.split(/\s+/).map(function (id) {
                var node = document.getElementById(id);

                return node ? node.textContent : "";
            }).join(" ");
        }

        return clean(label || field.getAttribute("aria-label") || field.getAttribute("placeholder") || field.getAttribute("title") || field.name || "", 120);
    }

    function nameOf(node) {
        return clean(node.getAttribute("aria-label") || node.textContent || node.getAttribute("title") || "", 120);
    }

    // A field's value as it stands; null for a field never read.
    function valueOf(field) {
        var tag = field.tagName.toLowerCase();
        var type = String(field.type || "").toLowerCase();

        if (secretField(field) || (type === "hidden")) {
            return null;
        }
        if (field.isContentEditable && (tag !== "input") && (tag !== "textarea")) {
            return clean(field.innerText);
        }
        if (tag === "select") {
            return Array.prototype.filter.call(field.options, function (option) {
                return option.selected;
            }).map(function (option) {
                return clean(option.textContent, 80);
            }).join(", ");
        }
        if ((type === "checkbox") || (type === "radio")) {
            return field.checked ? "on" : "off";
        }
        if (type === "file") {
            return Array.prototype.map.call(field.files || [], function (file) {
                return clean(file.name, 80);
            }).join(", ");
        }

        return clean(field.value);
    }

    function fieldLine(field) {
        var value = valueOf(field);
        var type = String(field.type || "").toLowerCase();

        // A radio group says the chosen one only.
        if ((type === "radio") && !field.checked) {
            return "";
        }
        if (value === null) {
            return (type === "hidden") ? "" : "Field: " + (labelOf(field) || "?") + " = (not read)";
        }

        return "Field: " + (labelOf(field) || "?") + " = " + (value === "" ? "(empty)" : value);
    }

    function cellText(cell) {
        var fields = cell.querySelectorAll("input, select, textarea");

        if (secretPart(cell)) {
            return "(not read)";
        }
        if (fields.length) {
            return Array.prototype.map.call(fields, function (field) {
                var value = valueOf(field);

                return (value === null) ? "" : value;
            }).filter(Boolean).join(", ");
        }

        return clean(cell.innerText, 120);
    }

    function tableLines(table, out) {
        var caption = table.caption ? clean(table.caption.textContent, 120) : (table.getAttribute("aria-label") || "");
        var head = table.tHead ? table.tHead.rows[0] : null;
        var rows = Array.prototype.filter.call(table.tBodies.length ? table.tBodies[0].rows : table.rows, function (row) {
            return (row !== head) && shown(row);
        });

        out.push("Table" + (caption ? ": " + clean(caption, 120) : "") + " (" + rows.length + " rows shown)");
        if (head) {
            out.push("Columns: " + Array.prototype.map.call(head.cells, function (cell) {
                return clean(cell.innerText, 60);
            }).filter(Boolean).join(" | "));
        }
        rows.slice(0, ROWS).forEach(function (row) {
            var text = Array.prototype.map.call(row.cells, cellText).join(" | ");

            if (text.replace(/[\s|]/g, "")) {
                out.push("Row: " + text);
            }
        });
        if (rows.length > ROWS) {
            out.push("Rows not read: " + (rows.length - ROWS));
        }
    }

    // One part of the screen, in the order it is drawn.
    function partLines(root, column, out) {
        var walker = document.createTreeWalker(root, NodeFilter.SHOW_ELEMENT, {
            acceptNode: function (node) {
                var tag = node.tagName.toLowerCase();

                if ((node === column) || (tag === "iframe") || (tag === "frame") || (tag === "script") || (tag === "style") || (tag === "template") || (tag === "svg")) {
                    return NodeFilter.FILTER_REJECT;
                }
                if (node.hidden || (node.getAttribute("aria-hidden") === "true")) {
                    return NodeFilter.FILTER_REJECT;
                }
                // A secret part says nothing of itself, its fields included.
                if (node.hasAttribute("data-pg-secret") && !/^(input|select|textarea)$/.test(tag)) {
                    return NodeFilter.FILTER_REJECT;
                }

                return NodeFilter.FILTER_ACCEPT;
            }
        });
        var node;
        var inTable = null;

        while ((node = walker.nextNode())) {
            var tag = node.tagName.toLowerCase();
            var role = node.getAttribute("role") || "";

            if (inTable && inTable.contains(node)) {
                continue;
            }
            inTable = null;

            if (!shown(node) && (tag !== "input")) {
                continue;
            }

            if (/^h[1-6]$/.test(tag) || (role === "heading")) {
                var heading = clean(node.textContent, 160);

                if (heading) {
                    out.push("Heading: " + heading);
                }
            } else if (tag === "table") {
                inTable = node;
                tableLines(node, out);
            } else if ((tag === "input") || (tag === "select") || (tag === "textarea") || (node.isContentEditable && !node.parentElement.isContentEditable)) {
                var type = String(node.type || "").toLowerCase();

                if ((type === "hidden") || (type === "submit") || (type === "button") || !shown(node)) {
                    continue;
                }
                var line = fieldLine(node);

                if (line) {
                    out.push(line);
                }
            } else if ((tag === "button") || (role === "button") || ((tag === "input") && /^(submit|button)$/.test(node.type))) {
                var button = nameOf(node);

                if (button) {
                    out.push("Button: " + button + (node.disabled ? " (disabled)" : "") + ((node.getAttribute("aria-pressed") === "true") ? " (pressed)" : ""));
                }
            } else if ((tag === "a") && node.hasAttribute("href")) {
                var link = nameOf(node);

                if (link) {
                    out.push("Link: " + link);
                }
            } else if ((role === "alert") || (role === "status") || node.classList.contains("alert")) {
                var notice = clean(node.textContent);

                if (notice) {
                    out.push("Notice: " + notice);
                }
            }
        }
    }

    function focusLine(column) {
        var active = document.activeElement;

        if (!active || (active === document.body) || (column && column.contains(active))) {
            active = lastFocus;
        }
        if (!active || !active.isConnected || !shown(active) || (column && column.contains(active))) {
            return "";
        }

        var tag = active.tagName.toLowerCase();

        if ((tag === "input") || (tag === "select") || (tag === "textarea")) {
            return "Focused: " + fieldLine(active).replace(/^Field: /, "field ");
        }

        var name = secretPart(active) ? "" : nameOf(active);

        return name ? "Focused: " + tag + " " + name : "";
    }

    function dialogs(column) {
        return Array.prototype.filter.call(document.querySelectorAll("dialog[open], [role='dialog'], [role='alertdialog']"), function (node) {
            return !column.contains(node) && !node.contains(column) && shown(node);
        }).filter(function (node, index, all) {
            // The outermost of nested ones.
            return !all.some(function (other) {
                return (other !== node) && other.contains(node);
            });
        });
    }

    // Cuts the lines to MAX characters with "N more".
    function joined(lines) {
        var kept = [];
        var size = 0;

        for (var i = 0; i < lines.length; i++) {
            if (size + lines[i].length + 1 > MAX - 16) {
                kept.push((lines.length - i) + " more");
                break;
            }
            kept.push(lines[i]);
            size += lines[i].length + 1;
        }

        return kept.join("\n");
    }

    function read(column, words) {
        var out = [];
        var title = clean(document.title, 160);
        var main = document.querySelector(".software-content") || document.body;

        words = words || {};
        out.push("Screen: " + (title || location.pathname.split("/").pop()));

        if (document.querySelector("[data-pg-secret='screen']")) {
            out.push(words.secret || "This screen is marked secret: nothing on it is read.");

            return out.join("\n");
        }

        dialogs(column).forEach(function (node) {
            out.push("Open " + (node.classList.contains("drawer") ? "drawer" : "dialog") + ":");
            partLines(node, column, out);
        });
        if (out.length > 1) {
            out.push("Behind it:");
        }
        partLines(main, column, out);

        var focused = focusLine(column);

        if (focused) {
            out.push(focused);
        }

        // Neighbouring repeats (a button drawn twice for two widths) once.
        return joined(out.filter(function (line, index) {
            return (index === 0) || (line !== out[index - 1]);
        }));
    }

    window.pgAssistantWatch = {read: read, MAX: MAX};
})();
