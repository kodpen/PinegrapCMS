/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Watch my screen" as text: what the panel screen shows, read for the
 * Assistant column while the person's own switch is on
 * (includes/workspace/assistant_talk_screen_view.php tells it). One value
 * a line, in this order: the screen's name, the open dialog or drawer, then
 * the screen's headings (a card's header and an open section's title too),
 * a folded section by its title alone, a table's visible rows (the first
 * ROWS in full, the rest by id and name while there is room), each field's
 * label and value as typed (unsaved too; a rich text field's words, chips)
 * with the help line the screen draws for it, buttons and links by label,
 * notices, the messages of a Workspace conversation that stand in view (who,
 * when, what), every other text drawn there (a total, an empty state, a
 * field's error, a dialog's question) as Text, a chart by its label as
 * Picture, and last the focused element.
 *
 * Never read: a password field, a field or part marked data-pg-secret (a
 * part's text and fields alike), a field whose name says it holds a key,
 * token, secret or password, a hidden input, anything hidden, the
 * Assistant column itself, a frame (another origin's or not). A screen
 * marked data-pg-secret="screen" gives its name only. A secret part inside
 * a cell, a notice or a button says "(not read)" there.
 *
 * window.pgAssistantWatch.read(column) returns the text, at most MAX
 * characters with "N more" where it is cut; nothing is sent from here.
 *
 * "Also as a picture" (pgAssistantWatch.picture): the browser's own
 * sharing of this tab, the pointer drawn in it; frame() gives one JPEG of
 * it with the secret parts above covered, none on a secret screen.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function () {
    "use strict";

    // The panel's talk and the Studio's Assistant tab both bring it: one reader, one sharing.
    if (window.pgAssistantWatch) {
        return;
    }

    // The server's ceiling (WS_TALK_SCREEN_VIEW_MAX), a value's length,
    // and the rows of one table read in full.
    var MAX = 12000;
    var VALUE = 300;
    var ROWS = 50;
    // One message of a conversation.
    var MESSAGE = 1000;
    // A field named for a key, token, secret or password is never read,
    // marked or not (a safety net beside data-pg-secret).
    var SECRET_NAME = /(secret|token|(api|private|access|subscription|licen[cs]e|signing)[_-]?key|passw|passcode|pwd|otp|one-time-code|recovery[_-]?code|verification[_-]?number|cvv|cvc|csc|iban|(card|cc)[_-]?number)/i;
    var UNREAD = "(not read)";
    // A row told by its record alone.
    var NAMED = "Row by name: ";
    // The columns of a panel list that name its record.
    var NAME_COLUMN = /^((\w+_)?name|title|short_description)$/;
    // A letter or a digit of any script: what a sign alone (/, ·) has not.
    var LETTER = /[\p{L}\p{N}]/u;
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

        return !!(node.getClientRects && node.getClientRects().length) && !unseen(node);
    }

    // Not drawn though it may keep its place on the page: a shut drawer is
    // visibility: hidden, a shut <details> keeps its content unseen.
    function unseen(node) {
        var style = window.getComputedStyle ? window.getComputedStyle(node) : null;

        if (style && ((style.display === "none") || (style.visibility === "hidden") || (style.visibility === "collapse"))) {
            return true;
        }

        return !!(node.checkVisibility && style && (style.display !== "contents") && !node.checkVisibility());
    }

    // What a node says, in its order: its text, each field in it by its
    // value, and "(not read)" in place of a secret part or field. Nothing
    // of a part that is not seen. bare: without the fields' values (a label
    // drawn around its field). title: without the controls beside a title
    // either, which have lines of their own, nor what is there for the eye only.
    function words(node, max, bare, title) {
        var out = [];

        (function walk(parent) {
            Array.prototype.forEach.call(parent.childNodes || [], function (child) {
                if (child.nodeType === 3) {
                    out.push(child.nodeValue);
                    return;
                }
                if (child.nodeType !== 1) {
                    return;
                }

                var tag = child.tagName.toLowerCase();
                var field = /^(input|select|textarea)$/.test(tag);
                var type = field ? String(child.type || "").toLowerCase() : "";

                // An icon that stands for a word (a yes or no) says its label.
                if (!child.hidden && !unseen(child) && !child.hasAttribute("data-pg-secret") && pictureLabel(child)) {
                    out.push(" ", pictureLabel(child), " ");
                    return;
                }
                // The mark of a text an assistant wrote says nothing of the
                // label it stands in; an icon drawn by its name (expand_more)
                // is a picture, not a word.
                if (/^(script|style|template|svg|iframe)$/.test(tag) || child.hidden || (type === "hidden") || unseen(child) || hasClass(child, "pg-ai-mark") || hasClass(child, "material-icons")) {
                    return;
                }
                if (title && (/^(a|button|label)$/.test(tag) || hasClass(child, "menu") || (child.getAttribute("aria-hidden") === "true"))) {
                    return;
                }
                if (field) {
                    if (bare || ((type === "radio") && !child.checked)) {
                        return;
                    }
                    var value = /^(submit|button|reset)$/.test(type) ? child.value : valueOf(child);

                    out.push(" ", (value === null) ? UNREAD : value, " ");
                    return;
                }
                if (child.hasAttribute("data-pg-secret")) {
                    out.push(" ", UNREAD, " ");
                    return;
                }

                // Words of two blocks never run into one.
                var style = window.getComputedStyle ? window.getComputedStyle(child) : null;
                var apart = !style || (style.display !== "inline");

                if (apart) {
                    out.push(" ");
                }
                walk(child);
                if (apart) {
                    out.push(" ");
                }
            });
        })(node);

        return clean(out.join(""), max);
    }

    function hasClass(node, name) {
        return !!(node && node.classList && node.classList.contains(name));
    }

    function titleOf(node) {
        return words(node, 160, true, true);
    }

    // The title of a part of the screen that is folded now: a shut
    // <details> by its summary, a collapsed part by the button that opens
    // it; '' for anything else.
    function foldedTitle(node) {
        if (/^summary$/i.test(node.tagName)) {
            var section = node.parentElement;

            return (section && /^details$/i.test(section.tagName) && !section.hasAttribute("open")) ? titleOf(node) : "";
        }

        return ((node.getAttribute("data-bs-toggle") === "collapse") && (node.getAttribute("aria-expanded") === "false")) ? nameOf(node) : "";
    }

    // The rich text editor drawn over a text area, or null.
    function editorOf(field) {
        var all = (window.CKEDITOR && window.CKEDITOR.instances) ? window.CKEDITOR.instances : {};
        var editor = (field && /^textarea$/i.test(field.tagName || "")) ? (all[field.id] || all[field.name] || null) : null;

        return (editor && editor.element && editor.element.$ === field) ? editor : null;
    }

    // What stands on the screen for a field its widget hides: the chips' box,
    // the rich text editor. The field itself keeps the label and the value.
    function standIn(field) {
        var editor = editorOf(field);

        return field.pgChipsBox || ((editor && editor.container) ? editor.container.$ : null);
    }

    function fieldShown(field) {
        var box = standIn(field);

        return shown(field) || (!!box && shown(box));
    }

    // The words of a piece of HTML, nothing of it run or loaded.
    function htmlWords(html, max) {
        var body = window.DOMParser ? new DOMParser().parseFromString(String(html || "").replace(/<(br|\/p|\/li|\/h[1-6]|\/div|\/td)\b/gi, " <$1"), "text/html").body : null;

        return clean(body ? body.textContent : "", max);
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
            label = secretPart(field.labels[0]) ? "" : words(field.labels[0], 120, true);
        }
        if (!clean(label) && by) {
            label = by.split(/\s+/).map(function (id) {
                var node = document.getElementById(id);

                return (node && !secretPart(node)) ? words(node, 120, true) : "";
            }).join(" ");
        }

        return clean(label || field.getAttribute("aria-label") || field.getAttribute("placeholder") || field.getAttribute("title") || field.name || "", 120);
    }

    function nameOf(node) {
        // A button drawn as an input is named by its value.
        var own = /^input$/i.test(node.tagName) ? node.value : words(node, 120);

        return clean(node.getAttribute("aria-label") || own || node.getAttribute("title") || "", 120);
    }

    // A field's value as it stands; null for a field never read.
    function valueOf(field) {
        var tag = field.tagName.toLowerCase();
        var type = String(field.type || "").toLowerCase();

        if (secretField(field) || (type === "hidden")) {
            return null;
        }
        if (field.isContentEditable && (tag !== "input") && (tag !== "textarea")) {
            return words(field);
        }
        // A rich text field says its words, not its markup.
        if (editorOf(field)) {
            return htmlWords(editorOf(field).getData());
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
            return (type === "hidden") ? "" : "Field: " + (labelOf(field) || "?") + " = " + UNREAD;
        }

        return "Field: " + (labelOf(field) || "?") + " = " + (value === "" ? "(empty)" : value);
    }

    // The help lines the screen draws for a field ("Help: ..."): the visible
    // .form-text its aria-describedby names, a radio's also by its fieldset.
    function helpLines(field) {
        var group = (String(field.type || "").toLowerCase() === "radio") ? field.closest("fieldset[aria-describedby]") : null;
        var ids = [field.getAttribute("aria-describedby"), group ? group.getAttribute("aria-describedby") : ""].join(" ");

        return ids.split(/\s+/).filter(Boolean).map(function (id) {
            var node = document.getElementById(id);
            var help = (hasClass(node, "form-text") && shown(node) && !secretPart(node)) ? words(node) : "";

            return help ? "Help: " + help : "";
        }).filter(Boolean);
    }

    // The words that stand in a part themselves: its own text with the inline
    // parts and links in it, in their order. '' where they are controls,
    // links or signs alone.
    function ownText(node) {
        var own = false;
        var parts = Array.prototype.filter.call(node.childNodes, function (child) {
            if (child.nodeType === 3) {
                own = own || LETTER.test(child.nodeValue);

                return true;
            }
            if (!inlinePart(child)) {
                return false;
            }
            own = own || (!isLink(child) && !child.hasAttribute("data-pg-secret") && !!ownText(child));

            return true;
        });

        return own ? words({childNodes: parts}, MESSAGE) : "";
    }

    function isLink(node) {
        return (node.tagName.toLowerCase() === "a") && node.hasAttribute("href");
    }

    // A part of the line of text it stands in, no control nor a link drawn as
    // a button: its words are told with that line.
    function inlinePart(node) {
        var style = ((node.nodeType === 1) && window.getComputedStyle) ? window.getComputedStyle(node) : null;

        return !!style && /^inline/.test(style.display) && !(isLink(node) && (style.display !== "inline")) && !hasClass(node, "visually-hidden") && (node.getAttribute("role") !== "button") && !/^(button|input|select|textarea|label|summary)$/i.test(node.tagName)
            && !(node.querySelector && node.querySelector("button, input, select, textarea, [role='button'], h1, h2, h3, h4, h5, h6"));
    }

    // The ids the fields of a part are explained or named by: told with them.
    function namedIds(root) {
        var ids = {help: {}, label: {}};

        Array.prototype.forEach.call(root.querySelectorAll ? root.querySelectorAll("[aria-describedby], [aria-labelledby]") : [], function (node) {
            if (!/^(input|select|textarea)$/i.test(node.tagName) && !/^fieldset$/i.test(node.tagName)) {
                return;
            }
            [["help", "aria-describedby"], ["label", "aria-labelledby"]].forEach(function (pair) {
                (node.getAttribute(pair[1]) || "").split(/\s+/).filter(Boolean).forEach(function (id) {
                    ids[pair[0]]["=" + id] = true;
                });
            });
        });

        return ids;
    }

    // Texts and help lines never push out what the screen shows. On a screen
    // too long to be told whole, a help line told before goes first, then the
    // others from the top (a form's plainest fields stand at its top), then
    // the longest texts: a figure or an empty state is short.
    function fitHelp(lines) {
        // The rows told by name come after, in the room that is left.
        var over = lines.filter(function (line) { return line.indexOf(NAMED) !== 0; }).join("\n").length - (MAX - 200);
        var told = {};

        function drop(test) {
            lines = lines.filter(function (line) {
                if ((over <= 0) || !/^Help: /.test(line) || !test(line)) {
                    return true;
                }

                over -= line.length + 1;

                return false;
            });
        }

        drop(function (line) {
            var again = !!told["=" + line];

            told["=" + line] = true;

            return again;
        });
        drop(function () { return true; });

        lines.map(function (line, index) {
            return {at: index, size: line.length};
        }).filter(function (text) {
            return /^Text: /.test(lines[text.at]);
        }).sort(function (a, b) {
            return (b.size - a.size) || (b.at - a.at);
        }).forEach(function (text) {
            if (over > 0) {
                over -= text.size + 1;
                lines[text.at] = null;
            }
        });

        return lines.filter(function (line) { return line !== null; });
    }

    function cellText(cell) {
        return secretPart(cell) ? UNREAD : words(cell, 120);
    }

    function hasWords(text) {
        return !!text.replace(/[\s|]/g, "");
    }

    // A row by its record alone: the id its list gave it (data-pg-id), its
    // first cell that says something, no picture's, the cells of the list's
    // name columns (a products list opens with the SKU and names the product
    // in its fourth) and the record's label (data-pg-ref-label) when the row
    // draws it. A table without such marks tells its first two cells.
    function rowName(row) {
        var id = clean(row.getAttribute("data-pg-id"), 40);
        var label = clean(row.getAttribute("data-pg-ref-label"), 60).replace(/\u2026$/, "");
        var cells = Array.prototype.filter.call(row.cells, function (cell) {
            return shown(cell) && !/^(image|picture)$/.test(cell.getAttribute("data-pg-col") || "");
        }).map(function (cell) {
            return {name: NAME_COLUMN.test(cell.getAttribute("data-pg-col") || ""), text: secretPart(cell) ? UNREAD : words(cell, 60)};
        }).filter(function (cell) {
            return hasWords(cell.text);
        });
        var parts = cells.filter(function (cell, index) {
            return (index === 0) || cell.name || (!id && (index === 1));
        }).map(function (cell) { return cell.text; });

        if (label && !parts.some(function (text) { return text.indexOf(label) >= 0; }) && cells.some(function (cell) { return cell.text.indexOf(label) >= 0; })) {
            parts.push(label);
        }

        return (id ? [id] : []).concat(parts).filter(function (text, index, all) {
            return all.indexOf(text) === index;
        }).join(" | ");
    }

    function tableLines(table, out) {
        var caption = table.caption ? words(table.caption, 120) : (table.getAttribute("aria-label") || "");
        var head = table.tHead ? table.tHead.rows[0] : null;
        // Every body and the foot: a grouped table has a body a group.
        var rows = Array.prototype.filter.call(table.rows, function (row) {
            return (row !== head) && (!table.tHead || !table.tHead.contains(row)) && shown(row);
        });
        var size = 0;
        var at = ROWS;

        out.push("Table" + (caption ? ": " + clean(caption, 120) : "") + " (" + rows.length + " rows shown" + ((rows.length > ROWS) ? ", the first " + ROWS + " in full here, the others by " + (rows[ROWS].getAttribute("data-pg-id") ? "id and name" : "their first cells") + " alone" : "") + ")");
        if (head) {
            out.push("Columns: " + Array.prototype.map.call(head.cells, function (cell) {
                return secretPart(cell) ? "" : words(cell, 60);
            }).filter(Boolean).join(" | "));
        }
        rows.slice(0, ROWS).forEach(function (row) {
            var text = Array.prototype.map.call(row.cells, cellText).join(" | ");

            if (hasWords(text)) {
                out.push("Row: " + text);
            }
        });
        // No more names than the whole text could hold: a list scrolled far
        // down has thousands of rows.
        for (; (at < rows.length) && (size < MAX); at++) {
            var name = rowName(rows[at]);

            if (name) {
                out.push(NAMED + name);
                size += NAMED.length + name.length + 1;
            }
        }
        if (at < rows.length) {
            out.push(notRead(rows.length - at));
        }
    }

    // Said as rows of the screen, or a record that is in none of the rows
    // above is taken for one that the screen does not show.
    function notRead(count) {
        return "Rows not read: " + count + " more rows stand on the screen below these, so a record missing above may still be on it";
    }

    // The rows told by name take the room everything else leaves, from the
    // top; those without room are counted as not read. room: the characters
    // the text may have.
    function fitNames(lines, room) {
        var named = function (line) { return line.indexOf(NAMED) === 0; };
        var kept = [];
        var left = 0;

        if (!lines.some(named)) {
            return lines;
        }

        // Each table's line of rows not read has its room, said or not.
        lines.forEach(function (line, index) {
            room -= !named(line) ? line.length + 1 : (((index === 0) || !named(lines[index - 1])) ? notRead(1).length + 6 : 0);
        });
        lines.forEach(function (line, index) {
            var count = /^Rows not read: (\d+) /.exec(line);

            if (named(line)) {
                if (!left && (line.length < room)) {
                    kept.push(line);
                    room -= line.length + 1;
                } else {
                    left++;
                }
                if (left && !/^(Row by name|Rows not read): /.test(lines[index + 1] || "")) {
                    kept.push(notRead(left));
                    left = 0;
                }
            } else if (count && left) {
                kept.push(notRead(left + Number(count[1])));
                left = 0;
            } else {
                kept.push(line);
            }
        });

        return kept;
    }

    // A message as its reader sees it: who and when, then its words and
    // cards, without the bar over it; '' for one scrolled out of the list.
    // A line that follows another of the same sender shows no name, so it is
    // told with the one above.
    function messageLine(node) {
        var list = node.closest(".ws-pane");
        var at = node.getBoundingClientRect();
        var frame = list ? list.getBoundingClientRect() : null;
        var main = node.querySelector(".ws-msg-main");
        var meta = main ? main.querySelector(".ws-msg-meta") : null;

        if ((at.bottom <= (frame ? frame.top : 0)) || (at.top >= (frame ? frame.bottom : window.innerHeight))) {
            return "";
        }
        if (!main) {
            return "Message: " + words(node, MESSAGE);
        }

        var said = Array.prototype.filter.call(main.children, function (child) {
            return (child !== meta) && !child.hidden && !unseen(child) && !hasClass(child, "ws-msg-tools");
        }).map(function (child) {
            return child.hasAttribute("data-pg-secret") ? UNREAD : words(child, MESSAGE);
        }).filter(Boolean).join(" ");

        var who = meta ? words(meta, 160) : "";

        for (var above = node.previousElementSibling; !who && above; above = above.previousElementSibling) {
            var name = above.querySelector(".ws-msg-meta b");

            who = name ? words(name, 160) : "";
        }

        return "Message: " + (who ? who + ": " : "") + clean(said, MESSAGE);
    }

    // One part of the screen, in the order it is drawn; told: the parts
    // already said.
    function partLines(root, column, out, told) {
        var walker = document.createTreeWalker(root, NodeFilter.SHOW_ELEMENT, {
            acceptNode: function (node) {
                var tag = node.tagName.toLowerCase();

                // An open dialog is told once, before the screen behind it.
                if ((node === column) || (told && told.indexOf(node) >= 0) || (tag === "iframe") || (tag === "frame") || (tag === "script") || (tag === "style") || (tag === "template") || ((tag === "svg") && !pictureLabel(node))) {
                    return NodeFilter.FILTER_REJECT;
                }
                if (node.hidden || (node.getAttribute("aria-hidden") === "true")) {
                    return NodeFilter.FILTER_REJECT;
                }
                // A widget over a field: the field says its value itself.
                if (hasClass(node, "cke") || hasClass(node, "pg-chips")) {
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
        // The card header or summary told last: a heading inside it is said.
        var inTitle = null;
        // The part whose words are told last: a text inside it is said.
        var inText = null;
        var ids = namedIds(root);
        // The inline parts said with the line of text they stand in.
        var said = new Set();

        while ((node = walker.nextNode())) {
            var tag = node.tagName.toLowerCase();
            var role = node.getAttribute("role") || "";
            var before = out.length;

            if (inTable && inTable.contains(node)) {
                continue;
            }
            inTable = null;

            if ((tag !== "input") && !shown(node) && !standIn(node)) {
                continue;
            }

            var folded = shown(node) ? foldedTitle(node) : "";

            if (folded) {
                inTitle = node;
                out.push("Folded section: " + folded);
            } else if (/^h[1-6]$/.test(tag) || (role === "heading")) {
                var heading = (inTitle && inTitle.contains(node)) ? "" : words(node, 160);

                if (heading) {
                    out.push("Heading: " + heading);
                }
            } else if (tag === "table") {
                inTable = node;
                tableLines(node, out);
            } else if (node.hasAttribute("data-ws-message") && (hasClass(node, "ws-msg") || hasClass(node, "ws-msg-system"))) {
                var message = messageLine(node);

                inTable = node;
                if (message) {
                    out.push(message);
                }
            } else if ((tag === "button") || (role === "button") || ((tag === "input") && /^(submit|button|reset)$/.test(node.type))) {
                var button = shown(node) ? nameOf(node) : "";

                if (button) {
                    out.push("Button: " + button + (node.disabled ? " (disabled)" : "") + ((node.getAttribute("aria-pressed") === "true") ? " (pressed)" : ""));
                }
            } else if ((tag === "input") || (tag === "select") || (tag === "textarea") || (node.isContentEditable && !node.parentElement.isContentEditable)) {
                var type = String(node.type || "").toLowerCase();

                if ((type === "hidden") || !fieldShown(node)) {
                    continue;
                }
                var line = fieldLine(node);

                if (line) {
                    out.push(line);
                    out.push.apply(out, helpLines(node));
                }
            } else if ((tag === "a") && node.hasAttribute("href")) {
                var link = nameOf(node);

                if (link) {
                    out.push("Link: " + link);
                }
            } else if ((role === "alert") || (role === "status") || node.classList.contains("alert")) {
                var notice = words(node);

                if (notice) {
                    out.push("Notice: " + notice);
                }
            } else if ((tag === "summary") || hasClass(node, "card-header")) {
                var title = titleOf(node);

                if (title) {
                    inTitle = node;
                    out.push("Heading: " + title);
                }
            }

            if (inText && inText.contains(node)) {
                continue;
            }
            if (said.has(node) || said.has(node.parentElement)) {
                said.add(node);
                continue;
            }
            if ((out.length > before) || /^(select|textarea|summary|button|h[1-6])$/.test(tag) || node.isContentEditable || isLink(node) || (role === "button")) {
                inText = node;
            } else if (pictureLabel(node)) {
                inText = node;
                out.push("Picture: " + pictureLabel(node));
            } else if (hasClass(node, "visually-hidden") || hasClass(node, "material-icons") || hasClass(node, "pg-ai-mark") || ((tag === "label") && node.control)
                || ids.label["=" + node.id] || (hasClass(node, "form-text") && ids.help["=" + node.id])) {
                inText = node;
            } else {
                var text = ownText(node);

                if (text) {
                    out.push("Text: " + text);
                    Array.prototype.filter.call(node.childNodes, inlinePart).forEach(function (child) {
                        said.add(child);
                    });
                }
            }
        }
    }

    // The label of a picture that has words for it, a chart's: '' for none.
    function pictureLabel(node) {
        return (node.getAttribute("role") === "img") ? clean(node.getAttribute("aria-label"), VALUE) : "";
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
            var line = fieldLine(active);

            return line ? "Focused: " + line.replace(/^Field: /, "field ") : "";
        }

        var name = secretPart(active) ? "" : nameOf(active);

        return name ? "Focused: " + tag + " " + name : "";
    }

    function dialogs(column) {
        return Array.prototype.filter.call(document.querySelectorAll("dialog[open], [role='dialog'], [role='alertdialog']"), function (node) {
            // A window the column lives in is read; the column in it is not
            // (partLines() skips it).
            return !column.contains(node) && shown(node);
        }).filter(function (node, index, all) {
            // The outermost of nested ones.
            return !all.some(function (other) {
                return (other !== node) && other.contains(node);
            });
        });
    }

    // Cuts the lines to MAX characters with "N more"; the focused element
    // is said on a long screen too, before that count.
    function joined(lines, focused) {
        var kept = [];
        var size = focused ? focused.length + 1 : 0;
        var more = 0;

        for (var i = 0; i < lines.length; i++) {
            if (size + lines[i].length + 1 > MAX - 16) {
                more = lines.length - i;
                break;
            }
            kept.push(lines[i]);
            size += lines[i].length + 1;
        }
        if (focused) {
            kept.push(focused);
        }
        if (more) {
            kept.push(more + " more");
        }

        return kept.join("\n");
    }

    function read(column, says) {
        var out = [];
        var title = clean(document.title, 160);
        var main = document.querySelector(".software-content") || document.body;

        says = says || {};
        out.push("Screen: " + (title || location.pathname.split("/").pop()));

        if (document.querySelector("[data-pg-secret='screen']")) {
            out.push(says.secret || "This screen is marked secret: nothing on it is read.");

            return out.join("\n");
        }

        var open = dialogs(column);

        open.forEach(function (node) {
            out.push("Open " + (node.classList.contains("drawer") ? "drawer" : "dialog") + ":");
            partLines(node, column, out);
        });
        if (out.length > 1) {
            out.push("Behind it:");
        }
        partLines(main, column, out, open);

        // A button or link drawn twice for two widths once; two equal rows,
        // messages or fields are two.
        var focused = focusLine(column);

        return joined(fitNames(fitHelp(out.filter(function (line, index) {
            return (index === 0) || (line !== out[index - 1]) || !/^(Button|Link): /.test(line);
        })), MAX - 16 - (focused ? focused.length + 1 : 0)), focused);
    }

    // "Also as a picture": one frame of this tab, through the browser's own
    // screen sharing, goes with each line and each look while it is on.
    // The frame is drawn from the shared video at once (a canvas reads a
    // playing video synchronously), the parts never read as text are
    // covered first, and it is scaled so its long side is at most EDGE
    // (the server's WS_TALK_SCREEN_PICTURE_EDGE, the model's own limit).
    // Nothing is recorded: a frame lives with its request.
    var EDGE = 1568;
    var BYTES = 614400;
    var QUALITIES = [0.8, 0.7, 0.6, 0.5, 0.4];
    var PREFIX = "data:image/jpeg;base64,";
    // The shared video runs a moment behind the page: how long the secret
    // parts must have stood still before a frame is given, and how often
    // they are looked at while sharing, milliseconds.
    var STILL = 800;
    var LOOK = 200;
    var sharing = null;

    // The size a frame is drawn at: its long side at most edge. Pure.
    function pictureFit(width, height, edge) {
        var w = Math.max(1, Math.round(width || 0));
        var h = Math.max(1, Math.round(height || 0));
        var long = Math.max(w, h);

        edge = edge || EDGE;
        if (long <= edge) {
            return {w: w, h: h};
        }

        return {w: Math.max(1, Math.round(w * edge / long)), h: Math.max(1, Math.round(h * edge / long))};
    }

    // Is the shared frame this tab's viewport: the same shape, within 2%.
    // A window or a whole screen has another shape (the browser's own bars
    // at least), and the covers would miss the fields they hide. Pure.
    function pictureShape(frame, view) {
        if (!frame || !view || !(frame.w > 0) || !(frame.h > 0) || !(view.w > 0) || !(view.h > 0)) {
            return false;
        }

        return Math.abs((frame.w / frame.h) / (view.w / view.h) - 1) <= 0.02;
    }

    // The viewport's boxes (CSS pixels) as the frame's, a few pixels wider
    // on each side, cut to the frame; empty ones dropped. view: the part of
    // the viewport the frame shows (x and y when zoomed in). Pure.
    function pictureCovers(boxes, view, frame) {
        var sx = frame.w / Math.max(1, view.w);
        var sy = frame.h / Math.max(1, view.h);

        return (boxes || []).map(function (box) {
            var x = box.x - (view.x || 0);
            var y = box.y - (view.y || 0);
            var left = Math.max(0, Math.floor((x - 4) * sx));
            var top = Math.max(0, Math.floor((y - 4) * sy));
            var right = Math.min(frame.w, Math.ceil((x + box.w + 4) * sx));
            var bottom = Math.min(frame.h, Math.ceil((y + box.h + 4) * sy));

            return {x: left, y: top, w: right - left, h: bottom - top};
        }).filter(function (box) {
            return (box.w > 0) && (box.h > 0);
        });
    }

    // Where the parts never read as text stand on the screen now: a
    // password or a field named or marked secret, a part marked secret; in
    // a frame of this site too, from where the frame stands.
    function secretBoxes(doc, dx, dy) {
        var boxes = [];

        doc = doc || document;
        dx = dx || 0;
        dy = dy || 0;
        Array.prototype.forEach.call(doc.querySelectorAll("input, textarea, select, [contenteditable], [data-pg-secret], iframe"), function (node) {
            var tag = node.tagName.toLowerCase();

            if (tag === "iframe") {
                var inner = null;

                try {
                    inner = node.contentDocument;
                } catch (e) {
                    inner = null;
                }
                if (inner && inner.querySelectorAll && node.getClientRects().length) {
                    var at = node.getBoundingClientRect();

                    boxes = boxes.concat(secretBoxes(inner, dx + at.left + node.clientLeft, dy + at.top + node.clientTop));
                }
            }
            if ((/^(input|textarea|select)$/.test(tag) || node.hasAttribute("contenteditable")) ? !secretField(node) : !node.hasAttribute("data-pg-secret")) {
                return;
            }
            Array.prototype.forEach.call(node.getClientRects(), function (rect) {
                if ((rect.width > 0) && (rect.height > 0)) {
                    boxes.push({x: dx + rect.left, y: dy + rect.top, w: rect.width, h: rect.height});
                }
            });
        });

        return boxes;
    }

    // What of the page the tab shows, CSS pixels: the whole viewport, or
    // the part a pinch zoom shows.
    function pictureView() {
        var zoom = window.visualViewport;
        var scale = (zoom && zoom.scale > 1) ? zoom.scale : 1;

        return {
            x: (scale > 1) ? zoom.offsetLeft : 0,
            y: (scale > 1) ? zoom.offsetTop : 0,
            w: window.innerWidth / scale,
            h: window.innerHeight / scale
        };
    }

    // Did the secret parts, or the view of them, move since the last look;
    // the time of the last move is kept.
    function pictureMoved() {
        var now = JSON.stringify([secretBoxes(), pictureView()]);

        if (sharing && (sharing.stood !== now)) {
            sharing.stood = now;
            sharing.moved = Date.now();
        }
    }

    // Have the secret parts stood long enough for the video to show them
    // where the covers go. Pure.
    function pictureStill(moved, now) {
        return (now - moved) >= STILL;
    }

    // Is a shared track this very tab: its capture handle is the one this
    // page gave itself. A browser without handles is taken at its word. Pure.
    function pictureOwn(track, handle) {
        if (!handle || !track || !track.getCaptureHandle) {
            return true;
        }

        var got = track.getCaptureHandle();

        return !!got && (got.handle === handle);
    }

    function pictureOn() {
        return !!sharing;
    }

    // Can this browser share a tab at all.
    function pictureCan() {
        return !!(navigator.mediaDevices && navigator.mediaDevices.getDisplayMedia);
    }

    function pictureStop() {
        var was = sharing;

        sharing = null;
        if (was) {
            window.clearInterval(was.timer);
            was.stream.getTracks().forEach(function (track) {
                track.stop();
            });
            was.video.srcObject = null;
        }
    }

    // Asks the browser to share this tab, the pointer drawn in it. ended()
    // runs when the person stops the sharing in the browser. A window, a
    // screen or another tab chosen instead is let go at once: the covers
    // stand where this page's secret parts are.
    function pictureStart(ended) {
        if (!pictureCan()) {
            return Promise.reject(new Error("unsupported"));
        }
        pictureStop();

        var handle = "";

        if (navigator.mediaDevices.setCaptureHandleConfig) {
            handle = "pg-" + Date.now() + "-" + Math.random().toString(36).slice(2);
            try {
                navigator.mediaDevices.setCaptureHandleConfig({handle: handle, permittedOrigins: [location.origin]});
            } catch (e) {
                handle = "";
            }
        }

        return navigator.mediaDevices.getDisplayMedia({
            video: {displaySurface: "browser", cursor: "always", frameRate: 5},
            audio: false,
            preferCurrentTab: true,
            selfBrowserSurface: "include",
            surfaceSwitching: "exclude",
            monitorTypeSurfaces: "exclude"
        }).then(function (stream) {
            var track = stream.getVideoTracks()[0];
            var settings = (track && track.getSettings) ? track.getSettings() : {};

            if (!track || (settings.displaySurface && settings.displaySurface !== "browser") || !pictureOwn(track, handle)) {
                stream.getTracks().forEach(function (each) {
                    each.stop();
                });
                throw new Error("not_tab");
            }

            var video = document.createElement("video");

            video.muted = true;
            video.playsInline = true;
            video.srcObject = stream;
            sharing = {stream: stream, video: video, stood: "", moved: Date.now()};
            sharing.timer = window.setInterval(pictureMoved, LOOK);
            pictureMoved();
            track.addEventListener("ended", function () {
                if (sharing && sharing.stream === stream) {
                    pictureStop();
                    if (ended) {
                        ended();
                    }
                }
            });

            return video.play().catch(function (error) {
                pictureStop();
                throw error;
            });
        });
    }

    // The frame as it stands now, as a JPEG data: URL; '' while off, on a
    // screen marked secret, for a frame that is not this tab's shape, one
    // that does not fit BYTES, or while the secret parts have just moved
    // (a scroll, a dialog shut): the video may still show them where they
    // were.
    function pictureFrame() {
        var video = sharing ? sharing.video : null;

        if (!video || (video.readyState < 2) || document.querySelector("[data-pg-secret='screen']")) {
            return "";
        }

        var frame = {w: video.videoWidth, h: video.videoHeight};
        var view = pictureView();
        var boxes = secretBoxes();

        pictureMoved();
        if (!pictureShape(frame, view) || !pictureStill(sharing.moved, Date.now())) {
            return "";
        }

        var size = pictureFit(frame.w, frame.h, EDGE);
        var canvas = document.createElement("canvas");
        var context = canvas.getContext("2d");

        if (!context) {
            return "";
        }
        canvas.width = size.w;
        canvas.height = size.h;
        try {
            context.drawImage(video, 0, 0, size.w, size.h);
        } catch (e) {
            return "";
        }
        context.fillStyle = "#6c757d";
        pictureCovers(boxes, view, size).forEach(function (box) {
            context.fillRect(box.x, box.y, box.w, box.h);
        });

        for (var i = 0; i < QUALITIES.length; i++) {
            var url = canvas.toDataURL("image/jpeg", QUALITIES[i]);

            if ((url.indexOf(PREFIX) === 0) && (Math.floor((url.length - PREFIX.length) * 3 / 4) <= BYTES)) {
                return url;
            }
        }

        return "";
    }

    window.pgAssistantWatch = {
        read: read,
        // The reader's parts, for its tests.
        told: {words: words, name: nameOf, shown: shown, secret: secretField, joined: joined, label: labelOf, help: helpLines, fitHelp: fitHelp, fitNames: fitNames, clean: clean, html: htmlWords, message: messageLine},
        // The same rules for the module that fills the fields
        // (pg_assistant_fill.js): the open dialogs, the editor over a field
        // and whether a field is on the screen.
        dialogs: dialogs,
        editor: editorOf,
        fieldShown: fieldShown,
        MAX: MAX,
        EDGE: EDGE,
        picture: {
            can: pictureCan,
            on: pictureOn,
            start: pictureStart,
            stop: pictureStop,
            frame: pictureFrame,
            fit: pictureFit,
            shape: pictureShape,
            covers: pictureCovers,
            still: pictureStill,
            own: pictureOwn
        }
    };
})();
