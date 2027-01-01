/**
 * Pinegrap - Enterprise Website Platform
 *
 * The new dashboard's grid (includes/dashboard/v2/page.php). It reads the
 * configuration the page printed in #pg_dash_config, draws a frame for every
 * card of the layout (icon, title, chip and badge slots, the period pill),
 * asks api.php's dashboard_cards for their data in one batch (slow cards on
 * their own beside it), and hands each answer to the card's renderer. The
 * card groups' files register renderers on window.pgDash.renderers:
 *
 *     pgDash.renderers.<id> = function (body, data, card, config) { ... }
 *
 * drawing with DOM methods only; every text comes from the server. A card
 * the server answers "denied" is removed, one that fails shows a line and a
 * Try again button. The cards of the refresh list are asked for again at the
 * session's refresh time while the tab is visible.
 *
 * pg_dash_edit.js arranges the grid through pgDash.place(entries), reads it
 * back with pgDash.layout() and asks one card again with pgDash.reload().
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    "use strict";

    var pgDash = window.pgDash = window.pgDash || {};
    var SVG = "http://www.w3.org/2000/svg";

    pgDash.renderers = pgDash.renderers || {};

    // ── Small DOM helpers the renderers share ──────────────────────────────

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

    function svgEl(tag, attrs) {
        var node = document.createElementNS(SVG, tag);
        Object.keys(attrs || {}).forEach(function (name) {
            node.setAttribute(name, attrs[name]);
        });
        return node;
    }

    pgDash.el = el;

    // Figure tiles: label, value, a toned note and a quiet detail line. A tile with a url is a
    // link with an arrow after its label; tone_value tones the value too.
    pgDash.tiles = function (tiles) {
        var box = el("div", "pg-dash-figs");
        (tiles || []).forEach(function (tile) {
            var item = el(tile.url ? "a" : "div", "pg-dash-fig");
            var label = el("span", "pg-dash-fig-label", tile.label);
            if (tile.url) {
                item.href = tile.url;
                var arrow = el("i", "bi bi-arrow-right");
                arrow.setAttribute("aria-hidden", "true");
                label.appendChild(arrow);
            }
            item.appendChild(label);
            var value = el("span", "pg-dash-fig-value", tile.text);
            if (tile.tone && tile.tone_value) {
                value.setAttribute("data-tone", tile.tone);
            }
            item.appendChild(value);
            if (tile.note) {
                var note = el("span", "pg-dash-fig-note", tile.note);
                if (tile.tone) {
                    note.setAttribute("data-tone", tile.tone);
                }
                item.appendChild(note);
            }
            // A quiet untoned line under the note, such as how many of the
            // visits saw no page.
            if (tile.detail) {
                item.appendChild(el("span", "pg-dash-fig-note", tile.detail));
            }
            box.appendChild(item);
        });
        return box;
    };

    // ── Figures on hover and keyboard focus ────────────────────────────────

    // One floating box for the whole page shows the figure of the point,
    // bar or part under the pointer or the keyboard. It is aria-hidden: on
    // focus the same text goes to a live region beside the chart.
    var tip = null;

    function tipShow(text, x, y) {
        if (!tip) {
            tip = el("div", "pg-dash-tip");
            tip.setAttribute("aria-hidden", "true");
            document.body.appendChild(tip);
        }
        tip.textContent = text;
        tip.hidden = false;
        var width = tip.offsetWidth;
        var height = tip.offsetHeight;
        var left = Math.min(Math.max(8, x - width / 2), window.innerWidth - width - 8);
        var top = y - height - 10;
        if (top < 8) {
            top = y + 14;
        }
        tip.style.left = Math.round(left) + "px";
        tip.style.top = Math.round(top) + "px";
    }

    function tipHide() {
        if (tip) {
            tip.hidden = true;
        }
    }

    // Makes a chart show texts[i] for its i-th point. The chart is one tab
    // stop; Left/Right (Home/End) move between points, Escape hides the box.
    // opts.parts: elements, one per text, hovered on their own (a ring, a
    // stacked bar); without them the pointer's x picks the point.
    // opts.at(i): where point i is, {x, y} in viewport pixels (default: the
    // top centre of its part, or of its slice of the chart's width).
    // opts.mark(i): highlight point i (-1: none).
    // opts.start: the point the first focus shows (default: the last).
    // opts.open(i): what Enter does on point i (a map region opens its list).
    pgDash.chartTips = function (target, texts, opts) {
        opts = opts || {};
        var count = (texts || []).length;
        if (!target || !count) {
            return;
        }
        var parts = opts.parts || null;
        var current = -1;
        var focused = false;
        var live = null;

        function at(i) {
            if (opts.at) {
                return opts.at(i);
            }
            var r = (parts && parts[i] ? parts[i] : target).getBoundingClientRect();
            if (parts) {
                return {x: r.left + r.width / 2, y: r.top};
            }
            return {x: r.left + ((i + 0.5) * r.width) / count, y: r.top};
        }

        function show(i, announce) {
            current = Math.max(0, Math.min(count - 1, i));
            var point = at(current);
            tipShow(texts[current], point.x, point.y);
            if (opts.mark) {
                opts.mark(current);
            }
            if (announce) {
                if (!live && target.parentNode) {
                    live = el("span", "visually-hidden");
                    live.setAttribute("aria-live", "polite");
                    target.parentNode.insertBefore(live, target.nextSibling);
                }
                if (live) {
                    live.textContent = texts[current];
                }
            }
        }

        function hide() {
            tipHide();
            if (opts.mark) {
                opts.mark(-1);
            }
        }

        target.setAttribute("tabindex", "0");
        target.classList.add("pg-dash-tips");

        if (parts) {
            parts.forEach(function (part, i) {
                if (part) {
                    part.addEventListener("mouseenter", function () {
                        show(i, false);
                    });
                }
            });
        } else {
            target.addEventListener("mousemove", function (event) {
                var r = target.getBoundingClientRect();
                var i = r.width ? Math.floor(((event.clientX - r.left) / r.width) * count) : 0;
                if (Math.max(0, Math.min(count - 1, i)) !== current || (tip && tip.hidden)) {
                    show(i, false);
                }
            });
        }

        target.addEventListener("mouseleave", function () {
            if (focused) {
                show(current, false);
            } else {
                hide();
            }
        });
        target.addEventListener("focus", function () {
            focused = true;
            show((current >= 0) ? current : ((typeof opts.start === "number") ? opts.start : count - 1), true);
        });
        target.addEventListener("blur", function () {
            focused = false;
            hide();
        });
        target.addEventListener("keydown", function (event) {
            var keys = {ArrowLeft: current - 1, ArrowDown: current - 1, ArrowRight: current + 1, ArrowUp: current + 1, Home: 0, End: count - 1};
            if (event.key === "Escape") {
                hide();
                return;
            }
            if ((event.key === "Enter") && opts.open && (current >= 0)) {
                opts.open(current);
                return;
            }
            if (Object.prototype.hasOwnProperty.call(keys, event.key)) {
                event.preventDefault();
                show(keys[event.key], true);
            }
        });
    };

    // A marker for bar charts: the bar under the pointer or the keyboard
    // gets data-active.
    pgDash.markBars = function (svg) {
        return function (i) {
            Array.prototype.forEach.call(svg.querySelectorAll("rect"), function (rect, n) {
                if (n === i) {
                    rect.setAttribute("data-active", "1");
                } else {
                    rect.removeAttribute("data-active");
                }
            });
        };
    };

    // Horizontal bars under a small heading: text, the figure (with an
    // optional quiet tag), and a bar as long as its share of the largest row.
    pgDash.rows = function (title, rows) {
        var box = el("div", "pg-dash-rows");
        if (!rows || !rows.length) {
            return box;
        }
        box.appendChild(el("h3", "pg-dash-rows-title", title));
        var list = el("ol", "pg-dash-rows-list");
        var most = 0;
        rows.forEach(function (row) {
            most = Math.max(most, row.value || 0);
        });
        rows.forEach(function (row) {
            var item = el("li", "pg-dash-row");
            // A row with an address is a link over the whole row.
            var text = el(row.url ? "a" : "span", "pg-dash-row-text", row.text);
            if (row.url) {
                text.href = row.url;
            }
            text.title = row.text;
            item.appendChild(text);
            var note = el("span", "pg-dash-row-note", row.note);
            // A quiet tag before the figure, as the Form submissions card's
            // "Content" on the blog form and a collection.
            if (row.tag) {
                note.insertBefore(el("span", "pg-dash-row-tag", row.tag), note.firstChild);
            }
            item.appendChild(note);
            var bar = el("span", "pg-dash-row-bar");
            bar.style.setProperty("--share", most > 0 ? String((row.value || 0) / most) : "0");
            item.appendChild(bar);
            list.appendChild(item);
        });
        box.appendChild(list);
        return box;
    };

    // A line of points with an optional dashed comparison line, as inline
    // SVG scaled to its box: the line runs cyan into indigo into fuchsia over
    // an area that fades down (the stylesheet colours the gradient stops).
    // The label says what it shows; the figures are also in the tiles, so
    // the picture is never the only place they are.
    var lineCount = 0;

    function gradient(id, attrs, stops) {
        var node = svgEl("linearGradient", attrs);
        node.setAttribute("id", id);
        stops.forEach(function (stop) {
            node.appendChild(svgEl("stop", {offset: stop[0], "class": stop[1]}));
        });
        return node;
    }

    pgDash.line = function (points, compare, label, compareLabel, tips) {
        var width = 600;
        var height = 160;
        var pad = 6;
        var all = (points || []).concat(compare || []);
        var max = Math.max.apply(null, all.concat([1]));
        var count = Math.max((points || []).length, (compare || []).length, 2);
        var id = "pg_dash_line_" + (++lineCount);

        var svg = svgEl("svg", {viewBox: "0 0 " + width + " " + height, preserveAspectRatio: "none", role: "img", "class": "pg-dash-line"});
        var title = svgEl("title", {});
        title.textContent = label + (compareLabel ? " · " + compareLabel : "");
        svg.appendChild(title);

        var defs = svgEl("defs", {});
        defs.appendChild(gradient(id + "_area", {x1: 0, y1: 0, x2: 0, y2: 1}, [[0, "pg-dash-line-area-top"], [1, "pg-dash-line-area-bottom"]]));
        defs.appendChild(gradient(id + "_stroke", {x1: 0, y1: 0, x2: 1, y2: 0}, [[0, "pg-dash-line-from"], [0.6, "pg-dash-line-mid"], [1, "pg-dash-line-to"]]));
        svg.appendChild(defs);

        function path(series) {
            return series.map(function (value, i) {
                var x = pad + (i * (width - 2 * pad)) / (count - 1);
                var y = height - pad - ((value || 0) / max) * (height - 2 * pad);
                return (i ? "L" : "M") + x.toFixed(1) + " " + y.toFixed(1);
            }).join(" ");
        }

        if (points && points.length) {
            var last = pad + ((points.length - 1) * (width - 2 * pad)) / (count - 1);
            svg.appendChild(svgEl("path", {
                d: path(points) + " L" + last.toFixed(1) + " " + (height - pad) + " L" + pad + " " + (height - pad) + " Z",
                "class": "pg-dash-line-area",
                fill: "url(#" + id + "_area)"
            }));
        }
        if (compare && compare.length) {
            svg.appendChild(svgEl("path", {d: path(compare), "class": "pg-dash-line-compare", "vector-effect": "non-scaling-stroke"}));
        }
        if (points && points.length) {
            svg.appendChild(svgEl("path", {d: path(points), "class": "pg-dash-line-main", stroke: "url(#" + id + "_stroke)", "vector-effect": "non-scaling-stroke"}));
        }

        // The hovered or focused point: a thin rule across the chart. The
        // line is stretched to its box, so a dot would turn into an oval.
        if (tips && tips.length) {
            var rule = svgEl("line", {y1: 0, y2: height, "class": "pg-dash-line-rule", "vector-effect": "non-scaling-stroke", visibility: "hidden"});
            svg.appendChild(rule);
            var xOf = function (i) {
                return pad + (i * (width - 2 * pad)) / (count - 1);
            };
            pgDash.chartTips(svg, tips, {
                at: function (i) {
                    var r = svg.getBoundingClientRect();
                    var value = Math.max((points || [])[i] || 0, (compare || [])[i] || 0);
                    return {x: r.left + (xOf(i) / width) * r.width, y: r.top + ((height - pad - (value / max) * (height - 2 * pad)) / height) * r.height};
                },
                mark: function (i) {
                    rule.setAttribute("visibility", (i < 0) ? "hidden" : "visible");
                    if (i >= 0) {
                        rule.setAttribute("x1", xOf(i).toFixed(1));
                        rule.setAttribute("x2", xOf(i).toFixed(1));
                    }
                }
            });
        }
        return svg;
    };

    // Vertical bars, one per value, as inline SVG. line: a value drawn as a
    // dashed rule across the bars (a goal's target), counted in the scale.
    pgDash.bars = function (values, label, tips, line) {
        var width = 300;
        var height = 60;
        var marked = (typeof line === "number") && (line > 0);
        // With a rule, room above the tallest so the rule never sits on the edge.
        var max = Math.max.apply(null, (values || []).concat([1, marked ? line : 0])) * (marked ? 1.1 : 1);
        var step = width / Math.max((values || []).length, 1);
        var svg = svgEl("svg", {viewBox: "0 0 " + width + " " + height, preserveAspectRatio: "none", role: "img", "class": "pg-dash-bars"});
        var title = svgEl("title", {});
        title.textContent = label;
        svg.appendChild(title);
        (values || []).forEach(function (value, i) {
            var h = Math.max(1, ((value || 0) / max) * height);
            svg.appendChild(svgEl("rect", {x: (i * step + step * 0.15).toFixed(1), y: (height - h).toFixed(1), width: (step * 0.7).toFixed(1), height: h.toFixed(1), rx: 2}));
        });
        if (marked) {
            var y = (height - (line / max) * height).toFixed(1);
            svg.appendChild(svgEl("line", {x1: 0, x2: width, y1: y, y2: y, "class": "pg-dash-bars-line", "vector-effect": "non-scaling-stroke"}));
        }
        if (tips && tips.length) {
            pgDash.chartTips(svg, tips, {mark: pgDash.markBars(svg)});
        }
        return svg;
    };

    // ── Card frames ────────────────────────────────────────────────────────

    var config = null;
    var frames = {};
    // Frames taken off the grid (a removed card, another preset) wait here,
    // so putting one back needs no new request.
    var parked = {};

    function frame(entry) {
        var meta = config.cards[entry.id];
        var box = el("section", "card pg-dash-card pg-dash-cardbox");
        var titleId = "pg_dash_card_title_" + entry.id;

        box.setAttribute("data-card", entry.id);
        box.setAttribute("data-width", entry.w);
        box.setAttribute("data-badge", entry.badge ? "1" : "0");
        box.setAttribute("data-category", meta.category);
        box.setAttribute("aria-labelledby", titleId);
        box.setAttribute("aria-busy", "true");

        var head = el("header", "pg-dash-card-head");
        var icon = el("span", "pg-dash-card-icon");
        icon.setAttribute("aria-hidden", "true");
        // A card that stands for a main menu row: the row's drawing the
        // server sent (pg_menu_icon_cite()); any other: its bi icon.
        if (meta.svg) {
            icon.innerHTML = meta.svg;
        } else {
            icon.appendChild(el("i", "bi " + meta.icon));
        }
        head.appendChild(icon);

        var title = el("h2", "pg-dash-card-title", meta.title);
        title.id = titleId;
        title.tabIndex = -1;
        head.appendChild(title);

        var chip = el("span", "pg-dash-card-chip");
        chip.hidden = true;
        head.appendChild(chip);

        var badge = el("span", "pg-dash-card-badge");
        badge.hidden = true;
        head.appendChild(badge);

        if ((meta.period !== null) && (entry.per !== null)) {
            var pill = el("button", "pg-dash-card-period");
            pill.type = "button";
            head.appendChild(pill);
            pill.addEventListener("click", function () {
                var current = frames[entry.id].entry;
                current.per = (current.per + 1) % 3;
                pgDash.reload(current);
                if (typeof pgDash.periodChanged === "function") {
                    pgDash.periodChanged(current);
                }
            });
        }

        // The three dots: the card's menu (cardMenuItems()). A locked
        // dashboard has no fixed items, so only a card with items of its own
        // shows the three dots there (pgDash.cardMenu()).
        var more = null;
        if (!config.edit.locked) {
            more = cardMenuWrap(entry.id, []);
            head.appendChild(more);
        }

        box.appendChild(head);

        var body = el("div", "pg-dash-card-body");
        body.appendChild(skeleton());
        box.appendChild(body);

        frames[entry.id] = {box: box, body: body, entry: entry, edit: more, menu: null};
        drawPeriod(entry);

        return box;
    }

    function drawPeriod(entry) {
        var item = frames[entry.id];
        var pill = item && item.box.querySelector(".pg-dash-card-period");
        if (!pill) {
            return;
        }
        var meta = config.cards[entry.id] || {};
        var name = (meta.periods || config.periods)[entry.per] || "";
        pill.textContent = name;
        pill.setAttribute("aria-label", (config.strings.period || "").replace("{var:1}", name));
    }

    function skeleton() {
        var box = el("div", "pg-dash-skeleton");
        box.setAttribute("aria-hidden", "true");
        for (var i = 0; i < 3; i++) {
            box.appendChild(el("span", "pg-dash-skeleton-line"));
        }
        return box;
    }

    // Draw a card's body again in place. Focus inside it goes back to the
    // same kind of control, or to the card's title.
    function draw(id, answer) {
        var item = frames[id];
        if (!item) {
            return;
        }

        // A figure box over a chart that is about to go would stay behind.
        tipHide();

        var hadFocus = item.body.contains(document.activeElement);
        var focusClass = hadFocus ? document.activeElement.className : "";

        if (answer.status === "denied") {
            item.box.remove();
            delete frames[id];
            emptyCheck();
            return;
        }

        item.body.textContent = "";
        item.drawn = (answer.status === "success");
        item.box.removeAttribute("aria-busy");
        // The renderer puts its menu under the head's "…" again if it has one.
        cardMenuClear(item);

        if (answer.status !== "success") {
            item.body.appendChild(error(item.entry));
        } else if (answer.data && answer.data.empty) {
            item.body.appendChild(el("p", "pg-dash-card-empty", answer.data.empty));
        } else if (typeof pgDash.renderers[id] === "function") {
            try {
                pgDash.renderers[id](item.body, answer.data || {}, item.entry, config);
            } catch (e) {
                item.body.textContent = "";
                item.body.appendChild(error(item.entry));
            }
        }

        if (hadFocus) {
            var again = focusClass ? item.body.querySelector("." + focusClass.split(" ")[0]) : null;
            (again || item.box.querySelector(".pg-dash-card-title")).focus({preventScroll: true});
        }
    }

    function error(entry) {
        var box = el("div", "pg-dash-card-error");
        box.appendChild(el("p", "", config.strings.error));
        var retry = el("button", "btn btn-outline theme-secondary btn-sm pg-dash-retry", config.strings.retry);
        retry.type = "button";
        retry.addEventListener("click", function () {
            load([entry]);
        });
        box.appendChild(retry);
        return box;
    }

    function emptyCheck() {
        var grid = document.getElementById("pg_dash_grid");
        if (grid && !grid.querySelector(".pg-dash-cardbox") && !grid.querySelector(".pg-dash-empty")) {
            grid.appendChild(el("p", "pg-dash-empty", config.strings.empty));
        }
    }

    // ── Arranging the grid ─────────────────────────────────────────────────

    // The grid in this order: frames already drawn move, parked ones come
    // back, new ones are made; the rest are parked. A card whose period or
    // compare differs from its frame's is asked for again.
    pgDash.place = function (entries) {
        var grid = document.getElementById("pg_dash_grid");
        var keep = {};
        var fresh = [];

        entries.forEach(function (entry) {
            if (!config.cards[entry.id] || keep[entry.id]) {
                return;
            }
            keep[entry.id] = true;

            var item = frames[entry.id] || parked[entry.id];

            if (!item) {
                grid.appendChild(frame(entry));
                fresh.push(entry);
                return;
            }

            delete parked[entry.id];
            frames[entry.id] = item;

            if ((item.entry.per !== entry.per) || (item.entry.cmp !== entry.cmp)
                || (JSON.stringify(partsNow(item.entry)) !== JSON.stringify(partsNow(entry)))) {
                fresh.push(entry);
            }

            item.entry = entry;
            item.box.setAttribute("data-width", entry.w);
            item.box.setAttribute("data-badge", entry.badge ? "1" : "0");
            grid.appendChild(item.box);
            drawPeriod(entry);
        });

        Object.keys(frames).forEach(function (id) {
            if (!keep[id]) {
                parked[id] = frames[id];
                frames[id].box.remove();
                delete frames[id];
            }
        });

        var empty = grid.querySelector(".pg-dash-empty");
        if (empty) {
            empty.remove();
        }
        emptyCheck();

        // The Add card tile (pg_dash_panel.js) stays the grid's last cell.
        var tile = grid.querySelector(".pg-dash-addtile");
        if (tile) {
            grid.appendChild(tile);
        }

        loadAll(fresh);
    };

    // The cards on the grid in their order, as layout entries.
    pgDash.layout = function () {
        var grid = document.getElementById("pg_dash_grid");
        return Array.prototype.map.call(grid.querySelectorAll(".pg-dash-cardbox"), function (box) {
            return frames[box.getAttribute("data-card")].entry;
        });
    };

    pgDash.frame = function (id) {
        return frames[id] || null;
    };

    // A "more" menu: an icon button and a Bootstrap menu of buttons. Each
    // item is {text, run}, {line: true} for a line between groups, and may
    // say danger: true. items can be a function: the list is then built
    // again each time the button opens it.
    pgDash.menu = function (label, items, buttonClass) {
        var wrap = el("span", "pg-menu-wrap");
        var button = el("button", buttonClass || "pg-icon-button pg-icon-button-sm");
        button.type = "button";
        button.setAttribute("data-bs-toggle", "menu");
        button.setAttribute("aria-expanded", "false");
        button.setAttribute("aria-label", label);
        var glyph = el("i", "bi bi-three-dots");
        glyph.setAttribute("aria-hidden", "true");
        button.appendChild(glyph);
        wrap.appendChild(button);

        // The rows are the menu's own children: Bootstrap's arrow keys walk
        // only ".menu > .menu-item", not items wrapped in list items.
        var list = el("div", "menu pg-menu-end");
        var fill = function (rows) {
            list.textContent = "";
            rows.forEach(function (item) {
                if (item.line) {
                    list.appendChild(el("hr", "menu-divider"));
                    return;
                }
                var entry = el("button", "menu-item" + (item.danger ? " pg-menu-danger" : ""), item.text);
                entry.type = "button";
                entry.addEventListener("click", item.run);
                list.appendChild(entry);
            });
        };
        if (typeof items === "function") {
            // The button's own listener runs before the menu opens, so the
            // rows are those of the moment it opens.
            button.addEventListener("click", function () {
                fill(items());
            });
            fill(items());
        } else {
            fill(items);
        }
        wrap.appendChild(list);

        return wrap;
    };

    // The rows of a card's menu, in order: Card settings; the card's own
    // items between two lines; Edit dashboard, left out in edit mode;
    // Remove from dashboard in the danger tone. Without own items one line
    // stands before Remove. fixed is null on a locked dashboard: the card's
    // own items alone. Pure: fixed = {settings, edit, remove} rows.
    pgDash.cardMenuItems = function (fixed, own, editing) {
        own = own || [];
        if (!fixed) {
            return own.slice();
        }
        var all = [fixed.settings];
        if (own.length) {
            all.push({line: true});
            all = all.concat(own);
            all.push({line: true});
        }
        if (!editing) {
            all.push(fixed.edit);
        }
        if (!own.length) {
            all.push({line: true});
        }
        all.push(fixed.remove);
        return all;
    };

    // Card settings opens the card's settings on the card, saved at once;
    // Edit dashboard enters edit mode with the card in view; Remove takes
    // the card off and saves at once, with Undo (pg_dash_edit.js).
    function cardMenuFixed(id) {
        if (config.edit.locked) {
            return null;
        }
        var run = function (name) {
            return function () {
                if (pgDash.edit && (typeof pgDash.edit[name] === "function")) {
                    pgDash.edit[name](id);
                }
            };
        };
        return {
            settings: {text: config.strings.card_settings, run: run("settings")},
            edit: {text: config.strings.edit, run: run("editAt")},
            remove: {text: config.strings.remove_card, run: run("drop"), danger: true}
        };
    }

    function cardMenuWrap(id, own, label) {
        var title = config.cards[id].title;
        var wrap = pgDash.menu(label || (config.strings.card_menu || "").replace("{var:1}", function () { return title; }), function () {
            var editing = !!(pgDash.edit && (typeof pgDash.edit.editing === "function") && pgDash.edit.editing());
            return pgDash.cardMenuItems(cardMenuFixed(id), own, editing);
        }, "pg-dash-card-edit");
        wrap.classList.add("pg-dash-card-menu");
        return wrap;
    }

    function cardMenuClear(item) {
        if (!item.menu) {
            return;
        }
        if (item.edit) {
            item.menu.replaceWith(item.edit);
        } else {
            item.menu.remove();
        }
        item.menu = null;
    }

    // A card with items of its own puts them in the head's menu between
    // the fixed ones rather than drawing a second "…" in its body. While
    // the dashboard is locked the menu holds the card's items alone. Each
    // draw starts from the plain menu again.
    pgDash.cardMenu = function (id, label, items) {
        var item = frames[id];
        if (!item) {
            return;
        }
        cardMenuClear(item);
        if (!item.edit && !items.length) {
            return;
        }
        item.menu = cardMenuWrap(id, items.slice(), label);
        if (item.edit) {
            item.edit.replaceWith(item.menu);
        } else {
            item.box.querySelector(".pg-dash-card-head").appendChild(item.menu);
        }
    };

    // again: a look nobody pressed for. One that fails leaves the card as it is.
    pgDash.reload = function (entry, again) {
        drawPeriod(entry);
        load([entry], again);
    };

    // ── Data ───────────────────────────────────────────────────────────────

    // Each part of a card on (1) or off (0): the entry's value, else the
    // part's default (config.cards[id].parts).
    function partsNow(entry) {
        var meta = config.cards[entry.id];
        var out = {};
        ((meta && meta.parts) || []).forEach(function (part) {
            var stored = entry.parts ? entry.parts[part.key] : undefined;
            out[part.key] = ((stored === 0) || (stored === 1)) ? stored : (part["default"] ? 1 : 0);
        });
        return out;
    }

    pgDash.partsNow = partsNow;

    // Whether a part read at "at" (when its request was sent) is still
    // fresh at "now" for a part read every "every" seconds, so a timed
    // refresh skips it. A refresh as long as "every" always reads it: the
    // second of grace takes in a timer firing a little early. Pure.
    pgDash.partFresh = function (at, every, now) {
        return !!at && ((now - at) < ((every * 1000) - 1000));
    };

    // The last answer of each part read: card id => key => {at, data}.
    var partsRead = {};

    // timed: a timed refresh, where a part read less than its "every"
    // seconds ago is sent as off and drawn from its last answer.
    function load(entries, timed) {
        if (!entries.length) {
            return;
        }

        var kept = {};
        var sent = Date.now();
        var asked = entries.map(function (entry) {
            var parts = partsNow(entry);
            var meta = config.cards[entry.id] || {};
            kept[entry.id] = [];

            if (timed) {
                (meta.parts || []).forEach(function (part) {
                    var last = (partsRead[entry.id] || {})[part.key];
                    if (parts[part.key] && last && pgDash.partFresh(last.at, part.every, sent)) {
                        parts[part.key] = 0;
                        kept[entry.id].push(part.key);
                    }
                });
            }

            return {id: entry.id, per: entry.per === null ? 0 : entry.per, cmp: entry.cmp, parts: parts};
        });

        // A part's data is the answer's key of its name: remembered while
        // the part is on, put back where the timed refresh skipped it.
        function withParts(entry, answer) {
            var meta = config.cards[entry.id] || {};
            var data = answer.data;
            var read = partsRead[entry.id] = partsRead[entry.id] || {};
            var on = partsNow(entry);

            if ((answer.status !== "success") || !data) {
                return answer;
            }

            (meta.parts || []).forEach(function (part) {
                if (!on[part.key]) {
                    delete read[part.key];
                } else if (kept[entry.id].indexOf(part.key) !== -1) {
                    if (read[part.key]) {
                        data[part.key] = read[part.key].data;
                    }
                } else if (data[part.key] !== undefined) {
                    // Stamped when asked, not when answered: stamped on
                    // the answer, a part read every 60 seconds on a
                    // 60-second refresh was skipped every other time.
                    read[part.key] = {at: sent, data: data[part.key]};
                }

                // A card carrying a part is drawn by its renderer.
                if (data[part.key] !== undefined) {
                    data.empty = "";
                }
            });

            return answer;
        }

        // A timed refresh that failed leaves the figures on the card: they
        // are a minute old, and the next round asks again.
        function put(entry, answer) {
            if (!timed || (answer.status !== "error") || !(frames[entry.id] || {}).drawn) {
                draw(entry.id, answer);
            }
        }

        return $.ajax({
            contentType: "application/json",
            url: "api.php",
            data: JSON.stringify({action: "dashboard_cards", cards: asked}),
            type: "POST",
            dataType: "json"
        }).done(function (answer) {
            var cards = (answer && answer.cards) || {};
            entries.forEach(function (entry) {
                put(entry, withParts(entry, cards[entry.id] || {status: "error"}));
            });
        }).fail(function () {
            entries.forEach(function (entry) {
                put(entry, {status: "error"});
            });
        });
    }

    // One batch for the ordinary cards, and each slow card on its own. The
    // promise ends with the last of them, answered or not.
    function loadAll(entries, timed) {
        var solo = config.timing.solo || [];
        var batch = [];
        var asked = [];

        function out(request) {
            asked.push(Promise.resolve(request).catch(function () {}));
        }

        entries.forEach(function (entry) {
            if (solo.indexOf(entry.id) !== -1) {
                out(load([entry], timed));
            } else {
                batch.push(entry);
            }
        });

        out(load(batch, timed));

        return Promise.all(asked);
    }

    // The day the page stands on: the person's own and the site's, whose
    // zones may differ. Either one turning makes yesterday's figures stale.
    function dayNow(now, zone) {
        var shape = {year: "numeric", month: "2-digit", day: "2-digit"};
        var site = "";
        try {
            site = new Intl.DateTimeFormat("en-CA", {timeZone: zone, year: shape.year, month: shape.month, day: shape.day}).format(now);
        } catch (e) {}
        return new Intl.DateTimeFormat("en-CA", shape).format(now) + " " + site;
    }

    var day = "";
    var turning = false;

    // Left open since another day: the greeting card (its date, its figures
    // for today) comes from the page as it is now, and every card is asked
    // again but one being written in. Once the sign-in has ended the page
    // answers with the sign-in form, which has no greeting: what is drawn
    // stays, and the next round tries again.
    function newDay(now) {
        if (turning) {
            return;
        }
        turning = true;

        fetch(window.location.href, {credentials: "same-origin"}).then(function (response) {
            return response.text();
        }).then(function (html) {
            var fresh = new DOMParser().parseFromString(html, "text/html").querySelector(".pg-dash-greeting");
            var old = document.querySelector(".pg-dash-greeting");
            if (!fresh || !old) {
                return;
            }
            day = now;
            old.replaceWith(document.adoptNode(fresh));
            loadAll(Object.keys(frames).filter(function (id) {
                return !Array.prototype.some.call(frames[id].body.querySelectorAll("input, textarea"), function (field) {
                    return !/^(checkbox|radio|hidden)$/.test(field.type) && (field.value !== field.defaultValue);
                });
            }).map(function (id) {
                return frames[id].entry;
            }));
        }).catch(function () {}).then(function () {
            turning = false;
        });
    }

    function refresh() {
        var editing = !!(pgDash.edit && (typeof pgDash.edit.editing === "function") && pgDash.edit.editing());
        var now = dayNow(new Date(), config.timezone);
        if ((now !== day) && !editing) {
            newDay(now);
            return;
        }

        var list = config.timing.refresh || [];
        return loadAll(Object.keys(frames).filter(function (id) {
            return list.indexOf(id) !== -1;
        }).map(function (id) {
            return frames[id].entry;
        }), true);
    }

    function start() {
        var grid = document.getElementById("pg_dash_grid");
        var node = document.getElementById("pg_dash_config");

        if (!grid || !node) {
            return;
        }

        try {
            config = JSON.parse(node.textContent || "{}");
        } catch (e) {
            return;
        }

        pgDash.config = config;
        grid.textContent = "";

        var entries = (config.layout || []).filter(function (entry) {
            return !!config.cards[entry.id];
        });

        entries.forEach(function (entry) {
            grid.appendChild(frame(entry));
        });

        emptyCheck();
        loadAll(entries);
        day = dayNow(new Date(), config.timezone);

        // A hidden tab asks nothing; coming back asks at once.
        var seconds = Math.max(10, parseInt(config.refresh, 10) || 60);
        window.pg_poll_while_visible(refresh, seconds * 1000);
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", start);
    } else {
        start();
    }
})();
