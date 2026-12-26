/**
 * Pinegrap - Enterprise Website Platform
 *
 * The members of a product group with many products on Edit Product Group.
 * The page draws a row for the first of them only; this keeps the place and
 * the tick of every one, drawn or not, ranks them, moves one among them all
 * and tells what was changed, for the member_changes field the save reads
 * (includes/fn/product_group_members.php). It touches no element: the
 * products card's script reads the rows into it and draws what it answers.
 *
 * Loaded with a plain <script src> after pg_order_list.js; no .min twin.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    function number(value) {
        var parsed = parseInt(value, 10);
        return isNaN(parsed) ? 0 : parsed;
    }

    // list: [id, stored place (null: not in the group), name] and, for one
    // changed in a refused save, the place on the form and 1 when ticked.
    // places: pgOrderList.places().
    function create(list, places) {
        var entries = [];
        var byKey = {};
        var ranking = null;

        // One product or child group; a known one is returned as it is.
        function add(key, id, name, opened, place, chosen) {
            if (!byKey[key]) {
                byKey[key] = { key: key, id: id, name: name, opened: opened, place: String(place), chosen: chosen, index: entries.length, drawn: false };
                entries.push(byKey[key]);
                ranking = null;
            }
            return byKey[key];
        }

        list.forEach(function (item) {
            var opened = item[1];
            var changed = item.length > 3;
            add('product_' + item[0], item[0], String(item[2] == null ? '' : item[2]), opened,
                changed ? item[3] : (opened === null ? '' : opened), changed ? item[4] === 1 : opened !== null);
        });

        // What a drawn row holds now.
        function read(key, place, chosen) {
            var entry = byKey[key];
            if (entry && ((entry.place !== String(place)) || (entry.chosen !== chosen))) {
                entry.place = String(place);
                entry.chosen = chosen;
                ranking = null;
            }
        }

        // The chosen ones in the order the catalog lists them: by place
        // (empty reads 0), then by name.
        function ranked() {
            if (!ranking) {
                ranking = entries.filter(function (entry) { return entry.chosen; }).sort(function (a, b) {
                    var x = number(a.place);
                    var y = number(b.place);
                    if (x !== y) {
                        return x - y;
                    }
                    if (a.name !== b.name) {
                        return (a.name < b.name) ? -1 : 1;
                    }
                    return a.index - b.index;
                });
            }
            return ranking;
        }

        // Puts one between the two it was dropped between (null at an end)
        // and numbers all anew. Members with no row may stand between those
        // two: moved up it goes right before the later one, moved down right
        // after the earlier one.
        function move(key, previousKey, nextKey) {
            var order = ranked().slice();
            var entry = byKey[key];
            var from = order.indexOf(entry);
            var next = nextKey ? order.indexOf(byKey[nextKey]) : -1;
            var previous = previousKey ? order.indexOf(byKey[previousKey]) : -1;

            if ((from === -1) || ((next === -1) && (previous === -1))) {
                return;
            }

            var up = (next !== -1) && ((from > next) || (previous === -1));
            var target = up ? next : previous;
            var anchor = order[target];

            order.splice(from, 1);
            order.splice(order.indexOf(anchor) + (up ? 0 : 1), 0, entry);

            places(order.map(function (one) { return one.place; })).forEach(function (value, index) {
                order[index].place = value;
            });
            ranking = order;
        }

        // The products without a row that $match keeps, in rank order; the
        // unticked ones stand at their place too.
        function waiting(match) {
            return entries.filter(function (entry) {
                return !entry.drawn && match(entry);
            }).sort(function (a, b) {
                return (number(a.place) - number(b.place)) || ((a.name === b.name) ? a.index - b.index : ((a.name < b.name) ? -1 : 1));
            });
        }

        // What the save has to write. A member put back where it was is no
        // change; a child group posts its own box.
        function changes() {
            var out = { out: [], add: {}, places: {} };
            entries.forEach(function (entry) {
                if (entry.key.indexOf('product_group_') === 0) {
                    return;
                }
                if (entry.opened === null) {
                    if (entry.chosen) {
                        out.add[entry.id] = entry.place;
                    }
                } else if (!entry.chosen) {
                    out.out.push(entry.id);
                } else if (number(entry.place) !== entry.opened) {
                    out.places[entry.id] = entry.place;
                }
            });
            return out;
        }

        return {
            add: add,
            get: function (key) { return byKey[key] || null; },
            read: read,
            ranked: ranked,
            move: move,
            waiting: waiting,
            changes: changes
        };
    }

    window.pgGroupMembers = { create: create };
}());
