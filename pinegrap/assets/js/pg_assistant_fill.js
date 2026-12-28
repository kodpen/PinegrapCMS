/**
 * Pinegrap - Enterprise Website Platform
 *
 * An assistant fills the open form (fill_screen,
 * includes/workspace/ai_screen_fill.php): while "Watch my screen" is on,
 * form() lists the screen's fields beside the watch's text
 * (pg_assistant_watch.js), and under() writes the values an answer carries
 * into them and draws the card under it: "Filled 12 fields on this
 * screen", each field with its old and new value, what was not filled and
 * why, and Undo.
 *
 * It writes values and nothing else: a write never sends a form or leaves
 * the page (still() holds back what a field's own script would start), and
 * a field whose change sends its form is not listed. Never listed or
 * written: what the watch does not read (a password, a field marked or
 * named secret, a hidden one), a file field, a code editor, a field that is
 * disabled or read-only, a list's search and filters, a screen marked
 * data-pg-secret="screen" and the security screens the server names.
 *
 * Each form() is a look with an id of its own; its fields are kept here, so
 * values reach only the page they were asked on. Values for a look this
 * page does not hold, or after its record or address changed, are not
 * written and the card says so.
 *
 * A value goes through the field's own setter (pg_fields.js, pg_picker.js,
 * the rich text editor's setData()) and its events, so what follows from it
 * follows. When the screen has come to rest, a list another field changed
 * is tried again and a value a script took back is written once more; a
 * value that does not hold is taken out whole and listed as not filled.
 *
 * On Add Product and Edit Product (#pg_pb_form) the variants and the
 * pictures are a field each, read, written and put back through the product
 * builder's own functions (window.pgProductFill, product_builder.js), and a
 * field behind a switch that is off is listed with the switch it needs: it
 * is written only once the switch has let it out onto the screen.
 *
 * Undo puts the old values back in one step, those that followed too. A
 * field the person changed since keeps what they gave it, and so does the
 * filled field their value needs (the country of the state they chose).
 *
 * outside() draws a fill that no answer brought: a connection of the
 * person's (Claude over MCP) offers values for this screen
 * (includes/workspace/ai_screen_outside.php). Its card names the fields and
 * waits: "Fill" asks the server for the values and writes them through the
 * same run() with the same card after it, "Dismiss" takes it away.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function () {
    "use strict";

    // The server's ceilings (WS_AI_FILL_FIELDS, WS_AI_FILL_CHOICES), the
    // looks kept, the rows a card shows before "Show all".
    var FIELDS = 300;
    var CHOICES = 50;
    var LOOKS = 12;
    // The options told of all a shop's attributes together.
    var OPTIONS = 2000;
    var ROWS = 6;
    // The characters of a row's name beside a repeated label, and how many
    // parts within parts are named.
    var PLACE = 40;
    var DEEP = 3;
    // The screen is at rest once its fields have stood still for STILL and
    // no request of the page runs; read every EVERY, waited for at most
    // REST, milliseconds. A list still short of a wanted choice is given LIST.
    var EVERY = 100;
    var STILL = 500;
    var LIST = 1500;
    var REST = 5000;

    var page = Math.random().toString(36).slice(2, 10) + Date.now().toString(36);
    var count = 0;
    var looks = {};
    var order = [];
    var jobs = {};
    var line = Promise.resolve();
    // The page's own fetch() requests under way while values are written.
    var asking = 0;
    // A box is being pressed by the writer: a browser calls the change that
    // follows trusted, as if a hand had made it.
    var pressing = false;

    function watch() {
        return window.pgAssistantWatch;
    }

    // ------------------------------------------------------------ values

    function fold(text) {
        var lang = (document.documentElement && document.documentElement.lang) || undefined;
        var said = String(text === null || text === undefined ? "" : text).replace(/\s+/g, " ").trim();

        try {
            return said.toLocaleLowerCase(lang);
        } catch (e) {
            return said.toLowerCase();
        }
    }

    // The one choice a wanted value names: by its value, else by its text.
    // choices: [{value, text, off}]. null for none, or for a text two
    // different choices carry. Pure.
    function choiceOf(choices, wanted) {
        var open = choices.filter(function (one) {
            return !one.off;
        });
        var by = open.filter(function (one) {
            return one.value === String(wanted);
        });

        if (by.length) {
            return by[0];
        }
        by = (fold(wanted) === "") ? [] : open.filter(function (one) {
            return fold(one.text) === fold(wanted);
        });

        return (by.length && by.every(function (one) {
            return one.value === by[0].value;
        })) ? by[0] : null;
    }

    // "1234.56" as the number a money box shows, with its own decimal sign.
    // The box's own way of writing (1.234,56) is taken too. null for what is
    // no number, or one with more decimals than the box holds (1.234 on a
    // box of two: a thousand, or one and a bit?). Pure.
    function moneyText(value, radix, digits) {
        var said = String(value).replace(/[\s\u00A0]/g, "");

        if (said === "") {
            return "";
        }
        if (!/^-?\d+(\.\d+)?$/.test(said) && (radix === ",") && /^-?(\d+|\d{1,3}(\.\d{3})+)(,\d+)?$/.test(said)) {
            said = said.replace(/\./g, "").replace(",", ".");
        } else if (/^-?\d{1,3}(,\d{3})+(\.\d+)?$/.test(said) && (radix !== ",")) {
            said = said.replace(/,/g, "");
        }
        if (!/^-?\d+(\.\d+)?$/.test(said) || ((said.split(".")[1] || "").length > digits)) {
            return null;
        }

        return said.replace(".", radix);
    }

    // The number a money box's text says. Pure.
    function moneyNumber(text, radix) {
        var said = String(text).replace(/[^\d,.\-]/g, "");

        said = (radix === ",") ? said.replace(/\./g, "").replace(",", ".") : said.replace(/,/g, "");

        return (said === "") ? null : parseFloat(said);
    }

    // A date, a date and time or a time as ISO text; null for none that is
    // on the calendar. Pure.
    function isoOf(value, type) {
        var said = String(value).trim();
        var parts = /^(?:(\d{4})-(\d{2})-(\d{2}))?(?:[T ]?(\d{1,2}):(\d{2})(?::\d{2})?)?$/.exec(said);

        if (!parts || ((type !== "time") && !parts[1]) || ((type === "time") && (parts[1] || !parts[4]))) {
            return null;
        }
        if (parts[1]) {
            var day = new Date(Date.UTC(+parts[1], +parts[2] - 1, +parts[3]));

            if ((day.getUTCMonth() !== +parts[2] - 1) || (day.getUTCDate() !== +parts[3])) {
                return null;
            }
        }
        if (parts[4] && ((+parts[4] > 23) || (+parts[5] > 59))) {
            return null;
        }

        var date = parts[1] ? parts[1] + "-" + parts[2] + "-" + parts[3] : "";
        var time = parts[4] ? ("0" + parts[4]).slice(-2) + ":" + parts[5] : "";

        if (type === "date") {
            return time ? null : date;
        }

        return (type === "time") ? time : date + " " + (time || "00:00");
    }

    // ------------------------------------------------------------ fields

    function fire(el, names) {
        names.forEach(function (name) {
            el.dispatchEvent(new Event(name, {bubbles: true}));
        });
    }

    // Site Settings puts back what nobody typed unless it is told whose it
    // is (window.pgSettingsAdopt()), so it is told with each write.
    function adopt(els) {
        if (typeof window.pgSettingsAdopt === "function") {
            window.pgSettingsAdopt(els);
        }
    }

    function adoptRef(ref) {
        var holder = (ref.type === "picker") ? holderOf(ref.el) : null;

        adopt(holder ? ref.els.concat([holder]) : ref.els);
    }

    // Read-only by its screen; the Site Settings guard against password
    // managers marks the fields it only holds (data-pgro).
    function shut(el) {
        return !!el.disabled || (!!el.matches && el.matches(":disabled")) || (!!el.readOnly && !el.hasAttribute("data-pgro"));
    }

    // Would a change of the field send its form or leave the page.
    function sends(el) {
        return /submit|location|\.href|window\.open|navigate/i.test([el.getAttribute("onchange"), el.getAttribute("oninput"), el.getAttribute("onclick")].join(" "));
    }

    // The screen a field stands on: the open category of the Site Settings
    // window is a screen of its own.
    function screenOf(el) {
        var box = el.closest("#pg_settings_modal");
        var now = box ? box.querySelector(".pg-sm-link.is-active[data-pane]") : null;

        return box ? "settings_" + (now ? now.getAttribute("data-pane") : "") + ".php" : "";
    }

    // Is nothing filled on a screen, as the server says (ws_ai_fill_line()
    // closed). Pure.
    function closedScreen(screen, closed) {
        var pane = /^settings_([a-z0-9_]*)\.php$/.exec(screen || "");

        if (!closed || !/^[a-z0-9_]+\.php$/.test(screen || "")) {
            return true;
        }

        return pane ? ((closed.settings || []).indexOf(pane[1]) < 0) : ((closed.screens || []).indexOf(screen) >= 0);
    }

    // The product screen's parts that are a field of their own though they
    // are none of the page's: the card each stands on and its title.
    var PARTS = {
        variants: {el: "pg_pb_attributes", card: "#pg_pb_sec_variants", title: "#pg_pb_sec_variants .card-header .h5"},
        pictures: {el: "software_image_picker_container", card: "#pg_pb_image_drop", title: "#pg_pb_pics_title"}
    };

    function partOf(el) {
        return (window.pgProductFill && el.id && el.closest("#pg_pb_form") && Object.keys(PARTS).filter(function (type) {
            return PARTS[type].el === el.id;
        })[0]) || "";
    }

    // The options of a list: those of a select, or the check boxes of a
    // product's marked attribute (product_several.js), which are one field.
    function optionsOf(el) {
        return Array.prototype.slice.call(el.options || el.querySelectorAll("input[name='several_options[]']"));
    }

    function optionText(option) {
        return option.nextElementSibling && (option.type === "checkbox") ? option.nextElementSibling.textContent : option.textContent;
    }

    // Chooses these values of a list and no other, as a hand would.
    function choose(el, values) {
        if (el.options) {
            optionsOf(el).forEach(function (option) {
                option.selected = values.indexOf(option.value) >= 0;
            });
            return;
        }
        optionsOf(el).forEach(function (box) {
            if (box.checked !== (values.indexOf(box.value) >= 0)) {
                box.checked = !box.checked;
                fire(box, ["input", "change"]);
            }
        });
    }

    function typeOf(el) {
        var tag = el.tagName.toLowerCase();
        var type = String(el.type || "").toLowerCase();

        if (partOf(el)) {
            return partOf(el);
        }
        if (el.hasAttribute("data-pg-several")) {
            return "multi";
        }
        if (el.hasAttribute("data-pg-date-selects")) {
            return "date";
        }
        if (el.classList.contains("pg-pfield-input")) {
            return "picker";
        }
        if (tag === "select") {
            return el.multiple ? "multi" : "select";
        }
        if (tag === "textarea") {
            return watch().editor(el) ? "rich" : "textarea";
        }
        if (tag !== "input") {
            return "";
        }
        if (el.hasAttribute("data-pg-chips")) {
            return "chips";
        }
        if (el.hasAttribute("data-pg-date") || (type === "date")) {
            return "date";
        }
        if (el.hasAttribute("data-pg-datetime") || (type === "datetime-local")) {
            return "datetime";
        }
        if (el.hasAttribute("data-pg-time") || (type === "time")) {
            return "time";
        }
        if (el.getAttribute("data-inputmask-alias") === "currency") {
            return "money";
        }
        if (type === "range") {
            return "number";
        }

        return (["text", "number", "checkbox", "radio", "email", "url", "tel", "color"].indexOf(type) >= 0) ? type : "";
    }

    // A field that may be listed and written now; its widget may stand in
    // for it on the screen. away: not asked whether it stands on it.
    function fillable(el, column, away) {
        var w = watch();
        var tag = el.tagName.toLowerCase();
        var form = el.form || el.closest("form");

        if (partOf(el)) {
            return !el.closest("[data-pg-secret]") && w.told.shown(document.querySelector(PARTS[partOf(el)].card));
        }
        // The variants are one field (partOf()): their boxes are not listed.
        if (el.closest("#pg_pb_attributes, #pg_pb_price_rules, #pg_pb_matrix")) {
            return false;
        }
        // The ticks of a marked attribute are one field, their card.
        if (el.closest("[data-pg-several]")) {
            return el.hasAttribute("data-pg-several") && !el.closest("[data-pg-secret]") && (away || w.told.shown(el));
        }
        if ((column && column.contains(el)) || !typeOf(el) || el.closest("#assistant_panel, [data-pg-list-table], .pg-list-table, [role='search'], .pg-toolbar, .cke, .pg-code-editor, .pg-chips")) {
            return false;
        }
        // "Select all" over a list of check boxes.
        if (/^multiselect-checkbox-checker/.test(el.id || "")) {
            return false;
        }
        if ((form && (String(form.getAttribute("method") || "").toLowerCase() === "get")) || sends(el)) {
            return false;
        }
        if (tag === "div" || tag === "fieldset" || tag === "span") {
            // A date's month, day and year lists behind one box.
            var lists = el.querySelectorAll("select");

            return !el.closest("[data-pg-secret]") && (lists.length >= 3) && !Array.prototype.some.call(lists, shut) && (away || w.told.shown(el));
        }
        if (w.told.secret(el) || el.closest("[data-pg-date-selects]")) {
            return false;
        }
        if (el.classList.contains("pg-pfield-input")) {
            var value = holderOf(el);

            return !!value && !el.disabled && !w.told.secret(value) && (away || w.told.shown(el));
        }

        var editor = w.editor(el);

        return !shut(el) && !(editor && editor.readOnly) && (away || w.fieldShown(el));
    }

    // What lets a shut part of the product form out: [the key of its switch,
    // the value that opens it], null for a part no field opens.
    function opener(node, form) {
        var by = node.id ? form.querySelector("input.collapse-switcher[data-bs-target='#" + node.id + "']") : null;

        // Edit Product holds one product: nothing brings these out.
        if (node.classList.contains("pg-pb-group-only")) {
            return window.pgProductFill.single ? null : ["variants", ""];
        }
        // The discount of a bundle priced as the sum of its products.
        if (node.id === "pg_pb_bundle_discount_col") {
            return ["bundle_pricing", "sum"];
        }

        return (by && !node.classList.contains("show-reverse")) ? [nameOf(by), (by.type === "radio") ? by.value : "on"] : null;
    }

    // The field a product form's field stands behind while that is off, as
    // opener() says it; null for one that is out, or shut in some other way
    // (a folded part, a dialog, a menu).
    function behind(el, column) {
        var form = el.closest("#pg_pb_form");
        var editor = watch().editor(el);
        var first = null;

        if (!form || !window.pgProductFill || partOf(el) || !fillable(el, column, true)) {
            return null;
        }
        for (var node = el.pgChipsBox || (editor && editor.container && editor.container.$) || el; node && (node !== form); node = node.parentElement) {
            if ((node.tagName === "DETAILS") && !node.open) {
                return null;
            }
            if (window.getComputedStyle(node).display === "none") {
                var by = opener(node, form);

                if (!by) {
                    return null;
                }
                first = first || by;
            }
        }

        return first;
    }

    // The hidden input a picker field posts.
    function holderOf(el) {
        var box = el.closest("[data-pg-picker-field]");

        return box ? box.querySelector("[data-pg-picker-value]") : null;
    }

    function nameOf(el) {
        if (partOf(el)) {
            return partOf(el);
        }
        if (el.hasAttribute("data-pg-several")) {
            return "several_options:" + el.getAttribute("data-pg-several");
        }
        if (el.hasAttribute("data-pg-date-selects")) {
            var month = el.querySelector("select");

            return month ? String(month.name || "").replace(/_?(month|day|year)$/, "") : "";
        }

        var from = el.classList.contains("pg-pfield-input") ? holderOf(el) : el;

        return (from && from.name) || (el.id ? "#" + el.id : "");
    }

    function groupLabel(el) {
        var box = el.closest("fieldset, [role='radiogroup'], [role='group']");
        var legend = box ? box.querySelector("legend") : null;
        var by = box ? document.getElementById(box.getAttribute("aria-labelledby") || "") : null;

        return watch().told.words(legend || by || {childNodes: []}, 120, true) || (box && box.getAttribute("aria-label")) || el.name;
    }

    function labelOf(el, type) {
        if (partOf(el)) {
            return watch().told.words(document.querySelector(PARTS[type].title) || {childNodes: []}, 120, true) || type;
        }
        if ((type === "radio") || el.hasAttribute("data-pg-several")) {
            return groupLabel(el);
        }
        if (el.hasAttribute("data-pg-date-selects")) {
            var label = el.querySelector("legend, label");

            return label ? watch().told.words(label, 120, true) : nameOf(el);
        }

        // Without the mark of a required field.
        return watch().told.label(el).replace(/\s*\*$/, "");
    }

    // ------------------------------------------------------------- places

    // What a part of the page is called by, before the first field in it.
    var CALLED = "legend, caption, summary, h1, h2, h3, h4, h5, h6, .h1, .h2, .h3, .h4, .h5, .h6";
    var CONTROLS = "input, select, textarea";

    function partWords(node) {
        return (node && !node.closest("[data-pg-secret]") && watch().told.shown(node)) ? watch().told.words(node, PLACE, true) : "";
    }

    // The smallest element that holds them all.
    function around(els) {
        var node = els[0];

        while (node.parentElement && !els.every(function (el) {
            return node.contains(el);
        })) {
            node = node.parentElement;
        }

        return node;
    }

    // The part's own name on the screen, '' for none. els: the fields of one
    // label in it; title: that label, which names nothing here.
    function partName(part, els, title) {
        var by = document.getElementById(part.getAttribute("aria-labelledby") || "");
        var inner = (els.length > 1) ? around(els) : null;
        var found = [partWords(by), part.closest("[data-pg-secret]") ? "" : watch().told.clean(part.getAttribute("aria-label") || "", PLACE)];

        function named(text) {
            return !!text && (fold(text) !== fold(title));
        }

        if (part.tagName === "TR") {
            // A row's header, else its first cell of plain words before the
            // field; a sum or a price there is no name.
            var cells = Array.prototype.slice.call(part.children);
            var end = cells.findIndex(function (cell) {
                return cell.contains(els[0]);
            });

            cells.slice(0, Math.max(0, end)).filter(function (cell) {
                return !cell.querySelector(CONTROLS);
            }).sort(function (a, b) {
                return (b.tagName === "TH") - (a.tagName === "TH");
            }).forEach(function (cell, index) {
                var said = partWords(cell);

                if ((/\p{L}/u.test(said) && !/^\d[\d.,\s]*\p{L}{1,3}$/u.test(said)) || ((index === 0) && /^[1-9]\d{0,4}\.?$/.test(said))) {
                    found.push(said);
                }
            });
        } else {
            // A heading of its own, not of a smaller part in it.
            Array.prototype.some.call(part.querySelectorAll(CALLED + ", " + CONTROLS), function (node) {
                if (node.matches(CONTROLS)) {
                    return node === els[0];
                }
                if (!inner || !Array.prototype.some.call(inner.children, function (child) {
                    return child.contains(node) && els.some(function (el) {
                        return child.contains(el);
                    });
                })) {
                    found.push(partWords(node));
                }

                return node.contains(els[0]);
            });
        }
        // A heading that stands right before it.
        if (part.previousElementSibling && part.previousElementSibling.matches(CALLED)) {
            found.push(partWords(part.previousElementSibling));
        }

        return found.filter(named)[0] || "";
    }

    // The parts' numbers: their place among the rows like them, one without
    // the field (a shut row) counted too; null for parts that are no rows.
    function partPlaces(parts) {
        var first = parts[0];

        if (!parts.every(function (part) {
            return (part.tagName === first.tagName) && (part.className === first.className || (/^(TR|LI)$/.test(part.tagName) && (part.parentElement === first.parentElement)));
        })) {
            return null;
        }

        var rows = Array.prototype.filter.call(first.parentElement.children, function (node) {
            return (parts.indexOf(node) >= 0) || ((node.tagName === first.tagName) && !!node.querySelector(CONTROLS) && watch().told.shown(node));
        });

        return parts.map(function (part) {
            return rows.indexOf(part) + 1;
        });
    }

    function sole(list) {
        return list.every(function (one, index) {
            return list.indexOf(one) === index;
        });
    }

    // Where each field stands whose label others of the screen have too:
    // key => names (text) and places (numbers) of the parts it stands in,
    // the outer one first. Read from what the screen shows, never from what
    // is typed. refs: scan()'s.
    function placesOf(refs) {
        var groups = {};
        var out = {};

        Object.keys(refs).forEach(function (key) {
            var title = labelOf(refs[key].el, refs[key].type);
            var name = "=" + fold(title);

            groups[name] = groups[name] || {title: title, keys: []};
            groups[name].keys.push(key);
        });
        Object.keys(groups).forEach(function (name) {
            var group = groups[name];
            var paths = {};
            var numbered = {};

            function part(keys) {
                if (keys.length < 2) {
                    return;
                }

                var top = around(keys.map(function (key) {
                    return refs[key].el;
                }));
                var parts = [];
                var held = [];

                keys.forEach(function (key) {
                    var node = refs[key].el;

                    while (node.parentElement && (node.parentElement !== top) && (node !== top)) {
                        node = node.parentElement;
                    }

                    var at = parts.indexOf(node);

                    if (at < 0) {
                        at = parts.push(node) - 1;
                        held.push([]);
                    }
                    held[at].push(key);
                });
                if (parts.length < 2) {
                    return;
                }

                var places = partPlaces(parts);
                var names = parts.map(function (node, index) {
                    var said = partName(node, held[index].map(function (key) {
                        return refs[key].el;
                    }), group.title);

                    return /^[1-9]\d{0,4}\.?$/.test(said) ? parseInt(said, 10) : said;
                });
                var known = names.map(function (one) {
                    return fold(one);
                });
                var called = names.map(function (one, index) {
                    return ((one !== "") && (known.indexOf(known[index]) === known.lastIndexOf(known[index]))) ? one : (places ? places[index] : "");
                });

                // A row's own number and another one's place are the same.
                if (places && !sole(called)) {
                    called = places;
                }
                held.forEach(function (own, index) {
                    own.forEach(function (key) {
                        paths[key] = (paths[key] || []).concat((called[index] === "") ? [] : [called[index]]);
                        numbered[key] = (numbered[key] || []).concat([(called[index] === "") ? index + 1 : called[index]]);
                    });
                    part(own);
                });
            }

            function sayable(all) {
                return sole(group.keys.map(function (key) {
                    return JSON.stringify((all[key] || []).slice(-DEEP));
                }));
            }

            if (group.keys.length < 2) {
                return;
            }
            part(group.keys);
            group.keys.forEach(function (key, index) {
                var path = (sayable(paths) ? paths : (sayable(numbered) ? numbered : {}))[key] || (sayable(paths) ? [] : [index + 1]);

                if (path.length) {
                    out[key] = path.slice(-DEEP);
                }
            });
        });

        return out;
    }

    // A label with its row, as ws_ai_fill_label() makes it: "Qty (Row 2)".
    function placed(label, row, words) {
        return (row && row.length) ? label + " (" + row.map(function (one) {
            return (typeof one === "number") ? String(words.row || "{n}").replace("{n}", one) : one;
        }).join(", ") + ")" : label;
    }

    // The screen's fields now: key => {el, els (a radio group), type, after
    // (behind(), for one that is not out)}. A key is the field's name; check
    // boxes of one name add their value, and other repeats a number.
    function scan(column) {
        var w = watch();
        var found = {};
        var open = w.dialogs(column);
        var modal = open.filter(function (node) {
            try {
                return node.matches(":modal");
            } catch (e) {
                return false;
            }
        });
        // Behind a modal window nothing can be seen or corrected.
        var roots = modal.length ? modal : open.concat([document.querySelector(".software-content") || document.body]);
        var seen = [];

        roots.forEach(function (root) {
            Array.prototype.forEach.call(root.querySelectorAll("input, select, textarea, [data-pg-date-selects], [data-pg-several], #pg_pb_attributes, #software_image_picker_container"), function (el) {
                var after = null;

                if ((seen.indexOf(el) >= 0) || (!fillable(el, column) && !(after = behind(el, column)))) {
                    return;
                }
                seen.push(el);

                var type = typeOf(el);
                var name = nameOf(el);

                if (!name) {
                    return;
                }
                if ((type === "checkbox") && /\[\]$/.test(name)) {
                    name += "=" + el.value;
                }

                var key = name;

                for (var n = 2; found[key]; n++) {
                    // The buttons of one name in one form are one group.
                    if ((type === "radio") && (found[key].type === "radio") && (found[key].el.form === el.form)) {
                        found[key].els.push(el);
                        return;
                    }
                    key = name + "~" + n;
                }
                found[key] = {el: el, els: [el], type: type, after: after};
            });
        });

        return found;
    }

    // scan() with the keys a look gave its fields. Repeats of one name are
    // told apart by a number, which moves on when a row before them is taken
    // away or added: while one of them still stands on the page each keeps
    // its own key, one that is gone leaves its key empty and a new one gets
    // a number of its own. els: key => element.
    function known(column, els) {
        var found = scan(column);
        var out = {};
        var groups = {};

        function base(key) {
            return key.replace(/~\d+$/, "");
        }
        function group(key) {
            var name = base(key);

            groups[name] = groups[name] || {now: [], then: []};

            return groups[name];
        }

        Object.keys(els).forEach(function (key) {
            group(key).then.push(key);
        });
        Object.keys(found).forEach(function (key) {
            group(key).now.push(key);
        });
        Object.keys(found).forEach(function (key) {
            var one = group(key);
            var own = one.then.filter(function (each) {
                return els[each] === found[key].el;
            })[0];
            var moved = (one.now.length > 1 || one.then.length > 1) && one.then.some(function (each) {
                return els[each].isConnected;
            });

            if (!moved || own) {
                out[own || key] = found[key];
                return;
            }
            for (var n = 2; els[base(key) + "~" + n] || out[base(key) + "~" + n]; n++) {
                // The next number nobody has.
            }
            out[base(key) + "~" + n] = found[key];
        });

        return out;
    }

    function choicesOf(ref) {
        if ((ref.type === "select") || (ref.type === "multi")) {
            return optionsOf(ref.el).map(function (option) {
                return {value: option.value, text: watch().told.clean(optionText(option), 80), off: option.disabled || (!!option.parentNode && !!option.parentNode.disabled)};
            });
        }
        if (ref.type === "radio") {
            return ref.els.map(function (el) {
                return {value: el.value, text: watch().told.label(el), off: el.disabled};
            });
        }

        return [];
    }

    // The record a field belongs to: its form's address and the id posted
    // with it.
    function recordOf(el) {
        var form = el.form || el.closest("form, dialog, [role='dialog']");
        var ids = form ? Array.prototype.filter.call(form.querySelectorAll("input[type='hidden']"), function (one) {
            return one.name === "id";
        }).map(function (one) {
            return one.value;
        }) : [];

        return (form ? (form.id || "") + "|" + (form.getAttribute("action") || "") : "") + "|" + ids.join(",");
    }

    function address() {
        return location.pathname + location.search;
    }

    // ------------------------------------------------------------ reading

    // What a field holds, as it can be put back; compared as text.
    function raw(ref) {
        var el = ref.el;

        switch (ref.type) {
        case "variants":
            return window.pgProductFill.state();
        case "pictures":
            return window.pgProductFill.pictures();
        case "checkbox":
            return el.checked;
        case "radio":
            var on = ref.els.filter(function (one) {
                return one.checked;
            })[0];

            return on ? on.value : null;
        case "multi":
            return optionsOf(el).filter(function (option) {
                return el.options ? option.selected : option.checked;
            }).map(function (option) {
                return [option.value, optionText(option)];
            });
        case "select":
            var option = el.options[el.selectedIndex];

            return option ? [option.value, option.textContent] : null;
        case "rich":
            var editor = watch().editor(el);

            return editor ? String(editor.getData() || "") : el.value;
        case "picker":
            var box = el.closest("[data-pg-picker-field]");
            var meta = box ? box.querySelector(".pg-pfield-meta") : null;
            var holder = holderOf(el);

            return [holder ? holder.value : "", el.value, meta ? meta.textContent : ""];
        case "date":
            if (el.hasAttribute("data-pg-date-selects")) {
                return window.pgDatePicker ? window.pgDatePicker.get(el) : "";
            }
        }

        return el.value;
    }

    function same(a, b) {
        return JSON.stringify(a) === JSON.stringify(b);
    }

    // The variants as text: the attributes in use, then the rows, only what
    // differs from the other state when there is one. Pure.
    function variantsText(state, other) {
        function axes(one) {
            return one.axes.map(function (axis) {
                return axis.name + ": " + axis.options.join(", ");
            }).join("; ");
        }
        // label: the name is left out when the row's options are in it.
        function row(one, key, label) {
            var values = one.rows[key] || {};
            var name = String(values.short_description || "");

            return [values.name, values.price, values.inventory_quantity, (label && (name.indexOf(label) >= 0)) ? "" : name, values.barcode, values.gtin, (values.images || []).join(", ")].filter(Boolean).join(" \u00B7 ");
        }
        function drawn(one, key) {
            return one.drawn.some(function (each) {
                return each.key === key;
            });
        }

        return [(other && (axes(other) === axes(state))) ? "" : axes(state)].concat(state.drawn.filter(function (each) {
            return !other || !drawn(other, each.key) || (row(other, each.key) !== row(state, each.key));
        }).map(function (each) {
            return each.label + ": " + row(state, each.key, each.label);
        })).filter(Boolean).join("; ");
    }

    // What the card says of a value read by raw().
    function said(type, value, words) {
        var text = value;

        if (type === "checkbox") {
            return value ? words.on : words.off;
        }
        if (type === "variants") {
            text = variantsText(value, null);
        } else if (type === "pictures") {
            text = value.map(function (one) {
                return one.value;
            }).join(", ");
        } else if (type === "select") {
            text = value ? (value[1] || value[0]) : "";
        } else if (type === "multi") {
            text = value.map(function (one) {
                return String(one[1] || one[0]).trim();
            }).join(", ");
        } else if (type === "picker") {
            text = value[0] ? (value[1] || value[0]) : "";
        } else if (type === "rich") {
            text = watch().told.html(value, 200);
        }

        return watch().told.clean(text, 200) || words.empty;
    }

    function saidOf(ref, value, words) {
        if ((ref.type === "radio") && (value !== null)) {
            var on = ref.els.filter(function (one) {
                return one.value === value;
            })[0];

            return on ? watch().told.label(on) : String(value);
        }
        if (ref.el.pgParts && same(value, raw(ref))) {
            return ref.el.pgParts.box.value || words.empty;
        }

        return said(ref.type, value, words);
    }

    // ------------------------------------------------------------ writing
    //
    // Each writer answers a promise of '' (it holds the value) or why not
    // (ws_ai_fill_card_words() why); a refused value leaves the field as it
    // was.

    function radixOf(el) {
        return el.getAttribute("data-inputmask-radixPoint") || ".";
    }

    // Would the browser take the text in the field, asked of a copy so
    // that nothing is written yet.
    function takes(el, value) {
        if ((el.maxLength > 0) && (value.length > el.maxLength)) {
            return "long";
        }

        var copy = el.cloneNode(false);

        copy.value = value;
        if (value === "") {
            // A colour or a slider is never empty: the browser puts black or
            // the middle there.
            return (copy.value === "") ? "" : "value";
        }
        if ((copy.value !== value) && !((el.type === "number") && (copy.value !== "") && (parseFloat(copy.value) === parseFloat(value))) && (copy.value !== value.toLowerCase())) {
            return "value";
        }

        var is = copy.validity || {};

        return (is.badInput || is.typeMismatch || is.patternMismatch || is.rangeOverflow || is.rangeUnderflow || is.stepMismatch) ? "value" : "";
    }

    function refresh(el) {
        if (el.pgFieldKind && window.pgFields) {
            window.pgFields.refresh(el);
        }
    }

    function press(el) {
        pressing = true;
        try {
            el.click();
        } finally {
            pressing = false;
        }
    }

    function putText(el, text) {
        el.value = text;
        adopt([el]);
        fire(el, ["input", "change"]);
        // A narrow box shows the value's start, not its end.
        el.scrollLeft = 0;
    }

    function writeSelect(ref, wanted) {
        var el = ref.el;
        var list = choicesOf(ref);
        var picks = wanted.map(function (one) {
            return ((one === "") && !choiceOf(list, "")) ? null : choiceOf(list, one);
        });

        if (picks.indexOf(null) >= 0) {
            var source = el.getAttribute("data-pg-source");

            return source ? remoteChoices(el, wanted, picks, source).then(function (ok) {
                return ok ? writeSelect(ref, wanted) : "choice";
            }) : Promise.resolve("choice");
        }

        var values = picks.map(function (one) {
            return one.value;
        });

        if ((el.pgFieldKind === "combobox") && window.pgCombobox) {
            window.pgCombobox.set(el, el.multiple ? values : (values[0] || ""));
        } else {
            choose(el, values);
            if (el.options) {
                fire(el, ["input", "change"]);
            }
        }

        return Promise.resolve("");
    }

    // A list searched on the server: the wanted ones are asked for and
    // added as options; true when each was found.
    function remoteChoices(el, wanted, picks, source) {
        return Promise.all(wanted.map(function (one, index) {
            if (picks[index]) {
                return true;
            }

            return fetch(source + (source.indexOf("?") < 0 ? "?" : "&") + "q=" + encodeURIComponent(one), {credentials: "same-origin", headers: {Accept: "application/json"}}).then(function (answer) {
                return answer.json();
            }).then(function (data) {
                var hit = choiceOf(((data && data.results) || []).map(function (item) {
                    return {value: String(item.id), text: String(item.text || "")};
                }), one) || (el.hasAttribute("data-pg-free-text") ? {value: one, text: one} : null);

                if (!hit) {
                    return false;
                }
                if (!choiceOf(choicesOf({el: el, type: "select"}), hit.value)) {
                    el.appendChild(new Option(hit.text, hit.value));
                }

                return true;
            });
        })).then(function (found) {
            return found.every(Boolean);
        }, function () {
            return false;
        });
    }

    function writeChips(el, list) {
        var cut = el.getAttribute("data-pg-separator") || el.getAttribute("data-separator") || ",";

        if (list.some(function (one) {
            return one.indexOf(cut) >= 0;
        })) {
            return "value";
        }
        if ((el.maxLength > 0) && (list.join(cut).length > el.maxLength)) {
            return "long";
        }
        if (window.pgChips) {
            window.pgChips.set(el, list);
        } else {
            putText(el, list.join(cut));
        }

        return "";
    }

    function writeDate(ref, value) {
        var el = ref.el;
        var iso = (value === "") ? "" : isoOf(value, ref.type);
        var native = /^(date|datetime-local|time)$/.test(String(el.type || ""));
        var tool = (ref.type === "date") ? window.pgDatePicker : window.pgDateTimeField;

        if (iso === null) {
            return "value";
        }
        if (native && takes(el, iso.replace(" ", "T"))) {
            return "value";
        }
        if (!window.pgFields || !tool || !(el.hasAttribute("data-pg-date-selects") || el.hasAttribute("data-pg-date") || el.hasAttribute("data-pg-datetime") || el.hasAttribute("data-pg-time"))) {
            putText(el, iso.replace(" ", "T"));

            return "";
        }

        tool.set(el, iso);

        return (tool.get(el) === iso) ? "" : "value";
    }

    function writeRich(el, html) {
        var editor = watch().editor(el);

        if (!editor) {
            return Promise.resolve("gone");
        }
        if (editor.readOnly) {
            return Promise.resolve("shut");
        }

        return new Promise(function (done) {
            var timer = window.setTimeout(function () {
                done("failed");
            }, 4000);

            function set() {
                // The editor loads the text in the background.
                editor.setData(html, {callback: function () {
                    window.clearTimeout(timer);
                    editor.updateElement();
                    // Its own listeners (the AI mark, a counter).
                    editor.fire("change");
                    fire(el, ["input", "change"]);
                    done(((html === "") || watch().told.html(editor.getData()) || /<(img|iframe|hr|table)/i.test(editor.getData())) ? "" : "value");
                }});
            }

            if (editor.status === "ready") {
                set();
            } else {
                editor.on("instanceReady", set);
            }
        });
    }

    function askPicker(params) {
        var node = document.getElementById("pg_picker_config");
        var config = {};

        try {
            config = JSON.parse(node ? node.textContent : "{}") || {};
        } catch (e) {
            config = {};
        }
        if (!config.endpoint) {
            return Promise.reject(new Error("no picker"));
        }

        return fetch(config.endpoint + "?" + params.map(function (pair) {
            return encodeURIComponent(pair[0]) + "=" + encodeURIComponent(pair[1]);
        }).join("&"), {credentials: "same-origin", headers: {Accept: "application/json"}}).then(function (answer) {
            return answer.ok ? answer.json() : {};
        });
    }

    // A record by its stored value (an id, a file's name), else by its
    // exact name: only one the picker's own server answer lets be chosen.
    function writePicker(el, value) {
        var box = el.closest("[data-pg-picker-field]");
        var kind = box.getAttribute("data-pg-picker-kind") || "";

        if (!window.pgPicker || !window.pgPicker.set) {
            return Promise.resolve("failed");
        }
        if (value === "") {
            window.pgPicker.clear(el);

            return Promise.resolve("");
        }

        return askPicker([["kind", kind], ["request", "resolve"], ["values[]", value]]).then(function (answer) {
            var item = (answer.items || [])[0];

            if (item && item.text && ((item.state === "ok") || (item.state === undefined)) && !item.mark) {
                return item;
            }

            return askPicker([["kind", kind], ["request", "search"], ["q", value], ["per_page", 8]]).then(function (found) {
                var hits = (found.items || []).filter(function (one) {
                    return !one.mark && !one.isFolder && (fold(one.text) === fold(value));
                });

                return (hits.length === 1) ? hits[0] : null;
            });
        }).then(function (item) {
            if (!item || !el.isConnected) {
                return "found";
            }
            window.pgPicker.set(el, item);

            return "";
        }, function () {
            return "found";
        });
    }

    // Pictures by file id or exact name, as the product builder draws them:
    // one already on the product as it stands, another only when the
    // picker's own answer lets it be chosen. null when one is not found.
    function findPictures(list) {
        var here = window.pgProductFill.pictures();

        return Promise.all(list.map(function (value) {
            var there = here.filter(function (one) {
                return (one.value === value) || (/^\d+$/.test(value) && (String(one.facts.id || "") === value));
            })[0];

            if (there) {
                return there;
            }

            return (/^\d+$/.test(value) ? askPicker([["kind", "file"], ["request", "resolve"], ["values[]", value]]) : Promise.resolve({items: [{text: value, state: "ok"}]})).then(function (answer) {
                var file = (answer.items || [])[0];

                return (file && file.text && (file.state === "ok")) ? askPicker([["kind", "image"], ["request", "resolve"], ["values[]", file.text]]) : {};
            }).then(function (answer) {
                var item = (answer.items || [])[0];

                return (item && item.text && (item.state === "ok")) ? {value: item.text, facts: item} : null;
            });
        })).then(function (found) {
            // The same picture by its id and by its name is one picture.
            return found.every(Boolean) ? found.filter(function (one, index) {
                return found.map(function (each) {
                    return each.value;
                }).indexOf(one.value) === index;
            }) : null;
        }, function () {
            return null;
        });
    }

    // The value of a variants field with its prices as the rows write them
    // and its pictures by name, put on the screen in one go.
    function writeVariants(ref, value) {
        var tool = window.pgProductFill;
        var radix = tool.price(0).charAt(1);
        var why = "";

        return Promise.all((value.rows || []).map(function (row) {
            var values = {};

            ["sku", "name", "stock", "barcode", "gtin"].forEach(function (part) {
                if (row[part] !== undefined) {
                    values[part] = String(row[part]);
                }
            });
            if (row.price !== undefined) {
                var text = moneyText(row.price, radix, 2);

                if (!text) {
                    why = "value";
                } else {
                    values.price = tool.price(moneyNumber(text, radix));
                }
            }
            if (!row.pictures) {
                return {options: row.options, values: values};
            }

            return findPictures(row.pictures).then(function (found) {
                why = found ? why : "found";
                values.pictures = (found || []).map(function (one) {
                    return one.value;
                });

                return {options: row.options, values: values};
            });
        })).then(function (rows) {
            ref.wrote = {axes: value.axes || [], rows: rows};

            return why || tool.put(ref.wrote);
        });
    }

    // The switches turned off below, until their group is taken off again.
    var mailOff = [];

    // A contact put into a mailing group by a fill: that group's own switch
    // for its e-mails comes up turned on, a yes nobody gave, so it goes off.
    // A contact who was in the group as the screen was opened keeps their
    // answer. With the group taken off again (an Undo) the switch stands as
    // the screen drew it, for a person who adds the group by hand.
    function mailingSwitch(el) {
        var cell = el.closest("[data-pg-contact-group]");
        var row = cell ? cell.querySelector("[data-pg-contact-group-opt-in]") : null;
        var box = row ? row.querySelector("input") : null;

        if (!box || (box === el)) {
            return;
        }

        var at = mailOff.indexOf(box);

        if (el.checked && !el.defaultChecked && box.checked) {
            press(box);
            mailOff.push(box);
        } else if (!el.checked && (at >= 0)) {
            mailOff.splice(at, 1);
            if (!box.checked) {
                press(box);
            }
        }
    }

    function write(ref, value) {
        var el = ref.el;
        var why = "";

        switch (ref.type) {
        case "variants":
            return writeVariants(ref, value);
        case "pictures":
            return findPictures([].concat(value).map(String)).then(function (found) {
                if (!found) {
                    return "found";
                }
                window.pgProductFill.putPictures(found);

                return "";
            });
        case "checkbox":
            // A click, as a hand gives it: a box's own script often listens
            // to that alone.
            if (el.checked !== (value === "on")) {
                press(el);
                why = (el.checked === (value === "on")) ? "" : "value";
                mailingSwitch(el);
            }

            return Promise.resolve(why);
        case "radio":
            var pick = choiceOf(choicesOf(ref), value);
            var one = pick ? ref.els.filter(function (each) {
                return each.value === pick.value;
            })[0] : null;

            if (!one) {
                return Promise.resolve("choice");
            }
            if (!one.checked) {
                press(one);
            }

            return Promise.resolve(one.checked ? "" : "value");
        case "select":
            return writeSelect(ref, [String(value)]);
        case "multi":
            return writeSelect(ref, [].concat(value).map(String));
        case "chips":
            return Promise.resolve(writeChips(el, [].concat(value).map(String)));
        case "date":
        case "datetime":
        case "time":
            return Promise.resolve(writeDate(ref, String(value)));
        case "rich":
            return writeRich(el, String(value));
        case "picker":
            return writePicker(el, String(value));
        case "money":
            var text = moneyText(value, radixOf(el), parseInt(el.getAttribute("data-inputmask-digits") || "2", 10));

            if (text === null) {
                return Promise.resolve("value");
            }
            putText(el, text);

            return Promise.resolve(((text === "") || (moneyNumber(el.value, radixOf(el)) === moneyNumber(text, radixOf(el)))) ? "" : "value");
        }

        // A mask of numbers makes another number of what it does not take
        // (12,5 becomes 125, one over the most becomes the most).
        var digits = el.inputmask ? {integer: 0, decimal: 20, numeric: 20}[el.getAttribute("data-inputmask-alias")] : undefined;

        if (digits !== undefined) {
            var number = moneyText(value, radixOf(el), digits && parseInt(el.getAttribute("data-inputmask-digits") || digits, 10));

            if (number === null) {
                return Promise.resolve("value");
            }
            putText(el, number);

            return Promise.resolve(((number === "") || (moneyNumber(el.value, radixOf(el)) === moneyNumber(number, radixOf(el)))) ? "" : "value");
        }

        why = el.inputmask ? "" : takes(el, String(value));
        if (!why) {
            putText(el, String(value));
            // A mask or the field's own script made another value of it.
            why = ((el.value === "") && (String(value) !== "")) ? "value" : "";
        }

        return Promise.resolve(why);
    }

    // Puts a value read by raw() back, with the events of a change.
    function restore(ref, value) {
        var el = ref.el;

        switch (ref.type) {
        case "variants":
            window.pgProductFill.back(value);
            break;
        case "pictures":
            window.pgProductFill.putPictures(value);
            break;
        case "checkbox":
            if (el.checked !== value) {
                press(el);
                mailingSwitch(el);
            }
            break;
        case "radio":
            ref.els.forEach(function (one) {
                if ((value === null) ? one.checked : ((one.value === value) && !one.checked)) {
                    if (value === null) {
                        one.checked = false;
                        fire(one, ["input", "change"]);
                    } else {
                        press(one);
                    }
                }
            });
            break;
        case "select":
        case "multi":
            var values = (ref.type === "multi") ? value : (value ? [value] : []);

            if (!el.options) {
                choose(el, values.map(function (pair) {
                    return pair[0];
                }));
                break;
            }
            values.forEach(function (pair) {
                // A list searched on the server holds only what was chosen.
                if (el.hasAttribute("data-pg-source") && !Array.prototype.some.call(el.options, function (option) {
                    return option.value === pair[0];
                })) {
                    el.appendChild(new Option(pair[1], pair[0]));
                }
            });
            Array.prototype.forEach.call(el.options, function (option) {
                option.selected = values.some(function (pair) {
                    return pair[0] === option.value;
                });
            });
            if (!values.length && (ref.type === "select")) {
                el.selectedIndex = -1;
            }
            fire(el, ["input", "change"]);
            refresh(el);
            break;
        case "rich":
            return writeRich(el, value);
        case "picker":
            window.pgPicker.set(el, value[0] ? {value: value[0], text: value[1], detail: value[2]} : null);
            break;
        case "chips":
            if (window.pgChips) {
                el.value = value;
                window.pgChips.set(el, window.pgChips.get(el));
                break;
            }
            putText(el, value);
            break;
        case "date":
            if (el.hasAttribute("data-pg-date-selects")) {
                window.pgDatePicker.set(el, value);
                break;
            }
            putText(el, value);
            refresh(el);
            break;
        default:
            putText(el, value);
            // A money box makes 0.00 of the empty one it was.
            if (el.value !== value) {
                el.value = value;
            }
            refresh(el);
        }

        return Promise.resolve("");
    }

    // Holds back what a field's own script would start while values are
    // written: a form sent, a page left, a window opened. Let go at the
    // person's first press or key, whose acts are their own. Answers the
    // function that lets go. Two may hold at once (a fill, and the screen
    // that follows its record): the last to let go frees the page.
    var holding = null;

    function still() {
        var hold = holding || (holding = {free: holdBack(), by: 0});
        var on = true;

        hold.by++;

        return function () {
            if (on && (--hold.by === 0)) {
                hold.free();
            }
            on = false;
        };
    }

    function holdBack() {
        var proto = window.HTMLFormElement ? window.HTMLFormElement.prototype : {};
        var was = {submit: proto.submit, request: proto.requestSubmit, open: window.open, fetch: window.fetch};
        var on = true;

        function none() {
            return null;
        }
        function ask() {
            var answer = was.fetch.apply(window, arguments);

            asking++;
            answer.then(less, less);

            return answer;
        }
        function less() {
            asking--;
        }
        function stop(event) {
            if (event.cancelable !== false) {
                event.preventDefault();
                if (event.stopImmediatePropagation) {
                    event.stopImmediatePropagation();
                }
            }
        }
        function hand(event) {
            if (event.isTrusted) {
                off();
            }
        }
        function off() {
            if (!on) {
                return;
            }
            on = false;
            holding = null;
            proto.submit = was.submit;
            if (was.request) {
                proto.requestSubmit = was.request;
            }
            window.open = was.open;
            if (window.fetch === ask) {
                window.fetch = was.fetch;
            }
            window.removeEventListener("submit", stop, true);
            window.removeEventListener("pointerdown", hand, true);
            window.removeEventListener("keydown", hand, true);
            if (window.navigation && window.navigation.removeEventListener) {
                window.navigation.removeEventListener("navigate", stop);
            }
        }

        proto.submit = none;
        if (was.request) {
            proto.requestSubmit = none;
        }
        window.open = none;
        if (was.fetch) {
            window.fetch = ask;
        }
        window.addEventListener("submit", stop, true);
        window.addEventListener("pointerdown", hand, true);
        window.addEventListener("keydown", hand, true);
        if (window.navigation && window.navigation.addEventListener) {
            window.navigation.addEventListener("navigate", stop);
        }

        return off;
    }

    // What the person does on the page while values are written or put back:
    // on() says whether their hand was in a field, place() where they are.
    function hands() {
        var kinds = ["pointerdown", "mousedown", "keydown", "input", "change", "paste", "drop"];
        var touched = [];
        var place = document.activeElement;

        function seen(event) {
            if (!event.isTrusted || pressing) {
                return;
            }
            if ((event.type === "mousedown") || (event.type === "keydown")) {
                // Once the browser has moved the focus.
                window.setTimeout(function () {
                    place = document.activeElement;
                }, 0);
            }
            if ((event.type !== "keydown") || !/^(Tab|Shift|Control|Alt|Meta|Escape)$/.test(event.key || "")) {
                touched.push(event.target);
            }
        }

        kinds.forEach(function (kind) {
            document.addEventListener(kind, seen, true);
        });

        return {
            on: function (ref) {
                var editor = (ref.type === "rich") ? watch().editor(ref.el) : null;
                var boxes = ref.els.concat([ref.el.pgChipsBox, editor && editor.container && editor.container.$, ref.el.closest("[data-pg-picker-field]")]).concat(PARTS[ref.type] ? [document.querySelector(PARTS[ref.type].card)] : []).filter(Boolean);

                return touched.some(function (node) {
                    return boxes.some(function (box) {
                        return box.contains(node);
                    });
                });
            },
            place: function () {
                return place;
            },
            off: function () {
                kinds.forEach(function (kind) {
                    document.removeEventListener(kind, seen, true);
                });
            }
        };
    }

    function snapshot(refs) {
        var out = {};

        Object.keys(refs).forEach(function (key) {
            out[key] = raw(refs[key]);
        });

        return out;
    }

    // Until the fields stand still: what a value started (a list read from
    // the server, a sum) is done.
    function rest(column, stand) {
        var from = Date.now();
        var last = null;
        var since = from;

        return new Promise(function (done) {
            (function look() {
                var now = JSON.stringify(snapshot(scan(column)));
                var busy = asking > 0 || (window.jQuery && (window.jQuery.active > 0));

                if ((now !== last) || busy) {
                    last = now;
                    since = Date.now();
                }
                if ((Date.now() - since >= (stand || STILL)) || (Date.now() - from > REST)) {
                    done();
                    return;
                }
                window.setTimeout(look, EVERY);
            })();
        });
    }

    // One after another, each waited for.
    function each(list, run) {
        return list.reduce(function (before, item) {
            return before.then(function () {
                return run(item);
            });
        }, Promise.resolve());
    }

    // ------------------------------------------------------------ marks

    // "Written with AI" beside the label of a written field: the field's own
    // mark where the screen has one (pg_ai_fields.js), else one of ours that
    // goes once the value is another.
    function mark(ref, words) {
        var el = ref.el;
        var own = el.id ? Array.prototype.filter.call(document.querySelectorAll("[data-pg-ai-mark]"), function (node) {
            return node.getAttribute("data-pg-ai-field") === el.id;
        }) : [];

        if (own.length) {
            document.dispatchEvent(new CustomEvent("pg:ai-write-used", {detail: {field: el.id}}));

            return null;
        }

        // A card's title is followed by it, not made longer.
        var title = PARTS[ref.type] ? document.querySelector(PARTS[ref.type].title) : null;
        var label = title ? title.parentNode : el.hasAttribute("data-pg-several") ? document.getElementById(el.getAttribute("aria-labelledby")) : (ref.type === "radio") ? null : (el.hasAttribute("data-pg-date-selects") ? el.querySelector("legend, label") : (el.labels && el.labels[0]));

        if (!label || label.querySelector(".pg-ai-mark")) {
            return null;
        }

        var tag = document.createElement("span");
        var star = document.createElement("i");

        tag.className = "pg-ai-mark badge rounded-pill bg-subtle-primary fg-emphasis-primary border border-subtle-primary fw-normal ms-2 no-popover";
        tag.title = words.mark;
        star.className = "bi bi-stars";
        star.setAttribute("aria-hidden", "true");
        tag.appendChild(star);
        tag.appendChild(document.createTextNode(" " + words.mark_short));
        label.insertBefore(tag, title ? title.nextSibling : null);

        return tag;
    }

    // A mark goes with the value it was put on.
    function follow(job) {
        function check() {
            if (job.state !== "done") {
                return;
            }
            window.setTimeout(function () {
                var refs = filled(job);

                Object.keys(job.marks).forEach(function (key) {
                    if (!refs[key] || !same(raw(refs[key]), job.after[key])) {
                        job.marks[key].remove();
                        delete job.marks[key];
                    }
                });
                if (!Object.keys(job.marks).length) {
                    document.removeEventListener("change", check, true);
                }
            }, 0);
        }

        document.addEventListener("change", check, true);
    }

    // ------------------------------------------------------------ a fill

    // The screen's name as the top bar says it.
    function titleNow() {
        var head = document.querySelector(".pg-navhead-title, .software-content h1");

        return (head && watch().told.shown(head) && watch().told.words(head, 160)) || watch().told.clean(document.title, 160);
    }

    // The screen's fields for the server, as JSON, and the look kept here
    // for the values that come back; '' when there is none to fill.
    function form(column) {
        if (!watch() || document.querySelector("[data-pg-secret='screen']")) {
            return "";
        }

        var refs = scan(column);
        var keys = Object.keys(refs).slice(0, FIELDS);

        if (!keys.length) {
            return "";
        }

        var id = page + "-" + (++count);
        var look = {address: address(), screen: column.getAttribute("data-pg-assistant-screen") || "", keys: keys, was: {}, records: {}, els: {}, rows: placesOf(refs)};
        var fields = keys.map(function (key) {
            var ref = refs[key];
            var editor = (ref.type === "rich") ? watch().editor(ref.el) : null;
            var choices = choicesOf(ref).filter(function (one) {
                return !one.off;
            });
            var out = {key: key, label: labelOf(ref.el, ref.type), type: ref.type};
            var screen = screenOf(ref.el);

            if (look.rows[key]) {
                out.row = look.rows[key];
            }
            // An editor still starting writes its text its own way later:
            // no telling then whether the person changed it.
            look.was[key] = (editor && (editor.status !== "ready")) ? undefined : raw(ref);
            look.records[key] = recordOf(ref.el);
            look.els[key] = ref.el;
            if (screen) {
                out.screen = screen;
            }
            if (choices.length) {
                out.choices = choices.slice(0, CHOICES).map(function (one) {
                    return [one.value, one.text];
                });
                out.more = Math.max(0, choices.length - CHOICES);
            }
            if (ref.el.hasAttribute("data-pg-source")) {
                out.more = (out.more || 0) + 1;
            }
            if (ref.after) {
                out.after = ref.after;
            }
            // What the screen's text does not tell whole.
            if (PARTS[ref.type]) {
                out.now = watch().told.clean((ref.type === "variants") ? variantsText(look.was[key], null) : look.was[key].map(function (one) {
                    return one.value;
                }).join("; "), 3000);
            }
            // Its list may be long, or cut by its own search.
            if (ref.el.hasAttribute("data-pg-several")) {
                out.now = watch().told.clean(look.was[key].map(function (one) {
                    return one[1];
                }).join("; "), 3000);
            }
            if (ref.type === "variants") {
                var room = OPTIONS;

                out.single = window.pgProductFill.single;
                out.axes = window.pgProductFill.axes().map(function (axis) {
                    room -= axis[1].length;

                    return [axis[0], (room >= 0) ? axis[1] : []];
                });
            }

            return out;
        });

        looks[id] = look;
        order.push(id);
        while (order.length > LOOKS) {
            delete looks[order.shift()];
        }

        return JSON.stringify({look: id, screen: look.screen, title: titleNow(), fields: fields});
    }

    // May the values be written here: 'away' (another page, record or
    // loading of it), 'closed' (nothing is filled on it), '' when they may.
    function refused(fill, look, refs) {
        if (!look || (look.address !== address()) || (look.screen !== fill.screen)) {
            return "away";
        }
        if (closedScreen(look.screen, fill.closed) || document.querySelector("[data-pg-secret='screen']")) {
            return "closed";
        }

        return fill.fields.some(function (one) {
            return refs[one.key] && (look.records[one.key] !== undefined) && (recordOf(refs[one.key].el) !== look.records[one.key]);
        }) ? "away" : "";
    }

    // The look a fill is written by: its last one, with each field as the
    // look its value was given on held it.
    function lookOf(fill) {
        var last = looks[fill.look];
        var out = last ? {address: last.address, screen: last.screen, keys: last.keys.slice(), rows: last.rows, was: Object.assign({}, last.was), records: Object.assign({}, last.records), els: Object.assign({}, last.els)} : null;

        fill.fields.forEach(function (one) {
            var own = (one.look && (one.look !== fill.look)) ? looks[one.look] : null;

            if (out && own && (own.keys.indexOf(one.key) >= 0)) {
                out.was[one.key] = own.was[one.key];
                out.records[one.key] = own.records[one.key];
                if (out.els[one.key] !== own.els[one.key]) {
                    // The row it was given for has another number there.
                    Object.keys(out.els).forEach(function (key) {
                        if (out.els[key] === own.els[one.key]) {
                            delete out.els[key];
                        }
                    });
                    out.els[one.key] = own.els[one.key];
                }
            }
        });

        return out;
    }

    // A field went from one value to another by a fill or its Undo, not by
    // the person: the looks made before it, whose answers are still to
    // come, hold the new one.
    function moved(ref, from, to) {
        Object.keys(looks).forEach(function (id) {
            var look = looks[id];

            Object.keys(look.els).forEach(function (key) {
                if ((look.els[key] === ref.el) && (look.was[key] !== undefined) && same(look.was[key], from)) {
                    look.was[key] = to;
                }
            });
        });
    }

    function run(job) {
        var fill = job.fill;
        var column = job.column;
        var look = lookOf(fill);
        var refs = look ? known(column, look.els) : {};
        var why = refused(fill, look, refs);

        if (why) {
            job.state = why;
            return Promise.resolve();
        }

        var before = snapshot(refs);
        var values = {};
        var got = {};
        var left = {};
        var wrote = {};
        var held = {};
        var theirs = {};
        var hand = hands();
        var release = still();

        // The person has another value in the field than stood there before
        // or was written: it is theirs from here on.
        function taken(ref, key) {
            var known = got.hasOwnProperty(key) ? got[key] : before[key];

            if (!theirs[key] && before.hasOwnProperty(key) && hand.on(ref) && !same(raw(ref), known)) {
                theirs[key] = true;
                delete got[key];
                if (values[key] !== undefined) {
                    left[key] = "touched";
                }
            }

            return !!theirs[key];
        }

        // Does a written value stand. The variants' rows follow other fields
        // (a price, a code), so only what was asked of them is.
        function stands(ref, key) {
            return same(raw(ref), got[key]) || ((ref.type === "variants") && !!wrote[key] && window.pgProductFill.holds(wrote[key]));
        }

        fill.fields.forEach(function (one) {
            var key = one.key;
            var ref = refs[key];

            if (look.keys.indexOf(key) < 0) {
                left[key] = "gone";
            } else if (ref && (ref.type !== one.type)) {
                left[key] = "gone";
            } else if (ref && screenOf(ref.el) && closedScreen(screenOf(ref.el), fill.closed)) {
                left[key] = "shut";
            } else if (ref && (look.was[key] !== undefined) && !same(look.was[key], before[key])) {
                // Asked of the screen before any value is written: what a
                // written field changes is no person's change.
                left[key] = "touched";
            } else {
                values[key] = one.value;
            }
        });

        // The screen's own order: a country stands before its states.
        var keys = look.keys.filter(function (key) {
            return values[key] !== undefined;
        });

        function put(key) {
            var now = known(column, look.els)[key];

            if (!now || now.after) {
                left[key] = now ? "behind" : "gone";
                return Promise.resolve();
            }
            if (taken(now, key)) {
                return Promise.resolve();
            }

            var old = raw(now);

            // A field another one brought up: what it held when looked at.
            if (!before.hasOwnProperty(key)) {
                before[key] = (look.was[key] !== undefined) ? look.was[key] : old;
            }

            return write(now, values[key]).then(function (reason) {
                adoptRef(now);
                if (!reason) {
                    delete left[key];
                    got[key] = raw(now);
                    wrote[key] = now.wrote;
                    held[key] = now;
                    return undefined;
                }
                left[key] = reason;
                delete got[key];

                return same(raw(now), old) ? undefined : restore(now, old);
            }, function () {
                left[key] = "failed";
                delete got[key];
            });
        }

        return each(keys, put).then(function () {
            return rest(column, keys.some(function (key) {
                return left[key] === "choice";
            }) ? LIST : STILL);
        }).then(function () {
            var now = known(column, look.els);
            // A list filled by another field, a field that has come up, a
            // value the screen's own script took back.
            var again = keys.filter(function (key) {
                if (now[key] && taken(now[key], key)) {
                    return false;
                }

                return got.hasOwnProperty(key) ? (!now[key] || !stands(now[key], key)) : (["choice", "gone", "behind"].indexOf(left[key]) >= 0);
            });

            return again.length ? each(again, put).then(function () {
                return rest(column);
            }) : undefined;
        }).then(function () {
            var now = known(column, look.els);
            var lost = keys.filter(function (key) {
                if (now[key] && taken(now[key], key)) {
                    return false;
                }

                return got.hasOwnProperty(key) && (!now[key] || !stands(now[key], key));
            });

            return each(lost, function (key) {
                // A field another one took off the screen is still sent with
                // the form: it gets its old value too.
                var ref = now[key] || (held[key].el.isConnected ? held[key] : null);

                delete got[key];
                left[key] = now[key] ? "value" : "gone";

                return (ref && before.hasOwnProperty(key)) ? restore(ref, before[key]) : undefined;
            });
        }).then(function () {
            var now = known(column, look.els);

            // Theirs is neither written nor a change that followed.
            Object.keys(before).forEach(function (key) {
                if (now[key]) {
                    taken(now[key], key);
                }
            });
            Object.keys(now).forEach(function (key) {
                look.els[key] = now[key].el;
            });
            // Undo needs it when the looks kept have long moved on.
            job.look = look;
            job.before = before;
            job.after = snapshot(now);
            job.labels = {};
            job.rows = keys.filter(function (key) {
                return got.hasOwnProperty(key);
            }).map(function (key) {
                if (now[key].type === "variants") {
                    var from = watch().told.clean(variantsText(before[key], job.after[key]), 200);

                    return {key: key, label: labelIn(fill, key), from: from || fill.words.empty, to: watch().told.clean(variantsText(job.after[key], before[key]), 200) || from || fill.words.empty};
                }

                return {key: key, label: labelIn(fill, key), from: saidOf(refs[key] || now[key], before[key], fill.words), to: saidOf(now[key], job.after[key], fill.words)};
            });
            job.left = fill.fields.filter(function (one) {
                return left[one.key];
            }).map(function (one) {
                return {key: one.key, label: one.label, why: left[one.key]};
            });
            // What followed from the written values.
            job.also = Object.keys(before).filter(function (key) {
                return now[key] && !theirs[key] && !got.hasOwnProperty(key) && !same(before[key], job.after[key]);
            });
            var rows = job.also.length ? Object.assign(placesOf(now), look.rows) : {};

            job.also.forEach(function (key) {
                job.labels[key] = placed(labelOf(now[key].el, now[key].type), rows[key], fill.words);
            });
            job.refs = {};
            Object.keys(got).concat(job.also).forEach(function (key) {
                job.refs[key] = now[key];
                moved(now[key], before[key], job.after[key]);
            });
            job.marks = {};
            job.rows.forEach(function (row) {
                var tag = mark(now[row.key], fill.words);

                if (tag) {
                    job.marks[row.key] = tag;
                }
            });
            job.also.forEach(function (key) {
                adoptRef(now[key]);
            });
            job.state = "done";
            follow(job);
        }).then(function () {
            release();
            hand.off();
            giveBack(hand.place());
        }, function (error) {
            release();
            hand.off();
            throw error;
        });
    }

    function giveBack(focus) {
        if (focus && focus.isConnected && focus.focus && (document.activeElement !== focus) && (focus !== document.body)) {
            focus.focus({preventScroll: true});
        }
    }

    function labelIn(fill, key) {
        var one = fill.fields.filter(function (field) {
            return field.key === key;
        })[0];

        return one ? (one.label || one.key) : key;
    }

    // The page's fields for a written fill: those on the screen, and those
    // it changed that stand on a part the person has left since (a tab, a
    // folded part), which are still saved with the form.
    function filled(job) {
        var now = known(job.column, job.look.els);

        Object.keys(job.refs).forEach(function (key) {
            if (!now[key] && job.refs[key].el.isConnected) {
                now[key] = job.refs[key];
            }
        });

        return now;
    }

    // The old values back, each field the fill or its followers changed;
    // one the person changed since keeps theirs.
    function undo(job) {
        var column = job.column;
        var refs = filled(job);
        var mine = job.rows.map(function (row) {
            return row.key;
        }).concat(job.also);
        var keys = Object.keys(job.before).filter(function (key) {
            return mine.indexOf(key) >= 0;
        });

        job.stuck = [];
        if (refused(job.fill, job.look, refs)) {
            // The values stand where they were written.
            job.stuck = keys;
            return Promise.resolve();
        }

        var theirs = {};
        var needed = [];
        var hand = hands();
        var release = still();

        keys.forEach(function (key) {
            if (refs[key] && !same(raw(refs[key]), job.after[key])) {
                theirs[key] = raw(refs[key]);
            }
        });

        // What they type while the old values come back is theirs too.
        function heed(now) {
            keys.forEach(function (key) {
                var value = (now[key] && hand.on(now[key])) ? raw(now[key]) : undefined;

                if ((value !== undefined) && !same(value, job.before[key]) && !same(value, job.after[key])) {
                    theirs[key] = value;
                }
            });
        }

        function back() {
            var now = filled(job);

            heed(now);

            return each(keys.filter(function (key) {
                return now[key] && !same(raw(now[key]), theirs.hasOwnProperty(key) ? theirs[key] : job.before[key]);
            }), function (key) {
                var ref = filled(job)[key];

                if (ref) {
                    var one = {};

                    one[key] = ref;
                    heed(one);
                }

                return ref ? restore(ref, theirs.hasOwnProperty(key) ? theirs[key] : job.before[key]).then(function () {
                    adoptRef(ref);
                }) : undefined;
            }).then(function () {
                return rest(column);
            });
        }

        function lost() {
            var now = filled(job);

            return Object.keys(theirs).filter(function (key) {
                return !now[key] || !same(raw(now[key]), theirs[key]);
            });
        }

        // A value of the person's that no longer holds needs a filled field
        // as it was: those that can change a list are given back one at a
        // time until it does.
        function keepNeeded() {
            if (!lost().length) {
                return undefined;
            }

            return each(keys.filter(function (key) {
                return !theirs.hasOwnProperty(key) && ["select", "multi", "radio", "checkbox", "picker"].indexOf((filled(job)[key] || {}).type) >= 0;
            }), function (key) {
                var before = lost();

                if (!before.length) {
                    return undefined;
                }
                theirs[key] = job.after[key];

                return back().then(back).then(function () {
                    if (lost().length < before.length) {
                        needed.push(key);
                        return undefined;
                    }
                    delete theirs[key];

                    return back();
                });
            });
        }

        // Twice: a list's old value waits for the field that fills the list.
        return back().then(back).then(keepNeeded).then(function () {
            var now = filled(job);

            heed(now);
            keys.forEach(function (key) {
                if (now[key]) {
                    adoptRef(now[key]);
                    if (!theirs.hasOwnProperty(key)) {
                        moved(now[key], job.after[key], raw(now[key]));
                    }
                }
            });
            job.needed = needed;
            job.stuck = lost().concat(keys.filter(function (key) {
                return !theirs.hasOwnProperty(key) && (!now[key] || !same(raw(now[key]), job.before[key]));
            }));
            job.kept = Object.keys(theirs).filter(function (key) {
                return (needed.indexOf(key) < 0) && (job.stuck.indexOf(key) < 0);
            });
            Object.keys(job.marks).forEach(function (key) {
                if (!theirs.hasOwnProperty(key)) {
                    job.marks[key].remove();
                }
            });
            job.marks = {};
            job.state = "undone";
        }).then(function () {
            release();
            hand.off();
            giveBack(hand.place());
        }, function (error) {
            release();
            hand.off();
            throw error;
        });
    }

    // ------------------------------------------------------------ the card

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

    function counted(text, n, title) {
        return String(text || "").replace("{n}", n).replace("{title}", function () { return title || ""; });
    }

    function names(job, keys) {
        return keys.map(function (key) {
            return job.labels[key] || labelIn(job.fill, key);
        }).join(", ");
    }

    function titleOf(job) {
        var words = job.fill.words;
        var n = job.rows.length;

        if (!n) {
            return words.none;
        }
        if (job.old) {
            return counted((n === 1) ? words.filled_on_one : words.filled_on, n, job.fill.title);
        }

        return counted((n === 1) ? words.filled_one : words.filled, n);
    }

    function draw(job) {
        var words = job.fill.words;
        var node = el("div", "pg-card-inner pg-assistant-card pg-assistant-fill");

        if ((job.state === "away") || (job.state === "closed")) {
            node = el("p", "pg-text-meta pg-assistant-card-done is-trouble pg-assistant-fill");
            node.setAttribute("role", "status");
            node.appendChild(icon("bi-info-circle"));
            node.appendChild(el("span", "", words[job.state]));

            return node;
        }

        var title = el("div", "pg-assistant-card-title");

        title.appendChild(icon("bi-input-cursor-text"));
        title.appendChild(el("span", "", (job.state === "working") ? words.working : titleOf(job)));
        node.appendChild(title);
        title.setAttribute("role", "status");
        if (job.state === "working") {
            return node;
        }

        job.rows.forEach(function (row, index) {
            var one = el("div", "pg-assistant-card-row");

            one.appendChild(el("span", "pg-assistant-card-label", row.label + ": "));
            if (row.from !== row.to) {
                one.appendChild(el("s", "pg-text-meta", row.from));
                one.appendChild(document.createTextNode(" \u2192 "));
            }
            one.appendChild(document.createTextNode(row.to));
            one.hidden = !job.open && (index >= ROWS);
            node.appendChild(one);
        });
        if (job.rows.length > ROWS) {
            var more = el("button", "pg-assistant-card-undo pg-assistant-card-fold", job.open ? words.fewer : counted(words.all, job.rows.length));

            more.type = "button";
            more.setAttribute("aria-expanded", job.open ? "true" : "false");
            more.addEventListener("click", function () {
                job.open = !job.open;
                redraw(job, ".pg-assistant-card-fold");
            });
            node.appendChild(more);
        }
        if (job.also.length && (job.state === "done")) {
            node.appendChild(el("p", "pg-text-meta", words.also + " " + names(job, job.also)));
        }
        if (job.left.length) {
            node.appendChild(el("p", "pg-assistant-card-label", counted((job.left.length === 1) ? words.left_one : words.left, job.left.length)));

            var list = el("ul", "pg-assistant-steps");

            job.left.forEach(function (row) {
                var one = el("li", "is-refused");

                one.appendChild(icon("bi-x"));
                one.appendChild(el("span", "", (row.label || row.key) + ": " + (words.why[row.why] || words.why.failed)));
                list.appendChild(one);
            });
            node.appendChild(list);
        }

        var foot = el("p", "pg-text-meta pg-assistant-card-done");

        if (job.state === "undone") {
            foot.appendChild(el("span", "", words.undone));
        } else if (job.rows.length) {
            var said = el("span", "", words.unsaved);

            foot.appendChild(said);
            if (!job.old) {
                var back = el("button", "pg-assistant-card-undo", words.undo);

                back.type = "button";
                back.disabled = !!job.busy;
                back.addEventListener("click", function () {
                    job.busy = true;
                    back.disabled = true;
                    line = line.then(function () {
                        return undo(job);
                    }).then(null, failed).then(function () {
                        job.busy = false;
                        redraw(job);
                        report(job);
                    });
                });
                said.appendChild(document.createTextNode("\u00A0\u00B7 "));
                said.appendChild(back);
            }
        }
        if (foot.childNodes.length) {
            node.appendChild(foot);
        }
        ["kept", "needed", "stuck"].forEach(function (part) {
            if (job[part] && job[part].length) {
                node.appendChild(el("p", "pg-text-meta", words[part] + " " + names(job, job[part])));
            }
        });

        return node;
    }

    function redraw(job, focus) {
        var node = draw(job);

        if (job.node && job.node.parentNode) {
            job.node.parentNode.replaceChild(node, job.node);
        }
        job.node = node;
        if (focus && node.querySelector(focus)) {
            node.querySelector(focus).focus();
        }
    }

    function failed(error) {
        if (window.console && window.console.error) {
            window.console.error(error);
        }
    }

    // The server keeps what was written, so the card reads the same after a
    // reload; the values themselves are not sent again then.
    function report(job) {
        if (job.ended) {
            job.ended(job.state);
        }
        if ((job.state !== "done") && (job.state !== "undone")) {
            return;
        }
        job.send({action: "assistant_talk_filled", request: job.fill.request, report: JSON.stringify({state: job.state, rows: job.rows, left: job.left})});
    }

    // The card of a fill as the server keeps it: no Undo.
    function reported(job, fill) {
        job.fill = fill;
        job.state = fill.result.state;
        job.rows = fill.result.rows || [];
        job.left = fill.result.left || [];
        job.old = true;
    }

    // Under an answer: its card, null for an answer that fills nothing. The
    // first drawing writes the values, one fill after another. ended is told
    // the state each writing or undoing came to.
    function under(item, column, send, ended) {
        var fill = item.fill;
        var job = fill ? jobs[item.id] : null;

        if (!fill) {
            return null;
        }
        if (!job) {
            job = {fill: fill, column: column, send: send, ended: ended, state: "", rows: [], left: [], also: [], labels: {}, marks: {}};
            if (fill.result) {
                reported(job, fill);
            } else if (!looks[fill.look]) {
                job.state = "away";
                if (ended) {
                    ended(job.state);
                }
            } else {
                job.state = "working";
                line = line.then(function () {
                    return run(job);
                }).then(null, function (error) {
                    failed(error);
                    job.state = "done";
                    job.left = fill.fields.map(function (one) {
                        return {key: one.key, label: one.label, why: "failed"};
                    });
                }).then(function () {
                    redraw(job);
                    report(job);
                });
            }
            jobs[item.id] = job;
        } else if (fill.result && (job.old || (job.state === "away") || (job.state === "closed"))) {
            // Written by another tab of the talk, which has reported since.
            reported(job, fill);
        }
        job.node = draw(job);

        return job.node;
    }

    // The cards in box of fills that came from outside the talk: one that
    // waits at most, and those already written until they are closed, so
    // their Undo stays.
    function outside(box, column, send) {
        // The card that waits: its data, its node, whether a press is under
        // way.
        var waiting = null;

        function shown() {
            box.hidden = !box.childNodes.length;
        }

        function take(node) {
            if (node.parentNode) {
                node.parentNode.removeChild(node);
            }
            shown();
        }

        // The person's place after a card they decided has gone.
        function home(node) {
            var field = column.querySelector("#pg_assistant_field");

            if (field && node.contains(document.activeElement)) {
                field.focus();
            }
        }

        // A card that is over, with its Close.
        function over(node, words) {
            var holder = el("div", "pg-assistant-outside-card");
            var close = el("button", "pg-icon-button pg-icon-button-sm pg-assistant-outside-close no-popover");

            close.type = "button";
            close.title = words.close;
            close.setAttribute("aria-label", words.close);
            close.appendChild(icon("bi-x-lg"));
            close.addEventListener("click", function () {
                home(holder);
                take(holder);
            });
            holder.appendChild(node);
            holder.appendChild(close);

            return holder;
        }

        function gone(words) {
            var line = el("p", "pg-text-meta pg-assistant-card-done");

            line.setAttribute("role", "status");
            line.appendChild(icon("bi-info-circle"));
            line.appendChild(el("span", "", words.gone));

            return over(line, words);
        }

        function put(node) {
            var old = waiting && waiting.node;

            if (old && old.parentNode) {
                old.parentNode.replaceChild(node, old);
            } else {
                box.insertBefore(node, box.firstChild);
            }
            shown();
        }

        function act(what, extra) {
            return send(Object.assign({action: "assistant_screen", "do": what, id: waiting.data.id, rev: waiting.data.rev}, extra || {}));
        }

        function busy(on) {
            waiting.busy = on;
            Array.prototype.forEach.call(waiting.node.querySelectorAll(".pg-assistant-card-foot button"), function (button) {
                button.disabled = on;
            });
        }

        function failedTo() {
            var line = waiting.node.querySelector("[role='alert']");

            line.hidden = false;
            line.textContent = waiting.data.words.failed;
            busy(false);
        }

        // The values, and the card any written fill has.
        function write(fill) {
            var words = waiting.data.words;
            var data = waiting.data;
            var ended = function (state) {
                if ((state === "away") || (state === "closed")) {
                    send({action: "assistant_screen", "do": "dismiss", id: data.id, left: 1});
                }
            };
            var holder = over(under({id: data.id + "#" + data.rev, fill: fill}, column, send, ended), words);

            put(holder);
            waiting = null;
        }

        function fillIn() {
            busy(true);
            act("take").done(function (answer) {
                var got = (answer && (answer.status === "success")) ? (answer.data || {}) : null;

                if (!got) {
                    failedTo();
                } else if (got.fill) {
                    write(got.fill);
                } else if (got.card) {
                    // Other values came since it was drawn: they are
                    // shown, nothing is written.
                    waiting.data = got.card;
                    waiting.busy = false;
                    draw();
                } else {
                    put(gone(waiting.data.words));
                    waiting = null;
                }
            }).fail(failedTo);
        }

        function dismiss() {
            busy(true);
            act("dismiss").done(function (answer) {
                if (!answer || (answer.status !== "success")) {
                    failedTo();
                    return;
                }
                home(waiting.node);
                take(waiting.node);
                waiting = null;
            }).fail(failedTo);
        }

        // The frame every card that asks for a yes has (pg_assistant_ask.js).
        // Decided, it goes away or the written fill's card takes its place.
        function draw() {
            var data = waiting.data;
            var words = data.words;
            var facts = data.rows.map(function (row, index) {
                var one = el("div", "pg-assistant-card-row");

                one.appendChild(el("span", "pg-assistant-card-label", row.label + ": "));
                one.appendChild(document.createTextNode(row.said));
                one.hidden = !waiting.open && (index >= ROWS);

                return one;
            });

            if (data.rows.length > ROWS) {
                var more = el("button", "pg-assistant-card-undo pg-assistant-card-fold", waiting.open ? words.fewer : counted(words.all, data.rows.length));

                more.type = "button";
                more.setAttribute("aria-expanded", waiting.open ? "true" : "false");
                more.addEventListener("click", function () {
                    waiting.open = !waiting.open;
                    draw();
                    waiting.node.querySelector(".pg-assistant-card-fold").focus();
                });
                facts.push(more);
            }

            var node = window.pgAssistantAsk.card({
                kind: "fill",
                id: data.id,
                icon: "bi-input-cursor-text",
                title: data.title,
                does: words.unsaved,
                facts: facts,
                trouble: window.pgAssistantAsk.trouble(""),
                buttons: [{rank: "yes", text: words.fill, run: fillIn}, {rank: "no", text: words.dismiss, run: dismiss}]
            });

            node.className += " pg-assistant-fill";
            node.querySelector(".pg-assistant-card-title").setAttribute("role", "status");
            put(node);
            waiting.node = node;
        }

        return {
            // What waits as the server has it now: null for nothing. A
            // press under way is left alone.
            set: function (fill) {
                if (waiting && waiting.busy) {
                    return;
                }
                if (!fill) {
                    if (waiting) {
                        put(gone(waiting.data.words));
                        waiting = null;
                    }
                    return;
                }
                if (waiting && (waiting.data.id === fill.id) && (waiting.data.rev === fill.rev)) {
                    return;
                }
                send({action: "assistant_screen", "do": "card", id: fill.id, rev: fill.rev}).done(function (answer) {
                    var card = answer && answer.data && answer.data.card;

                    if (card && !(waiting && waiting.busy)) {
                        waiting = {data: card, node: waiting && waiting.node, open: false, busy: false};
                        draw();
                    }
                });
            },
            // The switch went off: what waited is gone with it.
            drop: function () {
                if (waiting && !waiting.busy) {
                    take(waiting.node);
                    waiting = null;
                }
            }
        };
    }

    // A value the server has just drawn, into the same field of the open
    // page (pg_record_follow.js): told by the fresh page's own field, so a
    // price or a date comes in the form the server writes it. Answers a
    // promise of '' or why the field did not take it.
    function put(el, fresh) {
        var type = typeOf(el);
        var value = fresh.value;

        if (type === "checkbox") {
            value = fresh.checked;
        } else if (type === "radio") {
            // Of a group only the one that is on now is pressed.
            return fresh.checked ? restore({el: el, els: [el], type: type}, el.value) : Promise.resolve("");
        } else if (fresh.options) {
            var chosen = Array.prototype.filter.call(fresh.options, function (option) {
                return option.selected;
            }).map(function (option) {
                return [option.value, option.textContent];
            });

            value = (type === "multi") ? chosen : (chosen[0] || null);
        } else if (type === "picker") {
            var box = fresh.closest("[data-pg-picker-field]");
            var meta = box ? box.querySelector(".pg-pfield-meta") : null;
            var kept = box ? box.querySelector("input[type='hidden']") : null;

            value = [kept ? kept.value : "", fresh.value, meta ? meta.textContent : ""];
        } else if ((type === "") || el.hasAttribute("data-pg-date-selects")) {
            return Promise.resolve("shut");
        }

        return restore({el: el, els: [el], type: type}, value);
    }

    window.pgAssistantFill = {
        form: form,
        put: put,
        still: still,
        under: under,
        outside: outside,
        // This loading of the page, the first part of each look's id, and
        // the screen's title.
        page: page,
        title: titleNow,
        // The parts without a page, for the tests.
        told: {choice: choiceOf, money: moneyText, number: moneyNumber, iso: isoOf, closed: closedScreen, variants: variantsText}
    };
})();
