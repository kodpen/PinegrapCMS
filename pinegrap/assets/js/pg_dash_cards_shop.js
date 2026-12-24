/**
 * Pinegrap - Enterprise Website Platform
 *
 * The new dashboard's shop cards (assets/js/pg_dash.js draws the frames):
 * Ecommerce summary, Sales map, Operations Desk, Orders, Offers, Exchange
 * rates, Packing, Customers and Marketplaces. The data is what includes/dashboard/v2/cards/<id>.php
 * returns; every text in it comes from the server.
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

    var SVG = "http://www.w3.org/2000/svg";

    function more(body, url, config) {
        if (!url) {
            return;
        }
        var link = pgDash.el("a", "pg-dash-card-more", config.strings.all);
        link.href = url;
        body.appendChild(link);
    }

    // The big figure with its line at the far end, the change beside it.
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
        if (data.basis) {
            box.appendChild(el("p", "pg-dash-shop-sub", data.basis));
        }
        return box;
    }

    // A list of linked rows: main text, a line under it, and an end figure
    // with an optional toned note.
    function list(rows, parts) {
        var el = pgDash.el;
        var box = el("ul", "pg-dash-shop-list");
        rows.forEach(function (row) {
            var item = el("li", "pg-dash-shop-item");
            var link = el(row.url ? "a" : "div", "pg-dash-shop-link");
            if (row.url) {
                link.href = row.url;
            }
            var main = el("span", "pg-dash-shop-main");
            main.appendChild(el("span", "pg-dash-shop-name", parts.name(row)));
            var meta = parts.meta(row);
            if (meta) {
                main.appendChild(el("span", "pg-dash-shop-meta", meta));
            }
            link.appendChild(main);
            var end = el("span", "pg-dash-shop-end");
            var value = parts.value(row);
            if (value) {
                end.appendChild(el("span", "pg-dash-shop-value", value));
            }
            var note = parts.note(row);
            if (note) {
                var tag = el("span", "pg-dash-shop-tag", note);
                if (row.tone) {
                    tag.setAttribute("data-tone", row.tone);
                }
                end.appendChild(tag);
            }
            if (parts.extra) {
                parts.extra(row, end);
            }
            link.appendChild(end);
            item.appendChild(link);
            box.appendChild(item);
        });
        return box;
    }

    // Shared with the other card files (Bookings, Site chat): a row with a
    // toned tag at its end.
    pgDash.tagList = list;

    pgDash.renderers.shop = function (body, data, card, config) {
        var el = pgDash.el;
        body.appendChild(headline(data));

        var chart = el("figure", "pg-dash-chart pg-dash-shop-days");
        var bars = pgDash.bars(data.bars, data.bars_label, data.tips);
        if (bars.lastChild) {
            bars.lastChild.setAttribute("class", "is-today");
        }
        chart.appendChild(bars);
        // The day names under the bars; the bars' label names them too.
        if ((data.days || []).length) {
            var names = el("ol", "pg-dash-shop-daynames");
            names.setAttribute("aria-hidden", "true");
            data.days.forEach(function (name) {
                names.appendChild(el("li", "", name));
            });
            chart.appendChild(names);
        }
        body.appendChild(chart);

        // Best sellers: the name over the pieces, the money at the end.
        if ((data.rows || []).length) {
            body.appendChild(el("h3", "pg-dash-rows-title", data.rows_title));
            body.appendChild(list(data.rows, {
                name: function (row) { return row.text; },
                meta: function (row) { return row.qty || ""; },
                value: function (row) { return row.money || row.note; },
                note: function () { return ""; }
            }));
        }

        // The Stock part: the stock now, whatever the period; the out of
        // stock tile is rose above zero, its value too.
        if (data.stock) {
            body.appendChild(el("h3", "pg-dash-rows-title", data.stock.title));
            data.stock.tiles.forEach(function (tile) {
                tile.tone_value = true;
            });
            var stock = pgDash.tiles(data.stock.tiles);
            stock.classList.add("pg-dash-shop-stock");
            body.appendChild(stock);
        }
        more(body, data.url, config);
    };

    // The map file is fetched once a page and its outlines copied into a
    // fresh SVG: only path ids and shapes are taken from the file.
    var mapFiles = {};

    function mapShapes(url) {
        if (!mapFiles[url]) {
            mapFiles[url] = fetch(url, {credentials: "same-origin"}).then(function (answer) {
                if (!answer.ok) {
                    throw new Error("map");
                }
                return answer.text();
            }).then(function (text) {
                var doc = new DOMParser().parseFromString(text, "image/svg+xml");
                var source = doc.documentElement;
                var shapes = [];
                Array.prototype.forEach.call(doc.querySelectorAll("path[id]"), function (path) {
                    shapes.push({id: path.getAttribute("id"), d: path.getAttribute("d")});
                });
                return {viewBox: source.getAttribute("viewBox") || "0 0 100 100", shapes: shapes};
            });
        }
        return mapFiles[url];
    }

    // The Visitor map card (pg_dash_cards_visitors.js) draws the same files.
    pgDash.mapShapes = mapShapes;

    pgDash.renderers.salesmap = function (body, data, card, config) {
        var el = pgDash.el;
        body.appendChild(headline(data));

        if (data.map_url) {
            var figure = el("figure", "pg-dash-chart pg-dash-map");
            body.appendChild(figure);
            mapShapes(data.map_url).then(function (map) {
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

                // Every region (on the world map, every country that sold)
                // names itself in the figure box under the pointer and the
                // keyboard (the map is one tab stop, the arrows step through
                // the places, Enter opens one); a place that sold is a link
                // to its orders, out of the tab order, since its row below
                // is the same link. A country the world file has no outline
                // for keeps its row only.
                var places = (data.places || []).filter(function (place) {
                    return paths[place.id];
                });
                places.forEach(function (place) {
                    if (place.url) {
                        var link = document.createElementNS(SVG, "a");
                        link.setAttribute("href", place.url);
                        link.setAttribute("tabindex", "-1");
                        // For the pointer: the map itself names each place
                        // as the arrows step through them, and opens it.
                        link.setAttribute("aria-hidden", "true");
                        svg.insertBefore(link, paths[place.id]);
                        link.appendChild(paths[place.id]);
                    }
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
                    },
                    open: function (i) {
                        if (places[i].url) {
                            window.location.href = places[i].url;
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
            }).catch(function () {
                figure.remove();
            });
        }

        body.appendChild(pgDash.rows(data.rows_title, data.rows));
        more(body, data.url, config);
    };

    // Orders: the number and the customer, the state and its age under
    // them in the state's tone, the amount at the end.
    pgDash.renderers.orders = function (body, data, card, config) {
        var box = list(data.rows || [], {
            name: function (row) { return "#" + row.number + " · " + row.text; },
            meta: function (row) { return row.note ? row.note + " · " + row.when : row.when; },
            value: function (row) { return row.amount; },
            note: function () { return ""; }
        });
        box.classList.add("pg-dash-orders");
        Array.prototype.forEach.call(box.querySelectorAll(".pg-dash-shop-meta"), function (meta, i) {
            if (data.rows[i].tone) {
                meta.setAttribute("data-tone", data.rows[i].tone);
            }
        });
        body.appendChild(box);
        more(body, data.url, config);
    };

    // Recovered carts: the revenue brought back as the big figure, then a
    // row per channel with its reach under the name and what it recovered
    // at the end.
    pgDash.renderers.recovery = function (body, data, card, config) {
        body.appendChild(headline(data));
        if ((data.rows || []).length) {
            body.appendChild(list(data.rows, {
                name: function (row) { return row.text; },
                meta: function (row) { return row.meta; },
                value: function (row) { return row.money; },
                note: function (row) { return row.note; }
            }));
        }
        more(body, data.url, config);
    };

    // Coupons: the figure the offer takes off in a dashed box, the code over
    // its note and the days left, the whole coupon a link to the offer.
    pgDash.renderers.offers = function (body, data, card, config) {
        var el = pgDash.el;
        var box = el("ul", "pg-dash-coupons");
        (data.rows || []).forEach(function (row) {
            var item = el("li");
            var link = el("a", "pg-dash-coupon");
            link.href = row.url;
            if (row.off) {
                link.appendChild(el("span", "pg-dash-coupon-off", row.off));
            }
            var main = el("span", "pg-dash-coupon-main");
            main.appendChild(el("span", "pg-dash-coupon-code", row.code));
            var meta = el("span", "pg-dash-coupon-meta");
            if (row.note) {
                meta.appendChild(el("span", "", row.note));
            }
            if (row.days) {
                var days = el("span", "pg-dash-coupon-days", row.days);
                if (row.tone) {
                    days.setAttribute("data-tone", row.tone);
                }
                meta.appendChild(days);
            }
            main.appendChild(meta);
            link.appendChild(main);
            item.appendChild(link);
            box.appendChild(item);
        });
        body.appendChild(box);
        more(body, data.url, config);
    };

    // Three lanes side by side: a label, the count, up to three rows and a
    // link to the rest. A late row says how long it waited beside its tone.
    pgDash.renderers.ops = function (body, data) {
        var el = pgDash.el;
        var box = el("div", "pg-dash-ops");
        (data.lanes || []).forEach(function (lane) {
            var item = el("section", "pg-dash-ops-lane");
            item.setAttribute("data-lane", lane.id);
            var head = el("header", "pg-dash-ops-head");
            head.appendChild(el("h3", "pg-dash-ops-label", lane.label));
            var count = el("span", "pg-dash-ops-count", lane.count_text);
            if (lane.tone) {
                count.setAttribute("data-tone", lane.tone);
            }
            head.appendChild(count);
            item.appendChild(head);
            if (lane.sub) {
                item.appendChild(el("p", "pg-dash-ops-sub", lane.sub));
            }
            if (lane.empty) {
                item.appendChild(el("p", "pg-dash-ops-empty", lane.empty));
            } else {
                item.appendChild(list(lane.rows, {
                    name: function (row) { return row.text; },
                    meta: function () { return ""; },
                    value: function () { return ""; },
                    note: function (row) { return row.note; }
                }));
            }
            if (lane.more && lane.url) {
                var more = el("a", "pg-dash-card-more", lane.more);
                more.href = lane.url;
                item.appendChild(more);
            }
            // What waits from before the lane's window, in no count.
            if (lane.older) {
                var older = el("a", "pg-dash-older", lane.older.text);
                older.href = lane.older.url;
                item.appendChild(older);
            }
            box.appendChild(item);
        });
        body.appendChild(box);
    };

    // A small line of the seven days; the change is written beside it.
    function spark(points, label) {
        var svg = document.createElementNS(SVG, "svg");
        svg.setAttribute("viewBox", "0 0 70 20");
        svg.setAttribute("preserveAspectRatio", "none");
        svg.setAttribute("class", "pg-dash-spark");
        svg.setAttribute("aria-hidden", "true");
        if (!points || points.length < 2) {
            return svg;
        }
        var min = Math.min.apply(null, points);
        var max = Math.max.apply(null, points);
        var span = (max - min) || 1;
        var d = points.map(function (value, i) {
            var x = (i * 70) / (points.length - 1);
            var y = 18 - ((value - min) / span) * 16;
            return (i ? "L" : "M") + x.toFixed(1) + " " + y.toFixed(1);
        }).join(" ");
        var path = document.createElementNS(SVG, "path");
        path.setAttribute("d", d);
        path.setAttribute("vector-effect", "non-scaling-stroke");
        svg.appendChild(path);
        svg.setAttribute("data-label", label);
        return svg;
    }

    // Packing: the four figures, then a row a packer for this week with
    // packs and units an hour under the name and the refused scans at the
    // end.
    pgDash.renderers.packing = function (body, data, card, config) {
        var el = pgDash.el;
        body.appendChild(pgDash.tiles(data.tiles));
        body.appendChild(el("h3", "pg-dash-rows-title", data.rows_title));
        if ((data.rows || []).length) {
            body.appendChild(list(data.rows, {
                name: function (row) { return row.text; },
                meta: function (row) { return row.meta; },
                value: function () { return ""; },
                note: function (row) { return row.note; }
            }));
        } else {
            body.appendChild(el("p", "pg-dash-shop-note", data.none));
        }
        more(body, data.url, config);
    };

    // A currency on one line: the code, its name, the week's line in the
    // change's tone, the rate over the change.
    pgDash.renderers.fx = function (body, data, card, config) {
        var el = pgDash.el;
        body.appendChild(el("p", "pg-dash-shop-note", data.note));
        var box = el("ul", "pg-dash-fx");
        (data.rows || []).forEach(function (row) {
            var item = el("li", "pg-dash-fx-row");
            var code = el(row.url ? "a" : "span", "pg-dash-fx-code", row.code);
            if (row.url) {
                code.href = row.url;
            }
            item.appendChild(code);
            item.appendChild(el("span", "pg-dash-fx-name", row.name));
            var line = spark(row.points, data.line_label);
            if (row.tone) {
                line.setAttribute("data-tone", row.tone);
            }
            item.appendChild(line);
            var end = el("span", "pg-dash-fx-end");
            end.appendChild(el("span", "pg-dash-fx-rate", row.rate));
            if (row.change) {
                var change = el("span", "pg-dash-fx-change", row.change);
                if (row.tone) {
                    change.setAttribute("data-tone", row.tone);
                }
                end.appendChild(change);
            }
            item.appendChild(end);
            box.appendChild(item);
        });
        body.appendChild(box);
        more(body, data.url, config);
    };

    // A foot: a quiet note at the start, the screen's link at the end.
    function foot(body, note, title, url, link) {
        var el = pgDash.el;
        var box = el("div", "pg-dash-found-foot");
        var text = el("span", "pg-dash-found-foot-note", note || "");
        if (title) {
            text.title = title;
        }
        box.appendChild(text);
        if (url && link) {
            var open = el("a", "pg-dash-card-more", link);
            open.href = url;
            box.appendChild(open);
        }
        body.appendChild(box);
    }

    // Customers: the Customers Report's 12-month tiles, then a pair of bars
    // a month, first orders and returning orders, with their key. Before
    // the first rebuild only the line saying when the figures come.
    pgDash.renderers.customers = function (body, data) {
        var el = pgDash.el;

        if (data.waiting) {
            body.appendChild(el("p", "pg-dash-item-none", data.waiting));
            foot(body, "", "", data.url, data.link);
            return;
        }

        var tiles = pgDash.tiles(data.tiles);
        tiles.classList.add("pg-dash-cust-figs");
        body.appendChild(tiles);

        var months = data.months || [];
        if (months.length) {
            var width = 300;
            var height = 60;
            var step = width / months.length;
            var bar = step * 0.34;
            var max = 1;
            months.forEach(function (month) {
                max = Math.max(max, month.first || 0, month.returning || 0);
            });
            var svg = document.createElementNS(SVG, "svg");
            svg.setAttribute("viewBox", "0 0 " + width + " " + height);
            svg.setAttribute("preserveAspectRatio", "none");
            svg.setAttribute("role", "img");
            svg.setAttribute("class", "pg-dash-bars pg-dash-cust-bars");
            var title = document.createElementNS(SVG, "title");
            title.textContent = data.chart_label + ": " + (data.tips || []).join("; ");
            svg.appendChild(title);
            months.forEach(function (month, i) {
                var group = document.createElementNS(SVG, "g");
                [[month.first, "is-first"], [month.returning, "is-back"]].forEach(function (pair, n) {
                    var h = Math.max(1, ((pair[0] || 0) / max) * height);
                    var rect = document.createElementNS(SVG, "rect");
                    rect.setAttribute("x", (i * step + step * 0.13 + n * (bar + step * 0.06)).toFixed(1));
                    rect.setAttribute("y", (height - h).toFixed(1));
                    rect.setAttribute("width", bar.toFixed(1));
                    rect.setAttribute("height", h.toFixed(1));
                    rect.setAttribute("rx", "1.5");
                    rect.setAttribute("class", pair[1]);
                    group.appendChild(rect);
                });
                svg.appendChild(group);
            });
            if ((data.tips || []).length) {
                pgDash.chartTips(svg, data.tips, {
                    mark: function (i) {
                        Array.prototype.forEach.call(svg.querySelectorAll("g"), function (group, n) {
                            if (n === i) {
                                group.setAttribute("data-active", "1");
                            } else {
                                group.removeAttribute("data-active");
                            }
                        });
                    }
                });
            }
            var chart = el("div", "pg-dash-chart pg-dash-cust-chart");
            chart.appendChild(svg);
            var keys = el("ul", "pg-dash-stack-keys pg-dash-cust-keys");
            [[data.first_label, "first"], [data.back_label, "back"]].forEach(function (pair) {
                var key = el("li", "pg-dash-stack-key pg-dash-cust-key", pair[0]);
                key.setAttribute("data-series", pair[1]);
                keys.appendChild(key);
            });
            chart.appendChild(keys);
            body.appendChild(chart);
        }

        foot(body, data.note, data.as_of, data.url, data.link);
    };

    // Marketplaces: the queue's waiting and failed as tiles, a row an
    // account with its state as a toned tag, the last run in the foot.
    pgDash.renderers.markets = function (body, data) {
        body.appendChild(pgDash.tiles(data.tiles));
        var rows = data.rows || [];
        if (rows.length) {
            var box = list(rows, {
                name: function (row) { return row.text; },
                meta: function (row) { return row.meta; },
                value: function () { return ""; },
                note: function (row) { return row.note; }
            });
            box.classList.add("pg-dash-markets");
            Array.prototype.forEach.call(box.querySelectorAll(".pg-dash-shop-link"), function (link, i) {
                if (rows[i].title) {
                    link.title = rows[i].title;
                }
            });
            body.appendChild(box);
        }
        foot(body, data.note, "", data.url, data.link);
    };
})();
