/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what a person typed in the task drawer and did not save.
 *
 * The note box, a note being changed and the description's writing box hand
 * their text here at every key; the drawer puts it back when it opens that
 * task again (assets/js/workspace.js, workspace_task_read.js). Kept in
 * sessionStorage alone, so it goes with the tab, one record a person and a
 * task:
 *   pgws.draft.<person id>.<task id> = {"at": n, "parts": {"note": {...}}}
 *   part: "note", "note-<note id>" or "description"
 *   its value: {raw: stored text, labels: {tag: name}, base: the text the
 *              description was written over}
 * "at" grows by one with every write: past LIMIT tasks the smallest goes.
 *
 * Signing out takes the records away: backend.src.js, which every panel
 * screen loads, removes the keys of PREFIX when "Logout" is pressed, and the
 * Workspace drops another person's when it starts (others()).
 *
 * window.PGWsTaskDrafts holds the rules without a page, also loaded by Node
 * in tests/workspace_task_drafts_test.php. Served minified inside
 * assets/js/workspace.min.js (pg_js_bundles(), includes/fn/asset_lists.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function (root) {
    'use strict';

    var PREFIX = 'pgws.draft.';
    var LIMIT = 20;

    function keyOf(person, task) {
        return PREFIX + person + '.' + task;
    }

    // The keys of this store, whoever wrote them.
    function keys(store) {
        var found = [];

        for (var i = 0; i < store.length; i++) {
            if (String(store.key(i)).indexOf(PREFIX) === 0) {
                found.push(store.key(i));
            }
        }

        return found;
    }

    // One record; an empty one for what is missing or cannot be read.
    function record(store, key) {
        var got = null;

        try {
            got = JSON.parse(store.getItem(key) || 'null');
        } catch (e) {
            // Not a record of this file.
        }

        return (got && got.parts) ? { at: Number(got.at) || 0, parts: got.parts } : { at: 0, parts: {} };
    }

    function read(store, person, task, part) {
        return record(store, keyOf(person, task)).parts[part] || null;
    }

    // Keeps a part's text; null takes it away, and the record with its last
    // part.
    function write(store, person, task, part, value) {
        var key = keyOf(person, task);
        var one = record(store, key);
        var rest = keys(store).filter(function (other) { return other !== key; }).map(function (other) {
            return { key: other, at: record(store, other).at };
        }).sort(function (a, b) { return a.at - b.at; });

        if (value) {
            one.parts[part] = value;
        } else {
            delete one.parts[part];
        }

        if (!Object.keys(one.parts).length) {
            store.removeItem(key);
            return;
        }

        while (rest.length >= LIMIT) {
            store.removeItem(rest.shift().key);
        }

        one.at = (rest.length ? Math.max(one.at, rest[rest.length - 1].at) : one.at) + 1;
        store.setItem(key, JSON.stringify(one));
    }

    // Removes what other people of this browser tab left.
    function others(store, person) {
        keys(store).forEach(function (key) {
            if (key.indexOf(PREFIX + person + '.') !== 0) {
                store.removeItem(key);
            }
        });
    }

    // The same with the page's own store. A browser that keeps nothing, or
    // whose store is full, loses the text with the drawer, as without this.
    function safely(work) {
        try {
            return work(root.sessionStorage);
        } catch (e) {
            return null;
        }
    }

    root.PGWsTaskDrafts = {
        PREFIX: PREFIX,
        LIMIT: LIMIT,
        rules: { read: read, write: write, others: others },
        read: function (person, task, part) {
            return safely(function (store) { return read(store, person, task, part); });
        },
        write: function (person, task, part, value) {
            safely(function (store) { write(store, person, task, part, value); });
        },
        others: function (person) {
            safely(function (store) { others(store, person); });
        }
    };
})(typeof window !== 'undefined' ? window : globalThis);
