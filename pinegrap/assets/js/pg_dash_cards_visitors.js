/**
 * Pinegrap - Enterprise Website Platform
 *
 * The new dashboard's Visitors cards (assets/js/pg_dash.js draws the
 * frames): Visitor summaries, Content moves, Visitor map, Online engagement,
 * Google Search, Google Analytics, Site search and Not found (404). The data
 * is what includes/dashboard/v2/cards/<id>.php returns. A search term and a missing
 * address come from visitors, so every text is written with textContent.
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

    function more(body, url, config) {
        if (!url) {
            return;
        }
        var link = pgDash.el("a", "pg-dash-card-more", config.strings.all);
        link.href = url;
        body.appendChild(link);
    }

    pgDash.renderers.visitors = function (body, data, card, config) {
        var el = pgDash.el;

        body.appendChild(pgDash.tiles(data.tiles));

        var chart = el("figure", "pg-dash-chart");
        chart.appendChild(pgDash.line(data.points, data.compare, data.chart_label, data.compare_label, data.tips));

        var caption = el("figcaption", "pg-dash-chart-caption");
        caption.appendChild(el("span", "pg-dash-key pg-dash-key-main", data.chart_label));
        if (data.compare_label) {
            caption.appendChild(el("span", "pg-dash-key pg-dash-key-compare", data.compare_label));
        }
        chart.appendChild(caption);
        body.appendChild(chart);

        body.appendChild(pgDash.rows(data.rows_title, data.rows));
        more(body, data.url, config);
    };

    // The home country's provinces with a bubble per place sized by its
    // visits (area follows the figure), placed at the middle of the
    // province's outline. Every bubble's figure is also in the rows and on
    // hover and focus, so the size never carries it alone.
    var SVG = "http://www.w3.org/2000/svg";

    function bubbleMap(figure, map, data) {
        var svg = document.createElementNS(SVG, "svg");
        svg.setAttribute("viewBox", map.viewBox);
        svg.setAttribute("role", "img");
        svg.setAttribute("aria-label", data.map_label);
        var paths = {};
        map.shapes.forEach(function (shape) {
            var path = document.createElementNS(SVG, "path");
            path.setAttribute("d", shape.d);
            svg.appendChild(path);
            paths[shape.id] = path;
        });
        figure.appendChild(svg);

        var box = map.viewBox.split(/[\s,]+/).map(Number);
        var width = box[2] || 100;
        var smallest = width * 0.012;
        var largest = width * 0.045;
        var circles = [];
        var tips = [];
        (data.bubbles || []).forEach(function (bubble) {
            var path = paths[bubble.code];
            if (!path) {
                return;
            }
            var b = path.getBBox();
            var circle = document.createElementNS(SVG, "circle");
            circle.setAttribute("class", "pg-dash-map-bubble");
            circle.setAttribute("cx", String(b.x + b.width / 2));
            circle.setAttribute("cy", String(b.y + b.height / 2));
            circle.setAttribute("r", String(smallest + Math.sqrt(bubble.share || 0) * (largest - smallest)));
            svg.appendChild(circle);
            circles.push(circle);
            tips.push(bubble.tip);
        });
        pgDash.chartTips(svg, tips, {
            parts: circles,
            mark: function (i) {
                circles.forEach(function (circle, n) {
                    circle.toggleAttribute("data-active", n === i);
                });
            }
        });
    }

    // No city to place: the world map with each visited country shaded in
    // one of four steps. Every country names itself and its visits on hover
    // and focus (the map is one tab stop, the arrows step through the
    // countries) and in the bars below, so the shade never carries the
    // figure alone. A country the file has no outline for keeps its bar.
    function worldMap(figure, map, data) {
        var el = pgDash.el;
        var svg = document.createElementNS(SVG, "svg");
        svg.setAttribute("viewBox", map.viewBox);
        svg.setAttribute("role", "img");
        svg.setAttribute("aria-label", data.map_label);
        var shades = data.shades || {};
        var paths = {};
        map.shapes.forEach(function (shape) {
            var path = document.createElementNS(SVG, "path");
            path.setAttribute("d", shape.d);
            if (shades[shape.id]) {
                path.setAttribute("data-step", String(shades[shape.id]));
            }
            paths[shape.id] = path;
            svg.appendChild(path);
        });
        var places = (data.places || []).filter(function (place) {
            return paths[place.id];
        });
        var ring = document.createElementNS(SVG, "path");
        ring.setAttribute("class", "pg-dash-map-ring");
        svg.appendChild(ring);
        figure.appendChild(svg);

        pgDash.chartTips(svg, places.map(function (place) {
            return place.text;
        }), {
            parts: places.map(function (place) {
                return paths[place.id];
            }),
            start: 0,
            mark: function (i) {
                if (i < 0) {
                    ring.removeAttribute("d");
                } else {
                    ring.setAttribute("d", paths[places[i].id].getAttribute("d"));
                }
            }
        });

        var legend = el("figcaption", "pg-dash-map-legend");
        legend.appendChild(el("span", "", (data.legend || [])[0]));
        [1, 2, 3, 4].forEach(function (step) {
            var swatch = el("span", "pg-dash-map-step");
            swatch.setAttribute("data-step", String(step));
            legend.appendChild(swatch);
        });
        legend.appendChild(el("span", "", (data.legend || [])[1]));
        figure.appendChild(legend);
    }

    pgDash.renderers.visitmap = function (body, data, card, config) {
        var el = pgDash.el;

        var head = el("div", "pg-dash-shop-head");
        head.appendChild(el("p", "pg-dash-shop-figure", data.figure));
        head.appendChild(el("p", "pg-dash-shop-sub", data.sub));
        body.appendChild(head);

        if (data.map_url && pgDash.mapShapes) {
            var figure = el("figure", "pg-dash-chart pg-dash-map" + ((data.map === "world") ? " pg-dash-map-world" : ""));
            body.appendChild(figure);
            pgDash.mapShapes(data.map_url).then(function (map) {
                if (data.map === "world") {
                    worldMap(figure, map, data);
                } else {
                    bubbleMap(figure, map, data);
                }
            }).catch(function () {
                figure.remove();
            });
        }

        if (data.none) {
            body.appendChild(el("p", "pg-dash-card-note", data.none));
        }
        body.appendChild(pgDash.rows(data.rows_title, data.rows));

        // DB-IP's credit, which its licence asks for where its countries
        // are shown: text nodes around one link, no HTML from the answer.
        if (data.credit && data.credit.url) {
            var credit = el("p", "pg-dash-card-note pg-dash-map-credit");
            var source = el("a", null, data.credit.name);
            source.href = data.credit.url;
            source.target = "_blank";
            source.rel = "noopener";
            credit.appendChild(document.createTextNode(data.credit.before));
            credit.appendChild(source);
            credit.appendChild(document.createTextNode(data.credit.after));
            body.appendChild(credit);
        }
        more(body, data.url, config);
    };

    // The number on the site in a glowing round, its words beside it; the
    // minutes as green bars, the latest brightest; the pages each with a
    // live dot and its count.
    pgDash.renderers.engagement = function (body, data, card, config) {
        var el = pgDash.el;

        // Nobody on the site: the line as the heading, then when the last
        // visitors were online (how long ago, the clock in the site's time)
        // and the page each came in on.
        if (data.nobody) {
            body.appendChild(el("p", "pg-dash-card-empty pg-dash-live-nobody", data.nobody));

            if ((data.last || []).length) {
                body.appendChild(el("h3", "pg-dash-rows-title", data.last_title));
                var last = el("ul", "pg-dash-live-pages pg-dash-live-last");
                data.last.forEach(function (row) {
                    var item = el("li", "pg-dash-live-page");
                    var time = el("span", "pg-dash-live-when");
                    time.appendChild(el("span", "pg-dash-live-ago", row.ago));
                    time.appendChild(el("span", "pg-dash-live-clock", row.clock));
                    item.appendChild(time);
                    if (row.page) {
                        item.appendChild(el("span", "pg-dash-live-path", row.page));
                    }
                    last.appendChild(item);
                });
                body.appendChild(last);
            }

            if ((data.bars || []).some(function (n) { return n > 0; })) {
                var recent = el("figure", "pg-dash-chart pg-dash-live-bars");
                recent.appendChild(pgDash.bars(data.bars, data.bars_label, data.tips));
                body.appendChild(recent);
                body.appendChild(el("p", "pg-dash-live-note", data.note));
            }

            more(body, data.url, config);
            people(body, data.people);
            return;
        }

        var head = el("div", "pg-dash-live");
        var round = el("span", "pg-dash-live-figure", data.figure);
        round.setAttribute("aria-hidden", "true");
        head.appendChild(round);
        var words = el("div", "pg-dash-live-words");
        var label = el("p", "pg-dash-live-label", data.label || data.headline);
        label.setAttribute("aria-hidden", "true");
        words.appendChild(label);
        words.appendChild(el("p", "visually-hidden", data.headline));
        words.appendChild(el("p", "pg-dash-live-note", data.note));
        head.appendChild(words);
        body.appendChild(head);

        var chart = el("figure", "pg-dash-chart pg-dash-live-bars");
        chart.appendChild(pgDash.bars(data.bars, data.bars_label, data.tips));
        body.appendChild(chart);

        if ((data.rows || []).length) {
            body.appendChild(el("h3", "pg-dash-rows-title", data.rows_title));
            var list = el("ul", "pg-dash-live-pages");
            data.rows.forEach(function (row) {
                var item = el("li", "pg-dash-live-page");
                item.appendChild(el("span", "pg-dash-live-path", row.text));
                item.appendChild(el("span", "pg-dash-live-count", row.note));
                list.appendChild(item);
            });
            body.appendChild(list);
        }
        more(body, data.url, config);
        people(body, data.people);
    };

    // The Users part, the card's last block while it is on: the kicker with
    // the count of those seen lately, then the person rows as Team Pulse
    // draws them, each with "Start Chat" where the two may talk.
    function people(body, part) {
        if (!part) {
            return;
        }

        var el = pgDash.el;
        var box = el("div", "pg-dash-users");
        var title = el("h3", "pg-dash-rows-title pg-dash-users-title");
        title.appendChild(el("span", "", part.title));
        if (part.count) {
            title.appendChild(el("span", "pg-dash-users-count", part.count));
        }
        box.appendChild(title);

        if (!(part.rows || []).length) {
            box.appendChild(el("p", "pg-dash-item-none", part.none));
            body.appendChild(box);
            return;
        }

        var list = el("ul", "pg-dash-items");
        part.rows.forEach(function (row) {
            var presence = (part.presence || {})[row.person.presence] || "";
            var line = pgDash.item(pgDash.avatar(row.person, presence), row.person.name, row.note, "", "");
            var note = line.querySelector(".pg-dash-item-note");
            if (note && row.title) {
                note.title = row.title;
            }

            if ((row.chat > 0) && (typeof window.pgChatOpenWith === "function")) {
                var chat = el("button", "pg-icon-button pg-icon-button-sm pg-dash-item-action pg-dash-users-chat");
                chat.type = "button";
                chat.setAttribute("aria-label", part.chat + ": " + row.person.name);
                chat.title = part.chat;
                var glyph = el("i", "bi bi-chat-dots");
                glyph.setAttribute("aria-hidden", "true");
                chat.appendChild(glyph);
                chat.addEventListener("click", function () {
                    window.pgChatOpenWith(row.chat);
                });
                line.appendChild(chat);
            }

            list.appendChild(line);
        });
        box.appendChild(list);
        body.appendChild(box);
    }

    pgDash.renderers.gsearch = function (body, data, card, config) {
        var el = pgDash.el;

        body.appendChild(pgDash.tiles(data.tiles));
        body.appendChild(el("p", "pg-dash-card-note", data.range));

        if ((data.rows || []).length) {
            body.appendChild(el("h3", "pg-dash-rows-title", data.rows_title));
            var list = el("ul", "pg-dash-items");
            data.rows.forEach(function (row) {
                var item = el("li", "pg-dash-item");
                var main = el("span", "pg-dash-item-main");
                main.appendChild(el("span", "pg-dash-item-text", row.text));
                main.appendChild(el("span", "pg-dash-item-note", row.note));
                item.appendChild(main);
                item.appendChild(el("span", "pg-dash-item-value", row.value));
                list.appendChild(item);
            });
            body.appendChild(list);
        } else {
            body.appendChild(el("p", "pg-dash-card-note", data.none));
        }

        if (data.url) {
            var link = el("a", "pg-dash-card-more", data.link);
            link.href = data.url;
            body.appendChild(link);
        }
    };

    // The Top pages part, under the sources bar while it is on: the kicker
    // with "Views" at its end, then a ruled row a page, its views at the end.
    function topPages(body, part) {
        if (!part) {
            return;
        }

        var el = pgDash.el;
        var box = el("div", "pg-dash-ga-pages");
        var title = el("h3", "pg-dash-rows-title pg-dash-part-title");
        title.appendChild(el("span", "", part.title));
        box.appendChild(title);

        if (!(part.rows || []).length) {
            box.appendChild(el("p", "pg-dash-item-none", part.none));
            body.appendChild(box);
            return;
        }

        // The column's name only over figures: an empty list has none.
        title.appendChild(el("span", "", part.aside));

        var list = el("ul", "pg-dash-items");
        part.rows.forEach(function (row) {
            var item = el("li", "pg-dash-item");
            var main = el("span", "pg-dash-item-main");
            var text = el("span", "pg-dash-item-text", row.text);
            text.title = row.text;
            main.appendChild(text);
            item.appendChild(main);
            item.appendChild(el("span", "pg-dash-item-value", row.value));
            list.appendChild(item);
        });
        box.appendChild(list);
        body.appendChild(box);
    }

    // Traffic sources as one stacked bar; the legend carries every share
    // as text, so the colours are never the only place they are.
    pgDash.renderers.ga = function (body, data) {
        var el = pgDash.el;

        body.appendChild(pgDash.tiles(data.tiles));
        body.appendChild(el("p", "pg-dash-card-note", data.range));

        // The last reading failed: the figures are from the one before.
        if (data.failed) {
            var failed = el("p", "pg-dash-card-note pg-dash-ga-failed", data.failed);
            failed.setAttribute("role", "status");
            body.appendChild(failed);
        }

        if ((data.sources || []).length) {
            body.appendChild(el("h3", "pg-dash-rows-title", data.sources_title));
            var bar = el("div", "pg-dash-stack");
            bar.setAttribute("role", "img");
            bar.setAttribute("aria-label", data.sources_title);
            var parts = [];
            var tips = [];
            var keys = el("ul", "pg-dash-stack-keys");
            data.sources.forEach(function (source, i) {
                var part = el("span", "pg-dash-stack-part");
                part.setAttribute("data-part", String(i));
                part.style.setProperty("--share", String(source.share));
                bar.appendChild(part);
                parts.push(part);
                tips.push(source.text + ": " + source.note);

                var key = el("li", "pg-dash-stack-key");
                key.setAttribute("data-part", String(i));
                key.appendChild(el("span", "pg-dash-stack-name", source.text));
                key.appendChild(el("span", "pg-dash-stack-note", source.note));
                keys.appendChild(key);
            });
            body.appendChild(bar);
            body.appendChild(keys);
            pgDash.chartTips(bar, tips, {parts: parts});
        }

        topPages(body, data.pages);

        if (data.url && data.link) {
            var link = el("a", "pg-dash-card-more", data.link);
            link.href = data.url;
            body.appendChild(link);
        }
    };

    // The card's foot: a note at the start, the link to its screen at the end.
    function foot(body, note, url, link) {
        var el = pgDash.el;
        var box = el("div", "pg-dash-found-foot");
        box.appendChild(el("span", "pg-dash-found-foot-note", note || ""));
        if (url && link) {
            var open = el("a", "pg-dash-card-more", link);
            open.href = url;
            box.appendChild(open);
        }
        body.appendChild(box);
    }

    // Site search: the period's searches and those that found nothing, then
    // the terms, each with its searches at the end, or "Found nothing" in the
    // warning tone for a term that found nothing.
    pgDash.renderers.sitesearch = function (body, data) {
        var el = pgDash.el;
        var rows = data.rows || [];

        body.appendChild(pgDash.tiles(data.tiles));

        if (rows.length) {
            body.appendChild(el("h3", "pg-dash-rows-title", data.rows_title));
            var list = el("ul", "pg-dash-items pg-dash-found-list");
            rows.forEach(function (row) {
                var item = el("li", "pg-dash-item");
                var main = el("span", "pg-dash-item-main");
                var text = el("span", "pg-dash-item-text", row.text);
                text.title = row.text;
                main.appendChild(text);
                item.appendChild(main);
                if (row.nothing) {
                    var tag = el("span", "pg-dash-found-tag", data.nothing);
                    tag.title = row.label;
                    item.appendChild(tag);
                } else {
                    var value = el("span", "pg-dash-item-value", row.value);
                    value.title = row.label;
                    item.appendChild(value);
                }
                list.appendChild(item);
            });
            body.appendChild(list);
        } else {
            body.appendChild(el("p", "pg-dash-item-none", data.none));
        }

        foot(body, "", data.url, data.link);
    };

    // Content moves: the records that rose, then those that fell, each with
    // its kind under its name, its views and its change at the end.
    pgDash.renderers.moves = function (body, data) {
        var el = pgDash.el;
        var groups = data.groups || [];
        var box = body.closest(".pg-dash-card");
        var span = box ? box.querySelector(".pg-dash-card-chip") : null;

        if (span) {
            span.textContent = data.span;
            span.hidden = false;
        }

        groups.forEach(function (group) {
            body.appendChild(el("h3", "pg-dash-rows-title", group.title));
            var list = el("ul", "pg-dash-items pg-dash-moves-list");
            group.rows.forEach(function (row) {
                var item = el("li", "pg-dash-item");
                var main = el("span", "pg-dash-item-main");
                var text = el("span", "pg-dash-item-text", row.text);
                text.title = row.text;
                main.appendChild(text);
                main.appendChild(el("span", "pg-dash-item-note", row.note));
                item.appendChild(main);

                var value = el("span", "pg-dash-item-value", row.value);
                value.title = row.label;
                item.appendChild(value);

                var change = el("span", "pg-dash-moves-change");
                change.setAttribute("data-move", row.move);
                if (row.move === "new") {
                    change.appendChild(el("span", "pg-dash-moves-new", row.change));
                } else {
                    var arrow = el("i", "bi bi-arrow-" + (row.move === "rising" ? "up" : "down") + "-short");
                    arrow.setAttribute("aria-hidden", "true");
                    change.appendChild(arrow);
                    var figure = el("span", "", row.change);
                    figure.setAttribute("aria-hidden", "true");
                    change.appendChild(figure);
                    change.appendChild(el("span", "visually-hidden", row.spoken));
                }
                item.appendChild(change);
                list.appendChild(item);
            });
            body.appendChild(list);
        });

        if (!groups.length) {
            body.appendChild(el("p", "pg-dash-item-none", data.none));
        }

        foot(body, "", data.url, data.link);
    };

    // Not found (404): how many addresses visitors asked for in the last 7
    // days, then the ones asked for most, each with its running total and
    // Redirect while nothing answers it, else what answers it now.
    pgDash.renderers.notfound = function (body, data) {
        var el = pgDash.el;
        var rows = data.rows || [];
        var head = el("div", "pg-dash-shop-head");

        head.appendChild(el("p", "pg-dash-shop-figure", data.figure));
        head.appendChild(el("p", "pg-dash-shop-sub", data.sub));
        body.appendChild(head);

        if (rows.length) {
            var list = el("ul", "pg-dash-items pg-dash-found-list");
            rows.forEach(function (row) {
                var item = el("li", "pg-dash-item");
                var main = el("span", "pg-dash-item-main");
                var text = el("span", "pg-dash-item-text pg-dash-found-path", row.text);
                text.title = row.text;
                main.appendChild(text);
                main.appendChild(el("span", "pg-dash-item-note", row.note));
                item.appendChild(main);
                if (row.redirect) {
                    var go = el("a", "pg-dash-item-action pg-dash-found-redirect", data.redirect);
                    go.href = row.redirect;
                    go.setAttribute("aria-label", data.redirect + ": " + row.text);
                    item.appendChild(go);
                } else if (row.state) {
                    item.appendChild(el("span", "pg-dash-item-value", row.state));
                }
                list.appendChild(item);
            });
            body.appendChild(list);
        } else {
            body.appendChild(el("p", "pg-dash-item-none", data.none));
        }

        foot(body, data.note, data.url, data.link);
    };

    // Site chat: how many visitors wait for an answer, then the open chats,
    // the waiting ones first with how long they have waited, the answered
    // ones after them; the open count in the foot. On the timed refresh
    // list, so the waits move on their own.
    pgDash.renderers.chats = function (body, data) {
        var el = pgDash.el;
        var rows = data.rows || [];
        var head = el("div", "pg-dash-shop-head");

        head.appendChild(el("p", "pg-dash-shop-figure", data.figure));
        head.appendChild(el("p", "pg-dash-shop-sub", data.sub));
        body.appendChild(head);

        if (rows.length) {
            var box = pgDash.tagList(rows, {
                name: function (row) { return row.text; },
                meta: function (row) { return row.meta; },
                value: function () { return ""; },
                note: function (row) { return row.note; }
            });
            box.classList.add("pg-dash-chats");
            Array.prototype.forEach.call(box.querySelectorAll(".pg-dash-shop-name"), function (name, i) {
                name.title = rows[i].text;
            });
            body.appendChild(box);
        } else {
            body.appendChild(el("p", "pg-dash-item-none", data.none));
        }

        foot(body, data.note, data.url, data.link);
    };
})();
