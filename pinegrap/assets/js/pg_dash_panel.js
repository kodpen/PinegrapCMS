/**
 * Pinegrap - Enterprise Website Platform
 *
 * The new dashboard's side panel (includes/dashboard/v2/page.php): in edit
 * mode it stands beside the greeting, status and card grid (below them on a
 * narrow screen) with three sections:
 *
 *   Add card     search, category pills, and every card the person may see
 *                with a small sketch, NEW and RECOMMENDED tags, its line and
 *                Add or "On the dashboard · Remove";
 *   Top section  switches for the greeting's parts and System Status;
 *   Look         card style, backdrop, density, lights and shadows, shown
 *                at once and saved with the layout;
 *   Share        (administrators and designers) the layout and look on
 *                screen as a role's default, locked or not, sent at once
 *                to api.php's dashboard_role_default, or a role's default
 *                removed through dashboard_role_default_remove.
 *
 * It also draws the Add card tile that ends the grid, which opens edit mode
 * on the gallery. pg_dash_edit.js owns the state and calls the hooks on
 * pgDash.panel (opened, closed, cancel, saved, changed). Every text comes
 * from the page's config.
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
    var aside = null;
    var work = null;
    var list = null;
    var category = "all";
    var query = "";
    // The cards drawn under "On the dashboard", id => true (drawList()).
    var sections = {};
    // The look shown and the look saved; they differ while a pick is unsaved.
    var look = null;
    var savedLook = null;
    var looked = false;

    function fmt(text, one) {
        return String(text || "").replace("{var:1}", one);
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

    // Case, Turkish dotted and dotless i and marks folded, so "isik" finds
    // "Işık" and "HARITA" finds "Harita".
    function fold(text) {
        var s = (typeof window.pgFoldTR === "function") ? window.pgFoldTR(text) : String(text).toLowerCase();
        return s.normalize ? s.normalize("NFD").replace(/[̀-ͯ]/g, "") : s;
    }

    // ── Sketches ───────────────────────────────────────────────────────────

    // The world as a 28 by 13 grid of dots, 4 units apart from (2, 4) on the
    // sketch's 112 by 56 field; "#" is land.
    var WORLD = [
        "......###.##.........##.....",
        ".########.#.#.##############",
        "....######...############.#.",
        "....######...###########.#..",
        "....####.....############...",
        ".....###.....##########.....",
        "......##....######.#####....",
        "........##...#####..####....",
        ".......#####..###....#####..",
        "........###...####.....###..",
        "........##.....###....####..",
        "........##.....#.......###.#",
        "........#................#.#"
    ];

    // The world's land dots as round-capped zero-length strokes. Each region
    // [first column, first row, last column, last row, tone] lights the land
    // dots inside it in the accent, at the tone's strength.
    function world(regions) {
        var rest = "";
        var lit = regions.map(function () {
            return "";
        });

        WORLD.forEach(function (row, r) {
            for (var c = 0; c < row.length; c++) {
                if (row.charAt(c) !== "#") {
                    continue;
                }
                var dot = "M" + (2 + 4 * c) + " " + (4 + 4 * r) + "h0";
                var at = -1;
                regions.forEach(function (g, i) {
                    if ((c >= g[0]) && (c <= g[2]) && (r >= g[1]) && (r <= g[3])) {
                        at = i;
                    }
                });
                if (at < 0) {
                    rest += dot;
                } else {
                    lit[at] += dot;
                }
            }
        });

        return regions.reduce(function (out, g, i) {
            return out + '<path class="wa' + g[4] + '" d="' + lit[i] + '"/>';
        }, '<path class="wd" d="' + rest + '"/>');
    }

    // One set of shapes in place of a picture of each card, drawn on a 112
    // by 56 field in five tones the stylesheet colours: g, m and k (ground,
    // middle, ink: the muted text colour at three strengths), a (the
    // accent; o1-o3 make it fainter for the rest of a series) and lv (live,
    // for "now" alone); fd is the field, for cut-outs. Kinds are
    // pg_dashboard_v2_sketches(); the markup is the script's own.
    var sketches = {
        line: '<path class="gs" d="M6 50.5h100"/>' +
            '<path class="af" d="M6 42 20 34 34 38 48 24 62 28 76 14 90 20 106 8V50H6z"/>' +
            '<path class="as" d="M6 42 20 34 34 38 48 24 62 28 76 14 90 20 106 8"/>' +
            '<circle class="a" cx="106" cy="8" r="3"/>',
        bars: '<path class="gs" d="M4 50.75h104"/>' +
            '<rect class="a o2" x="6" y="36" width="8" height="14" rx="2"/>' +
            '<rect class="a o2" x="19" y="28" width="8" height="22" rx="2"/>' +
            '<rect class="a o2" x="32" y="32" width="8" height="18" rx="2"/>' +
            '<rect class="a o2" x="45" y="20" width="8" height="30" rx="2"/>' +
            '<rect class="a o2" x="58" y="26" width="8" height="24" rx="2"/>' +
            '<rect class="a o2" x="71" y="14" width="8" height="36" rx="2"/>' +
            '<rect class="a o2" x="84" y="22" width="8" height="28" rx="2"/>' +
            '<rect class="a" x="97" y="10" width="8" height="40" rx="2"/>',
        funnel: '<rect class="a" x="6.0" y="5" width="100" height="9" rx="3"/>' +
            '<rect class="a o1" x="18.0" y="17" width="76" height="9" rx="3"/>' +
            '<rect class="a o2" x="30.0" y="29" width="52" height="9" rx="3"/>' +
            '<rect class="a o3" x="41.0" y="41" width="30" height="9" rx="3"/>',
        rows: '<circle class="a" cx="9" cy="13" r="3"/>' +
            '<rect class="m" x="18" y="11" width="62" height="4" rx="2"/>' +
            '<rect class="a" x="92" y="9" width="14" height="8" rx="4"/>' +
            '<circle class="k" cx="9" cy="28" r="3"/>' +
            '<rect class="m" x="18" y="26" width="70" height="4" rx="2"/>' +
            '<rect class="g" x="92" y="24" width="14" height="8" rx="4"/>' +
            '<circle class="k" cx="9" cy="43" r="3"/>' +
            '<rect class="m" x="18" y="41" width="48" height="4" rx="2"/>' +
            '<rect class="g" x="92" y="39" width="14" height="8" rx="4"/>',
        check: '<rect class="a" x="6" y="8" width="10" height="10" rx="3"/>' +
            '<path class="ts" d="M8.6 13l1.9 1.9 3.3-3.8"/>' +
            '<rect class="g" x="22" y="11" width="70" height="4" rx="2"/>' +
            '<rect class="a" x="6" y="23" width="10" height="10" rx="3"/>' +
            '<path class="ts" d="M8.6 28l1.9 1.9 3.3-3.8"/>' +
            '<rect class="g" x="22" y="26" width="56" height="4" rx="2"/>' +
            '<rect class="ms" x="6.75" y="38.75" width="8.5" height="8.5" rx="2.5"/>' +
            '<rect class="m" x="22" y="41" width="64" height="4" rx="2"/>',
        timeline: '<path class="gs" d="M10 9v38"/>' +
            '<circle class="a" cx="10" cy="11" r="3.5"/>' +
            '<rect class="m" x="20" y="9" width="58" height="4" rx="2"/>' +
            '<rect class="g" x="96" y="9.5" width="10" height="3" rx="2"/>' +
            '<circle class="k" cx="10" cy="28" r="3.5"/>' +
            '<rect class="m" x="20" y="26" width="70" height="4" rx="2"/>' +
            '<rect class="g" x="96" y="26.5" width="10" height="3" rx="2"/>' +
            '<circle class="k" cx="10" cy="45" r="3.5"/>' +
            '<rect class="m" x="20" y="43" width="44" height="4" rx="2"/>' +
            '<rect class="g" x="96" y="43.5" width="10" height="3" rx="2"/>',
        rings: '<circle class="gs5" cx="22" cy="28" r="12"/>' +
            '<circle class="as5" cx="22" cy="28" r="12" stroke-dasharray="58.8 75.4" transform="rotate(-90 22 28)"/>' +
            '<circle class="gs5" cx="56" cy="28" r="12"/>' +
            '<circle class="as5" cx="56" cy="28" r="12" stroke-dasharray="37.7 75.4" transform="rotate(-90 56 28)"/>' +
            '<circle class="gs5" cx="90" cy="28" r="12"/>' +
            '<circle class="as5" cx="90" cy="28" r="12" stroke-dasharray="21.1 75.4" transform="rotate(-90 90 28)"/>',
        avatars: '<circle class="fd" cx="82" cy="19" r="10.5"/>' +
            '<circle class="g" cx="82" cy="19" r="9"/>' +
            '<circle class="fd" cx="66" cy="19" r="10.5"/>' +
            '<circle class="m" cx="66" cy="19" r="9"/>' +
            '<circle class="fd" cx="50" cy="19" r="10.5"/>' +
            '<circle class="m" cx="50" cy="19" r="9"/>' +
            '<circle class="fd" cx="34" cy="19" r="10.5"/>' +
            '<circle class="m" cx="34" cy="19" r="9"/>' +
            '<circle class="fd" cx="18" cy="19" r="10.5"/>' +
            '<circle class="a" cx="18" cy="19" r="9"/>' +
            '<circle class="fd" cx="25" cy="26" r="4.2"/>' +
            '<circle class="lv" cx="25" cy="26" r="3"/>' +
            '<circle class="fd" cx="41" cy="26" r="4.2"/>' +
            '<circle class="lv" cx="41" cy="26" r="3"/>' +
            '<rect class="m" x="9" y="37" width="56" height="4" rx="2"/>' +
            '<rect class="g" x="9" y="45" width="38" height="4" rx="2"/>',
        chat: '<rect class="g" x="6" y="5" width="58" height="13" rx="6.5"/>' +
            '<rect class="a" x="50" y="21.5" width="56" height="13" rx="6.5"/>' +
            '<rect class="g" x="6" y="38" width="40" height="13" rx="6.5"/>',
        note: '<path class="g" d="M39 6h27l10 10v31a3 3 0 0 1-3 3H39a3 3 0 0 1-3-3V9a3 3 0 0 1 3-3z"/>' +
            '<path class="a" d="M66 6l10 10h-7a3 3 0 0 1-3-3z"/>' +
            '<rect class="m" x="42" y="21" width="28" height="3.5" rx="2"/>' +
            '<rect class="m" x="42" y="29" width="28" height="3.5" rx="2"/>' +
            '<rect class="m" x="42" y="37" width="18" height="3.5" rx="2"/>',
        boxes: '<rect class="g" x="6" y="6" width="47" height="20" rx="4"/>' +
            '<rect class="a" x="12" y="12" width="8" height="8" rx="2.5"/>' +
            '<rect class="m" x="25" y="14" width="20" height="4" rx="2"/>' +
            '<rect class="g" x="59" y="6" width="47" height="20" rx="4"/>' +
            '<rect class="k" x="65" y="12" width="8" height="8" rx="2.5"/>' +
            '<rect class="m" x="78" y="14" width="20" height="4" rx="2"/>' +
            '<rect class="g" x="6" y="30" width="47" height="20" rx="4"/>' +
            '<rect class="k" x="12" y="36" width="8" height="8" rx="2.5"/>' +
            '<rect class="m" x="25" y="38" width="20" height="4" rx="2"/>' +
            '<rect class="g" x="59" y="30" width="47" height="20" rx="4"/>' +
            '<rect class="k" x="65" y="36" width="8" height="8" rx="2.5"/>' +
            '<rect class="m" x="78" y="38" width="20" height="4" rx="2"/>',
        tiles: '<rect class="g" x="6" y="6" width="30" height="24" rx="4"/>' +
            '<rect class="a" x="11" y="12" width="14" height="5" rx="2"/>' +
            '<rect class="m" x="11" y="21" width="18" height="3" rx="2"/>' +
            '<rect class="g" x="41" y="6" width="30" height="24" rx="4"/>' +
            '<rect class="k" x="46" y="12" width="14" height="5" rx="2"/>' +
            '<rect class="m" x="46" y="21" width="18" height="3" rx="2"/>' +
            '<rect class="g" x="76" y="6" width="30" height="24" rx="4"/>' +
            '<rect class="k" x="81" y="12" width="14" height="5" rx="2"/>' +
            '<rect class="m" x="81" y="21" width="18" height="3" rx="2"/>' +
            '<path class="as" d="M6 46 22 42 38 44 54 38 70 41 86 36 106 38"/>',
        cells: '<rect class="g" x="5" y="5" width="12" height="9" rx="2.5"/>' +
            '<rect class="g" x="20" y="5" width="12" height="9" rx="2.5"/>' +
            '<rect class="g" x="35" y="5" width="12" height="9" rx="2.5"/>' +
            '<rect class="g" x="50" y="5" width="12" height="9" rx="2.5"/>' +
            '<rect class="g" x="65" y="5" width="12" height="9" rx="2.5"/>' +
            '<rect class="g" x="80" y="5" width="12" height="9" rx="2.5"/>' +
            '<rect class="g" x="95" y="5" width="12" height="9" rx="2.5"/>' +
            '<rect class="g" x="5" y="17" width="12" height="9" rx="2.5"/>' +
            '<rect class="g" x="20" y="17" width="12" height="9" rx="2.5"/>' +
            '<rect class="g" x="35" y="17" width="12" height="9" rx="2.5"/>' +
            '<rect class="a" x="50" y="17" width="12" height="9" rx="2.5"/>' +
            '<rect class="g" x="65" y="17" width="12" height="9" rx="2.5"/>' +
            '<rect class="g" x="80" y="17" width="12" height="9" rx="2.5"/>' +
            '<rect class="g" x="95" y="17" width="12" height="9" rx="2.5"/>' +
            '<rect class="g" x="5" y="29" width="12" height="9" rx="2.5"/>' +
            '<rect class="g" x="20" y="29" width="12" height="9" rx="2.5"/>' +
            '<rect class="g" x="35" y="29" width="12" height="9" rx="2.5"/>' +
            '<rect class="g" x="50" y="29" width="12" height="9" rx="2.5"/>' +
            '<rect class="g" x="65" y="29" width="12" height="9" rx="2.5"/>' +
            '<rect class="g" x="80" y="29" width="12" height="9" rx="2.5"/>' +
            '<rect class="g" x="95" y="29" width="12" height="9" rx="2.5"/>' +
            '<rect class="g" x="5" y="41" width="12" height="9" rx="2.5"/>' +
            '<rect class="g" x="20" y="41" width="12" height="9" rx="2.5"/>' +
            '<rect class="g" x="35" y="41" width="12" height="9" rx="2.5"/>' +
            '<rect class="g" x="50" y="41" width="12" height="9" rx="2.5"/>' +
            '<rect class="g" x="65" y="41" width="12" height="9" rx="2.5"/>' +
            '<rect class="g" x="80" y="41" width="12" height="9" rx="2.5"/>' +
            '<rect class="g" x="95" y="41" width="12" height="9" rx="2.5"/>' +
            '<circle class="k" cx="26" cy="9.5" r="1.8"/>' +
            '<circle class="k" cx="86" cy="33.5" r="1.8"/>' +
            '<circle class="k" cx="41" cy="45.5" r="1.8"/>',
        week: '<rect class="g" x="6" y="6" width="10" height="44" rx="3"/>' +
            '<rect class="m" x="7.5" y="10" width="7" height="10" rx="2"/>' +
            '<rect class="g" x="21" y="6" width="10" height="44" rx="3"/>' +
            '<rect class="m" x="22.5" y="22" width="7" height="14" rx="2"/>' +
            '<rect class="g" x="36" y="6" width="10" height="44" rx="3"/>' +
            '<rect class="as1" x="35.75" y="5.75" width="10.5" height="44.5" rx="3.2"/>' +
            '<rect class="a" x="37.5" y="9" width="7" height="9" rx="2"/>' +
            '<rect class="m" x="37.5" y="30" width="7" height="10" rx="2"/>' +
            '<rect class="g" x="51" y="6" width="10" height="44" rx="3"/>' +
            '<rect class="m" x="52.5" y="16" width="7" height="12" rx="2"/>' +
            '<rect class="g" x="66" y="6" width="10" height="44" rx="3"/>' +
            '<rect class="m" x="67.5" y="10" width="7" height="18" rx="2"/>' +
            '<rect class="g" x="81" y="6" width="10" height="44" rx="3"/>' +
            '<rect class="m" x="82.5" y="34" width="7" height="9" rx="2"/>' +
            '<rect class="g" x="96" y="6" width="10" height="44" rx="3"/>',
        map: world([]) +
            '<circle class="a o3" cx="62" cy="16" r="7"/>' +
            '<circle class="a" cx="62" cy="16" r="3.2"/>' +
            '<circle class="a o3" cx="26" cy="20" r="5"/>' +
            '<circle class="a" cx="26" cy="20" r="2.4"/>' +
            '<circle class="a o3" cx="90" cy="20" r="4"/>' +
            '<circle class="a" cx="90" cy="20" r="2"/>',
        regions: world([[13, 2, 16, 4, ""], [4, 2, 8, 4, " o1"], [21, 3, 23, 5, " o2"], [8, 8, 10, 10, " o2"]]),
        live: '<circle class="lv o3" cx="11" cy="11" r="7"/>' +
            '<circle class="lv" cx="11" cy="11" r="3.5"/>' +
            '<rect class="m" x="23" y="9" width="30" height="4" rx="2"/>' +
            '<rect class="a o2" x="6.0" y="42" width="5" height="8" rx="1.5"/>' +
            '<rect class="a o2" x="14.5" y="38" width="5" height="12" rx="1.5"/>' +
            '<rect class="a o2" x="23.0" y="44" width="5" height="6" rx="1.5"/>' +
            '<rect class="a o2" x="31.5" y="36" width="5" height="14" rx="1.5"/>' +
            '<rect class="a o2" x="40.0" y="40" width="5" height="10" rx="1.5"/>' +
            '<rect class="a o2" x="48.5" y="32" width="5" height="18" rx="1.5"/>' +
            '<rect class="a o2" x="57.0" y="41" width="5" height="9" rx="1.5"/>' +
            '<rect class="a o2" x="65.5" y="37" width="5" height="13" rx="1.5"/>' +
            '<rect class="a o2" x="74.0" y="30" width="5" height="20" rx="1.5"/>' +
            '<rect class="a o2" x="82.5" y="35" width="5" height="15" rx="1.5"/>' +
            '<rect class="a o2" x="91.0" y="28" width="5" height="22" rx="1.5"/>' +
            '<rect class="a" x="99.5" y="24" width="5" height="26" rx="1.5"/>',
        gauge: '<path class="gs7" d="M26 46a30 30 0 0 1 60 0"/>' +
            '<path class="as7" d="M26 46a30 30 0 0 1 46.08-25.33"/>' +
            '<rect class="k" x="46" y="35" width="20" height="7" rx="3.5"/>',
        flow: '<rect class="a" x="6" y="18" width="24" height="16" rx="4"/>' +
            '<rect class="g" x="9" y="40" width="18" height="3.5" rx="2"/>' +
            '<rect class="a o2" x="44" y="18" width="24" height="16" rx="4"/>' +
            '<rect class="g" x="47" y="40" width="18" height="3.5" rx="2"/>' +
            '<rect class="ms" x="82.75" y="18.75" width="22.5" height="14.5" rx="3.5"/>' +
            '<rect class="g" x="85" y="40" width="18" height="3.5" rx="2"/>' +
            '<path class="ts" d="M11.5 26l2.3 2.3 4-4.6"/>' +
            '<path class="ms" d="M32 26h9M38 22.8l3.2 3.2-3.2 3.2"/>' +
            '<path class="ms" d="M70 26h9M76 22.8l3.2 3.2-3.2 3.2"/>',
        lanes: '<rect class="k" x="6" y="6" width="16" height="3.5" rx="2"/>' +
            '<rect class="a" x="6" y="14" width="30" height="10" rx="3"/>' +
            '<rect class="g" x="6" y="27" width="30" height="10" rx="3"/>' +
            '<rect class="g" x="6" y="40" width="30" height="10" rx="3"/>' +
            '<rect class="k" x="41" y="6" width="16" height="3.5" rx="2"/>' +
            '<rect class="g" x="41" y="14" width="30" height="10" rx="3"/>' +
            '<rect class="g" x="41" y="27" width="30" height="10" rx="3"/>' +
            '<rect class="k" x="76" y="6" width="16" height="3.5" rx="2"/>' +
            '<rect class="g" x="76" y="14" width="30" height="10" rx="3"/>'
    };

    function sketch(kind) {
        var box = el("span", "pg-dash-sketch");
        var known = Object.prototype.hasOwnProperty.call(sketches, kind) ? kind : "rows";
        box.setAttribute("aria-hidden", "true");
        box.setAttribute("data-sketch", known);
        box.innerHTML = '<svg class="pg-dash-sk" viewBox="0 0 112 56" focusable="false">' + sketches[known] + "</svg>";
        return box;
    }

    // ── The gallery ────────────────────────────────────────────────────────

    function onBoard() {
        var ids = {};
        pgDash.layout().forEach(function (entry) {
            ids[entry.id] = true;
        });
        return ids;
    }

    function recommended() {
        var preset = config.edit.presets[pgDash.edit.state().preset];
        return (preset && preset.recommended) || [];
    }

    // The cards the category and the search let through, in the list's order.
    function matches() {
        var words = fold(query).split(/\s+/).filter(Boolean);
        var picks = recommended();

        return Object.keys(config.cards).filter(function (id) {
            var card = config.cards[id];
            if ((category === "recommended") && (picks.indexOf(id) === -1)) {
                return false;
            }
            if ((category !== "all") && (category !== "recommended") && (card.category !== category)) {
                return false;
            }
            var text = fold(card.title + " " + card.desc);
            return words.every(function (word) {
                return text.indexOf(word) !== -1;
            });
        });
    }

    // The cards to add first, the ones on the dashboard after them, each part
    // in the list's order. placed: id => true. Pure.
    function parts(ids, placed) {
        return {
            free: ids.filter(function (id) { return !placed[id]; }),
            placed: ids.filter(function (id) { return !!placed[id]; })
        };
    }

    // The Recommended pill stands only while the preset recommends a card
    // the person may see (a preset's list is cut to those); with it gone the
    // gallery shows All rather than an empty list.
    function syncRecommended(picks) {
        var part = list.parentNode;
        var pill = part && part.querySelector('[data-cat="recommended"]');
        if (!pill) {
            return;
        }
        pill.hidden = !picks.length;
        if (!picks.length && (category === "recommended")) {
            category = "all";
            part.querySelectorAll("[data-cat]").forEach(function (other) {
                other.setAttribute("aria-pressed", other.getAttribute("data-cat") === "all" ? "true" : "false");
            });
        }
    }

    // A card removed from the list makes the page shorter: scrolled to its
    // end, it would pull the panel away under the pointer. The cards' column
    // keeps its height until the list is sorted again or the panel closes.
    function holdHeight(on) {
        var main = work && work.querySelector(".pg-dash-work-main");
        if (main) {
            main.style.minHeight = on ? main.offsetHeight + "px" : "";
        }
    }

    // sorted: which cards stand under "On the dashboard", settled again when
    // the panel opens and when the search or the category changes. A card
    // added or removed meanwhile keeps its place and changes its button
    // alone, so nothing moves under the pointer.
    function drawList(sorted) {
        if (!list) {
            return;
        }

        var focused = document.activeElement && list.contains(document.activeElement)
            ? document.activeElement.getAttribute("data-gal")
            : null;
        var board = onBoard();
        var picks = recommended();
        var was = category;
        syncRecommended(picks);
        if (sorted || (category !== was)) {
            holdHeight(false);
            sections = board;
        }
        var ids = matches();
        var stand = parts(ids, sections);
        var scrolled = list.scrollTop;

        list.textContent = "";

        if (!ids.length) {
            list.appendChild(el("p", "pg-dash-gal-none", S.no_match));
        } else if (!stand.free.length) {
            list.appendChild(el("p", "pg-dash-gal-none", S.none_left));
        }

        stand.free.forEach(drawItem);

        if (stand.placed.length) {
            var label = el("h3", "pg-dash-settings-label pg-dash-gal-label", S.on_board_title);
            label.appendChild(el("span", "pg-dash-gal-count", String(stand.placed.filter(function (id) { return board[id]; }).length)));
            list.appendChild(label);
            stand.placed.forEach(drawItem);
        }

        function drawItem(id) {
            var card = config.cards[id];
            var on = !!board[id];
            var item = el("div", "pg-dash-gal-item");
            item.setAttribute("data-on", on ? "1" : "0");
            item.appendChild(sketch(card.sketch));

            var head = el("span", "pg-dash-gal-head");
            head.appendChild(el("strong", "pg-dash-gal-title", card.title));
            if (card["new"]) {
                head.appendChild(el("span", "pg-dash-tag pg-dash-tag-new", S.tag_new));
            }
            if (!on && (picks.indexOf(id) !== -1)) {
                head.appendChild(el("span", "pg-dash-tag pg-dash-tag-rec", S.recommended));
            }
            item.appendChild(head);
            item.appendChild(el("span", "pg-dash-gal-desc", card.desc));

            var act = on
                ? button("btn btn-outline theme-secondary btn-sm pg-dash-gal-act", S.on_board, fmt(S.remove_named, card.title))
                : button("btn btn-outline theme-primary btn-sm pg-dash-gal-act", S.add, fmt(S.add_named, card.title));
            act.setAttribute("data-gal", id);
            act.addEventListener("click", function () {
                if (on) {
                    holdHeight(true);
                    pgDash.edit.remove(id);
                } else {
                    add(id);
                }
            });
            item.appendChild(act);
            list.appendChild(item);
        }

        list.scrollTop = sorted ? 0 : scrolled;

        if (focused) {
            var again = list.querySelector('[data-gal="' + focused + '"]');
            (again || aside.querySelector(".pg-dash-gal-search")).focus();
        }
    }

    // An added card goes last at its default width and period.
    function add(id) {
        var card = config.cards[id];
        var entries = pgDash.layout().slice();

        entries.push({id: id, w: card.width, per: card.period, cmp: 0, badge: 1});
        pgDash.place(entries);
        pgDash.edit.cardsChanged();
        announce(fmt(S.added, card.title));
    }

    function drawGallery() {
        var section = el("section", "pg-dash-side-part");
        section.setAttribute("aria-labelledby", "pg_dash_gal_title");
        section.appendChild(el("h2", "pg-dash-side-title", S.add_card)).id = "pg_dash_gal_title";

        var label = el("label", "visually-hidden", S.search_label);
        label.setAttribute("for", "pg_dash_gal_search");
        section.appendChild(label);
        var search = el("input", "form-control pg-dash-field pg-dash-gal-search");
        search.type = "search";
        search.id = "pg_dash_gal_search";
        search.placeholder = S.search;
        search.value = query;
        search.addEventListener("input", function () {
            query = search.value;
            drawList(true);
        });
        section.appendChild(search);

        var pills = el("div", "pg-dash-gal-pills");
        pills.setAttribute("role", "group");
        pills.setAttribute("aria-labelledby", "pg_dash_gal_title");
        var names = {all: S.cat_all, recommended: S.recommended};
        Object.keys(config.categories).forEach(function (key) {
            names[key] = config.categories[key];
        });
        Object.keys(names).forEach(function (key) {
            var pill = button("pg-dash-pill", names[key]);
            pill.setAttribute("data-cat", key);
            pill.setAttribute("aria-pressed", key === category ? "true" : "false");
            pill.addEventListener("click", function () {
                category = key;
                pills.querySelectorAll("[data-cat]").forEach(function (other) {
                    other.setAttribute("aria-pressed", other === pill ? "true" : "false");
                });
                drawList(true);
            });
            pills.appendChild(pill);
        });
        section.appendChild(pills);

        list = el("div", "pg-dash-gal-list");
        section.appendChild(list);
        drawList(true);

        return section;
    }

    // ── Top section ────────────────────────────────────────────────────────

    function drawTop() {
        var section = el("section", "pg-dash-side-part");
        section.setAttribute("aria-labelledby", "pg_dash_top_title");
        section.appendChild(el("h2", "pg-dash-side-title", S.top_title)).id = "pg_dash_top_title";

        ["brief", "since", "actions", "tiles", "status"].forEach(function (part) {
            if ((part === "status") && !document.getElementById("pg_dash_status")) {
                return;
            }

            var field = el("div", "pg-dash-check");
            var box = el("input");
            box.type = "checkbox";
            box.id = "pg_dash_top_" + part;
            box.setAttribute("data-top", part);
            box.addEventListener("change", function () {
                pgDash.edit.state().top[part] = box.checked ? 1 : 0;
                if (part === "status") {
                    pgDash.edit.statusChanged();
                } else {
                    pgDash.edit.greetingChanged();
                }
            });
            field.appendChild(box);
            var label = el("label", "", S["top_" + part]);
            label.setAttribute("for", box.id);
            field.appendChild(label);
            section.appendChild(field);
        });

        return section;
    }

    function syncTop() {
        if (!aside) {
            return;
        }
        var top = pgDash.edit.state().top;
        aside.querySelectorAll("[data-top]").forEach(function (box) {
            box.checked = !!top[box.getAttribute("data-top")];
        });
    }

    // ── Look ───────────────────────────────────────────────────────────────

    function applyLook() {
        var choices = config.edit.choices;
        root.setAttribute("data-widget-theme", look.style);
        root.setAttribute("data-panel-backdrop", (look.backdrop === "auto") ? choices.auto[look.style] : look.backdrop);
        root.classList.toggle("pg-dash-compact", !!look.dense);
        root.classList.toggle("pg-dash-calm", !!look.calm);
    }

    // A labelled row of pressed buttons for one look value.
    function lookRow(key, title, names) {
        var row = el("div", "pg-dash-settings-row");
        var label = el("span", "pg-dash-settings-label", title);
        label.id = "pg_dash_look_" + key;
        row.appendChild(label);

        var group = el("div", "btn-group btn-group-sm pg-dash-segment");
        group.setAttribute("role", "group");
        group.setAttribute("aria-labelledby", label.id);

        Object.keys(names).forEach(function (value) {
            var stored = (typeof look[key] === "number") ? parseInt(value, 10) : value;
            var pick = button("btn btn-outline theme-secondary", names[value]);
            pick.setAttribute("aria-pressed", look[key] === stored ? "true" : "false");
            pick.addEventListener("click", function () {
                look[key] = stored;
                looked = true;
                applyLook();
                group.querySelectorAll("button").forEach(function (other) {
                    other.setAttribute("aria-pressed", other === pick ? "true" : "false");
                });
            });
            group.appendChild(pick);
        });

        row.appendChild(group);
        return row;
    }

    // Card style as a grid of faces: each a small card in its style on the
    // backdrop Auto gives it, its name under it. One radio group: only the
    // chosen face is in the tab order, the arrow keys move the choice (and
    // apply it, as a click does), Home and End go to the ends.
    function styleFaces(title, names) {
        var row = el("div", "pg-dash-settings-row");
        var label = el("span", "pg-dash-settings-label", title);
        label.id = "pg_dash_look_style";
        row.appendChild(label);

        var group = el("div", "pg-dash-faces");
        group.setAttribute("role", "radiogroup");
        group.setAttribute("aria-labelledby", label.id);

        var faces = [];

        function pick(face, focus) {
            look.style = face.getAttribute("data-style");
            looked = true;
            applyLook();
            faces.forEach(function (other) {
                var on = other === face;
                other.setAttribute("aria-checked", on ? "true" : "false");
                other.tabIndex = on ? 0 : -1;
            });
            if (focus) {
                face.focus();
            }
        }

        Object.keys(names).forEach(function (value) {
            var face = button("pg-dash-face");
            face.setAttribute("role", "radio");
            face.setAttribute("data-style", value);
            face.setAttribute("aria-checked", look.style === value ? "true" : "false");
            face.tabIndex = (look.style === value) ? 0 : -1;

            var ground = el("span", "pg-dash-face-f");
            ground.setAttribute("aria-hidden", "true");
            ground.setAttribute("data-face", value);
            ground.setAttribute("data-backdrop", config.edit.choices.auto[value] || "none");
            ground.appendChild(el("span", "pg-dash-face-card"));
            face.appendChild(ground);
            face.appendChild(document.createTextNode(names[value]));

            face.addEventListener("click", function () {
                pick(face, false);
            });
            faces.push(face);
            group.appendChild(face);
        });

        // A style the page does not offer (none chosen) leaves the first
        // face reachable.
        if (!faces.some(function (face) { return face.tabIndex === 0; }) && faces.length) {
            faces[0].tabIndex = 0;
        }

        group.addEventListener("keydown", function (event) {
            var at = faces.indexOf(document.activeElement);
            if (at < 0) {
                return;
            }
            var rtl = window.getComputedStyle(group).direction === "rtl";
            var step = {
                ArrowRight: rtl ? -1 : 1,
                ArrowLeft: rtl ? 1 : -1,
                ArrowDown: 1,
                ArrowUp: -1
            }[event.key];
            var next;
            if (step) {
                next = (at + step + faces.length) % faces.length;
            } else if (event.key === "Home") {
                next = 0;
            } else if (event.key === "End") {
                next = faces.length - 1;
            } else {
                return;
            }
            event.preventDefault();
            pick(faces[next], true);
        });

        row.appendChild(group);
        return row;
    }

    function drawLook() {
        var section = el("section", "pg-dash-side-part");
        section.setAttribute("aria-labelledby", "pg_dash_look_title");
        section.appendChild(el("h2", "pg-dash-side-title", S.look_title)).id = "pg_dash_look_title";

        section.appendChild(styleFaces(S.look_style, config.edit.choices.style));
        section.appendChild(lookRow("backdrop", S.look_back, config.edit.choices.backdrop));
        section.appendChild(lookRow("dense", S.look_dense, S.dense));
        var calm = lookRow("calm", S.look_calm, S.calm);
        var hint = el("p", "pg-dash-side-hint", S.calm_hint);
        hint.id = "pg_dash_calm_hint";
        calm.querySelector("[role=group]").setAttribute("aria-describedby", hint.id);
        calm.appendChild(hint);
        section.appendChild(calm);

        return section;
    }

    // ── Share with the team ────────────────────────────────────────────────

    function drawShare(share) {
        var section = el("section", "pg-dash-side-part");
        section.setAttribute("aria-labelledby", "pg_dash_share_title");
        section.appendChild(el("h2", "pg-dash-side-title", share.title)).id = "pg_dash_share_title";
        section.appendChild(el("p", "pg-dash-side-hint", share.hint));

        var label = el("label", "pg-dash-settings-label", share.label);
        label.setAttribute("for", "pg_dash_share_role");
        section.appendChild(label);
        var select = el("select", "form-control pg-dash-field");
        select.id = "pg_dash_share_role";
        share.roles.forEach(function (pair) {
            var option = el("option", "", pair[1]);
            option.value = String(pair[0]);
            select.appendChild(option);
        });
        section.appendChild(select);

        var defaults = share.defaults || {};
        var marks = share.marks || {};
        var state = function (role) {
            return defaults[role] || {has_default: false, locked: false};
        };

        var field = el("div", "pg-dash-check");
        var lock = el("input");
        lock.type = "checkbox";
        lock.id = "pg_dash_share_lock";
        field.appendChild(lock);
        var lockLabel = el("label", "", share.lock);
        lockLabel.setAttribute("for", lock.id);
        field.appendChild(lockLabel);
        section.appendChild(field);

        var row = el("div", "pg-dash-share-row");
        var make = button("btn btn-outline theme-secondary btn-sm pg-dash-btn-sm", share.button);
        var remove = button("btn btn-outline theme-secondary btn-sm pg-dash-btn-sm", share.remove);
        var done = el("span", "pg-dash-saved");
        done.setAttribute("role", "status");
        done.hidden = true;
        row.appendChild(make);
        row.appendChild(remove);
        row.appendChild(done);
        section.appendChild(row);

        // Each role's label says whether it has a default and whether that
        // is locked; the lock box shows the chosen role's lock.
        function refresh() {
            share.roles.forEach(function (pair, index) {
                var known = state(pair[0]);
                var mark = known.has_default ? (known.locked ? marks.locked : marks["default"]) : "";
                select.options[index].textContent = mark ? pair[1] + " " + mark : pair[1];
            });
            lockFor();
        }

        // The lock binds nobody in the Administrator and Designer roles, so
        // the box rests unticked for them.
        function lockFor() {
            var lockable = (share.lockable || []).indexOf(parseInt(select.value, 10)) !== -1;
            lock.disabled = !lockable;
            lock.checked = lockable && state(select.value).locked;
            removable();
        }

        // Remove default rests for a role that has none: it would confirm
        // a removal that removed nothing.
        function removable() {
            remove.disabled = !state(select.value).has_default;
        }
        refresh();

        // A new choice hides the last confirmation, which named another one.
        select.addEventListener("change", function () {
            done.hidden = true;
            lockFor();
        });
        lock.addEventListener("change", function () {
            done.hidden = true;
        });

        function send(control, body) {
            // A button resting while its request runs drops the focus to
            // the page; it is given back once the answer is in.
            var had = document.activeElement === control;
            control.disabled = true;
            done.hidden = true;
            body.token = software_token;
            body.role = parseInt(select.value, 10);
            $.ajax({
                contentType: "application/json",
                url: "api.php",
                data: JSON.stringify(body),
                type: "POST",
                dataType: "json"
            }).done(function (answer) {
                if (answer && answer.status === "success") {
                    if (answer.defaults) {
                        defaults = answer.defaults;
                        refresh();
                    }
                    done.textContent = answer.message;
                    done.hidden = false;
                } else if (typeof window.pgToast === "function") {
                    window.pgToast({variant: "danger", message: (answer && answer.message) || S.failed});
                }
            }).fail(function () {
                if (typeof window.pgToast === "function") {
                    window.pgToast({variant: "danger", message: S.failed});
                }
            }).always(function () {
                control.disabled = false;
                removable();
                // The default just removed leaves Remove resting: focus
                // goes to Make default.
                if (had && (!document.activeElement || (document.activeElement === document.body))) {
                    (control.disabled ? make : control).focus();
                }
            });
        }

        make.addEventListener("click", function () {
            send(make, {
                action: "dashboard_role_default",
                locked: lock.checked ? 1 : 0,
                layout: pgDash.edit.layout(),
                look: look
            });
        });

        remove.addEventListener("click", function () {
            send(remove, {action: "dashboard_role_default_remove"});
        });

        return section;
    }

    // ── Opening and closing ────────────────────────────────────────────────

    // The greeting, status and grid move into the work area's main column
    // and the panel stands beside them; closing puts them back.
    function open() {
        var top = root.querySelector(".pg-dash-top");
        var grid = document.getElementById("pg_dash_grid");

        look = JSON.parse(JSON.stringify(savedLook));
        looked = false;

        work = el("div", "pg-dash-work");
        var main = el("div", "pg-dash-work-main");
        top.before(work);
        work.appendChild(main);
        main.appendChild(top);
        main.appendChild(grid);

        aside = el("aside", "card pg-dash-card pg-dash-side");
        aside.setAttribute("aria-label", S.panel);
        aside.appendChild(drawGallery());
        aside.appendChild(drawTop());
        aside.appendChild(drawLook());
        if (config.edit.share) {
            aside.appendChild(drawShare(config.edit.share));
        }
        work.appendChild(aside);
        syncTop();
    }

    function close() {
        if (!work) {
            return;
        }

        var main = work.querySelector(".pg-dash-work-main");
        while (main.firstChild) {
            work.before(main.firstChild);
        }
        work.remove();
        work = null;
        aside = null;
        list = null;
    }

    pgDash.panel = {
        opened: open,
        closed: close,
        cancel: function () {
            look = JSON.parse(JSON.stringify(savedLook));
            looked = false;
            applyLook();
        },
        saved: function () {
            if (looked) {
                savedLook = JSON.parse(JSON.stringify(look));
                looked = false;
            }
        },
        changed: function () {
            syncTop();
            drawList();
        },
        // The look to save, or null while the person has not picked one.
        look: function () {
            return looked ? look : null;
        },
        // Edit mode on the gallery, All and no search, the search focused.
        gallery: function () {
            category = "all";
            query = "";
            pgDash.edit.enter(null);
            if (!aside) {
                return;
            }
            var search = aside.querySelector(".pg-dash-gal-search");
            search.value = "";
            aside.querySelectorAll("[data-cat]").forEach(function (pill) {
                pill.setAttribute("aria-pressed", pill.getAttribute("data-cat") === "all" ? "true" : "false");
            });
            drawList(true);
            search.focus();
        }
    };

    // ── Start ──────────────────────────────────────────────────────────────

    function start() {
        config = pgDash.config;
        root = document.getElementById("content");
        var grid = document.getElementById("pg_dash_grid");

        if (!config || !config.edit || !config.edit.choices || !root || !grid || !pgDash.edit) {
            return;
        }

        S = config.strings;
        savedLook = JSON.parse(JSON.stringify(config.edit.look));

        if (config.edit.locked) {
            return;
        }

        var tile = button("pg-dash-addtile");
        var mark = el("span", "pg-dash-addtile-icon");
        var plus = el("i", "bi bi-plus-lg");
        plus.setAttribute("aria-hidden", "true");
        mark.appendChild(plus);
        tile.appendChild(mark);
        tile.appendChild(el("span", "pg-dash-addtile-title", S.add_card));
        tile.appendChild(el("span", "pg-dash-addtile-note", fmt(S.add_from, Object.keys(config.cards).length)));
        tile.addEventListener("click", pgDash.panel.gallery);
        grid.appendChild(tile);
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", start);
    } else {
        start();
    }
})();
