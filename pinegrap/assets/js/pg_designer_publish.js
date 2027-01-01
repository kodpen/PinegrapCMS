/**
 * Pinegrap - Enterprise Website Platform
 *
 * The visual designer's Publish sheet. Pressing Publish lists the pages
 * going on the site first, a card each with one chip (changed, a new page,
 * a draft, waiting for its publish time, a new version, a variant an open
 * experiment holds), and folds the pages on the site that did not change
 * into one line. The drafts and the changed pages come ticked; the main
 * button ("Publish", "Publish {n} pages") puts the ticked drafts on the
 * site and writes the design in one save, holding back the unticked pages
 * on the site that changed (they stay unsaved in the editor). So does the
 * changed variant of a running experiment: ticked it is written for its
 * visitors and stays a draft, unticked it is held. The foot's
 * "More" menu holds the two "take off the site" actions and "Save as a new
 * version". A page's "{n} suggestions" opens the window's second view: Back,
 * the page's name and its counting line, the Publish check's findings in a
 * segmented row of groups, the main button still in the foot.
 *
 * The editor (style_designer.js) owns the pages and the save; it opens the
 * sheet with a bridge:
 *   rows()                 the pages, see defaults() for their shape
 *   publish(keys, hold, report, reasons)
 *                          keys: drafts to put on the site; hold: pages on
 *                          the site to leave out of the save; reasons: key =>
 *                          why an administrator publishes a draft waiting for
 *                          a prototype link's approval anyway; report(reply)
 *                          once the save is over: the server's reply, or
 *                          null when it did not run (it returns whether the
 *                          sheet showed the result, see outcome())
 *   design()               optional, whether the design's styles or settings
 *                          changed: every save writes them
 *   takeOff(keys)          keep these pages off the site (asks first)
 *   view(key, id)          optional, the address of a page now on the site
 *                          (its key before the save, the id the reply gave
 *                          it), or '' where it has none
 *   check(keys, done)      optional, the Publish check: checks these pages
 *                          and calls done(key, summary) for each, the
 *                          summary of PgPublishFindings.summary(), or
 *                          { state: 'failed' } when the check did not run
 *   findings(key, retry, opts)
 *                          the element listing a checked page's findings,
 *                          the sheet's second view; retry() checks it
 *                          again; opts.all lists every group
 *   version                optional, a live page's new version:
 *                          label(key) the foot button's text, run(key) its
 *                          press, publish(key, replace, done) publishes a
 *                          version's draft after the save and calls
 *                          done(answer: ok, changed, error, or null),
 *                          texts the words of the "Replace anyway" ask
 *   naming                 optional, a page without a name (`unnamed`): the
 *                          field on its card; set(key, name) gives the name
 *                          to the page, texts the field's words
 *   placing                optional, a draft whose folder is gone
 *                          (`unplaced`, the sentence that says so): the
 *                          field on its card; folders() lists { id, label,
 *                          off }, set(key, id) gives the folder to the page
 * update(key, summary) redraws a page's result after a change made inside
 * the sheet ("Fix", "Undo", "Ignore").
 * A version's row (state 'version', `replaces` the live page's name) is
 * published by its bundle once the save is over; a live page changed since
 * the version was started is asked in the row's place: "Replace anyway"
 * or "Cancel".
 * With check(), a ticked page gets its result at the end of its row; a
 * blocking page goes on the site only with "Publish anyway" and a reason
 * (publish()'s fifth argument: key => reason), as a held row does.
 * The markup (#sdPublishSheet) and its texts (data-sdp-text, from lang())
 * are printed by includes/designer_screen.php.
 * A design opened from a template and never saved: the sheet asks the
 * server what Publish sets up on the site (designer/template_setup, the
 * features the template needs that are off) and lists it above the pages;
 * Publish runs it just before the save, and the result lists what
 * was set up. The words come with the server's answer.
 * A design holding the site kit of a "Describe it" run (bridge.kit(), its
 * parts) is set up the same way, with `kit` for the template: the switches
 * its pages need; bridge.kitDone() once that has run.
 * On a site that has a home page or a page of a name the template brings,
 * the server's answer also asks (`replace`): "Make this the site's design"
 * or "Install beside it", and Publish waits for the choice. The first is
 * done by the save, once nothing can refuse it any more: the server moves
 * those pages to the Recycle Bin and answers the tabs' names, home tab and
 * old => new addresses. bridge.template.before(replace, done) sends the
 * changed shared components ahead of the set-up, so a question about one is
 * asked while nothing has been done yet, and takes the choice for the save;
 * done(false) when it stopped. bridge.said(answer) is told of the set-up.
 * The bridge's template.tabs() are the never-saved tabs.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
var PgDesignerPublish = (function () {
    'use strict';

    function has(map, key) {
        return !!map && Object.prototype.hasOwnProperty.call(map, key);
    }

    function escapeRe(s) {
        return String(s).replace(/[.*+?^${}()|[\]\\\/]/g, '\\$&');
    }

    // The links of a page's tree or settings pointed at its pages' new
    // addresses (map: old => new), as pg_design_template_relink() does on
    // the server: an address that is a whole value or a quoted attribute
    // value, with or without a query, a fragment or an address below the
    // page ("/magaza-2/Taki"), is replaced; "/iletisim-40" and an address
    // in running text stay. Arrays and objects are changed in place; the
    // value is returned.
    function relink(value, map) {
        var olds = Object.keys(map || {}).filter(function (o) { return o !== ''; });
        if (!olds.length) return value;
        var walk = function (v, depth) {
            if (depth > 200) return v;
            if (Array.isArray(v)) {
                for (var i = 0; i < v.length; i++) v[i] = walk(v[i], depth + 1);
                return v;
            }
            if (v && typeof v === 'object') {
                Object.keys(v).forEach(function (k) { v[k] = walk(v[k], depth + 1); });
                return v;
            }
            if (typeof v !== 'string' || v === '') return v;
            olds.forEach(function (o) {
                if (v.indexOf(o) === -1) return;
                var re = new RegExp('(^|["\'])' + escapeRe(o) + '(?=$|["\'?#/\\\\])', 'g');
                var to = String(map[o]);
                v = v.replace(re, function (m, lead) { return lead + to; });
            });
            return v;
        };
        return walk(value, 0);
    }

    // Whether Publish waits: the server has not answered what it sets up
    // yet, or it asked how the design goes on the site and nothing is
    // chosen.
    function setupWaits(s) {
        if (!s || s.ran) return false;
        if (!s.answered) return true;
        return !!(s.preview && s.preview.replace && s.preview.replace.ask && !s.choice);
    }

    // A running experiment's variant that changed: a held draft whose
    // visitors see what a save writes. Its box writes the change and
    // nothing else; the page stays a draft and in its experiment.
    function variantChanged(r) {
        return !!r && r.state === 'held' && !!r.running && !!r.changed;
    }

    // Whether a save changes what visitors see on the page without changing
    // its state: ticked the save writes it, left out it is held.
    function written(r) {
        return !!r && ((r.state === 'live' && !!r.changed) || variantChanged(r));
    }

    // Whether a save that writes the page changes the site though its box is
    // not ticked: the above, and a changed draft whose publish time has
    // come. Not ticked, such a page is held out of the save.
    function goesLive(r) {
        return written(r) || (!!r && r.state === 'draft' && !!r.due && !!r.changed);
    }

    // Whether an unticked page is held out of the save. One changed only by
    // a shared component it shows has nothing to hold: the component is
    // stored with every save, and its pages are written with it.
    function holds(r) {
        return goesLive(r) && r.shared !== 'only';
    }

    // A row the sheet can check: not locked to this user, not held (an
    // experiment's variant, a bundle's draft, a draft waiting for approval)
    // unless it is a running variant that changed or an administrator chose
    // "Publish anyway" for it, and not blocked by the Publish check unless "Publish anyway" was chosen for
    // it (`anyway`: key => the reason typed so far; `blocked`: key => true).
    function selectable(r, anyway, blocked) {
        if (!r || r.locked) return false;
        if (has(blocked, r.key) && !has(anyway, r.key)) return false;
        return r.state !== 'held' || variantChanged(r) || !!(r.override && has(anyway, r.key));
    }

    // The keys checked when the sheet opens: every draft (a page waiting
    // for its publish time keeps waiting unless checked by hand), every
    // page on the site and running variant that changed, and a new version only on its own tab
    // (it replaces a page on the site). A row is
    // { key, name, state: 'draft'|'scheduled'|'live'|'held'|'version', label, note, changed,
    //   compare, locked, home, active, running, override, replaces, unnamed, unplaced, switches };
    //   `shared`: a shared component it shows changed, 'only' it or 'too';
    //   `switches`: those of a form turned on it ('translate', 'collection'); `unnamed`: the page
    //   has no name, `name` is the words shown for none; `compare`: a page on the
    //   site that changed, offered "Compare with the live page"; `running`: a variant whose
    //   experiment runs; `due`: a draft whose publish time has come; `override`: a held draft this
    //   person may publish anyway with a reason; `replaces`, `replacesKey`: a version's live
    //   page name and its tab's key.
    function defaults(rows, check) {
        var blocked = (check && check.blocked) || null;
        return (rows || []).filter(function (r) {
            return selectable(r, null, blocked)
                && (r.state === 'draft' || written(r) || (r.state === 'version' && r.active));
        }).map(function (r) { return r.key; });
    }

    // The keys checked when the sheet comes back ("Back to Publish"): the
    // default ones, less those unticked by hand, with those ticked by hand
    // (`hand`: key => true or false) and the pages published anyway.
    function cameBack(rows, hand, anyway) {
        var on = defaults(rows);
        return (rows || []).filter(function (r) {
            if (!selectable(r, anyway, null)) return false;
            if (has(hand, r.key)) return hand[r.key];
            return has(anyway, r.key) || on.indexOf(r.key) !== -1;
        }).map(function (r) { return r.key; });
    }

    // "Publish anyway" on a page checked again after coming back: 'stay'
    // while every blocking finding (`blocks`: their ids) is one the reason
    // was written for (`accepted`), 'new' when one was not there then,
    // 'done' without a block (a held row still needs it: 'stay').
    function anywayStays(r, blocks, accepted) {
        if (!blocks.length) return r && r.state === 'held' && !variantChanged(r) ? 'stay' : 'done';
        return blocks.every(function (id) { return accepted.indexOf(id) !== -1; }) ? 'stay' : 'new';
    }

    // What the main button does with the checked keys: `publish` the
    // drafts to put on the site, `hold` the changed pages on the site and
    // running variants left out of the save, `versions` the new versions published by their
    // bundles after the save (saved as drafts in it), `save` whether there
    // is anything to do. An unchecked
    // draft is saved as it is, off the site; one whose publish time has come
    // (`due`) would go on it, so its changes are held too. A held draft checked with
    // "Publish anyway" is published with its reason (`reasons`); without
    // one, `missing` keeps the button off.
    // `check` is the Publish check's state: `pending` the ticked pages still
    // being checked (`waiting` keeps the button off), `blocked` the pages
    // with a blocking finding: one goes only with "Publish anyway" and its
    // reason (`checks`: key => reason); left out, a page on the site or a
    // running variant that changed is held out of the save and a draft stays
    // a draft.
    // `design`: the design's own styles or settings changed. Every save
    // writes them, so there is something to do with no page ticked.
    function plan(rows, keys, anyway, check, design) {
        var on = {};
        (keys || []).forEach(function (k) { on[k] = true; });
        var blocked = (check && check.blocked) || null;
        var pending = (check && check.pending) || null;
        var out = { publish: [], hold: [], versions: [], save: !!design, reasons: {}, checks: {}, missing: false, waiting: false };
        (rows || []).forEach(function (r) {
            if (!selectable(r, anyway, blocked)) {
                if (r && !r.locked && has(blocked, r.key) && holds(r)) out.hold.push(r.key);
                return;
            }
            if (on[r.key] && has(pending, r.key)) out.waiting = true;
            var why = String((anyway && anyway[r.key]) || '').trim();
            if (on[r.key] && ((r.state === 'held' && !variantChanged(r)) || has(blocked, r.key))) {
                if (!why) { out.missing = true; return; }
                if (has(blocked, r.key)) out.checks[r.key] = why;
            }
            if (written(r)) {
                if (on[r.key]) out.save = true;
                else if (holds(r)) out.hold.push(r.key);
            } else if (r.state === 'held') {
                if (!on[r.key]) return;
                out.publish.push(r.key);
                out.reasons[r.key] = why;
                out.save = true;
            } else if (r.state === 'draft' || r.state === 'scheduled') {
                if (on[r.key]) { out.publish.push(r.key); out.save = true; }
                else if (holds(r)) out.hold.push(r.key);
            } else if (r.state === 'version') {
                if (on[r.key]) { out.versions.push(r.key); out.save = true; }
            } else if (on[r.key]) {
                out.save = true;
            }
        });
        return out;
    }

    // The pages without a name the save would write: the design is saved
    // whole, so one of them, ticked or not, has all of it refused. A page
    // held out of the save (`hold`) is not written, except one never saved,
    // which goes with every save.
    function nameless(rows, hold) {
        var held = {};
        (hold || []).forEach(function (k) { held[k] = true; });
        return (rows || []).filter(function (r) {
            return !!r && !!r.unnamed && !r.locked && going(r) && (r.fresh || !held[r.key]);
        }).map(function (r) { return r.key; });
    }

    // The drafts going on the site whose folder has to be chosen first: the
    // server refuses the save of one. One that stays a draft asks nothing.
    function placeless(rows, keys) {
        return (rows || []).filter(function (r) {
            return !!r && !!r.unplaced && !r.locked && (keys || []).indexOf(r.key) !== -1;
        }).map(function (r) { return r.key; });
    }

    // Where the save left each page, from the reply's `pages` ({ key,
    // draft }): `live` on the site, `draft` off it, `variant` a running
    // experiment's variant whose visitors see the change, `kept` not saved - held
    // back by the sheet, or held by another user (no state in the reply).
    // Names in the rows' order; a page the reply does not name, and a page
    // on the site that did not change (sent as unchanged), are left out.
    // `versions`: key => 'live' for a new version its bundle published (the
    // page it replaced is listed once, as on the site, under its name),
    // 'draft' for one that stays a draft or 'kept' for one the save did not
    // write (saved()). `views` goes with `live`, one entry a name: the key
    // and the id of the page now on the site, for its address (a new page
    // learns its id from the reply; a version is its live page's).
    function outcome(rows, pages, hold, versions) {
        var got = {};
        (Array.isArray(pages) ? pages : []).forEach(function (m) { if (m && m.key) got[m.key] = m; });
        var held = {};
        (hold || []).forEach(function (k) { held[k] = true; });
        var out = { live: [], variant: [], draft: [], kept: [], views: [] };
        var replaced = {};
        (rows || []).forEach(function (r) {
            if (has(versions, r.key) && versions[r.key] === 'live' && r.replacesKey) replaced[r.replacesKey] = true;
        });
        (rows || []).forEach(function (r) {
            if (replaced[r.key]) return;
            if (has(versions, r.key)) {
                if (versions[r.key] === 'live') {
                    out.live.push(r.replaces || r.name);
                    out.views.push({ key: r.replacesKey || r.key, id: 0 });
                } else if (versions[r.key] === 'kept') out.kept.push(r.name);
                else out.draft.push(r.name);
                return;
            }
            var m = got[r.key];
            if (!m) return;
            // A page on the site that did not change is sent as unchanged and
            // written nowhere; the reply still names it, with its state.
            if (!going(r)) return;
            if (held[r.key] || typeof m.draft === 'undefined') out.kept.push(r.name);
            else {
                out[m.draft ? (variantChanged(r) ? 'variant' : 'draft') : 'live'].push(r.name);
                if (!m.draft) out.views.push({ key: r.key, id: m.page_id > 0 ? m.page_id : 0 });
            }
        });
        return out;
    }

    // The checked versions the save wrote (`todo`, published by their
    // bundles next) and the ones it did not (`done`: key => 'kept'): a
    // draft held by another editor, changed by somebody else since it was
    // opened or refused has no state in the reply ({ key, draft }), and its
    // bundle would publish the stored draft and close the tab with the
    // changes the save left out.
    function saved(versions, pages) {
        var got = {};
        (Array.isArray(pages) ? pages : []).forEach(function (m) {
            if (m && m.key && typeof m.draft !== 'undefined') got[m.key] = true;
        });
        var out = { todo: [], done: {} };
        (versions || []).forEach(function (k) {
            if (got[k]) out.todo.push(k);
            else out.done[k] = 'kept';
        });
        return out;
    }

    // What a summary does not know: 'result-failed' when a check got no
    // answer (the server was busy, the connection broke), otherwise
    // 'result-unrendered' when the draft did not render, '' for nothing.
    function gapOf(sum) {
        if (!sum) return '';
        if (sum.state === 'failed' || sum.unread) return 'result-failed';
        return sum.unrendered ? 'result-unrendered' : '';
    }

    // What a row's result says, from its summary: `kind` its look (wait,
    // run, ok, warn, bad, gap), `text` its data-sdp-text key, `n` the count
    // it names, `gap` what it does not know (gapOf()). `busy` is 'wait' for
    // a page whose turn to be checked has not come, true or 'run' for one
    // being checked; a page not ticked has no result. A page with blocking
    // findings says "n blocking"; its others are listed inside.
    function result(sum, busy) {
        if (busy === 'wait') return { kind: 'wait', text: 'waiting', n: 0, gap: '' };
        if (busy) return { kind: 'run', text: 'checking', n: 0, gap: '' };
        if (!sum) return null;
        var gap = gapOf(sum);
        if (sum.state === 'block') return { kind: 'bad', text: 'result-block', n: sum.block || 0, gap: gap };
        if (sum.state === 'look') return { kind: 'warn', text: 'result-look', n: sum.look || 0, gap: gap };
        if (gap) return { kind: 'gap', text: gap, n: 0, gap: gap };
        return { kind: 'ok', text: 'result-ready', n: 0, gap: '' };
    }

    // The ticked pages (`on`) with a check that got no answer.
    function unreadKeys(sums, on) {
        return Object.keys(sums || {}).filter(function (k) { return has(on, k) && gapOf(sums[k]) === 'result-failed'; });
    }

    // The suggestions view's counting line from a page's summary: its
    // data-sdp-text key and the counts it names (`n` to look at, `b`
    // blocking); "Checking…" or "Waiting" while the page is checked (`busy`,
    // as result() reads it). `gap`: the words added when a check beside
    // them got no answer.
    function sugCount(sum, busy) {
        if (busy) return { text: busy === 'wait' ? 'waiting' : 'checking', n: 0, b: 0, gap: '' };
        if (!sum || sum.state === 'failed') return { text: 'result-failed', n: 0, b: 0, gap: '' };
        var b = sum.block || 0;
        var n = sum.look || 0;
        var gap = gapOf(sum);
        var more = gap ? 'sug-gap' : '';
        if (b) return { text: n ? 'sug-block' : 'result-block', n: n ? n : b, b: b, gap: more };
        if (n) return { text: n === 1 ? 'sug-1' : 'sug-n', n: n, b: 0, gap: more };
        return { text: gap || 'sug-none', n: 0, b: 0, gap: '' };
    }

    // The head's counting line: its data-sdp-text key and the counts it
    // names, from the rows going on the site (`go`), the ticked ones (`n`)
    // and those a blocking finding holds back (`held`). `design`: its
    // styles or settings changed.
    function countLine(go, n, held, design) {
        if (!go) return { text: design ? 'count-design' : 'count-none', n: 0, b: 0 };
        if (held) return { text: n === 1 ? 'count-held-1' : 'count-held', n: n, b: held };
        if (go === 1) return { text: 'count-1', n: 1, b: 0 };
        return { text: n === 1 ? 'count-one' : 'count-n', n: n, b: 0 };
    }

    // Whether the page `key` has its suggestions view: it was checked, or
    // it is being checked again ("Back to Publish", "Try again"), when the
    // view says "Checking…" instead of giving the pick view back.
    function sugShows(key, results, pending) {
        return !!key && (has(results, key) || has(pending, key));
    }

    var bridge = null;
    var current = [];   // the rows read when the sheet opened
    var checked = {};
    var anyway = {};    // held or blocking rows published anyway: key => reason
    // Kept for "Back to Publish" while the editor is open, never stored.
    var hand = {};      // key => true or false: ticked or unticked by hand
    var accepted = {};  // key => the blocking findings the reason was written for
    var typed = {};     // key => a reason no longer applied, offered again
    var recheck = {};   // key => true: published anyway, checked after coming back
    var naming = {};    // pages opened without a name: key => the words shown for none
    var placing = {};   // drafts opened without a folder: key => the sentence that says so
    var saving = false;
    var results = {};   // the Publish check: key => summary
    var pending = {};   // key => 'wait' or 'run' while the page is checked
    var shut = false;   // the sheet is closed: its waiting pages lose their turn
    var openKey = '';   // the page whose suggestions are the second view
    var unfold = false; // the unchanged pages are listed
    var round = 0;      // answers of an earlier opening are dropped
    // The new versions published after the save: { todo, replace, done,
    // ask: key => why, reply, hold, rows }; null when none runs.
    var vrun = null;
    // The template's set-up: { tpl, preview: answer or null, done: answer
    // or null, ran }; null for a design not opened from a template or
    // saved already.
    var setup = null;

    function blockedKeys() {
        var out = {};
        Object.keys(results).forEach(function (k) { if (results[k] && results[k].state === 'block') out[k] = true; });
        return out;
    }

    // The ids of a page's blocking findings.
    function blocksOf(key) {
        return (results[key] && results[key].blocks) || [];
    }

    // A page published anyway has its answer after coming back.
    function settleAnyway(key) {
        if (!has(recheck, key)) return;
        delete recheck[key];
        if (!has(anyway, key)) return;
        var row = current.filter(function (r) { return r.key === key; })[0];
        var how = anywayStays(row, blocksOf(key), accepted[key] || []);
        if (how === 'stay') return;
        if (how === 'new') typed[key] = anyway[key];
        delete anyway[key];
    }

    function checkState() {
        return { blocked: blockedKeys(), pending: pending };
    }

    // Checks the ticked pages that have no result yet, a few at a time (the
    // check's queue). `fresh`: "Check again", whatever answer is kept.
    function ask(keys, fresh) {
        if (!bridge || typeof bridge.check !== 'function') return;
        var todo = (keys || []).filter(function (k) { return !has(results, k) && !has(pending, k); });
        if (!todo.length) return;
        todo.forEach(function (k) { pending[k] = 'wait'; });
        var mine = round;
        var asked = function (key) { return mine === round && has(pending, key); };
        bridge.check(todo, function (key, sum) {
            if (!asked(key)) return;
            delete pending[key];
            results[key] = sum || { state: 'failed' };
            var reason = has(anyway, key);
            settleAnyway(key);
            // A blocking page is unticked until "Publish anyway".
            if (results[key].state === 'block' && !has(anyway, key)) delete checked[key];
            // Its reason field went with the answer: the whole list then.
            redraw(key, reason !== has(anyway, key));
        }, {
            fresh: !!fresh,
            wanted: function (key) { return !shut && asked(key); },
            state: function (key, what) {
                if (!asked(key) || pending[key] === what) return;
                pending[key] = what;
                redraw(key, false);
            }
        });
    }

    // The sheet shown again after a window that took its place: the pages
    // that lost their turn are asked about once more.
    function resume() {
        if (!shut) return;
        shut = false;
        var keys = Object.keys(pending);
        pending = {};
        ask(keys);
    }

    // Unticked, a page still waiting is not checked.
    function untick(key) {
        delete checked[key];
        if (pending[key] === 'wait') delete pending[key];
    }

    // "Check again" on a row or in the foot.
    function askAgain(keys) {
        keys.forEach(function (k) { delete results[k]; });
        ask(keys, true);
        keys.forEach(function (k) { redraw(k, false); });
    }

    // One page's result changed: only its row is drawn again, so the list
    // keeps its place and the focus while the answers come in. `all`: its
    // surroundings changed too.
    function redraw(key, all) {
        var root = el();
        var list = root ? root.querySelector('[data-sdp-list]') : null;
        if (saving || !list) return;
        if (sugOpen()) {
            if (key === openKey) draw(); else sync();
            return;
        }
        var row = current.filter(function (r) { return r.key === key; })[0];
        var card = null;
        list.querySelectorAll('.sd-publish-row[data-key]').forEach(function (n) { if (n.getAttribute('data-key') === key) card = n; });
        if (all || vrun) {
            var body = root.querySelector('.sd-publish-body');
            var at = body ? body.scrollTop : 0;
            draw();
            if (body) body.scrollTop = at;
            return;
        }
        if (row && card) card.parentNode.replaceChild(rowEl(row, card.classList.contains('sd-publish-plain')), card);
        sync();
    }

    function el() { return document.getElementById('sdPublishSheet'); }

    function text(key) {
        var root = el();
        var t = root ? root.querySelector('[data-sdp-text="' + key + '"]') : null;
        return t ? t.textContent : key;
    }

    // A word of the new version's ask, handed by the editor.
    function vtext(key) {
        var t = bridge && bridge.version && bridge.version.texts;
        return (t && t[key]) || key;
    }

    // A word of the name field, handed by the editor.
    function ntext(key) {
        var t = bridge && bridge.naming && bridge.naming.texts;
        return (t && t[key]) || key;
    }

    // The pages that keep their name field: without a name when the sheet
    // opened or since. A name given stays open to correction until the sheet
    // is opened again (the server may refuse it).
    function readNaming() {
        if (!bridge || !bridge.naming) return;
        current.forEach(function (r) { if (r.unnamed && going(r) && !r.locked && !has(naming, r.key)) naming[r.key] = r.name; });
    }

    // The same for the drafts that keep their folder field.
    function readPlacing() {
        if (!bridge || !bridge.placing) return;
        current.forEach(function (r) { if (r.unplaced && !r.locked && !has(placing, r.key)) placing[r.key] = r.unplaced; });
    }

    // A word of the folder field, handed by the editor.
    function ptext(key) {
        var t = bridge && bridge.placing && bridge.placing.texts;
        return (t && t[key]) || key;
    }

    function folderId(key) { return 'sdp-folder-' + String(key).replace(/[^A-Za-z0-9_-]/g, '_'); }

    function nameId(key) { return 'sdp-name-' + String(key).replace(/[^A-Za-z0-9_-]/g, '_'); }

    // Whether a row goes on the site with Publish (a card under "Going on
    // the site"): a draft, a scheduled or held page, a new version, a new
    // page and a page on the site that changed. The others are the pages on
    // the site as they are, folded into one line.
    function going(r) {
        return !!r && !(r.state === 'live' && !r.changed);
    }

    // A card's one state pill: its words (a data-sdp-text, or a held row's
    // own label) and its colour.
    function chip(r) {
        if (r.state === 'held') return { text: r.label || text('state-held'), kind: 'held' };
        if (r.state === 'version') return { text: text('chip-version'), kind: 'new' };
        if (r.state === 'draft' || r.state === 'scheduled') return { text: text('state-' + r.state), kind: 'draft' };
        return r.fresh ? { text: text('chip-new'), kind: 'new' } : { text: text('changed'), kind: 'changed' };
    }

    function node(tag, cls, words) {
        var n = document.createElement(tag);
        if (cls) n.className = cls;
        if (words) n.textContent = words;
        return n;
    }

    function icon(name) {
        var i = node('span', 'bi ' + name);
        i.setAttribute('aria-hidden', 'true');
        return i;
    }

    // One page: a card under "Going on the site" (the box, the name, the
    // state pill and "Compare" on the first line, the result on the
    // second) or, `plain`, a row of the unchanged pages (the box and the
    // name; a result when it is ticked).
    function rowEl(r, plain) {
        var item = node('label', 'sd-publish-row ' + (plain ? 'sd-publish-plain' : 'sd-publish-card'));
        item.setAttribute('data-key', r.key);
        var box = document.createElement('input');
        box.type = 'checkbox';
        box.className = 'check m-0 flex-shrink-0';
        var blocked = blockedKeys();
        box.checked = !!checked[r.key];
        box.disabled = !selectable(r, anyway, blocked) || !!vrun;
        box.addEventListener('change', function () {
            var waited = pending[r.key] === 'wait';
            if (box.checked) checked[r.key] = true; else untick(r.key);
            hand[r.key] = box.checked;
            // Unchecked, a draft published anyway is held again.
            if (!box.checked && has(anyway, r.key)) { delete anyway[r.key]; draw(); return; }
            // Ticked, a page is checked.
            if (box.checked && !has(results, r.key)) { ask([r.key]); redraw(r.key, false); return; }
            if (waited) { redraw(r.key, false); return; }
            sync();
        });
        var line = node('span', 'sd-publish-r1');
        var name = node('span', 'sd-publish-name', r.name);
        if (has(blocked, r.key) && !has(anyway, r.key)) item.classList.add('is-dim');
        if (r.note) item.title = r.note;
        line.appendChild(box);
        line.appendChild(name);
        if (!plain) {
            var c = chip(r);
            var pill = node('span', 'sd-publish-pill is-' + c.kind, c.text);
            // A new version names the page it replaces; a held row why.
            if (r.state === 'version' && r.label) pill.title = r.label;
            else if (r.note) pill.title = r.note;
            line.appendChild(pill);
            if (r.compare && bridge && typeof bridge.compare === 'function') {
                // Its name shows beside the icon; on a phone the icon alone,
                // the name its tooltip and accessible name.
                var cmp = node('button', 'sd-publish-btn-line sd-publish-cmp');
                cmp.type = 'button';
                cmp.title = text('compare');
                cmp.setAttribute('aria-label', text('compare-short'));
                cmp.appendChild(icon('bi-arrow-left-right'));
                cmp.appendChild(node('span', 'sd-publish-cmp-txt', text('compare-short')));
                cmp.addEventListener('click', function (e) {
                    // Inside the row's label: the click must not tick the box.
                    e.preventDefault();
                    bridge.compare(r.key);
                });
                line.appendChild(cmp);
            }
        }
        item.appendChild(line);
        // The second line: no content rights, the switches of a form turned
        // on the page (nothing of them shows on it), the check's result,
        // "Publish anyway".
        var sub = node('span', 'sd-publish-r2');
        if (r.locked) sub.appendChild(node('span', '', text('locked')));
        (r.switches || []).forEach(function (name) {
            sub.appendChild(node('span', 'sd-publish-block-text', text('switch-' + name)));
        });
        // Ticked or not: its box does not keep the component off the site.
        if (r.shared && written(r)) sub.appendChild(node('span', 'sd-publish-block-text', text('shared-shows')));
        if (r.unnamed && has(naming, r.key)) {
            var need = node('span', 'sd-publish-bad');
            need.id = nameId(r.key) + '-need';
            need.appendChild(icon('bi-exclamation-octagon-fill'));
            need.appendChild(document.createTextNode(ntext('need')));
            sub.appendChild(need);
        }
        if (r.unplaced && has(placing, r.key)) {
            var place = node('span', 'sd-publish-bad');
            place.id = folderId(r.key) + '-need';
            place.appendChild(icon('bi-exclamation-octagon-fill'));
            place.appendChild(document.createTextNode(ptext('need')));
            sub.appendChild(place);
        }
        resultEls(r).forEach(function (n) { sub.appendChild(n); });
        // What a running variant's box does, beside its label.
        if (variantChanged(r)) sub.appendChild(node('span', 'sd-publish-block-text', text('variant-sees')));
        if (((r.state === 'held' && r.override) || has(blocked, r.key)) && !has(anyway, r.key)) {
            var any = node('button', 'sd-publish-btn-ghost', text('anyway'));
            any.type = 'button';
            any.addEventListener('click', function (e) {
                e.preventDefault();
                anyway[r.key] = typed[r.key] || '';
                accepted[r.key] = blocksOf(r.key);
                checked[r.key] = true;
                delete hand[r.key];
                draw();
                var f = el() && el().querySelector('[data-sdp-reason="' + r.key + '"]');
                if (f) f.focus();
            });
            sub.appendChild(any);
        }
        if (sub.firstChild) item.appendChild(sub);
        return item;
    }

    // The button that opens a page's suggestions as the sheet's second
    // view.
    function toggleEl(r, cls, label) {
        var b = node('button', cls, label);
        b.type = 'button';
        b.setAttribute('data-sdp-result-key', r.key);
        b.appendChild(icon('bi-chevron-right'));
        b.addEventListener('click', function (e) {
            e.preventDefault();
            openKey = r.key;
            draw();
            var back = el() && el().querySelector('.sd-publish-head [data-sdp-act="back"]');
            if (back) back.focus();
        });
        return b;
    }

    // The first blocking finding of a page, from the check's listing: its
    // sentence and its button ("Fix" or "Show me"), pressed through the
    // listing's own button. Null when the listing has none.
    function firstBlock(r) {
        if (!bridge || typeof bridge.findings !== 'function') return null;
        var box = bridge.findings(r.key, function () {
            delete results[r.key];
            ask([r.key]);
            draw();
        }, { all: true });
        var card = box ? box.querySelector('.sd-pc-finding.is-block') : null;
        if (!card) return null;
        var t = card.querySelector('.sd-pc-text');
        var act = card.querySelector('.sd-pc-act');
        return { text: t ? t.textContent : '', act: act };
    }

    // What a row says of a page whose check is not whole: "Could not be
    // checked" with "Check again", or, quietly, "The draft did not render":
    // an e-mail's page or a page of one record on a site without one is
    // never drawn by the check, and asking again changes nothing. Nothing
    // for a page that has all its answers.
    function gapEls(r, gap) {
        if (!gap) return [];
        var late = gap === 'result-failed';
        var words = node('span', late ? 'sd-publish-gap' : 'sd-publish-busy');
        words.appendChild(icon(late ? 'bi-exclamation-triangle-fill' : 'bi-info-circle'));
        words.appendChild(document.createTextNode(text(gap)));
        if (!late) return [words];
        var again = node('button', 'sd-publish-btn-line', text('check-again'));
        again.type = 'button';
        again.setAttribute('data-sdp-again', r.key);
        again.addEventListener('click', function (e) {
            e.preventDefault();
            askAgain([r.key]);
        });
        return [words, again];
    }

    // The result on a checked row's second line: "Waiting" until its turn,
    // "Checking…" while it runs; "Ready to publish" and a quiet "{n}
    // suggestions" that opens the suggestions view; "{n} blocking" with the
    // first finding's sentence and its button, or "See them" for more than
    // one; gapEls() in the place of "Ready to publish", or after the
    // blocking ones, when a check got no answer.
    function resultEls(r) {
        if (!bridge || typeof bridge.check !== 'function' || (!checked[r.key] && !has(results, r.key))) return [];
        var how = result(results[r.key], pending[r.key]);
        if (!how) return [];
        var label = text(how.text).replace('{n}', String(how.n));
        var out;
        if (how.kind === 'run') {
            var run = node('span', 'sd-publish-busy');
            run.appendChild(node('span', 'spinner-border spinner-border-sm'));
            run.firstChild.setAttribute('aria-hidden', 'true');
            run.appendChild(document.createTextNode(label));
            return [run];
        }
        if (how.kind === 'wait') {
            var turn = node('span', 'sd-publish-busy');
            turn.appendChild(icon('bi-clock'));
            turn.appendChild(document.createTextNode(label));
            return [turn];
        }
        var gaps = gapEls(r, how.gap);
        if (how.kind === 'gap') return gaps;
        if (how.kind === 'ok' || how.kind === 'warn') {
            var ok = node('span', 'sd-publish-ok');
            ok.appendChild(icon('bi-check-circle-fill'));
            ok.appendChild(document.createTextNode(text('result-ready')));
            // A page without a name or a folder is not ready, whatever its
            // check says.
            out = ((r.unnamed && has(naming, r.key)) || (r.unplaced && has(placing, r.key)) || how.gap) ? [] : [ok];
            if (how.kind === 'warn') out.push(toggleEl(r, 'sd-publish-sug', label));
            return out.concat(gaps);
        }
        var bad = node('span', 'sd-publish-bad');
        bad.appendChild(icon('bi-exclamation-octagon-fill'));
        bad.appendChild(document.createTextNode(label));
        if (how.n > 1) return [bad, toggleEl(r, 'sd-publish-btn-line', text('see-them'))].concat(gaps);
        out = [bad];
        var first = firstBlock(r);
        if (first && first.text) out.push(node('span', 'sd-publish-block-text', first.text));
        if (first && first.act) {
            var go = node('button', 'sd-publish-btn-line', first.act.textContent);
            go.type = 'button';
            go.addEventListener('click', function (e) {
                e.preventDefault();
                first.act.click();
            });
            out.push(go);
        }
        return out.concat(gaps);
    }

    // Whether the sheet shows a page's suggestions (its second view).
    function sugOpen() {
        return sugShows(openKey, results, pending) && !vrun
            && !!bridge && typeof bridge.findings === 'function'
            && current.some(function (r) { return r.key === openKey; });
    }

    // The second view's body: the check's findings of the open page, or
    // "Checking…" while it is checked.
    function drawSug(list) {
        if (has(pending, openKey)) {
            var run = node('div', 'sd-publish-findings sd-publish-busy');
            run.appendChild(node('span', 'spinner-border spinner-border-sm'));
            run.firstChild.setAttribute('aria-hidden', 'true');
            run.appendChild(document.createTextNode(text(pending[openKey] === 'wait' ? 'waiting' : 'checking')));
            list.appendChild(run);
            return true;
        }
        var box = bridge.findings(openKey, function () {
            delete results[openKey];
            ask([openKey]);
            draw();
            // "Try again" is drawn away: the focus stays in the view.
            var back = el() && el().querySelector('.sd-publish-head [data-sdp-act="back"]');
            if (back) back.focus();
        });
        if (!box) return false;
        var wrap = node('div', 'sd-publish-findings');
        wrap.appendChild(box);
        list.appendChild(wrap);
        return true;
    }

    // The head, the set-up blocks and the foot for the pick view or the
    // suggestions view (`sug`): Back, the page's name, no tile, no "More".
    function paintView(sug) {
        var root = el();
        if (!root) return;
        root.classList.toggle('is-sug', sug);
        root.querySelectorAll('[data-sdp-sug]').forEach(function (n) { n.classList.toggle('d-none', !sug); });
        var tile = root.querySelector('[data-sdp-tile]');
        if (tile) tile.classList.toggle('d-none', sug);
        var title = root.querySelector('[data-sdp-title]');
        if (title) {
            var name = '';
            if (sug) current.forEach(function (r) { if (r.key === openKey) name = r.name; });
            title.textContent = sug ? name : text('title');
        }
        ['[data-sdp-setup="pick"]', '[data-sdp-replace]'].forEach(function (sel) {
            var n = root.querySelector(sel);
            if (n) n.classList.toggle('d-none', sug);
        });
    }

    // The reason asked under a held or blocking row published anyway.
    function reasonEl(r) {
        var wrap = document.createElement('div');
        wrap.className = 'sd-publish-reason';
        var id = 'sdp-reason-' + String(r.key).replace(/[^A-Za-z0-9_-]/g, '_');
        var lab = document.createElement('label');
        lab.className = 'form-label small fg-warning mb-1';
        lab.setAttribute('for', id);
        lab.textContent = text(has(blockedKeys(), r.key) ? 'anyway-check' : 'anyway-reason');
        var input = document.createElement('input');
        input.type = 'text';
        input.id = id;
        input.className = 'form-control form-control-sm';
        input.maxLength = 500;
        input.required = true;
        input.setAttribute('data-sdp-reason', r.key);
        input.value = anyway[r.key] || '';
        input.addEventListener('input', function () {
            anyway[r.key] = input.value;
            // While the page is checked its blocks are not known.
            if (has(results, r.key)) accepted[r.key] = blocksOf(r.key);
            sync();
        });
        wrap.appendChild(lab);
        wrap.appendChild(input);
        return wrap;
    }

    // The name asked under the card of a page without one. The page takes it
    // as it is typed; only the card is drawn again, so the field keeps the
    // focus and its caret.
    function nameEl(r) {
        var wrap = node('div', 'sd-publish-reason');
        var id = nameId(r.key);
        var lab = node('label', 'form-label small mb-1', ntext('label'));
        lab.setAttribute('for', id);
        var input = document.createElement('input');
        input.type = 'text';
        input.id = id;
        input.className = 'form-control form-control-sm';
        // The page_name column's length.
        input.maxLength = 100;
        input.required = true;
        input.autocomplete = 'off';
        input.setAttribute('data-sdp-name', r.key);
        input.setAttribute('aria-describedby', id + '-need ' + id + '-help');
        input.value = r.unnamed ? '' : r.name;
        input.addEventListener('input', function () {
            var val = input.value.trim();
            r.unnamed = !val;
            r.name = val || naming[r.key];
            bridge.naming.set(r.key, val);
            var card = wrap.previousElementSibling;
            if (card && card.getAttribute('data-key') === r.key) wrap.parentNode.replaceChild(rowEl(r, false), card);
            sync();
        });
        var help = node('div', 'form-text', ntext('help'));
        help.id = id + '-help';
        wrap.appendChild(lab);
        wrap.appendChild(input);
        wrap.appendChild(help);
        return wrap;
    }

    // The folder asked under the card of a draft whose own is gone.
    function folderEl(r) {
        var wrap = node('div', 'sd-publish-reason');
        var id = folderId(r.key);
        var lab = node('label', 'form-label small mb-1', ptext('label'));
        lab.setAttribute('for', id);
        var sel = document.createElement('select');
        sel.id = id;
        sel.className = 'form-control form-control-sm';
        sel.required = true;
        sel.setAttribute('data-sdp-folder', r.key);
        sel.setAttribute('aria-describedby', id + '-need ' + id + '-help');
        [{ id: '', label: ptext('none') }].concat(bridge.placing.folders()).forEach(function (f) {
            var opt = document.createElement('option');
            opt.value = f.id;
            opt.textContent = f.label;
            opt.disabled = !!f.off;
            sel.appendChild(opt);
        });
        sel.value = r.placed || '';
        sel.addEventListener('change', function () {
            r.placed = sel.value;
            r.unplaced = sel.value ? '' : placing[r.key];
            bridge.placing.set(r.key, sel.value);
            var card = wrap.previousElementSibling;
            while (card && card.getAttribute('data-key') !== r.key) card = card.previousElementSibling;
            if (card) card.parentNode.replaceChild(rowEl(r, false), card);
            sync();
        });
        var help = node('div', 'form-text', placing[r.key]);
        help.id = id + '-help';
        wrap.appendChild(lab);
        wrap.appendChild(sel);
        wrap.appendChild(help);
        return wrap;
    }

    // In a new version's row place, when its live page changed since the
    // version was started: why, "Replace anyway" and "Cancel".
    function askEl(r) {
        var wrap = document.createElement('div');
        wrap.className = 'sd-publish-card sd-publish-ask';
        wrap.setAttribute('data-sdp-ask', r.key);
        wrap.setAttribute('role', 'group');
        var why = document.createElement('p');
        why.className = 'small fg-warning mb-2';
        var name = document.createElement('span');
        name.className = 'fw-semibold';
        name.textContent = r.replaces || r.name;
        why.appendChild(name);
        why.appendChild(document.createTextNode(': ' + (vrun.ask[r.key] || '')));
        var acts = document.createElement('div');
        acts.className = 'd-flex flex-wrap gap-2';
        [['replace', 'pg-button pg-button-sm pg-button-danger'], ['cancel', 'pg-button pg-button-sm pg-button-quiet']].forEach(function (b) {
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = b[1];
            btn.textContent = vtext(b[0]);
            btn.addEventListener('click', function () { answerAsk(r.key, b[0] === 'replace'); });
            acts.appendChild(btn);
        });
        wrap.appendChild(why);
        wrap.appendChild(acts);
        return wrap;
    }

    // The checked new versions, one after the other, each by its bundle.
    // A changed live page waits for its ask; when none is left, the result.
    function versionsNext() {
        if (!vrun) return;
        var key = vrun.todo.shift();
        if (!key) {
            if (Object.keys(vrun.ask).length) {
                busy(false);
                var first = el() && el().querySelector('[data-sdp-ask] button');
                if (first) first.focus();
                return;
            }
            var run = vrun;
            vrun = null;
            busy(false);
            drawResult(outcome(run.rows, run.reply.pages, run.hold, run.done), run.design);
            view(true);
            return;
        }
        var mine = round;
        bridge.version.publish(key, !!vrun.replace[key], function (ans) {
            if (mine !== round || !vrun) return;
            if (ans && ans.ok) vrun.done[key] = 'live';
            else if (ans && ans.changed) vrun.ask[key] = String(ans.error || '');
            else vrun.done[key] = 'draft';
            versionsNext();
        });
    }

    function answerAsk(key, replace) {
        if (!vrun || saving || !has(vrun.ask, key)) return;
        delete vrun.ask[key];
        if (replace) {
            vrun.replace[key] = true;
            vrun.todo.push(key);
        } else {
            vrun.done[key] = 'draft';
        }
        // Another ask still open waits for its answer.
        if (Object.keys(vrun.ask).length && !vrun.todo.length) { draw(); return; }
        busy(true);
        versionsNext();
    }

    function designChanged() { return !!(bridge && typeof bridge.design === 'function' && bridge.design()); }

    function sync() {
        var root = el();
        if (!root || !bridge) return;
        var rows = current;
        var p = plan(rows, Object.keys(checked), anyway, checkState(), designChanged());
        var go = root.querySelector('[data-sdp-act="publish"]');
        var waits = setupWaits(setup);
        if (go) go.disabled = !p.save || p.missing || p.waiting || !!vrun || waits;
        // "Publish" for one ticked page, "Publish {n} pages" for more; the
        // label is left alone while the save shows its progress.
        var n = rows.filter(function (r) { return checked[r.key] && selectable(r, anyway, checkState().blocked); }).length;
        var gl = go ? go.querySelector('[data-sdp-publish-label]') : null;
        if (gl) gl.textContent = n > 1 ? text('publish-n').replace('{n}', String(n)) : text('publish-1');
        var miss = root.querySelector('[data-sdp-replace-missing]');
        if (miss) miss.classList.toggle('d-none', !(setup && setup.answered && !setup.choice));
        var all = root.querySelector('[data-sdp-act="all"]');
        if (all) all.disabled = !!vrun;
        // The head's line that counts: what changed, what goes, what a
        // blocking finding holds back.
        var cnt = root.querySelector('[data-sdp-count]');
        var sug = sugOpen();
        if (cnt && sug) {
            var sc = sugCount(results[openKey], pending[openKey]);
            cnt.textContent = text(sc.text).replace('{n}', String(sc.n)).replace('{b}', String(sc.b)) + (sc.gap ? ' · ' + text(sc.gap) : '');
        } else if (cnt) {
            var goN = rows.filter(going).length;
            var heldN = rows.filter(function (r) { return going(r) && has(checkState().blocked, r.key) && !has(anyway, r.key); }).length;
            var cl = countLine(goN, n, heldN, designChanged());
            cnt.textContent = text(cl.text).replace('{n}', String(cl.n)).replace('{b}', String(cl.b));
        }
        // The foot: how many pages are being checked, then how many could
        // not be, with "Check again" for all of them.
        var busyN = Object.keys(pending).length;
        var unread = busyN ? [] : unreadKeys(results, checked);
        var wait = root.querySelector('[data-sdp-checking]');
        if (wait) {
            wait.classList.toggle('d-none', !busyN && (!unread.length || sug));
            var wt = wait.querySelector('[data-sdp-checking-text]');
            var said = busyN ? text('checking-n').replace('{n}', String(busyN))
                : (unread.length ? text(unread.length === 1 ? 'unread-1' : 'unread-n').replace('{n}', String(unread.length)) : '');
            if (wt && wt.textContent !== said) wt.textContent = said;
            var wa = wait.querySelector('[data-sdp-act="again"]');
            if (wa) wa.classList.toggle('d-none', !unread.length);
        }
        var note = root.querySelector('[data-sdp-hold-note]');
        if (note) note.classList.toggle('d-none', !p.hold.length || sug);
        var styled = root.querySelector('[data-sdp-design-note]');
        if (styled) styled.classList.toggle('d-none', !designChanged() || sug);
        var active = null;
        rows.forEach(function (r) { if (r.active) active = r; });
        // The "More" menu's items sit in list items; the menu goes when
        // none of them is offered.
        var offered = 0;
        var showOff = function (act, on) {
            var b = root.querySelector('[data-sdp-act="' + act + '"]');
            var li = b ? (b.closest('li') || b) : null;
            if (li) li.classList.toggle('d-none', !on);
            if (on) offered++;
        };
        // While a new version's ask is open, only its two buttons act.
        showOff('page-draft', !vrun && !!active && active.state === 'live' && !active.home && !active.locked);
        showOff('all-draft', !vrun && rows.some(function (r) { return r.state === 'live' && !r.home && !r.locked; }));
        // "Save as a new version" (or "Open the new version") for the open
        // page, where the editor offers it.
        var nv = root.querySelector('[data-sdp-version]');
        var nvLabel = (active && !vrun && bridge.version) ? bridge.version.label(active.key) : '';
        if (nv) {
            nv.classList.toggle('d-none', !nvLabel);
            var nvText = nv.querySelector('[data-sdp-version-label]');
            if (nvText && nvLabel) nvText.textContent = nvLabel;
            if (nvLabel) offered++;
        }
        var more = root.querySelector('[data-sdp-more]');
        if (more) more.classList.toggle('d-none', !offered || sug);
    }

    // The template a never-saved design was opened from, '' otherwise.
    // The parts of the site kit a "Describe it" run added to the design
    // (bridge.kit()), until Publish has set them up once: null for none.
    function setupKit() {
        var k = (bridge && typeof bridge.kit === 'function') ? bridge.kit() : null;
        return (Array.isArray(k) && k.length) ? k : null;
    }

    function setupTemplate() {
        var kit = setupKit();
        if (kit) return 'kit:' + kit.join(',');
        var d = (typeof sdDesign !== 'undefined' && sdDesign) ? sdDesign : null;
        if (d && parseInt(d.styleId, 10) > 0) return '';
        var inp = document.querySelector('#style_designer_form [name="style_template"]');
        var id = inp ? String(inp.value || '') : '';
        if (!id && d && d.template && typeof d.template.id === 'string') id = d.template.id;
        return id;
    }

    function setupPost(run) {
        var d = (typeof sdDesign !== 'undefined' && sdDesign) ? sdDesign : null;
        var body = { action: 'designer', sub_action: 'template_setup', template: setup.tpl, run: run ? 1 : 0 };
        // A run's kit: the switches its pages need; no page is replaced.
        if (setup.tpl.indexOf('kit:') === 0) {
            body.template = '';
            body.kit = setup.tpl.slice(4).split(',');
        }
        // The open tabs go with the preview too: a page of the same name
        // whose template tab was closed is not asked about.
        if (!body.kit && bridge && bridge.template) body.tabs = bridge.template.tabs();
        return window.pgTokenFetch(body)
            .then(function (a) { return (a && a.status === 'success' && Array.isArray(a.items)) ? a : null; }, function () { return null; });
    }

    // The set-up's block: its heading, one line an item, a note. In the
    // pick view above the pages, in the result view above where they went.
    function setupEl(ans, where) {
        if (!ans || !ans.items.length) return null;
        var box = document.createElement('div');
        box.className = 'pb-2 sd-publish-setup';
        box.setAttribute('data-sdp-setup', where);
        var head = document.createElement('div');
        head.className = 'small fw-semibold px-5 pt-4 pb-2';
        head.textContent = String(ans.heading || '');
        box.appendChild(head);
        var list = document.createElement('ul');
        list.className = 'list-group list-group-flush';
        ans.items.forEach(function (it) {
            var li = document.createElement('li');
            li.className = 'list-group-item bg-transparent d-flex align-items-center gap-3';
            li.setAttribute('data-setup', String(it.setup || '') + ':' + String(it.key || ''));
            var ic = document.createElement('span');
            // A switch turned on, a booking service made: the server names it.
            var icon = /^bi-[a-z0-9-]+$/.test(String(it.icon || '')) ? String(it.icon) : 'bi-toggle-on';
            // A page that could not be moved is a warning, the rest done.
            ic.className = 'bi ' + icon + (it.tone === 'warning' ? ' fg-warning' : ' fg-success') + ' flex-shrink-0';
            ic.setAttribute('aria-hidden', 'true');
            var name = document.createElement('span');
            name.className = 'flex-grow-1 text-truncate';
            name.textContent = String(it.label || '');
            var line = document.createElement('span');
            line.className = 'small fg-secondary text-nowrap';
            line.textContent = String(it.line || '');
            li.appendChild(ic);
            if (it.tone === 'warning') {
                // A reason is a sentence: it goes under the name and wraps.
                var col = document.createElement('div');
                col.className = 'flex-grow-1 min-w-0';
                name.className = 'd-block text-truncate';
                line.className = 'd-block small fg-secondary';
                col.appendChild(name);
                if (line.textContent) col.appendChild(line);
                li.appendChild(col);
            } else {
                li.appendChild(name);
                if (line.textContent) li.appendChild(line);
            }
            list.appendChild(li);
        });
        box.appendChild(list);
        if (ans.note) {
            var note = document.createElement('p');
            note.className = 'small fg-secondary px-5 pt-2 mb-0';
            note.textContent = String(ans.note);
            box.appendChild(note);
        }
        return box;
    }

    // The ask on a site that has pages: two choice cards (the Design
    // examples' Choice cards), the pages of the same name, the home page
    // that stops being one.
    function replaceEl(rp) {
        if (!rp || !rp.ask || !Array.isArray(rp.choices)) return null;
        var box = document.createElement('div');
        box.className = 'pb-2 sd-publish-replace';
        box.setAttribute('data-sdp-replace', '');
        var head = document.createElement('div');
        head.className = 'small fw-semibold px-5 pt-4 pb-2';
        head.id = 'sdp-replace-head';
        head.textContent = String(rp.heading || '');
        box.appendChild(head);
        var fs = document.createElement('fieldset');
        fs.className = 'px-5';
        var lg = document.createElement('legend');
        lg.className = 'visually-hidden';
        lg.textContent = String(rp.legend || '');
        fs.appendChild(lg);
        var group = document.createElement('div');
        group.className = 'pg-start pg-start-choice';
        rp.choices.forEach(function (c) {
            var value = String(c.value || '');
            var id = 'sdp_replace_' + value.replace(/[^a-z]/g, '');
            var card = document.createElement('div');
            card.className = 'form-field form-field-card';
            var inp = document.createElement('input');
            inp.className = 'radio';
            inp.type = 'radio';
            inp.name = 'sdp_replace';
            inp.value = value;
            inp.id = id;
            inp.setAttribute('aria-describedby', id + '_help');
            inp.checked = !!setup && setup.choice === value;
            inp.addEventListener('change', function () {
                if (!setup || !inp.checked) return;
                setup.choice = value;
                sync();
            });
            var lab = document.createElement('label');
            lab.className = 'pg-start-head';
            lab.setAttribute('for', id);
            var tile = document.createElement('span');
            tile.className = 'pg-icon-tile pg-tone-' + (value === 'replace' ? 'blue' : 'gray');
            tile.setAttribute('aria-hidden', 'true');
            var ic = document.createElement('i');
            ic.className = 'bi ' + (/^bi-[a-z0-9-]+$/.test(String(c.icon || '')) ? String(c.icon) : 'bi-circle');
            tile.appendChild(ic);
            var strong = document.createElement('strong');
            strong.textContent = String(c.title || '');
            var mark = document.createElement('span');
            mark.className = 'pg-start-mark';
            mark.setAttribute('aria-hidden', 'true');
            var mi = document.createElement('i');
            mi.className = 'bi bi-check';
            mark.appendChild(mi);
            lab.appendChild(tile);
            lab.appendChild(strong);
            lab.appendChild(mark);
            var help = document.createElement('div');
            help.className = 'form-text';
            help.id = id + '_help';
            help.textContent = String(c.text || '');
            card.appendChild(inp);
            card.appendChild(lab);
            card.appendChild(help);
            group.appendChild(card);
        });
        fs.appendChild(group);
        [rp.line, rp.home_line].forEach(function (t) {
            if (!t) return;
            var p = document.createElement('p');
            p.className = 'small fg-secondary pt-2 mb-0 text-break';
            p.textContent = String(t);
            fs.appendChild(p);
        });
        var miss = document.createElement('p');
        miss.className = 'small fg-warning pt-2 mb-0';
        miss.setAttribute('data-sdp-replace-missing', '');
        miss.setAttribute('aria-live', 'polite');
        miss.textContent = String(rp.missing || '');
        miss.classList.toggle('d-none', !!(setup && setup.choice));
        fs.appendChild(miss);
        box.appendChild(fs);
        return box;
    }

    function drawSetup() {
        var root = el();
        var list = root ? root.querySelector('[data-sdp-list]') : null;
        if (!list) return;
        ['[data-sdp-setup="pick"]', '[data-sdp-replace]'].forEach(function (sel) {
            var old = root.querySelector(sel);
            if (old) old.parentNode.removeChild(old);
        });
        var live = setup && !setup.ran;
        var r = live ? replaceEl(setup.preview && setup.preview.replace) : null;
        if (r) list.parentNode.insertBefore(r, list);
        var b = live ? setupEl(setup.preview, 'pick') : null;
        if (b) list.parentNode.insertBefore(b, list);
    }

    // Publish: the changed shared components first, then the set-up, then the
    // save (fn), whatever the set-up answered (a failed one must not keep the
    // pages off the site). A stop at a question about a component comes
    // before the set-up: stopped() gives the pick back as it was.
    function setupThen(fn, stopped) {
        var before = (bridge.template && setup && setup.tpl.indexOf('kit:') !== 0) ? bridge.template.before : null;
        if (typeof before !== 'function') { setupRun(fn); return; }
        before(setup.choice === 'replace', function (ok) {
            if (ok) setupRun(fn);
            else stopped();
        });
    }

    function setupRun(fn) {
        if (!setup || setup.ran) { fn(); return; }
        setup.ran = true;
        drawSetup();
        setupPost(true).then(function (ans) {
            setup.done = ans;
            if (setup.tpl.indexOf('kit:') === 0 && typeof bridge.kitDone === 'function') bridge.kitDone();
            if (ans && typeof bridge.said === 'function') bridge.said(ans);
            fn();
        });
    }

    // The save did not run: how the design goes on the site is asked again,
    // the choice as it was. What the set-up did is not listed again.
    function setupBack() {
        if (!setup || !setup.ran || !setup.choice || !setup.preview) return;
        setup.ran = false;
        setup.preview.items = [];
        drawSetup();
    }

    // The pick view: "Going on the site" with its count, a card a page
    // and "Select all" for more than one, then the unchanged pages folded
    // into one row with "Show all" (open when nothing changed).
    function draw() {
        var root = el();
        var list = root ? root.querySelector('[data-sdp-list]') : null;
        if (!list) return;
        list.textContent = '';
        list.scrollTop = 0;
        var put = function (into, r, plain) {
            if (vrun && has(vrun.ask, r.key)) { into.appendChild(askEl(r)); return; }
            into.appendChild(rowEl(r, plain));
            if (!plain && has(naming, r.key)) into.appendChild(nameEl(r));
            if (!plain && has(placing, r.key)) into.appendChild(folderEl(r));
            if (has(anyway, r.key)) into.appendChild(reasonEl(r));
        };
        var sug = sugOpen() && drawSug(list);
        paintView(!!sug);
        if (sug) { sync(); return; }
        var go = current.filter(going);
        var still = current.filter(function (r) { return !going(r); });
        if (go.length) {
            var head = node('div', 'sd-publish-sec', text('going'));
            head.appendChild(node('em', '', String(go.length)));
            if (go.length > 1) {
                var all = node('button', 'sd-publish-link', text('all'));
                all.type = 'button';
                all.setAttribute('data-sdp-act', 'all');
                head.appendChild(all);
            }
            list.appendChild(head);
            var cards = node('div', 'sd-publish-cards');
            go.forEach(function (r) { put(cards, r, false); });
            list.appendChild(cards);
        }
        if (still.length) {
            if (!go.length) unfold = true;
            var fold = node('div', 'sd-publish-fold');
            fold.appendChild(icon('bi-files'));
            var words = still.length === 1 ? text('still-1') : text('still-n');
            var lt = node('span', 'sd-publish-fold-text');
            // The count in bold, the rest of the sentence as written.
            var at = words.indexOf(still.length === 1 ? '1' : '{n}');
            if (at < 0) lt.textContent = words.replace('{n}', String(still.length));
            else {
                var skip = still.length === 1 ? 1 : 3;
                lt.appendChild(document.createTextNode(words.slice(0, at)));
                lt.appendChild(node('b', '', String(still.length)));
                lt.appendChild(document.createTextNode(words.slice(at + skip)));
            }
            fold.appendChild(lt);
            if (go.length) {
                var tg = node('button', 'sd-publish-btn-ghost', text(unfold ? 'show-less' : 'show-all'));
                tg.type = 'button';
                tg.setAttribute('aria-expanded', unfold ? 'true' : 'false');
                tg.setAttribute('data-sdp-fold', '');
                tg.appendChild(icon(unfold ? 'bi-chevron-up' : 'bi-chevron-down'));
                tg.addEventListener('click', function () {
                    unfold = !unfold;
                    draw();
                    var again = el() && el().querySelector('[data-sdp-fold]');
                    if (again) again.focus();
                });
                fold.appendChild(tg);
            }
            list.appendChild(fold);
            if (unfold) {
                var plain = node('div', 'sd-publish-plains');
                still.forEach(function (r) { put(plain, r, true); });
                list.appendChild(plain);
            }
        }
        sync();
    }

    // The pick view (rows, Select all, the foot actions) or the result view
    // (where the pages went, Done).
    function view(result) {
        var root = el();
        if (!root) return;
        if (result) { openKey = ''; paintView(false); }
        var q = function (sel) { return root.querySelector(sel); };
        ['[data-sdp-pick]', '[data-sdp-list]'].forEach(function (sel) { var n = q(sel); if (n) n.classList.toggle('d-none', result); });
        var res = q('[data-sdp-result]');
        if (res) res.classList.toggle('d-none', !result);
        if (!result) {
            root.classList.remove('is-one');
            var line = q('[data-sdp-result-count]');
            if (line) line.classList.add('d-none');
        }
        // The result view has Done only; the pick view's "More" is shown
        // by sync().
        var more = q('[data-sdp-more]');
        if (more && result) more.classList.add('d-none');
        var go = q('[data-sdp-act="publish"]');
        if (go) go.classList.toggle('d-none', result);
        var done = q('[data-sdp-act="done"]');
        if (done) done.classList.toggle('d-none', !result);
        if (result) {
            ['[data-sdp-hold-note]', '[data-sdp-design-note]'].forEach(function (sel) { var n = q(sel); if (n) n.classList.add('d-none'); });
            var w = q('[data-sdp-checking]');
            if (w) w.classList.add('d-none');
        }
    }

    // The save in flight: the Publish button turns into a progress label,
    // the rows and the other actions wait. The Publish button only looks and
    // reads as off (a second press is turned down by `saving`): `disabled`
    // would take the keyboard focus from it.
    function busy(on) {
        var root = el();
        if (!root) return;
        saving = on;
        // The button's new words are not read out by themselves.
        var said = root.querySelector('[data-sdp-said]');
        if (said) said.textContent = on ? text('busy') : '';
        var go = root.querySelector('[data-sdp-act="publish"]');
        if (go) {
            if (on) {
                go._sdpLabel = go.innerHTML;
                go.textContent = '';
                var sp = document.createElement('span');
                sp.className = 'spinner-border spinner-border-sm me-2';
                sp.setAttribute('aria-hidden', 'true');
                go.appendChild(sp);
                go.appendChild(document.createTextNode(text('busy')));
            } else if (go._sdpLabel) {
                go.innerHTML = go._sdpLabel;
                delete go._sdpLabel;
            }
            go.setAttribute('aria-busy', on ? 'true' : 'false');
            go.classList.toggle('disabled', on);
            if (on) go.setAttribute('aria-disabled', 'true');
            else go.removeAttribute('aria-disabled');
        }
        root.querySelectorAll('[data-sdp-act], [data-sdp-more] > button, [data-sdp-list] input').forEach(function (n) {
            if (on && n !== go) n.disabled = true;
        });
        if (!on) {
            root.querySelectorAll('[data-sdp-act], [data-sdp-more] > button, [data-sdp-list] input').forEach(function (n) { n.disabled = false; });
            draw();
        }
    }

    // The address of a page now on the site, from the editor's helper ('' for
    // none: a page that shows a record has no address of its own).
    function viewUrl(v) {
        if (!v || !bridge || typeof bridge.view !== 'function') return '';
        return String(bridge.view(v.key, v.id) || '');
    }

    // An address as the result shows it: without its scheme, readable.
    function shortUrl(url) {
        try {
            var u = new URL(url, window.location.href);
            var path = u.pathname;
            try { path = decodeURI(path); } catch (e) { /* keep it encoded */ }
            return { href: u.href, shown: u.host + path };
        } catch (e) {
            return { href: url, shown: url };
        }
    }

    // A link opening a page on the site in a new tab.
    function viewLink(url, cls, words) {
        var a = node('a', cls, words);
        a.href = url;
        a.target = '_blank';
        a.rel = 'noopener';
        a.appendChild(icon('bi-box-arrow-up-right'));
        return a;
    }

    // "Copy link": the address on the clipboard, the button reading
    // "Copied" for two seconds. Without the clipboard the address is
    // selected for the keyboard's copy.
    function copyEl(href, shownEl) {
        var b = node('button', 'sd-publish-btn-ghost', '');
        b.type = 'button';
        b.setAttribute('data-sdp-copy', '');
        var words = node('span', '', text('copy'));
        b.appendChild(icon('bi-copy'));
        b.appendChild(words);
        var timer = 0;
        var said = function () {
            words.textContent = text('copied');
            clearTimeout(timer);
            timer = setTimeout(function () { words.textContent = text('copy'); }, 2000);
        };
        var select = function () {
            var range = document.createRange();
            range.selectNodeContents(shownEl);
            var sel = window.getSelection();
            sel.removeAllRanges();
            sel.addRange(range);
        };
        b.addEventListener('click', function () {
            if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
                navigator.clipboard.writeText(href).then(said, select);
            } else {
                select();
            }
        });
        return b;
    }

    // One page put on the site and nothing else to say: a green tile,
    // "{page} is on the site", its address with "Copy link", "Done" and
    // "View page" (the main button, focused, so Enter opens the page).
    function drawOne(res, name, url) {
        var one = node('div', 'sd-publish-one');
        var tile = node('span', 'sd-publish-one-tile');
        tile.setAttribute('aria-hidden', 'true');
        tile.appendChild(icon('bi-check-lg'));
        one.appendChild(tile);
        one.appendChild(node('h4', '', text('one-live').replace('{page}', function () { return name; })));
        one.appendChild(node('p', '', text('just-now')));
        if (url) {
            var a = shortUrl(url);
            var row = node('div', 'sd-publish-adr');
            var shown = node('span', 'sd-publish-url', a.shown);
            shown.title = a.href;
            row.appendChild(shown);
            row.appendChild(copyEl(a.href, shown));
            one.appendChild(row);
        }
        var acts = node('div', 'sd-publish-one-acts');
        var done = node('button', url ? 'sd-publish-btn-line sd-publish-lg' : 'sd-publish-main', text('done'));
        done.type = 'button';
        done.setAttribute('data-sdp-act', 'done');
        acts.appendChild(done);
        var go = url ? viewLink(url, 'sd-publish-main', text('view-page')) : null;
        if (go) {
            go.setAttribute('data-sdp-view', '');
            acts.appendChild(go);
        }
        one.appendChild(acts);
        res.appendChild(one);
        focusSoon(go || done);
    }

    // `design`: the save wrote the design's changed styles or settings too.
    function drawResult(out, design) {
        var root = el();
        var res = root ? root.querySelector('[data-sdp-result]') : null;
        if (!res) return;
        res.textContent = '';
        var sb = setup ? setupEl(setup.done, 'done') : null;
        if (sb) res.appendChild(sb);
        var views = out.views || [];
        var one = out.live.length === 1 && !out.draft.length && !out.kept.length && !out.variant.length;
        root.classList.toggle('is-one', one);
        var line = root.querySelector('[data-sdp-result-count]');
        if (line) {
            line.textContent = (one || !out.live.length) ? '' : (out.live.length === 1 ? text('live-1') : text('live-n').replace('{n}', String(out.live.length)));
            line.classList.toggle('d-none', !line.textContent);
        }
        var styled = design ? node('p', 'sd-publish-design', text('design-live')) : null;
        if (one) {
            drawOne(res, out.live[0], viewUrl(views[0]));
            if (styled) res.appendChild(styled);
            return;
        }
        if (styled) res.appendChild(styled);
        ['live', 'variant', 'draft', 'kept'].forEach(function (k) {
            if (!out[k].length) return;
            res.appendChild(node('div', 'sd-publish-sec sd-publish-result-' + k, text('result-' + k)));
            var list = node('ul', 'sd-publish-lst');
            out[k].forEach(function (name, i) {
                var li = node('li', 'sd-publish-lr');
                li.appendChild(icon(k === 'live' || k === 'variant' ? 'bi-check-circle-fill is-ok' : (k === 'draft' ? 'bi-eye-slash' : 'bi-pencil')));
                li.appendChild(node('span', 'sd-publish-lr-name', name));
                var url = k === 'live' ? viewUrl(views[i]) : '';
                if (url) {
                    var v = viewLink(url, 'sd-publish-btn-ghost', text('view'));
                    v.setAttribute('aria-label', text('view') + ': ' + name);
                    li.appendChild(v);
                }
                list.appendChild(li);
            });
            res.appendChild(list);
        });
        focusSoon(root.querySelector('.sd-publish-foot [data-sdp-act="done"]'));
    }

    // Focus once the result view is shown (drawResult() runs just before).
    function focusSoon(n) {
        if (n) setTimeout(function () { if (n.isConnected && n.offsetParent !== null) n.focus(); }, 0);
    }

    // Closes the sheet, then runs fn: a confirmation it opens must not sit
    // under a dialog still closing.
    function closeThen(fn) {
        var root = el();
        if (root && window.pgUI && root.open) pgUI.dialog.hide(root).then(fn);
        else fn();
    }

    function bind(root) {
        if (root._sdpBound) return;
        root._sdpBound = true;
        if (window.pgUI) {
            pgUI.dialog.on(root, 'hidden', function (e) { if (e.target === root) shut = true; });
            pgUI.dialog.on(root, 'shown', function (e) { if (e.target === root) resume(); });
        }
        root.addEventListener('click', function (e) {
            var b = e.target.closest('[data-sdp-act]');
            if (!b || b.disabled || !bridge) return;
            var act = b.getAttribute('data-sdp-act');
            var rows = current;
            if (act === 'all') {
                // The rows of "Going on the site", where it stands; a
                // second press unticks them.
                var all = rows.filter(function (r) { return going(r) && selectable(r, anyway, blockedKeys()); }).map(function (r) { return r.key; });
                var every = all.every(function (k) { return checked[k]; });
                all.forEach(function (k) { if (every) untick(k); else checked[k] = true; hand[k] = !every; });
                ask(Object.keys(checked));
                draw();
            } else if (act === 'publish') {
                var restyled = designChanged();
                var p = plan(rows, Object.keys(checked), anyway, checkState(), restyled);
                if (!p.save || p.missing || p.waiting || saving || setupWaits(setup)) return;
                // A page without a name: nothing is saved, its field is shown.
                var bare = nameless(current, p.hold).filter(function (k) { return has(naming, k); });
                if (bare.length) {
                    openKey = '';
                    draw();
                    var field = document.getElementById(nameId(bare[0]));
                    if (field) field.focus();
                    return;
                }
                // So for a draft whose folder has to be chosen.
                var homeless = placeless(current, p.publish).filter(function (k) { return has(placing, k); });
                if (homeless.length) {
                    openKey = '';
                    draw();
                    var pick = document.getElementById(folderId(homeless[0]));
                    if (pick) pick.focus();
                    return;
                }
                // The sheet stays open: the button shows the save, then the
                // sheet lists where the pages went. A save that did not run
                // (its reason is shown by the editor) gives the pick back.
                var report = function (reply) {
                    var root = el();
                    if (!saving) return false;
                    if (reply && p.versions.length && bridge.version && typeof bridge.version.publish === 'function') {
                        // The versions go after the save is over: the
                        // editor takes the reply in first (baselines).
                        var vs = saved(p.versions, reply.pages);
                        vrun = { todo: vs.todo, replace: {}, done: vs.done, ask: {}, reply: reply, hold: p.hold, rows: current, design: restyled };
                        setTimeout(versionsNext, 0);
                        return !!(root && root.open);
                    }
                    busy(false);
                    if (!reply) { setupBack(); sync(); return false; }
                    drawResult(outcome(current, reply.pages, p.hold), restyled);
                    view(true);
                    return !!(root && root.open);
                };
                busy(true);
                setupThen(function () { bridge.publish(p.publish, p.hold, report, p.reasons, p.checks); }, function () { report(null); });
            } else if (act === 'again') {
                if (!saving && !vrun) askAgain(unreadKeys(results, checked));
            } else if (act === 'back') {
                // The pick view, its ticks as they were.
                var was = openKey;
                openKey = '';
                draw();
                var its = String(was).replace(/["\\]/g, '\\$&');
                // One blocking finding has no such button: its row's first
                // control then.
                var again = root.querySelector('[data-sdp-result-key="' + its + '"]')
                    || root.querySelector('[data-key="' + its + '"] :is(button, input):not(:disabled)');
                if (again) again.focus();
            } else if (act === 'done') {
                closeThen(function () {});
            } else if (act === 'page-draft') {
                var a = rows.filter(function (r) { return r.active; });
                closeThen(function () { bridge.takeOff(a.map(function (r) { return r.key; })); });
            } else if (act === 'new-version') {
                var v = rows.filter(function (r) { return r.active; });
                if (v.length && bridge.version) closeThen(function () { bridge.version.run(v[0].key); });
            } else if (act === 'all-draft') {
                closeThen(function () { bridge.takeOff(rows.map(function (r) { return r.key; })); });
            }
        });
    }

    // `b.reopen`: the page whose suggestions open again ("Back to Publish"),
    // with the ticks and "Publish anyway" as they were left. Without it the
    // sheet starts fresh.
    function open(b) {
        var root = el();
        if (!root || !b) return false;
        if (saving) { if (window.pgUI) pgUI.dialog.show(root); return true; }
        bridge = b;
        vrun = null;
        view(false);
        current = bridge.rows() || [];
        checked = {};
        if (!b.reopen) { anyway = {}; hand = {}; accepted = {}; typed = {}; }
        recheck = {};
        Object.keys(anyway).forEach(function (k) { recheck[k] = true; });
        naming = {};
        placing = {};
        readNaming();
        readPlacing();
        results = {};
        pending = {};
        shut = false;
        round++;
        openKey = b.reopen ? String(b.reopen) : '';
        // "Back to Publish" to an unchanged page opens the fold.
        unfold = !!openKey && current.some(function (r) { return r.key === openKey && !going(r); });
        cameBack(current, hand, anyway).forEach(function (k) { checked[k] = true; });
        if (openKey && hand[openKey] !== false) checked[openKey] = true;
        // What Publish sets up for the template: asked once a design, kept
        // until it runs.
        var tpl = setupTemplate();
        if (!tpl) setup = null;
        else if (!setup || setup.tpl !== tpl) {
            setup = { tpl: tpl, preview: null, done: null, ran: false, answered: false, choice: '' };
            var mine = setup;
            setupPost(false).then(function (ans) {
                if (setup !== mine) return;
                mine.preview = ans;
                mine.answered = true;
                if (!saving) { drawSetup(); sync(); }
            });
        }
        drawSetup();
        bind(root);
        ask(Object.keys(checked));
        draw();
        if (window.pgUI) pgUI.dialog.show(root);
        return true;
    }

    // A page's result changed inside the sheet (a "Fix", its "Undo", an
    // "Ignore"): the rows are read again (the page may now be changed), the
    // row's result and findings drawn again, and the focus put on `focus`
    // (a selector inside the sheet) when given.
    function update(key, sum, focus) {
        if (!bridge || saving || vrun || !has(results, key)) return;
        results[key] = sum || { state: 'failed' };
        current = bridge.rows() || current;
        readNaming();
        readPlacing();
        if (results[key].state === 'block' && !has(anyway, key)) delete checked[key];
        draw();
        var f = focus && el() ? el().querySelector(focus) : null;
        if (f) f.focus();
    }

    // Closes the sheet: a press on a finding's path selects its element.
    function close() {
        var root = el();
        if (root && window.pgUI && root.open) return pgUI.dialog.hide(root);
        return Promise.resolve();
    }

    return { defaults: defaults, cameBack: cameBack, anywayStays: anywayStays, plan: plan, nameless: nameless, placeless: placeless, saved: saved, outcome: outcome, result: result, relink: relink, waits: setupWaits, going: going,
             unreadKeys: unreadKeys, sugCount: sugCount, sugShows: sugShows, countLine: countLine, open: open, close: close, update: update };
})();
