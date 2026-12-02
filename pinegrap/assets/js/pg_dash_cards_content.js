/**
 * Pinegrap - Enterprise Website Platform
 *
 * The new dashboard's Content cards and the Activity card (assets/js/
 * pg_dash.js draws the frames): Content and design, Comment moderation,
 * File management, SEO health, Form submissions and Activity. The data is what
 * includes/dashboard/v2/cards/<id>.php returns; every text comes from it.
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

    function link(body, url, text) {
        if (!url || !text) {
            return;
        }
        var more = pgDash.el("a", "pg-dash-card-more", text);
        more.href = url;
        body.appendChild(more);
    }

    function svg(tag, attrs) {
        var node = document.createElementNS(SVG, tag);
        Object.keys(attrs || {}).forEach(function (name) {
            node.setAttribute(name, attrs[name]);
        });
        return node;
    }

    // ── Content and design ─────────────────────────────────────────────────

    pgDash.renderers.content = function (body, data) {
        var el = pgDash.el;
        var list = el("ul", "pg-dash-pages");

        (data.pages || []).forEach(function (page) {
            var item = el("li", "pg-dash-page");
            var open = el("a", "pg-dash-page-link");
            open.href = page.url;

            // A drawn sketch of a page, not a picture of it.
            var sketch = el("span", "pg-dash-page-sketch");
            sketch.setAttribute("aria-hidden", "true");
            sketch.setAttribute("data-state", page.state);
            for (var i = 0; i < 3; i++) {
                sketch.appendChild(el("span", "pg-dash-page-sketch-line"));
            }
            open.appendChild(sketch);
            open.appendChild(el("span", "pg-dash-page-name", page.text));

            var meta = el("span", "pg-dash-page-meta");
            var chip = el("span", "pg-dash-state", page.chip);
            chip.setAttribute("data-state", page.state);
            meta.appendChild(chip);
            meta.appendChild(el("span", "pg-dash-page-when", page.note));
            open.appendChild(meta);

            item.appendChild(open);
            list.appendChild(item);
        });

        body.appendChild(list);
        link(body, data.url, data.link);
    };

    // ── Comment moderation ─────────────────────────────────────────────────

    pgDash.renderers.comments = function (body, data) {
        var el = pgDash.el;

        var head = el("p", "pg-dash-count");
        head.appendChild(el("span", "pg-dash-count-label", data.title));
        head.appendChild(el("span", "pg-dash-count-value", data.count));
        body.appendChild(head);

        var list = el("ul", "pg-dash-bubbles");

        (data.rows || []).forEach(function (row) {
            var item = el("li", "pg-dash-bubble");
            var avatar = el("span", "pg-dash-avatar", row.initials);
            avatar.setAttribute("aria-hidden", "true");
            item.appendChild(avatar);

            var main = el("div", "pg-dash-bubble-main");
            var who = el("p", "pg-dash-bubble-who", row.name);
            if (row.rating > 0) {
                var stars = el("span", "pg-dash-stars");
                stars.setAttribute("role", "img");
                stars.setAttribute("aria-label", String(data.rating || "").replace("{var:1}", row.rating));
                stars.textContent = new Array(row.rating + 1).join("★");
                who.appendChild(stars);
            }
            main.appendChild(who);
            main.appendChild(el("p", "pg-dash-bubble-text", row.text));

            var foot = el("div", "pg-dash-bubble-foot");
            foot.appendChild(el("span", "pg-dash-bubble-note", row.note));
            var approve = el("a", "btn btn-outline theme-secondary btn-sm pg-dash-approve", data.approve);
            approve.href = row.url;
            foot.appendChild(approve);
            main.appendChild(foot);

            item.appendChild(main);
            list.appendChild(item);
        });

        body.appendChild(list);

        if (data.more) {
            body.appendChild(el("p", "pg-dash-card-note", data.more));
        }
        link(body, data.url, data.link);
    };

    // ── File management ────────────────────────────────────────────────────

    // The storage ring: one arc per part, the used size in the middle. The
    // parts are listed beside it with their sizes, so the ring is never the
    // only place the figures are.
    function ring(parts, label, used, usedNote) {
        var box = pgDash.el("div", "pg-dash-ring");
        var total = 0;
        parts.forEach(function (part) {
            total += part.value || 0;
        });

        var radius = 15.915;
        var picture = svg("svg", {viewBox: "0 0 36 36", role: "img", "class": "pg-dash-ring-svg"});
        var title = svg("title", {});
        title.textContent = label;
        picture.appendChild(title);
        picture.appendChild(svg("circle", {cx: 18, cy: 18, r: radius, "class": "pg-dash-ring-track"}));

        var offset = 0;
        var arcs = [];
        var tips = [];
        parts.forEach(function (part) {
            if (!total || !part.value) {
                return;
            }
            var share = (part.value / total) * 100;
            arcs.push(picture.appendChild(svg("circle", {
                cx: 18, cy: 18, r: radius,
                "class": "pg-dash-ring-part",
                "data-part": part.key,
                "stroke-dasharray": share.toFixed(2) + " " + (100 - share).toFixed(2),
                "stroke-dashoffset": (25 - offset).toFixed(2)
            })));
            tips.push(part.label + ": " + part.note);
            offset += share;
        });
        box.appendChild(picture);
        // Each arc shows its part's size on hover; the keyboard walks them
        // and the box sits over the ring's middle.
        pgDash.chartTips(picture, tips, {
            parts: arcs,
            at: function () {
                var r = picture.getBoundingClientRect();
                return {x: r.left + r.width / 2, y: r.top};
            },
            mark: function (i) {
                arcs.forEach(function (arc, n) {
                    if (n === i) {
                        arc.setAttribute("data-active", "1");
                    } else {
                        arc.removeAttribute("data-active");
                    }
                });
            }
        });

        var middle = pgDash.el("span", "pg-dash-ring-middle");
        middle.appendChild(pgDash.el("span", "pg-dash-ring-value", used));
        middle.appendChild(pgDash.el("span", "pg-dash-ring-note", usedNote));
        box.appendChild(middle);
        return box;
    }

    pgDash.renderers.files = function (body, data) {
        var el = pgDash.el;
        var top = el("div", "pg-dash-storage");
        top.appendChild(ring(data.parts || [], data.ring_label, data.used, data.used_note));

        var keys = el("ul", "pg-dash-storage-keys");
        (data.parts || []).forEach(function (part) {
            var item = el("li", "pg-dash-storage-key");
            item.setAttribute("data-part", part.key);
            item.appendChild(el("span", "pg-dash-storage-label", part.label));
            item.appendChild(el("span", "pg-dash-storage-note", part.note));
            keys.appendChild(item);
        });
        top.appendChild(keys);
        body.appendChild(top);

        if ((data.rows || []).length) {
            body.appendChild(el("h3", "pg-dash-rows-title", data.rows_title));
            var list = el("ul", "pg-dash-items");
            data.rows.forEach(function (row) {
                var item = el("li", "pg-dash-item");
                var open = el("a", "pg-dash-item-link");
                open.href = row.url;
                var tag = el("span", "pg-dash-item-tag", row.type);
                tag.setAttribute("aria-hidden", "true");
                tag.setAttribute("data-type", String(row.type || "").toLowerCase());
                open.appendChild(tag);
                var text = el("span", "pg-dash-item-main");
                text.appendChild(el("span", "pg-dash-item-text", row.text));
                text.appendChild(el("span", "pg-dash-item-note", row.note));
                open.appendChild(text);
                item.appendChild(open);
                list.appendChild(item);
            });
            body.appendChild(list);
        }
        optimize(body, data.optimize);
        link(body, data.url, data.link);
    };

    // The Needs optimizing part, after the last uploads while it is on: the
    // largest images first, each with its size and, where the optimizer
    // takes it, "Optimize this image"; then "N more" to the images list.
    function optimize(body, part) {
        if (!part) {
            return;
        }

        var el = pgDash.el;
        var box = el("div", "pg-dash-files-optimize");
        box.appendChild(el("h3", "pg-dash-rows-title", part.title));

        if (!(part.rows || []).length) {
            var none = el("p", "pg-dash-item-none", part.none);
            none.setAttribute("data-tone", "good");
            box.appendChild(none);
            body.appendChild(box);
            return;
        }

        var list = el("ul", "pg-dash-items");
        part.rows.forEach(function (row) {
            // The same link row as the last uploads, so both lists line up;
            // the optimize button sits beside it, outside the link.
            var item = el("li", "pg-dash-item");
            var open = el("a", "pg-dash-item-link");
            open.href = row.url;
            open.title = row.text;
            var tag = el("span", "pg-dash-item-tag", row.type);
            tag.setAttribute("aria-hidden", "true");
            tag.setAttribute("data-type", String(row.type || "").toLowerCase());
            open.appendChild(tag);

            var main = el("span", "pg-dash-item-main");
            main.appendChild(el("span", "pg-dash-item-text", row.text));
            var note = el("span", "pg-dash-item-note", row.note);
            if (row.tone) {
                note.setAttribute("data-tone", row.tone);
            }
            main.appendChild(note);
            open.appendChild(main);
            item.appendChild(open);

            if (row.optimize) {
                var run = el("a", "pg-icon-button pg-icon-button-sm pg-dash-item-action pg-dash-files-run");
                run.href = row.optimize;
                run.title = part.optimize_label;
                run.setAttribute("aria-label", part.optimize_label + ": " + row.text);
                var glyph = el("i", "bi bi-fast-forward-circle");
                glyph.setAttribute("aria-hidden", "true");
                run.appendChild(glyph);
                item.appendChild(run);
            }
            list.appendChild(item);
        });
        box.appendChild(list);

        if (part.more && part.more_url) {
            var more = el("a", "pg-dash-card-more", part.more);
            more.href = part.more_url;
            box.appendChild(more);
        }
        body.appendChild(box);
    }

    // ── SEO health and Form submissions ────────────────────────────────────

    // The big figure with its line at the far end and the change beside it.
    function headline(data) {
        var el = pgDash.el;
        var box = el("div", "pg-dash-shop-head");
        box.appendChild(el("p", "pg-dash-shop-figure", data.figure));
        var sub = el("p", "pg-dash-shop-sub", data.sub);
        if (data.change) {
            var change = el("span", "pg-dash-shop-change", data.change);
            if (data.tone) {
                change.setAttribute("data-tone", data.tone);
            }
            sub.appendChild(change);
        }
        box.appendChild(sub);
        return box;
    }

    // SEO health: the average score with a bar as long as it, then a row
    // per thing pages miss, each opening the Pages list with its filter.
    pgDash.renderers.seo = function (body, data) {
        var el = pgDash.el;
        var rows = data.rows || [];

        body.appendChild(headline(data));

        if ((data.score !== null) && (data.score !== undefined)) {
            var bar = el("span", "pg-dash-seo-bar");
            bar.setAttribute("role", "img");
            bar.setAttribute("aria-label", data.label || "");
            var fill = el("span", "pg-dash-seo-bar-fill");
            fill.style.width = Math.max(0, Math.min(100, data.score)) + "%";
            bar.appendChild(fill);
            body.appendChild(bar);
        }

        if (!rows.length) {
            body.appendChild(el("p", "pg-dash-item-none", data.none));
            return;
        }

        var list = el("ul", "pg-dash-items pg-dash-seo-list");
        rows.forEach(function (row) {
            var item = el("li", "pg-dash-item");
            var open = el("a", "pg-dash-item-link");
            open.href = row.url;
            if (row.title) {
                open.title = row.title;
            }
            var main = el("span", "pg-dash-item-main");
            main.appendChild(el("span", "pg-dash-item-text", row.text));
            open.appendChild(main);
            open.appendChild(el("b", "pg-dash-seo-count", row.value));
            item.appendChild(open);
            list.appendChild(item);
        });
        body.appendChild(list);
    };

    // Form submissions: the period's count with its change, a bar row per
    // form, and a foot with the unanswered ones and the list's link.
    pgDash.renderers.forms = function (body, data) {
        var el = pgDash.el;
        var rows = data.rows || [];

        body.appendChild(headline(data));

        if (rows.length) {
            body.appendChild(pgDash.rows(data.rows_title, rows));
        } else {
            body.appendChild(el("p", "pg-dash-item-none", data.none));
        }

        var foot = el("div", "pg-dash-found-foot");
        if (data.waiting) {
            var tag = el(data.waiting_url ? "a" : "span", "pg-dash-found-tag pg-dash-forms-waiting", data.waiting);
            if (data.waiting_url) {
                tag.href = data.waiting_url;
            }
            foot.appendChild(tag);
        } else {
            foot.appendChild(el("span", "pg-dash-found-foot-note", ""));
        }
        if (data.url && data.link) {
            var more = el("a", "pg-dash-card-more", data.link);
            more.href = data.url;
            foot.appendChild(more);
        }
        body.appendChild(foot);
    };

    // ── Activity ───────────────────────────────────────────────────────────

    // The chosen chip, kept across redraws so a refresh shows the same one.
    var activityChip = "all";

    pgDash.renderers.activity = function (body, data) {
        var el = pgDash.el;
        var shown = data.shown || 5;
        var chosen = activityChip;

        var chips = el("div", "pg-dash-chips");
        chips.setAttribute("role", "group");
        chips.setAttribute("aria-label", data.chips_label);

        var list = el("ol", "pg-dash-timeline");
        var none = el("p", "pg-dash-card-empty", data.none);

        function fill() {
            list.textContent = "";
            var rows = (data.rows || []).filter(function (row) {
                return (chosen === "all") || (row.chip === chosen);
            }).slice(0, shown);

            rows.forEach(function (row) {
                var item = el("li", "pg-dash-event");
                item.setAttribute("data-chip", row.chip || "other");
                item.setAttribute("data-kind", row.kind || "");
                var main = el(row.url ? "a" : "span", "pg-dash-event-main");
                if (row.url) {
                    main.href = row.url;
                }
                main.appendChild(el("span", "pg-dash-event-text", row.text));
                if (row.note) {
                    main.appendChild(el("span", "pg-dash-event-note", row.note));
                }
                item.appendChild(main);
                item.appendChild(el("span", "pg-dash-event-when", row.when));
                list.appendChild(item);
            });

            none.hidden = rows.length > 0;
            Array.prototype.forEach.call(chips.children, function (button) {
                button.setAttribute("aria-pressed", button.getAttribute("data-chip") === chosen ? "true" : "false");
            });
        }

        (data.chips || []).forEach(function (chip) {
            var button = el("button", "pg-dash-chip", chip.label);
            button.type = "button";
            button.setAttribute("data-chip", chip.key);
            button.addEventListener("click", function () {
                chosen = chip.key;
                activityChip = chosen;
                fill();
            });
            chips.appendChild(button);
        });

        body.appendChild(chips);
        body.appendChild(list);
        body.appendChild(none);
        fill();
        link(body, data.url, data.link);
    };
})();
