/**
 * Pinegrap - Enterprise Website Platform
 *
 * Visual Page Editor - the assistant panel.
 *
 * The right column's third tab, Assistant. A designer asks Claude or Pinegrap
 * AI to change what its scope names: the element selected on the canvas
 * (Selection), the whole page (Page) or every page (Whole design). A
 * request for the whole site answers with a set: one proposal a page, shown
 * as one card a page under a head line that applies or dismisses them all. The request goes to the
 * site (api.php, designer/ai_ask) with the tab's tree as it is right now; the
 * answer is a proposal - operations against that tree - that this panel lists
 * under the request. Applying it asks the site to run the operations on the
 * tab's current tree and puts the result in place as one undo step, so Ctrl+Z
 * takes it back and nothing reaches the site before the page is published.
 *
 * Claude works in Anthropic's cloud and answers in minutes; Pinegrap AI is
 * carried on by this panel's own status calls, one model call at a time, so a
 * request to it only moves while an editor or a workspace screen is open (the
 * hourly job picks up the rest).
 *
 * The words come from the server (sdDesign.ai.text, through lang()), the
 * editor's state through StyleDesigner.aiBridge().
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */
(function () {
    'use strict';

    /* The list's pure rules, outside the editor's guard so a test can run
       them without an editor. */

    // The talk as the tab draws it, top to bottom. `lines` are the talk's
    // (oldest first), `requests` the cards of the page; `here` is the talk's
    // head (id, here, here_label). A line asked on this page is a card
    // (its request) or a line under a place line; lines asked elsewhere
    // fold, one row a run of one place ("Orders · 4 lines"); a line with no
    // place stays with the run before it. A card no line names (just
    // asked, or a channel's) comes after the lines. Rows: place, card, line,
    // fold.
    function listTalk(lines, requests, here) {
        var all = [];
        var named = {};
        var rows = [];
        var last = null;
        var fold = null;
        var talk = here || {};

        (lines || []).forEach(function (l) {
            named[l.request] = !!l.request;
            all.push({ order: l.id, sub: 0, line: l });
        });

        (requests || []).forEach(function (r) {
            if (r && !named[r.id]) {
                var mine = r.talk_id && r.message_id && r.talk_id === talk.id;

                all.push({ order: mine ? r.message_id : Infinity, sub: r.id,
                    line: { id: 0, here: true, place: talk.here || '', label: talk.here_label || '', request: r.id } });
            }
        });

        all.sort(function (a, b) { return (a.order - b.order) || (a.sub - b.sub); });

        all.forEach(function (item) {
            var l = item.line;

            if (!l.here && (l.place || fold)) {
                if (fold && (!l.place || fold.place === l.place)) {
                    fold.lines.push(l);
                    return;
                }

                fold = { kind: 'fold', key: l.id, place: l.place, label: l.label, lines: [l] };
                rows.push(fold);
                last = l.place;
                return;
            }

            fold = null;

            if (l.place && l.place !== last) {
                rows.push({ kind: 'place', place: l.place, label: l.label });
            }

            last = l.place || last;
            rows.push(l.request ? { kind: 'card', request: l.request } : { kind: 'line', line: l });
        });

        rows.forEach(function (row) {
            if (row.kind === 'fold') {
                row.count = row.lines.length;
            }
        });

        return rows;
    }

    // The talk's lines with an earlier page joined in, oldest first, none
    // twice.
    function listLines(shown, earlier) {
        var ids = {};

        return (earlier || []).concat(shown || []).filter(function (l) {
            if (!l || ids[l.id]) {
                return false;
            }

            ids[l.id] = true;

            return true;
        }).sort(function (a, b) { return a.id - b.id; });
    }

    // The marks of the lines written while the assistant works, as the
    // site says them now; true when one of them lost its mark, being asked
    // on its own.
    function listMarks(lines, marks) {
        var asked = false;

        (marks || []).forEach(function (m) {
            (lines || []).forEach(function (l) {
                if (l.id === m.id) {
                    asked = asked || (!!l.added && !m.mark);
                    l.added = m.mark || '';
                    l.short = m.short || l.short || '';
                }
            });
        });

        return asked;
    }

    // The Context row's figures for the next request: Conversation is the
    // talk's (its told tokens against the assistant's window); Pages read,
    // Recipes, Tools and Instructions are the newest card's, unless it was asked before
    // the talk's last New conversation.
    function listContext(req, talk) {
        var fresh = !req || (talk && talk.floor && req.message_id && req.message_id <= talk.floor);
        var own = (!fresh && req.context) ? req.context : { kinds: {}, summarised: false };
        var told = (talk && talk.context && talk.window) ? Math.round((Number(talk.context.kinds.conversation) || 0) * 100 / talk.window) : 0;
        var kinds = {
            conversation: (talk && talk.context) ? told : (Number(own.kinds.conversation) || 0),
            pages: Number(own.kinds.pages) || 0,
            recipes: Number(own.kinds.recipes) || 0,
            tools: Number(own.kinds.tools) || 0,
            rules: Number(own.kinds.rules) || 0
        };
        var sum = kinds.conversation + kinds.pages + kinds.recipes + kinds.tools + kinds.rules;

        return { percent: Math.min(100, sum), kinds: kinds, summarised: !!own.summarised || !!(talk && talk.context && talk.context.shortened), fresh: !!fresh };
    }

    // The cards after "Show earlier" (both newest first): the earlier
    // requests go after the shown ones; one already shown is not added again.
    function listWithEarlier(shown, earlier) {
        var ids = {};
        var out = (shown || []).slice();

        out.forEach(function (r) { ids[r.id] = true; });
        (earlier || []).forEach(function (r) {
            if (r && !ids[r.id]) {
                ids[r.id] = true;
                out.push(r);
            }
        });

        return out;
    }

    // Where the list stands once it is drawn again (a status call, an
    // Apply): a reader at its end, or `toEnd` (a new request, a fresh
    // list), goes to the new end; one reading an older card stays there.
    // `before` is the list as it stood ({ top, height, client }), null when
    // nothing was drawn yet.
    function listScrollAfter(before, height, toEnd) {
        if (toEnd || !before || before.height - before.top - before.client <= 24) {
            return height;
        }

        return before.top;
    }

    // The assistant named in front of the words ("@name ..." or "/name ..."),
    // '' for none: a listed one by its handle, Claude and Pinegrap AI by
    // "claude" and "ai". The whole word counts: "@ai-helper" is not "@ai".
    function namedAgent(text, agents) {
        var m = /^\s*[@\/]([a-z][a-z0-9_-]*)(?![^\s,:.;!?])/i.exec(String(text || ''));
        var word = m ? m[1].toLowerCase() : '';
        var found = '';

        (agents || []).forEach(function (a) {
            if (word && word === String(a.handle || a.agent).toLowerCase()) {
                found = a.agent;
            }
        });

        return found;
    }

    // The waiting request the next status call is for, and in how many ms:
    // each at its own pace from its last call (Pinegrap AI's and a model
    // assistant's call carries it on, Claude is only looked in on), the one due first goes first, so
    // an older Claude request never holds a Pinegrap AI one up. `soon` (just
    // asked): in 400 ms, the one not looked in on yet first. `last` is
    // request id => the time of its last call. Null when nothing waits.
    function listPollNext(waiting, last, now, soon) {
        var best = null;

        (waiting || []).forEach(function (r) {
            var at = (last && last[r.id]) || 0;
            var due = soon ? at : (at || now) + (r.agent === 'claude' ? 12000 : 1500);

            if (!best || due < best.due || (due === best.due && r.id < best.req.id)) {
                best = { req: r, due: due };
            }
        });

        return best ? { req: best.req, delay: soon ? 400 : Math.max(0, best.due - now) } : null;
    }

    // The assistant the writing box asks: the one chosen now if it is
    // ready, else the one this browser saved last, else the first ready,
    // '' for none.
    function listAgent(agents, current, saved) {
        var ready = function (agent) {
            return !!agent && (agents || []).some(function (a) { return a.agent === agent && a.ready; });
        };
        var first = (agents || []).filter(function (a) { return a.ready; })[0];

        return ready(current) ? current : (ready(saved) ? saved : (first ? first.agent : ''));
    }

    // The list with a request as the site answers it now in place of its
    // card. One no longer listed is not added: a status call still under
    // way when the Studio went to another page answers for the page left.
    function listReplace(list, req) {
        return (list || []).map(function (r) { return (req && r.id === req.id) ? req : r; });
    }

    // Apply all's answer: the pending proposals for the page on this
    // canvas, which go on the canvas, oldest first (a set may hold more
    // than one for a page).
    function listHere(pages, pageId) {
        return (pages || []).filter(function (p) { return p && p.page_id === pageId && p.status === 'pending' && p.outcome !== 'cut'; })
            .sort(function (a, b) { return a.id - b.id; });
    }

    /* A proposal card's Compare (window.PgDesignerAICompare). */

    // Compare is on every card that has Apply or Apply again: an open
    // proposal, or one applied on the canvas outside a set. A picture's
    // card (Place) has none.
    function compareOffered(p, set) {
        if (!p || p.picture) return false;
        return p.status === 'pending' || (p.status === 'applied' && p.applied_to === 'editor' && !set);
    }

    // The preview follows the card's own Apply: 'canvas' for the tab's page
    // (ai_preview with the tab's tree), 'page' for another page of a set
    // (ai_preview_page, the page as saved), 'other' for any other page,
    // whose Apply refuses.
    function comparePath(p, pageId, set) {
        if (set && p.page_id !== pageId) return 'page';
        return (p.page_id === pageId) ? 'canvas' : 'other';
    }

    // The window's state from the preview's answer.
    function compareState(resp) {
        if (!resp || resp.outcome !== 'would_apply') return 'refused';
        return resp.unchanged ? 'unchanged' : 'apply';
    }

    // Why the window's Apply is off, as a key ('' when it is on): view
    // mode, where a page somebody else has open says the held card's
    // sentence, then another page, the preview's refusal, no change.
    function compareOff(o) {
        if (!o.mayEdit) return o.held ? 'held' : 'view_only';
        if (o.path === 'other') return 'other_page';
        return (o.st === 'refused' || o.st === 'unchanged') ? o.st : '';
    }

    var COMPARE_FIELDS = {
        page: ['page_title', 'page_meta_description', 'page_name', 'page_search', 'page_search_keywords',
            'page_sitemap', 'page_noindex', 'page_nofollow', 'page_meta_tags'],
        design: ['name', 'style_meta_tags']
    };
    var COMPARE_FLAGS = { page_search: true, page_sitemap: true, page_noindex: true, page_nofollow: true };
    var COMPARE_TAGS = { page_meta_tags: true, style_meta_tags: true };

    // A field's value in words: a flag On or Off, a meta tag list as
    // "name = content", nothing as Empty.
    function compareValue(key, v, labels) {
        if (COMPARE_FLAGS[key]) {
            return (v === true || v === 1 || v === '1') ? labels.on : labels.off;
        }

        var text = (v === null || v === undefined) ? '' : String(v);

        if (COMPARE_TAGS[key] && text !== '') {
            try {
                var list = JSON.parse(text);

                if (Array.isArray(list)) {
                    text = list.map(function (row) { return (row && row.name) ? row.name + ' = ' + (row.content || '') : ''; })
                        .filter(Boolean).join(', ');
                }
            } catch (e) { /* kept as written */ }
        }

        return text === '' ? labels.empty : text;
    }

    // The details rows of "What changed": each field the proposal writes, in
    // the settings' order, the page's before the design's, with its name
    // (labels by key), before and after.
    function compareFields(details, before, labels) {
        var out = [];

        ['page', 'design'].forEach(function (kind) {
            var after = (details && details[kind] && typeof details[kind] === 'object') ? details[kind] : {};
            var was = (before && before[kind] && typeof before[kind] === 'object') ? before[kind] : {};

            COMPARE_FIELDS[kind].forEach(function (key) {
                if (Object.prototype.hasOwnProperty.call(after, key)) {
                    out.push({ name: labels[key] || key, before: compareValue(key, was[key], labels), after: compareValue(key, after[key], labels) });
                }
            });
        });

        return out;
    }

    window.PgDesignerAICompare = { offered: compareOffered, path: comparePath, state: compareState, off: compareOff, fields: compareFields };

    // Which of the picked go into the writing box: each once, none already
    // there, as many as the room left under max; over says some were left
    // out for the limit, so the person is told. Pure.
    function attachTake(have, picked, max) {
        var seen = {};
        var take = [];
        var over = false;

        (have || []).forEach(function (a) { seen[a.kind + ':' + a.id] = true; });
        (picked || []).forEach(function (p) {
            var key = p ? p.kind + ':' + p.id : '';

            if (!p || !p.id || seen[key]) {
                return;
            }

            seen[key] = true;

            if ((have || []).length + take.length >= max) {
                over = true;
            } else {
                take.push(p);
            }
        });

        return { take: take, over: over };
    }

    window.PgDesignerAIAttach = { take: attachTake };

    window.PgDesignerAIList = { talk: listTalk, lines: listLines, context: listContext, withEarlier: listWithEarlier, scrollAfter: listScrollAfter, pollNext: listPollNext, agent: listAgent, replace: listReplace, here: listHere, marks: listMarks };

    var cfg = (window.sdDesign && window.sdDesign.ai) ? window.sdDesign.ai : null;

    // StyleDesigner is a top-level const: a global binding, not a property
    // of window.
    var editor = (typeof StyleDesigner !== 'undefined') ? StyleDesigner : null;

    if (!cfg || !cfg.enabled || !editor || typeof editor.aiBridge !== 'function') {
        return;
    }

    var B = null;
    // "Watch my screen" (designer_ai_watch.js), once the tab is built.
    var watch = null;
    var TEXT = cfg.text || {};
    var AGENT_KEY = 'pg_sd_ai_agent';

    var state = {
        open: false,
        // Set by the start's "Fix what is found": Send gathers the Studio's
        // findings and asks with them; emptying the box drops it.
        found: false,
        pageId: 0,
        loaded: false,
        loading: false,
        agents: [],
        agent: '',
        requests: [],
        // 'selection', 'page' or 'site' (Whole design).
        scope: 'page',
        // What the last Send was refused with, drawn as a note at the end
        // of the conversation: { text, retry }.
        refusal: null,
        showAll: {},
        setBusy: {},
        pollTimer: null,
        lookTimer: null,
        polling: false,
        // Request id => when its last status call came back.
        polled: {},
        sending: false,
        problem: '',
        syncTimer: null,
        lastTarget: '',
        // Today and This month of the licence's allowance (ai_state), null
        // when AI is not part of the licence.
        usage: null,
        ctxOpen: false,
        // The assistant whose row says who gives its permission, after a
        // press by a person who may not give it.
        askAdmin: '',
        ringOpen: false,
        // The chips of the writing box: { kind: 'file' | 'folder', id, name,
        // type, picture, thumb, count }; one being uploaded has no id yet.
        attachments: [],
        // The browser checks running now: proposal id => { done, total }.
        checking: {},
        // The values a card's checkboxes leave out of its Apply
        // (move_to_variables): proposal id => { pick => true }.
        unpicked: {},
        // The person's talk with the chosen assistant (ai_state): its id,
        // the page's place and words, its last New conversation (floor),
        // Context and the window.
        talk: null,
        // The talk's lines since its last New conversation, oldest first.
        lines: [],
        // Earlier lines than the list's oldest are left ("Show earlier").
        more: false,
        // The folded runs opened: the first line's id => true.
        folds: {},
        // The next draw of the list goes to its end (a new request, a
        // fresh list); otherwise a reader keeps their place.
        toEnd: true,
        // "Show earlier" is being asked.
        earlier: false,
        // The note of a person whose "May use assistants" is off (ai_state's
        // off_note), '' otherwise.
        off: ''
    };

    var el = {};

    function t(key, vars) {
        var s = (TEXT[key] !== undefined) ? String(TEXT[key]) : key;

        if (vars) {
            Object.keys(vars).forEach(function (name) {
                s = s.split('{' + name + '}').join(String(vars[name]));
            });
        }

        return s;
    }

    function esc(s) {
        return String(s === null || s === undefined ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    function bridge() {
        if (!B) {
            B = editor.aiBridge();
        }

        return B;
    }

    // The letter pressed with Ctrl or Cmd alone, '' for any other key; read
    // as the editor's own shortcuts are, so on a keyboard without Latin
    // letters by the key's place.
    function ctrlLetter(e) {
        return ((e.ctrlKey || e.metaKey) && !e.shiftKey && !e.altKey) ? bridge().keyLetter(e) : '';
    }

    function storeGet(key) {
        try { return window.localStorage.getItem(key) || ''; } catch (e) { return ''; }
    }

    function storeSet(key, value) {
        try { window.localStorage.setItem(key, value); } catch (e) { /* private window */ }
    }

    function toast(html, kind, ms) {
        var b = bridge();

        if (b && typeof b.toast === 'function') {
            b.toast(html, kind || 'info', ms || 5000);
        }
    }

    /* ------------------------------------------------------------------
       The panel
       ------------------------------------------------------------------ */

    // The rows of the start: each writes a first sentence into the box and
    // nothing runs before Send. A row is drawn only once the tool it needs
    // has landed; later rows join this list.
    // A row with full: true is a designer's: a content-level user never
    // sees it.
    var STARTS = [
        { key: 'fix', icon: 'bi-magic', label: 'start_fix', text: { selection: 'start_fix_selection', page: 'start_fix_page', site: 'start_fix_site' } },
        // "Fix what is found": the Studio's own findings go with the words.
        { key: 'found', icon: 'bi-bug', label: 'start_found', found: true, text: { selection: 'start_found_page', page: 'start_found_page', site: 'start_found_site' } },
        { key: 'page_details', icon: 'bi-card-text', label: 'start_page_details', text: { selection: 'start_page_details_page', page: 'start_page_details_page', site: 'start_page_details_site' } },
        { key: 'design_details', icon: 'bi-gear', label: 'start_design_details', full: true, text: { selection: 'start_design_details_text', page: 'start_design_details_text', site: 'start_design_details_text' } },
        { key: 'picture', icon: 'bi-image', label: 'start_picture', text: { selection: 'start_picture_selection', page: 'start_picture_page', site: 'start_picture_page' } },
        // "Bind this list to …": the sentence is the person's to end.
        { key: 'bind_list', icon: 'bi-database', label: 'start_bind_list', text: { selection: 'start_bind_list_text', page: 'start_bind_list_page', site: 'start_bind_list_page' } },
        // "Move values to variables": the page's repeated values, picked on the card.
        { key: 'move_to_variables', icon: 'bi-braces', label: 'start_move_vars', text: { selection: 'start_move_vars_text', page: 'start_move_vars_text', site: 'start_move_vars_text' } }
    ];

    // The rows this person is offered.
    function starts() {
        var b = bridge();
        var full = !!(b && typeof b.full === 'function' && b.full());

        return STARTS.filter(function (row) { return full || !row.full; });
    }

    // Under 300 px the start shows this many rows and "More".
    var NARROW_ROWS = 4;

    function build() {
        if (el.panel) {
            return true;
        }

        var b = bridge();
        var pane = b && typeof b.pane === 'function' ? b.pane() : null;

        if (!pane) {
            return false;
        }

        var panel = document.createElement('section');
        panel.className = 'sd-ai-panel';
        panel.id = 'sd-ai-panel';
        panel.setAttribute('aria-label', t('title'));
        panel.innerHTML =
            // "Conversations" ends the Context row.
            '<div class="sd-ai-top"><button type="button" class="sd-ai-ctx" aria-expanded="false" aria-controls="sd-ai-ctxo"></button>' +
            // "Watch my screen": the panel column's own button and menu.
            ((cfg.watch && cfg.watch.html) || '') +
            '<button type="button" class="sd-ai-past" title="' + esc(t('conversations')) + '" aria-label="' + esc(t('conversations')) + '"><span class="bi bi-clock-history" aria-hidden="true"></span></button></div>' +
            '<div class="sd-ai-ctxo" id="sd-ai-ctxo" hidden></div>' +
            // "Read my plans" and, while it is on, its sign
            // (pg_assistant_plans.js).
            '<div class="sd-ai-plans" hidden></div>' +
            '<div class="sd-ai-reading" hidden></div>' +
            // "Watching this screen" with Stop, while the switch is on.
            '<div class="pg-assistant-context sd-ai-watching" hidden></div>' +
            '<div class="sd-ai-scope" role="radiogroup" aria-label="' + esc(t('scope')) + '">' +
                '<button type="button" role="radio" class="sd-ai-scope-opt" data-scope="selection"><span class="bi bi-cursor" aria-hidden="true"></span>' + esc(t('scope_selection')) + '</button>' +
                '<button type="button" role="radio" class="sd-ai-scope-opt" data-scope="page"><span class="bi bi-file-earmark" aria-hidden="true"></span>' + esc(t('scope_page')) + '</button>' +
                (b.full() ? '<button type="button" role="radio" class="sd-ai-scope-opt" data-scope="site" aria-label="' + esc(t('scope_site')) + '"><span class="bi bi-collection" aria-hidden="true"></span>' +
                    '<span class="sd-ai-scope-wide">' + esc(t('scope_site')) + '</span><span class="sd-ai-scope-short" aria-hidden="true">' + esc(t('scope_site_short')) + '</span></button>' : '') +
            '</div>' +
            '<div class="sd-ai-target"></div>' +
            // "Build the site from a description": its question, then the
            // run's line with Stop (style_designer_siterun.js).
            '<div class="sd-ai-site" aria-live="polite"></div>' +
            '<div class="sd-ai-list" aria-live="polite"></div>' +
            // Not a <form>: the panel's shortcut handler (Ctrl+S in
            // backend.js) submits the form around the focused field natively,
            // which would navigate the editor away with the tab unsaved.
            '<div class="sd-ai-compose" role="group" aria-label="' + esc(t('title')) + '">' +
                '<div class="sd-ai-chips" hidden></div>' +
                '<label class="visually-hidden" for="sd-ai-input">' + esc(t('placeholder')) + '</label>' +
                '<textarea id="sd-ai-input" class="sd-ai-input" rows="2" maxlength="4000" placeholder="' + esc(t('placeholder')) + '"></textarea>' +
                '<div class="sd-ai-row">' +
                    (attachOffered() ? '<div class="sd-ai-plus-wrap">' +
                        '<button type="button" class="sd-ai-plus" aria-haspopup="menu" aria-expanded="false" aria-label="' + esc(t('attach')) + '" title="' + esc(t('attach')) + '"><span class="bi bi-plus-lg" aria-hidden="true"></span></button>' +
                        '<div class="sd-ai-plus-menu" role="menu" hidden>' +
                            (uploadOffered() ? '<button type="button" role="menuitem" class="sd-ai-agent" data-attach="upload"><span class="bi bi-upload" aria-hidden="true"></span>' + esc(t('attach_upload')) + '<small class="sd-ai-key">Ctrl+U</small></button>' : '') +
                            '<button type="button" role="menuitem" class="sd-ai-agent" data-attach="file"><span class="bi bi-file-earmark-image" aria-hidden="true"></span>' + esc(t('attach_file')) + '</button>' +
                            '<button type="button" role="menuitem" class="sd-ai-agent" data-attach="folder"><span class="bi bi-folder2-open" aria-hidden="true"></span>' + esc(t('attach_folder')) + '</button>' +
                        '</div>' +
                        '<input type="file" class="sd-ai-file" multiple hidden tabindex="-1">' +
                    '</div>' : '') +
                    '<div class="sd-ai-agent-wrap">' +
                        '<button type="button" class="sd-ai-agent-btn" aria-haspopup="menu" aria-expanded="false" title="' + esc(t('agent_hint')) + '"></button>' +
                        '<div class="sd-ai-agent-menu" role="menu" hidden></div>' +
                    '</div>' +
                    '<span class="sd-ai-sp"></span>' +
                    '<div class="sd-ai-ring-wrap">' +
                        '<button type="button" class="sd-ai-ring" aria-haspopup="dialog" aria-expanded="false" aria-controls="sd-ai-usg"></button>' +
                        '<div class="sd-ai-usg" id="sd-ai-usg" role="dialog" aria-label="' + esc(t('usage_hint')) + '" hidden></div>' +
                    '</div>' +
                    '<button type="button" class="sd-ai-send sd-ai-stop sd-ai-halt" title="' + esc(t('stop')) + '" aria-label="' + esc(t('stop')) + '" hidden><span class="bi bi-stop-fill" aria-hidden="true"></span></button>' +
                    '<button type="button" class="sd-ai-send sd-ai-go" title="' + esc(t('send')) + ' (Ctrl+Enter)" aria-label="' + esc(t('send')) + '"><span class="bi bi-arrow-up" aria-hidden="true"></span></button>' +
                '</div>' +
            '</div>' +
            '<p class="sd-ai-hint" hidden>' + esc(t('hint_working')) + '</p>';

        pane.appendChild(panel);

        el.panel = panel;
        el.scope = panel.querySelector('.sd-ai-scope');
        el.list = panel.querySelector('.sd-ai-list');
        el.site = panel.querySelector('.sd-ai-site');
        el.form = panel.querySelector('.sd-ai-compose');
        el.target = panel.querySelector('.sd-ai-target');
        el.agentBtn = panel.querySelector('.sd-ai-agent-btn');
        el.agentMenu = panel.querySelector('.sd-ai-agent-menu');
        el.input = panel.querySelector('.sd-ai-input');
        el.send = panel.querySelector('.sd-ai-go');
        el.halt = panel.querySelector('.sd-ai-halt');
        el.hint = panel.querySelector('.sd-ai-hint');
        el.ctx = panel.querySelector('.sd-ai-ctx');
        el.ctxOpen = panel.querySelector('.sd-ai-ctxo');
        el.plans = panel.querySelector('.sd-ai-plans');
        el.reading = panel.querySelector('.sd-ai-reading');
        el.ring = panel.querySelector('.sd-ai-ring');
        el.usage = panel.querySelector('.sd-ai-usg');
        el.chips = panel.querySelector('.sd-ai-chips');
        el.plus = panel.querySelector('.sd-ai-plus');
        el.plusMenu = panel.querySelector('.sd-ai-plus-menu');
        el.file = panel.querySelector('.sd-ai-file');
        el.top = panel.querySelector('.sd-ai-top');
        el.past = panel.querySelector('.sd-ai-past');
        el.past.addEventListener('click', openConversations);
        watch = cfg.watch ? window.PgAiWatch.attach({
            panel: panel, words: cfg.watch.words, bridge: bridge, post: post,
            sees: function () { return state.agents.some(function (a) { return a.agent === state.agent && a.sees_screen; }); },
            waits: function () { return state.open && waiting().length > 0; }
        }) : null;

        if (el.plus) {
            el.plus.addEventListener('click', function () { plusMenu(el.plusMenu.hidden); });
            el.plusMenu.addEventListener('click', function (e) {
                var btn = e.target.closest && e.target.closest('[data-attach]');

                if (btn) {
                    plusMenu(false);
                    attach(btn.getAttribute('data-attach'));
                }
            });
            el.plusMenu.addEventListener('keydown', function (e) { menuKeys(e, el.plusMenu, function () { plusMenu(false); el.plus.focus(); }); });
            el.file.addEventListener('change', function () {
                var files = Array.prototype.slice.call(el.file.files || []);
                el.file.value = '';
                upload(files);
            });
            el.chips.addEventListener('click', function (e) {
                var x = e.target.closest && e.target.closest('[data-unattach]');

                if (e.target.closest && e.target.closest('[data-unfound]')) {
                    state.found = false;
                    drawChips();
                    el.input.focus();
                    return;
                }

                if (x) {
                    state.attachments.splice(parseInt(x.getAttribute('data-unattach'), 10), 1);
                    drawChips();
                    el.input.focus();
                }
            });
        }

        el.ctx.addEventListener('click', function () {
            state.ctxOpen = !state.ctxOpen;
            drawContext();
        });
        el.ctxOpen.addEventListener('click', function (e) {
            var btn = e.target.closest && e.target.closest('[data-act="compress"]');
            var fresh = e.target.closest && e.target.closest('[data-act="new-conversation"]');

            if (btn) {
                compress(btn);
            } else if (fresh) {
                newConversation(fresh);
            }
        });
        el.ring.addEventListener('click', function () {
            state.ringOpen = !state.ringOpen;
            drawContext();
        });
        panel.addEventListener('keydown', function (e) {
            // Ctrl+U: Upload a file, anywhere in the tab.
            if (ctrlLetter(e) === 'u' && el.file && uploadOffered()) {
                e.preventDefault();
                e.stopPropagation();
                attach('upload');
                return;
            }

            if (e.key === 'Escape' && state.ringOpen) {
                e.preventDefault();
                e.stopPropagation();
                state.ringOpen = false;
                drawContext();
                el.ring.focus();
            }
        });

        el.send.addEventListener('click', function (e) {
            e.preventDefault();

            var req = !state.sending && running();

            if (req && !takesLines()) {
                cancel(req);
            } else {
                send();
            }
        });

        el.halt.addEventListener('click', function (e) {
            e.preventDefault();

            var req = running();

            if (req) {
                cancel(req);
            }
        });

        el.input.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) {
                e.preventDefault();
                send();
            } else if (ctrlLetter(e) === 'j') {
                // Ctrl+J goes back to Options from the box as well; the
                // editor's own key handler leaves a text field alone.
                e.preventDefault();
                close();
            }
        });

        // "@claude ...", "@ai ..." or a model assistant's own name at the
        // start picks who answers.
        el.input.addEventListener('input', function () {
            var agent = namedAgent(el.input.value, state.agents);

            if (state.found && !el.input.value.trim()) {
                state.found = false;
                drawChips();
            }

            if (agent && agent !== state.agent && agentReady(agent)) {
                state.agent = agent;
                drawAgents();
            }

            el.form.classList.toggle('sd-ai-typed', el.input.value.trim() !== '');
        });

        el.input.addEventListener('focus', function () {
            el.form.classList.add('sd-ai-focus');
            drawTarget();
        });
        el.input.addEventListener('blur', function () { el.form.classList.remove('sd-ai-focus'); });

        el.list.addEventListener('click', onListClick);
        // A value's checkbox on a card that moves values to variables.
        el.list.addEventListener('change', function (e) {
            var box = e.target.closest ? e.target.closest('[data-pick]') : null;
            var card = box ? box.closest('[data-proposal]') : null;

            if (card) {
                var id = card.getAttribute('data-proposal');
                var left = state.unpicked[id] = state.unpicked[id] || {};

                if (box.checked) {
                    delete left[box.getAttribute('data-pick')];
                } else {
                    left[box.getAttribute('data-pick')] = true;
                }
            }
        });
        el.site.addEventListener('click', onSiteClick);
        el.scope.addEventListener('click', onScopeClick);
        el.scope.addEventListener('keydown', onScopeKey);
        el.agentBtn.addEventListener('click', function () { agentMenu(el.agentMenu.hidden); });
        el.agentMenu.addEventListener('click', onAgentClick);
        el.agentMenu.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                e.preventDefault();
                e.stopPropagation();
                agentMenu(false);
                el.agentBtn.focus();
            }
        });
        // A press on a box's plain text leaves the focus on the page's body,
        // and the key would close the panel under the open box instead.
        document.addEventListener('keydown', function (e) {
            if (e.key !== 'Escape' || document.activeElement !== document.body || document.querySelector('dialog[open]')) {
                return;
            }

            if (!el.agentMenu.hidden) {
                agentMenu(false);
                el.agentBtn.focus();
            } else if (el.plusMenu && !el.plusMenu.hidden) {
                plusMenu(false);
                el.plus.focus();
            } else if (state.ringOpen) {
                state.ringOpen = false;
                drawContext();
                el.ring.focus();
            } else {
                return;
            }
            e.preventDefault();
        }, true);
        document.addEventListener('mousedown', function (e) {
            if (!el.agentMenu.hidden && !(e.target.closest && e.target.closest('.sd-ai-agent-wrap'))) {
                agentMenu(false);
            }

            if (el.plusMenu && !el.plusMenu.hidden && !(e.target.closest && e.target.closest('.sd-ai-plus-wrap'))) {
                plusMenu(false);
            }

            if (state.ringOpen && !(e.target.closest && e.target.closest('.sd-ai-ring-wrap'))) {
                state.ringOpen = false;
                drawContext();
            }
        });

        // The talk may have been read before the tab was built.
        drawPlans();

        return true;
    }

    /* ------------------------------------------------------------------
       Attachments: the "+" of the writing box
       ------------------------------------------------------------------ */

    // The picker of the file manager (pg_picker.js) is printed by the
    // editor's screen; without it the "+" is not drawn.
    function attachOffered() {
        return !!(window.pgPicker && typeof window.pgPicker.open === 'function');
    }

    function pickerConf() {
        var node = document.getElementById('pg_picker_config');

        try { return node ? (JSON.parse(node.textContent) || {}) : {}; } catch (e) { return {}; }
    }

    function uploadOffered() {
        var c = pickerConf();

        return attachOffered() && !!c.endpoint && !!c.token;
    }

    function attachMax() {
        return parseInt(cfg.attachMax, 10) || 6;
    }

    function attachRoom() {
        return Math.max(0, attachMax() - state.attachments.length);
    }

    function attachFull() {
        toast(esc(t('attach_full', { n: attachMax() })), 'warning');
    }

    function plusMenu(on) {
        el.plusMenu.hidden = !on;
        el.plus.setAttribute('aria-expanded', on ? 'true' : 'false');
        el.plus.classList.toggle('sd-ai-plus-on', !!on);

        if (on) {
            var first = el.plusMenu.querySelector('button');

            if (first) {
                first.focus();
            }
        }
    }

    // Arrows move over a menu's rows; Escape closes it.
    function menuKeys(e, menu, close) {
        var rows = Array.prototype.slice.call(menu.querySelectorAll('button:not([disabled])'));
        var at = rows.indexOf(document.activeElement);

        if (e.key === 'Escape') {
            e.preventDefault();
            e.stopPropagation();
            close();
        } else if ((e.key === 'ArrowDown' || e.key === 'ArrowUp') && rows.length) {
            e.preventDefault();
            rows[(at + (e.key === 'ArrowDown' ? 1 : rows.length - 1)) % rows.length].focus();
        }
    }

    function attach(how) {
        // The box takes nothing while the page cannot be asked about.
        if (state.problem !== '') {
            return;
        }

        if (!attachRoom()) {
            attachFull();
            return;
        }

        if (how === 'upload') {
            el.file.click();
            return;
        }

        window.pgPicker.open(how === 'folder' ? { kind: 'file', folders: true } : { kind: 'file', multiple: true }).then(function (picked) {
            var list = !picked ? [] : (how === 'folder' ? [{ kind: 'folder', id: picked.folder }] : [].concat(picked).map(function (item) { return { kind: 'file', id: item.id }; }));
            var pick = attachTake(state.attachments, list, attachMax());
            var over = pick.over;

            return Promise.all(pick.take.map(function (entry) {
                return post('ai_attach_check', entry).then(function (resp) { add(resp.attachment); }, function (err) {
                    toast(esc(problem(err)), 'error', 8000);
                });
            })).then(function () {
                if (over) {
                    attachFull();
                }
            });
        }).then(function () { el.input.focus(); });
    }

    // A chip checked by the server: refused past the limit, as an upload
    // may have filled the box while the check was on its way.
    function add(item) {
        if (!item || state.attachments.some(function (a) { return a.kind === item.kind && a.id === item.id; })) {
            return;
        }

        if (!attachRoom()) {
            attachFull();
            return;
        }

        state.attachments.push(item);
        drawChips();
    }

    // "Upload a file": into the design's folder, made at the first upload,
    // through the picker's own upload, which keeps the File Manager's rules.
    function upload(files) {
        if (files.length > attachRoom()) {
            attachFull();
        }

        files = files.slice(0, attachRoom());

        if (!files.length) {
            return;
        }

        var c = pickerConf();
        var waiting = files.map(function (file) { return { kind: 'file', id: 0, name: file.name, uploading: true }; });

        waiting.forEach(function (w) { state.attachments.push(w); });
        drawChips();

        var drop = function (w) {
            var i = state.attachments.indexOf(w);

            if (i >= 0) {
                state.attachments.splice(i, 1);
            }
        };

        post('ai_attach_folder', { page_id: state.pageId, component_id: componentAlone() }).then(function (resp) {
            var chain = Promise.resolve();

            files.forEach(function (file, i) {
                chain = chain.then(function () {
                    return sendFile(c, file, resp.folder).then(function (item) {
                        return post('ai_attach_check', { kind: 'file', id: item.id });
                    }).then(function (checked) {
                        var at = state.attachments.indexOf(waiting[i]);

                        if (at >= 0) {
                            state.attachments[at] = checked.attachment;
                        }
                    }, function (err) {
                        drop(waiting[i]);
                        toast(esc(file.name + ': ' + (err && err.message ? err.message : problem(err))), 'error', 8000);
                    }).then(drawChips);
                });
            });

            return chain;
        }).catch(function (err) {
            waiting.forEach(drop);
            drawChips();
            toast(esc(problem(err)), 'error', 8000);
        });
    }

    function sendFile(c, file, folder) {
        return new Promise(function (resolve, reject) {
            var xhr = new XMLHttpRequest(), data = new FormData();

            data.append('token', c.token || '');
            data.append('file', file, file.name);
            xhr.open('POST', c.endpoint + '?kind=file&request=upload&folder=' + encodeURIComponent(folder));
            xhr.setRequestHeader('Accept', 'application/json');
            xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
            xhr.addEventListener('load', function () {
                var body = {};

                try { body = JSON.parse(xhr.responseText) || {}; } catch (e) { body = {}; }

                if (xhr.status === 200 && body.item) {
                    resolve(body.item);
                } else {
                    reject(new Error(body.error || t('attach_failed')));
                }
            });
            xhr.addEventListener('error', function () { reject(new Error(t('attach_failed'))); });
            xhr.send(data);
        });
    }

    // Chips: in the box with a way to take each out, over the person's
    // words without one.
    function chipsHtml(list, removable) {
        if (!list.length) {
            return '';
        }

        return '<div class="sd-ai-atts">' + list.map(function (a, i) {
            var lead = a.uploading ? '<span class="sd-ai-att-spin" aria-hidden="true"></span>'
                : (a.kind === 'folder' ? '<span class="bi bi-folder2" aria-hidden="true"></span>'
                    : (a.thumb ? '<img class="sd-ai-att-th" src="' + esc(a.thumb) + '" alt="">' : '<span class="bi ' + (a.picture ? 'bi-file-earmark-image' : 'bi-file-earmark') + '" aria-hidden="true"></span>'));
            var more = a.uploading ? ' <em>· ' + esc(t('attach_uploading')) + '</em>'
                : (a.kind === 'folder' ? ' <em>· ' + esc(a.count === 1 ? t('attach_one_file') : t('attach_files', { n: a.count })) + '</em>' : '');

            return '<span class="sd-ai-att" title="' + esc(a.name) + '">' + lead + '<span class="sd-ai-att-name">' + esc(a.name) + '</span>' + more +
                (removable && !a.uploading ? '<button type="button" class="sd-ai-att-x" data-unattach="' + i + '" aria-label="' + esc(t('attach_remove', { name: a.name })) + '"><span class="bi bi-x-lg" aria-hidden="true"></span></button>' : '') +
                '</span>';
        }).join('') + '</div>';
    }

    // The chip saying the Studio's findings go with the request; its x
    // leaves them out.
    function foundChip() {
        return '<div class="sd-ai-atts"><span class="sd-ai-att sd-ai-att-found" title="' + esc(t('found_chip')) + '"><span class="bi bi-bug" aria-hidden="true"></span><span class="sd-ai-att-name">' + esc(t('found_chip')) + '</span>' +
            '<button type="button" class="sd-ai-att-x" data-unfound="1" aria-label="' + esc(t('attach_remove', { name: t('found_chip') })) + '"><span class="bi bi-x-lg" aria-hidden="true"></span></button></span></div>';
    }

    function drawChips() {
        if (!el.chips) {
            return;
        }

        el.chips.innerHTML = chipsHtml(state.attachments, true) + (state.found ? foundChip() : '');
        el.chips.hidden = !state.attachments.length && !state.found;
        el.form.classList.toggle('sd-ai-waiting-upload', state.attachments.some(function (a) { return a.uploading; }));
    }

    function agentMenu(on) {
        el.agentMenu.hidden = !on;
        el.agentBtn.setAttribute('aria-expanded', on ? 'true' : 'false');

        if (on) {
            var first = el.agentMenu.querySelector('[aria-checked="true"]:not([disabled])') || el.agentMenu.querySelector('button:not([disabled])');

            if (first) {
                first.focus();
            }
        }
    }

    // Opens the tab, on element `nodeId` when one is given.
    function open(nodeId) {
        var b = bridge();

        if (!b) {
            return;
        }

        if (nodeId) {
            b.select(nodeId);
            state.scope = 'selection';
            state.scopeSet = true;
        }

        b.showTab();
        shown();
    }

    // The tab came into sight (the core's _sdRcolShow()).
    function shown() {
        if (!build()) {
            return;
        }

        var b = bridge();

        // With nothing selected the scope starts on Page.
        if (!state.scopeSet && state.scope !== 'site') {
            state.scope = (b && b.selected()) ? 'selection' : 'page';
        }

        state.scopeSet = false;

        var wasOpen = state.open;

        state.open = true;
        setButton(true);
        drawScope();

        // The tab may have changed since the panel was last open.
        var page = b ? b.page() : null;
        var pageId = page ? page.page_id : 0;

        if (!state.loaded || pageId !== state.pageId) {
            load();
        } else {
            draw();

            // Read already: the stamp is written at once all the same, as
            // opening the panel column writes it.
            if (!wasOpen) {
                post('ai_tab_open').catch(function () {});
            }
        }

        clearInterval(state.syncTimer);
        // The target follows the canvas selection while the tab is open.
        state.syncTimer = setInterval(syncWithEditor, 700);

        if (!wasOpen) {
            setTimeout(function () { el.input.focus(); }, 30);
        }
    }

    // The column went to another tab.
    function hidden() {
        var wasOpen = state.open;

        state.open = false;

        // Out of sight the bell rings again for the next answer, as when the
        // panel column is shut.
        if (wasOpen) {
            post('ai_tab_open', { assistant_open: 0 }).catch(function () {});
        }

        setButton(false);
        clearInterval(state.syncTimer);

        if (el.agentMenu) {
            agentMenu(false);
        }
    }

    function close() {
        var b = bridge();

        if (b) {
            b.hideTab();
        }

        hidden();
    }

    function toggle() {
        var b = bridge();

        if (b && b.shown()) {
            close();
        } else {
            open();
        }
    }

    function setButton(on) {
        var btn = document.getElementById('sd-ai-btn');

        if (btn) {
            btn.setAttribute('aria-expanded', on ? 'true' : 'false');
            btn.classList.toggle('active', !!on);
        }
    }

    function setBusyDot() {
        var btn = document.getElementById('sd-ai-btn');

        if (btn) {
            btn.classList.toggle('sd-ai-busy', waiting().length > 0);
        }
    }

    function syncWithEditor() {
        var b = bridge();
        var page = b ? b.page() : null;
        var pageId = page ? page.page_id : 0;

        if (pageId !== state.pageId) {
            load();
            return;
        }

        drawTarget();
    }

    /* ------------------------------------------------------------------
       Talking to the site
       ------------------------------------------------------------------ */

    // A failure the panel can put in words: `kind` is 'server' (the site's
    // own sentence), 'unreadable' (an answer that is not the JSON asked for)
    // or 'unreached' (no answer at all).
    function failure(message, kind) {
        var err = new Error(message);

        err.pgKind = kind;

        return err;
    }

    // The browser's own words stay for whoever opens the console.
    function report(sub, what) {
        var con = window.console;

        if (con && typeof con.warn === 'function') {
            con.warn('Assistant: ' + sub + ' answer could not be read', what);
        }
    }

    // The editor's post rejects with the browser's parse text when the
    // answer is not JSON (a PHP message printed in front of it, a server's
    // error page, an empty body) and with a network error when none comes.
    // Neither means anything to the person, so each carries the panel's own
    // sentence instead; a JSON error keeps the site's.
    function post(sub, extra) {
        var b = bridge();

        extra = extra || {};

        // The tab in sight counts as the Assistant open: each call keeps the
        // person's stamp, as the panel column's readings do, so an answer
        // read here rings no bell and sends no push.
        if (state.open && extra.assistant_open === undefined) {
            extra.assistant_open = 1;
        }

        return b.post(sub, extra).then(function (resp) {
            if (resp && resp.status === 'success') {
                return resp;
            }

            if (resp && typeof resp.message === 'string' && resp.message !== '') {
                var refused = failure(resp.message, 'server');

                refused.code = resp.code || '';
                throw refused;
            }

            report(sub, resp);
            throw failure(t('unreadable'), 'unreadable');
        }, function (err) {
            report(sub, err);

            if (err && err.name === 'SyntaxError') {
                throw failure(t('unreadable'), 'unreadable');
            }

            throw failure(t('unreached'), 'unreached');
        });
    }

    // What a failed call shows. An error thrown while the answer was being
    // used means the answer was not what the panel reads.
    function problem(err) {
        if (err && err.pgKind) {
            return err.message;
        }

        report('', err);

        return t('unreadable');
    }

    // What a failed Apply shows: the site's sentence or the missing answer
    // as they are; an answer that could not be read says that the change was
    // not applied and the proposal stays to be tried again.
    function applyProblem(err) {
        if (err && (err.pgKind === 'server' || err.pgKind === 'unreached')) {
            return err.message;
        }

        if (err && err.pgKind === 'unreadable') {
            return t('apply_unreadable');
        }

        report('ai_apply', err);

        return t('apply_failed');
    }

    // The tree in an Apply answer, which is JSON in a JSON string.
    function answerTree(resp) {
        var tree = null;

        try {
            tree = JSON.parse(resp.tree);
        } catch (e) {
            report('ai_apply', e);
        }

        if (!tree || typeof tree !== 'object') {
            throw failure(t('unreadable'), 'unreadable');
        }

        return tree;
    }

    // Claude and Pinegrap AI were both taken out of the Workspace while the
    // editor was open: the assistant leaves the editor once nothing is left
    // waiting.
    function retireIfUnset() {
        if (state.agents.length || waiting().length) {
            return false;
        }

        if (state.open) {
            hidden();
        }

        var b = bridge();

        if (b && typeof b.retire === 'function') {
            b.retire();
        }

        var btn = document.getElementById('sd-ai-btn');

        if (btn) {
            btn.hidden = true;
        }

        window.PgDesignerAI = null;

        return true;
    }

    // The shared component the editor holds on its own, 0 for none: its tab
    // has no page to ask about (pg_design_ai_alone()).
    function componentAlone() {
        var b = bridge();

        return (b && typeof b.component === 'function') ? b.component() : 0;
    }

    function load() {
        var b = bridge();
        var page = b ? b.page() : null;

        state.pageId = page ? page.page_id : 0;
        state.loading = true;
        state.toEnd = true;
        draw();

        post('ai_state', { page_id: state.pageId, component_id: componentAlone(), proposal_id: linkedId(), agent: state.agent || storeGet(AGENT_KEY) || '' }).then(function (resp) {
            state.loaded = true;
            state.loading = false;
            state.agents = resp.agents || [];
            state.problem = resp.page_ok ? '' : (resp.problem || '');
            state.problemPage = resp.problem_page || null;
            state.usage = resp.usage || null;
            // "May use assistants" switched off for the person: the note
            // stands in place of the writing box.
            state.off = resp.switched_off ? String(resp.off_note || '') : '';
            state.toEnd = true;
            keepTalk(resp);

            if (retireIfUnset()) {
                return;
            }

            state.agent = listAgent(state.agents, (resp.talk && resp.talk.agent) || state.agent, storeGet(AGENT_KEY));
            draw();
            poll();
        }).catch(function (err) {
            state.loading = false;
            state.problem = problem(err);
            state.problemPage = null;
            draw();
        });
    }

    // The list of the person's conversations, in the tab's place
    // (pg_assistant_conversations.js, the panel column's too). A link in one
    // opens a tab of its own: the page being edited stays.
    var past = null;

    function openConversations() {
        pastList().open(el.past, state.agent);
    }

    function pastList() {
        past = past || window.pgAssistantConversations.attach({
            holder: el.panel, button: el.past, title: t('conversations'), blank: true, field: el.input,
            post: window.pgAssistantCards.post,
            closed: function () { state.toEnd = true; draw(); },
            gone: function (began) {
                began.forEach(function (agent) {
                    if (tabs) {
                        tabs.postMessage({ began: agent });
                    }
                });
                if (began.indexOf(state.agent) !== -1) {
                    load();
                }
            },
            went: function (agent) {
                if (tabs) {
                    tabs.postMessage({ began: agent });
                }
                state.agent = agent;
                storeSet(AGENT_KEY, agent);
                state.toEnd = true;
                drawAgents();
                load();
                el.input.focus();
            }
        });

        return past;
    }

    // A New conversation pressed in another window of this browser: the tab
    // reads its talk again, out of sight when it is next shown. The other
    // windows are told of one pressed here.
    var tabs = window.BroadcastChannel ? new window.BroadcastChannel('pg_assistant_talk') : null;

    if (tabs) {
        tabs.onmessage = function (event) {
            if (event.data && event.data.began && state.talk && event.data.began === state.talk.agent) {
                if (state.open) {
                    load();
                } else {
                    state.loaded = false;
                }
            }
        };
    }

    // The talk as ai_state answers it: its head, its newest lines and the
    // cards of the page.
    function keepTalk(resp) {
        state.talk = resp.talk || null;
        state.lines = resp.lines || [];
        state.requests = resp.requests || [];
        state.more = !!resp.more;
        state.folds = {};
        drawPlans();
    }

    // "Read my plans", the talk's own switch: under Context, and its sign in
    // sight while it is on. Only Pinegrap AI's talk has it. "My memory"
    // stands before it, with every assistant.
    function drawPlans() {
        var plans = window.pgAssistantPlans;
        var words = state.talk && state.talk.plans;

        if (!plans || !el.panel) {
            return;
        }

        plans.detach(el.panel);
        el.plans.textContent = '';
        el.plans.hidden = true;
        el.reading.hidden = true;

        if (state.talk && state.talk.memory && window.pgAssistantMemory) {
            window.pgAssistantMemory.attach({ menu: el.plans, memory: state.talk.memory });
            el.plans.hidden = !state.ctxOpen;
        }

        if (words) {
            plans.attach({ holder: el.panel, plans: words, menu: el.plans, row: el.reading, field: el.input, post: window.pgAssistantCards.post });
            el.plans.hidden = !state.ctxOpen;
        }
    }

    function agentReady(agent) {
        for (var i = 0; i < state.agents.length; i++) {
            if (state.agents[i].agent === agent) {
                return !!state.agents[i].ready;
            }
        }

        return false;
    }

    function agentLabel(agent) {
        for (var i = 0; i < state.agents.length; i++) {
            if (state.agents[i].agent === agent) {
                return state.agents[i].label;
            }
        }

        // One not offered any more: the name its requests carry.
        for (i = 0; i < state.requests.length; i++) {
            if (state.requests[i].agent === agent && state.requests[i].agent_label) {
                return state.requests[i].agent_label;
            }
        }

        return agent === 'claude' ? 'Claude' : (agent === 'ai' ? 'Pinegrap AI' : '');
    }

    function target() {
        var b = bridge();
        var node = (state.scope === 'selection' && b) ? b.selected() : null;

        return node ? { id: node._id, label: b.label(node), tag: b.tag(node) } : null;
    }

    // Why the selected element cannot be the target: it stands in a shared
    // component or a widget. '' when that is not so.
    function insideWhy() {
        var b = bridge();
        var inside = (b && typeof b.selectedInside === 'function') ? b.selectedInside() : null;

        return inside ? t(inside.widget ? 'scope_in_widget' : 'scope_in_component', { name: inside.name }) : '';
    }

    function send() {
        if (state.sending) {
            return;
        }

        var prompt = el.input.value.trim();
        var named = namedAgent(prompt, state.agents);

        if (named && agentReady(named)) {
            state.agent = named;
        }

        if (!prompt || !state.agent) {
            el.input.focus();
            return;
        }

        var b = bridge();
        var tgt = target();

        // Selection with nothing selected: the line under the scope says so.
        if (state.scope === 'selection' && !tgt) {
            el.target.classList.add('sd-ai-target-ask');
            el.input.focus();
            return;
        }

        // A chip still being uploaded has no file yet: Send waits for it.
        if (state.attachments.some(function (a) { return !a.id; })) {
            return;
        }

        var fields = {
            scope: state.scope,
            node_id: tgt ? tgt.id : '',
            agent: state.agent,
            prompt: prompt,
            attachments: state.attachments.map(function (a) { return { kind: a.kind, id: a.id }; })
        };

        if (!state.found) {
            ask(fields, true);
            return;
        }

        // "Fix what is found": the canvas's findings go along; the site adds
        // its own and names them F1, F2, ... The size is the canvas's.
        state.sending = true;
        drawSending();
        foundOnCanvas().then(function (list) {
            var size = (state.scope !== 'site' && typeof b.size === 'function') ? b.size() : null;

            state.sending = false;
            fields.fix = 1;
            fields.findings_json = JSON.stringify(list);
            fields.size = size ? size.key : '';
            ask(fields, true);
        });
    }

    // What the Studio's own checks find on the canvas: the Accessibility
    // view's faults and the Publish check's canvas audit. Never fails: a
    // check that cannot run gives nothing.
    function foundOnCanvas() {
        var b = bridge();

        if (typeof b.findings !== 'function') {
            return Promise.resolve([]);
        }

        return Promise.resolve().then(function () { return b.findings(); }).catch(function () { return []; });
    }

    // The request whose answer is missing (workspace_send_key.js): asked
    // again, by itself or by hand, it goes under the same key and the site
    // answers with the one that is there. A new keeper with every other
    // request: the same words sent later are asked on purpose.
    var askKeys = { keeper: null, sign: '', missed: false };

    function askOnce(fields, body) {
        var kit = window.PGWsSendKey;

        if (!kit) {
            return post('ai_ask', body);
        }

        // The page's tree, the Console and the screen's text may differ by
        // the time it is sent again.
        var sign = JSON.stringify([body.page_id, body.component_id, fields.agent, fields.scope, fields.node_id, fields.prompt, fields.attachments, fields.continues, fields.mode, fields.mends, fields.fix]);

        if (!askKeys.keeper || (sign !== askKeys.sign)) {
            askKeys = { keeper: kit.keeper(), sign: sign, missed: false };
        }

        var mine = askKeys;

        return mine.keeper.send(sign, function (key) {
            return post('ai_ask', Object.assign({}, body, { send_key: key })).catch(function (err) {
                err.lost = (err.pgKind !== 'server') || (err.code === 'still_running');
                mine.missed = mine.missed || err.lost;
                throw err;
            });
        }).then(function (resp) {
            // The card of the first answer may be older than the request is
            // now: the talk is read again.
            if (mine.missed) {
                mine.missed = false;
                state.talk = null;
            }

            return resp;
        });
    }

    // Asks: from the box (clear the box once it is taken) or from "Go on"
    // and "Start again" on a stopped request (continues, mode).
    function ask(fields, fromBox) {
        var b = bridge();

        state.sending = true;
        state.refusal = null;
        drawSending();

        // The Console's newest rows go with the request: Pinegrap AI reads
        // them with console_read, without asking (the list lives here only).
        var rows = (typeof b.consoleRows === 'function') ? b.consoleRows(60) : [];

        askOnce(fields, Object.assign({ page_id: state.pageId, component_id: componentAlone(), tree_json: b.treeJSON(), console_json: JSON.stringify(rows) }, watch ? watch.sent() : {}, fields)).then(function (resp) {
            state.sending = false;

            // Only the box asks with the picker's choice; "Go on" keeps the
            // request's own assistant and leaves the saved choice alone.
            if (fromBox) {
                storeSet(AGENT_KEY, fields.agent);
            }

            if (fromBox) {
                el.input.value = '';
                el.form.classList.remove('sd-ai-typed');
                state.attachments = [];
                state.found = false;
                drawChips();
            }

            state.requests.forEach(function (r) {
                if (fields.continues && r.id === fields.continues) {
                    r.resumable = false;
                    r.continued_by = resp.request.id;
                }
            });
            // Asked of the other assistant: the tab shows that talk now.
            // So does a New conversation begun elsewhere since it was read.
            if (!state.talk || resp.request.agent !== state.talk.agent || (Number(resp.floor) || 0) !== (Number(state.talk.floor) || 0)) {
                state.agent = resp.request.agent;
                load();
                return;
            }

            // Taken into the request that runs: a line of the talk, marked.
            if (resp.added) {
                replace(resp.request);

                // Closed as the line came, which then asks on its own, or
                // asked in another window: this list carries it only read again.
                if (!waiting().some(function (r) { return r.id === resp.request.id; })) {
                    load();
                    return;
                }

                state.lines = listLines(state.lines, [{ id: resp.added, from: 'me', text: fields.prompt, added: 'waiting',
                    here: true, place: state.talk.here || '', label: state.talk.here_label || '', request: 0 }]);
                askShorts([{ id: resp.added, due: 1 }]);
            } else {
                state.requests.unshift(resp.request);
            }

            state.toEnd = true;
            draw();
            poll(true);
        }).catch(function (err) {
            state.sending = false;
            // No answer, or one that could not be read: Try again sends the
            // same request (askOnce()). The site's own sentence
            // (a page not saved, too many waiting) is shown as it is.
            var lost = (err && (err.pgKind === 'unreached' || err.pgKind === 'unreadable'));

            state.refusal = { text: lost ? t('no_answer') : problem(err), retry: lost && fromBox };
            state.toEnd = true;
            drawSending();
            drawList();
        });
    }

    function waiting() {
        return state.requests.filter(function (r) { return r && r.waiting; });
    }

    // One status call at a time, for the waiting request due first
    // (listPollNext()). For Pinegrap AI the call is what carries the
    // request on, so the next one follows right after; Claude is only
    // looked in on.
    function poll(soon) {
        if (state.polling) {
            return;
        }

        clearTimeout(state.pollTimer);
        setBusyDot();

        if (watch) {
            watch.follow();
        }

        var next = listPollNext(waiting(), state.polled, Date.now(), soon);

        if (!next) {
            return;
        }

        var req = next.req;

        state.pollTimer = setTimeout(function () {
            state.polling = true;

            watchLines(req);

            post('ai_status', { request_id: req.id }).then(function (resp) {
                state.polling = false;
                state.polled[req.id] = Date.now();
                replace(resp.request);

                if (resp.usage !== undefined) {
                    state.usage = resp.usage;
                }

                var asked = listMarks(state.lines, resp.added);
                askShorts(resp.added);

                draw();
                announce(req, resp.request);

                // A line that came too late is a request of its own now.
                if (asked) {
                    load();
                    return;
                }

                // A request answered while this Studio watched it: its
                // proposals for the page on the canvas are tried at once.
                if (req.waiting && !resp.request.waiting) {
                    checkAll(resp.request);
                    readMade();
                }

                poll();
            }).catch(function () {
                state.polling = false;
                state.polled[req.id] = Date.now();
                state.pollTimer = setTimeout(function () { poll(); }, 15000);
            });
        }, next.delay);
    }

    // The call that carries the request on answers after several steps. While
    // it is out and a line waits to be taken in, a look that carries nothing
    // reads the marks and the steps done so far.
    function watchLines(req) {
        clearTimeout(state.lookTimer);

        state.lookTimer = setTimeout(function () {
            if (!state.polling) {
                return;
            }

            if (!(state.lines || []).some(function (l) { return l.added === 'waiting'; })) {
                watchLines(req);
                return;
            }

            post('ai_status', { request_id: req.id, look: 1 }).then(function (resp) {
                // The carrying call says how the request ended.
                if (state.polling && resp.request.waiting) {
                    replace(resp.request);
                    listMarks(state.lines, resp.added);
                    askShorts(resp.added);
                    draw();
                    watchLines(req);
                }
            }).catch(function () {});
        }, 3000);
    }

    // The short answer under a line written while the assistant works, asked
    // for once by this tab when the site says it is due.
    var shortAsked = {};

    function askShorts(marks) {
        var agent = state.talk ? state.talk.agent : state.agent;

        (marks || []).forEach(function (m) {
            if (!m.due || shortAsked[m.id]) {
                return;
            }

            shortAsked[m.id] = true;
            post('ai_short', { agent: agent, line: m.id }).then(function (resp) {
                if (resp.short) {
                    (state.lines || []).forEach(function (l) {
                        if (l.id === m.id) {
                            l.short = resp.short;
                        }
                    });
                    draw();
                }
            }).catch(function () {});
        });
    }

    function replace(req) {
        state.requests = listReplace(state.requests, req);
    }

    // A request that finished while the panel was closed says so.
    function announce(before, after) {
        if (!before.waiting || after.waiting || state.open) {
            return;
        }

        var kind = (after.status === 'answered') ? 'success' : 'warning';
        toast('<strong>' + esc(agentLabel(after.agent)) + '</strong> — ' + esc(after.status === 'answered' ? (after.answer || t('title')) : (after.error || t('failed'))), kind, 8000);
    }

    function findProposal(id) {
        for (var i = 0; i < state.requests.length; i++) {
            var list = state.requests[i].proposals || [];

            for (var j = 0; j < list.length; j++) {
                if (list[j].id === id) {
                    return list[j];
                }
            }
        }

        return null;
    }

    function apply(proposal, quiet) {
        var b = bridge();

        if (!b.mayEdit()) {
            toast(esc(t(heldElsewhere() ? 'held' : 'view_only')), 'warning', 6000);
            return Promise.resolve(false);
        }

        var page = b.page();

        if (!page || page.page_id !== proposal.page_id) {
            toast(esc(t('other_page')), 'warning', 6000);
            return Promise.resolve(false);
        }

        var hasDetails = !!(proposal.details && proposal.details.length);
        var fields = { proposal_id: proposal.id, tree_json: b.treeJSON() };

        // What the page's and the design's settings hold now: the details
        // are written over them, and the tab's Save keeps them.
        if (hasDetails && typeof b.details === 'function') {
            fields.details_json = JSON.stringify(b.details());
        }

        return post('ai_apply', fields).then(function (resp) {
            var tree = answerTree(resp);

            b.apply(tree, proposal.node_id || null);

            // A palette block or a My library entry is built here, as the
            // palette builds it, where the proposal put it.
            if (resp.place && resp.place.length && typeof b.place === 'function') {
                b.place(resp.place, state.unpicked[proposal.id] || {}).then(function (missed) {
                    if (missed) {
                        toast(esc(t('place_missing')), 'warning', 8000);
                    }
                });
            }

            if (hasDetails && resp.details && typeof b.applyDetails === 'function') {
                b.applyDetails(resp.details);
            }
            // The list may have been read again while this was on its way
            // (a tab opened from a card of a set).
            [proposal, findProposal(proposal.id)].forEach(function (p) {
                if (p) {
                    p.status = 'applied';
                    p.applied_to = 'editor';
                }
            });
            draw();

            var notes = [];

            if (resp.removed && resp.removed.length) {
                notes.push(t('removes', { list: resp.removed.join(', ') }));
            }

            if (resp.dropped && resp.dropped.length) {
                notes.push(t('dropped', { list: resp.dropped.join(', ') }));
            }

            if (!quiet) {
                toast(esc(t(hasDetails ? 'applied_details' : 'applied')) + (notes.length ? '<br>' + esc(notes.join(' · ')) : ''), notes.length ? 'warning' : 'success', 7000);
            }

            return true;
        }).catch(function (err) {
            // The proposal keeps its state, so its button offers the same
            // Apply again.
            toast(esc(applyProblem(err)), 'error', 8000);
            return false;
        });
    }

    // A card's own Apply: a set's other page is written as saved, every
    // other card applies on the canvas.
    function applyCard(proposal) {
        return (inSet(proposal) && proposal.page_id !== state.pageId) ? applyToPage(proposal) : apply(proposal);
    }

    // The editor's translated words (sdDesign.i18n, collected from the
    // _sdT('...') calls of this file).
    function _sdT(key, vars) {
        var b = bridge();

        return (b && typeof b.sdT === 'function') ? b.sdT(key, vars) : String(key);
    }

    function compareLabels() {
        return {
            page_title: _sdT('Title'), page_meta_description: _sdT('Description'), page_name: _sdT('Address'),
            page_search: _sdT('Site search'), page_search_keywords: _sdT('Search keywords'), page_sitemap: _sdT('Site map'),
            page_noindex: _sdT('Hidden from search engines'), page_nofollow: _sdT('Links not followed'), page_meta_tags: _sdT('Meta tags'),
            name: _sdT('Design name'), style_meta_tags: _sdT('Design meta tags'),
            on: _sdT('On'), off: _sdT('Off'), empty: _sdT('Empty')
        };
    }

    function parseTree(json) {
        try {
            var tree = JSON.parse(json);

            return (tree && typeof tree === 'object') ? tree : null;
        } catch (e) {
            return null;
        }
    }

    // Compare on a card: the page now against the tree the server's own
    // Apply would give, asked for without writing; the window's Apply is
    // the card's Apply. Nothing is written by opening it.
    function compare(proposal, btn) {
        var b = bridge();

        if (!b || typeof b.compare !== 'function') {
            return Promise.resolve(false);
        }

        var C = window.PgDesignerAICompare;
        var path = C.path(proposal, state.pageId, inSet(proposal));
        var canvas = (path === 'canvas');
        var fields = { proposal_id: proposal.id };
        var nowTree = null;
        var nowDetails = null;

        // The tab as it is when Compare is pressed.
        if (canvas) {
            fields.tree_json = b.treeJSON();
            nowTree = parseTree(fields.tree_json);

            if (typeof b.details === 'function') {
                nowDetails = b.details();
                fields.details_json = JSON.stringify(nowDetails);
            }
        }

        if (btn) {
            btn.disabled = true;
        }

        return (canvas ? post('ai_preview', fields) : post('ai_preview_page', fields)).then(function (resp) {
            var st = C.state(resp);
            var after = (st === 'refused') ? null : parseTree(resp.tree);
            var before = canvas ? nowTree : parseTree(resp.before);
            var reason = (st === 'refused') ? ((resp && resp.message) || _sdT('The proposal cannot be applied to the page as it is.')) : '';
            var why = C.off({ mayEdit: b.mayEdit(), held: heldElsewhere(), path: path, st: st });
            var off = (why === 'refused') ? reason
                : (why === 'unchanged' ? _sdT('The proposal changes nothing on this page.') : (why ? t(why) : ''));

            b.compare({
                pageId: proposal.page_id,
                title: _sdT('Compare the proposal'),
                left: { tree: before, name: _sdT('Now'), detail: canvas ? _sdT('as it is in the designer') : _sdT('as it is saved'), widgets: (canvas && before) ? b.widgets(before) : [] },
                right: { tree: after, name: _sdT('After'), detail: _sdT('with the proposal applied'), widgets: (canvas && after) ? b.widgets(after) : [] },
                fields: (st === 'refused') ? [] : C.fields(resp.details, canvas ? nowDetails : { page: resp.details_before || {} }, compareLabels()),
                refused: reason,
                note: (resp && resp.dropped && resp.dropped.length) ? t('dropped', { list: resp.dropped.join(', ') }) : '',
                foot: {
                    text: function (read, n) {
                        if (st === 'refused') return _sdT('The proposal cannot be applied to the page as it is.');
                        if (st === 'unchanged') return _sdT('The proposal changes nothing on this page.');
                        return (n === 1) ? _sdT('1 change between the page now and the proposal.') : _sdT('{var} changes between the page now and the proposal.', n);
                    },
                    action: { label: _sdT('Apply'), run: function () { applyCard(proposal); }, off: off }
                }
            });

            return true;
        }).catch(function (err) {
            toast(esc(problem(err)), 'error', 8000);
            return false;
        }).then(function (done) {
            if (btn) {
                btn.disabled = false;
            }

            return done;
        });
    }

    // The page is open in another person's editor: the card's and the
    // window's Apply say the held card's sentence, not "take it over".
    function heldElsewhere() {
        var b = bridge();

        return !!(b && typeof b.heldElsewhere === 'function' && b.heldElsewhere());
    }

    // The proposal a channel's line opened this Studio on: every read of the
    // list asks for the request it was made in (ai_state's proposal_id).
    function linkedId() {
        return parseInt(cfg.proposal, 10) || 0;
    }

    // The card's Compare button, beside its Apply.
    function compareButton(p) {
        return window.PgDesignerAICompare.offered(p, inSet(p))
            ? '<button type="button" class="sd-ai-btn-ghost" data-act="compare"><span class="bi bi-arrow-left-right" aria-hidden="true"></span> ' + esc(_sdT('Compare')) + '</button>'
            : '';
    }

    function dismiss(proposal) {
        post('ai_dismiss', { proposal_id: proposal.id }).then(function (resp) {
            proposal.status = resp.proposal ? resp.proposal.status : 'dismissed';
            draw();
        }).catch(function (err) {
            toast(esc(problem(err)), 'error', 6000);
        });
    }

    // Stop: the request ends where it is; its list stays, and "Go on" and
    // "Start again" are offered.
    function cancel(req) {
        post('ai_cancel', { request_id: req.id }).then(function () {
            req.status = 'cancelled';
            req.waiting = false;
            draw();
            return post('ai_status', { request_id: req.id }).then(function (resp) {
                replace(resp.request);
                // A line that waited for its next step waits no more.
                listMarks(state.lines, resp.added);
                draw();
            });
        }).catch(function (err) {
            toast(esc(problem(err)), 'warning', 6000);
        });
    }

    /* ------------------------------------------------------------------
       The set of a request for the whole site
       ------------------------------------------------------------------ */

    function inSet(proposal) {
        for (var i = 0; i < state.requests.length; i++) {
            var r = state.requests[i];

            if (r.scope === 'site' && (r.proposals || []).some(function (p) { return p.id === proposal.id; })) {
                return true;
            }
        }

        return false;
    }

    // A proposal as the site answers it now, in place of the one drawn.
    function merge(item) {
        state.requests.forEach(function (r) {
            (r.proposals || []).forEach(function (p, i) {
                if (item && p.id === item.id) {
                    r.proposals[i] = item;
                }
            });
        });
    }

    // Opens a card's page with its proposal on the canvas: a tab of this
    // editor comes to the front, any other page opens in a new window, so
    // nothing typed here is left behind.
    function openPage(proposal) {
        var b = bridge();
        var onCanvas = (proposal.status === 'pending');

        // A shared component opens on its own in a new window.
        if (proposal.component_id > 0) {
            if (proposal.edit_url) {
                window.open(proposal.edit_url, '_blank', 'noopener');
            }

            return;
        }

        if (proposal.page_id === state.pageId || (b && typeof b.openPage === 'function' && b.openPage(proposal.page_id))) {
            if (onCanvas) {
                apply(proposal);
            }

            return;
        }

        if (proposal.edit_url) {
            window.open(onCanvas ? proposal.edit_url : proposal.edit_url.replace(/&ai_proposal=\d+/, ''), '_blank', 'noopener');
        }
    }

    // One card's Apply for a page other than the one on the canvas: written
    // to the saved page, or held while somebody has it open.
    function applyToPage(proposal) {
        return post('ai_apply_page', { proposal_id: proposal.id }).then(function (resp) {
            merge(resp.proposal);
            draw();

            if (resp.outcome === 'applied') {
                redrawComponent(proposal);
            }

            if (resp.outcome !== 'applied' && resp.message) {
                toast(esc(resp.message), 'warning', 8000);
            }
        }).catch(function (err) {
            toast(esc(applyProblem(err)), 'error', 8000);
        });
    }

    // A shared component written on the site: the canvas draws it again
    // from the stored row where this page places it.
    function redrawComponent(item) {
        var b = bridge();

        if (item && item.component_id > 0 && b && typeof b.reloadShared === 'function') {
            b.reloadShared(item.component_id);
        }
    }

    // Apply all, Dismiss all and Take all back. Each page answers on its
    // own; what could not be done stays on its card.
    function setAction(req, act) {
        if (state.setBusy[req.id]) {
            return;
        }

        state.setBusy[req.id] = true;
        draw();

        var done = function () {
            state.setBusy[req.id] = false;
            draw();
        };

        if (act === 'dismiss-all') {
            var open = (req.proposals || []).filter(function (p) { return p.status === 'pending' || p.status === 'stale'; });

            Promise.all(open.map(function (p) {
                return post('ai_dismiss', { proposal_id: p.id }).then(function (resp) {
                    merge(resp.proposal);
                }, function (err) {
                    toast(esc(problem(err)), 'error', 6000);
                });
            })).then(done);

            return;
        }

        post(act === 'apply-all' ? 'ai_set_apply' : 'ai_set_revert', { request_id: req.id }).then(function (resp) {
            var notes = [];
            var here = (act === 'apply-all') ? listHere(resp.pages, state.pageId) : [];

            (resp.pages || []).forEach(function (item) {
                merge(item);

                if (item.outcome === 'applied' || item.outcome === 'reverted') {
                    redrawComponent(item);
                }

                // The page on this canvas is held by this editor: its
                // changes go on the canvas (below), as each card's Apply does.
                if (here.indexOf(item) >= 0) {
                    return;
                }

                if (item.outcome_error && item.outcome !== 'held' && notes.indexOf(item.outcome_error) < 0) {
                    notes.push(item.outcome_error);
                }
            });

            done();

            if (notes.length) {
                toast(esc(notes.join(' ')), 'warning', 9000);
            }

            // One after another: each is applied to the tree the one before
            // left.
            here.reduce(function (chain, item) {
                return chain.then(function () { return apply(item, true); });
            }, Promise.resolve());
        }).catch(function (err) {
            done();
            toast(esc(problem(err)), 'error', 8000);
        });
    }

    /* ------------------------------------------------------------------
       Drawing
       ------------------------------------------------------------------ */

    function draw() {
        if (!el.panel) {
            return;
        }

        drawAgents();
        drawScope();
        drawTarget();
        drawSending();
        drawList();
        drawOff();
        setBusyDot();
        consoleSync();
        askedChecks();
        picturesSync();
    }

    /* ------------------------------------------------------------------
       A picture draw_picture made (board B4)
       ------------------------------------------------------------------ */

    // File id + version this page has drawn or is drawing: each is posted
    // at most once, however often the list is drawn again.
    var picturesStarted = {};

    // The document drawn as the Artifact Canvas's Save draws an artboard,
    // without opening it: a painter on the editor's prototype, as the
    // Workspace draws an agent's canvas (workspace_canvas_picture.js).
    function paintPicture(doc) {
        var parts = window.PgImageEditor && window.PgImageEditor.parts;
        var opened = parts ? parts.M.canvasOpenDoc(doc) : null;

        if (!opened) {
            return Promise.resolve(null);
        }

        var painter = Object.create(parts.Editor.prototype);

        painter.doc = opened;
        painter.pictures = {};
        painter.textFonts = {};
        painter.dataReads = {};
        painter.dataAsked = {};
        painter.dataBareDraw = true;
        painter.layersDirty = true;
        painter.renderView = function () { /* no stage to draw */ };

        return painter.layersReady().then(function () {
            return painter.drawArtboard();
        });
    }

    // Every picture a proposal places, newest place first: a proposal
    // drawing two places has a card and a draw for each.
    function proposalPictures(p) {
        if (p.pictures && p.pictures.length) {
            return p.pictures;
        }

        return p.picture ? [p.picture] : [];
    }

    // A picture the server left to a browser is drawn here once and its
    // card shows it when the server has taken it.
    function drawPicture(pic) {
        var key = pic.file_id + ':' + pic.version;

        if (picturesStarted[key] || !pic.doc || !window.pgImageEditor || typeof window.pgImageEditor.load !== 'function') {
            return;
        }

        picturesStarted[key] = true;

        window.pgImageEditor.load().then(function () {
            return paintPicture(pic.doc);
        }).then(function (picture) {
            return picture ? post('ai_picture_take', { file_id: pic.file_id, version: pic.version, picture: picture }) : null;
        }).then(function (resp) {
            if (resp) {
                pictureDrawn(pic.file_id);
            }
        }).catch(function () {
            // Opened in the Artifact Canvas it is drawn there all the same.
        });
    }

    // Every card of the file shows its new pixels.
    function pictureDrawn(fileId) {
        var stamp = Date.now();

        state.requests.forEach(function (r) {
            (r.proposals || []).forEach(function (p) {
                proposalPictures(p).forEach(function (pic) {
                    if (pic.file_id === fileId) {
                        pic.pending = false;
                        pic.url = String(pic.url).split('?')[0] + '?v=' + stamp;
                    }
                });
            });
        });
        draw();
    }

    function picturesSync() {
        state.requests.forEach(function (r) {
            (r.proposals || []).forEach(function (p) {
                proposalPictures(p).forEach(function (pic) {
                    if (pic.pending) {
                        drawPicture(pic);
                    }
                });
            });
        });
    }

    // "Edit in Artifact Canvas": the file opens with its layers; a save
    // writes over it, so the proposal's address stays.
    function editPicture(pic) {
        if (!pic) {
            return;
        }

        if (typeof window.openImageEditor !== 'function') {
            toast(esc(t('canvas_missing')), 'error', 5000);
            return;
        }

        window.openImageEditor({
            fileId: pic.file_id,
            fileName: pic.name,
            onSaved: function () {
                pictureDrawn(pic.file_id);
            }
        });
    }

    // "Draw again" writes the request into the box; nothing runs before Send.
    function pictureAgain() {
        askAgain(t('picture_again'));
    }

    function askAgain(text) {
        if (!el.input) {
            return;
        }

        el.input.value = text;
        el.input.dispatchEvent(new Event('input'));
        el.input.focus();
    }

    /* ------------------------------------------------------------------
       The Console by permission (boards C2, C3)
       ------------------------------------------------------------------ */

    // The grant lives in this page's memory and ends with it; "Take it
    // back" ends it sooner. Each waiting call is answered once.
    var consoleGrant = { session: false };
    var consoleDone = {};
    var consoleRan = {};

    // The Console line a request of this person's waits for, or null.
    function consoleWait(req) {
        return (req && req.waiting && req.wait && req.wait.kind === 'console' && req.wait.id) ? req.wait : null;
    }

    // After every draw: a line asked while the session's grant holds runs
    // at once, one asked of a user without the Console's line is answered
    // no, and the Console's head carries "Stop" while a request of this
    // person's runs lines there.
    function consoleSync() {
        var b = bridge();
        var stopFor = null;

        if (!b || typeof b.consoleRun !== 'function') {
            return;
        }

        state.requests.forEach(function (req) {
            var w = consoleWait(req);

            if (req.waiting && (w || consoleRan[req.id])) {
                stopFor = stopFor || req;
            }

            if (!w || consoleDone[w.id]) {
                return;
            }

            if (!b.consoleAllowed()) {
                consoleAnswer(req, w, 'no');
            } else if (consoleGrant.session) {
                consoleRun(req, w);
            }
        });

        b.consoleStop(stopFor ? function () { cancel(stopFor); } : null);
    }

    function consoleRun(req, w) {
        var b = bridge();

        consoleDone[w.id] = true;
        consoleRan[req.id] = true;
        b.consoleOpen();
        b.consoleRun(w.line).then(function (rows) {
            consoleAnswer(req, w, 'ran', rows);
        });
        drawList();
    }

    function consoleAnswer(req, w, outcome, rows) {
        consoleDone[w.id] = true;
        post('ai_console_result', { request_id: req.id, call_id: w.id, outcome: outcome, rows_json: JSON.stringify(rows || []) }).then(function () {
            poll(true);
        }, function (err) {
            toast(esc(problem(err)), 'warning', 6000);
            poll(true);
        });
        drawList();
    }

    // The question, in the conversation under the work's list (board C2).
    function drawConsoleAsk(req) {
        var w = consoleWait(req);

        if (!w || consoleDone[w.id] || consoleGrant.session) {
            return '';
        }

        return '<div class="sd-ai-ask" role="group" aria-label="' + esc(t('console_ask')) + '">' +
            '<b><span class="bi bi-terminal" aria-hidden="true"></span>' + esc(t('console_ask')) + '</b>' +
            (w.why ? '<p>' + esc(w.why) + '</p>' : '') +
            '<p>' + esc(t('console_as_you')) + '</p>' +
            '<code class="sd-ai-ask-line">' + esc(w.line) + '</code>' +
            '<div class="sd-ai-prop-btns">' +
                '<button type="button" class="sd-ai-btn-primary" data-act="console-session">' + esc(t('console_session')) + '</button>' +
                '<button type="button" class="sd-ai-btn-ghost" data-act="console-once">' + esc(t('console_once')) + '</button>' +
                '<button type="button" class="sd-ai-btn-ghost sd-ai-ask-no" data-act="console-no">' + esc(t('console_no')) + '</button>' +
            '</div>' +
            '<small>' + esc(t('console_ends')) + '</small>' +
            '</div>';
    }

    // An answer given on the question's buttons.
    function consoleChoose(req, act) {
        var w = consoleWait(req);

        if (!w || consoleDone[w.id]) {
            return;
        }

        if (act === 'console-no') {
            consoleAnswer(req, w, 'no');
            return;
        }

        if (act === 'console-session') {
            consoleGrant.session = true;
        }

        consoleRun(req, w);
    }

    /* ------------------------------------------------------------------
       The browser's check an assistant waits for
       ------------------------------------------------------------------ */

    // Each wait by its id: 'runs' while the browser works, then 'told'.
    var checkState = {};

    // The check a request of this person's waits for, or null. Another tab
    // may have the request's page: this one leaves the wait to it.
    function checkWait(req) {
        var w = (req && req.waiting && req.wait && req.wait.kind === 'check' && req.wait.id) ? req.wait : null;
        var page = w && bridge() ? bridge().page() : null;

        return (page && page.page_id === req.page_id) ? w : null;
    }

    // After every draw: the check runs by itself, in the hidden frame the
    // one after an answer uses. Nothing is said when it fails: the check
    // after the answer runs then.
    function askedChecks() {
        state.requests.forEach(function (req) {
            var w = checkWait(req);

            if (w && !checkState[w.id]) {
                checkState[w.id] = 'runs';
                askedCheck(req, w);
            }
        });
    }

    function askedCheck(req, w) {
        var b = bridge();
        var left = 0;

        post('ai_look_check', { request_id: req.id, call_id: w.id, outcome: 'tree' }).then(function (resp) {
            if (!resp.waits || !window.PgAiCheck || typeof b.previewDoc !== 'function') {
                throw failure('', 'server');
            }

            left = resp.left;

            return b.previewDoc(answerTree(resp));
        }).then(function (html) {
            // The last seconds are for sending what was found.
            return window.PgAiCheck.run({ html: html, ms: Math.max(4000, left * 1000 - 7000) });
        }).then(function (result) {
            return { outcome: 'ran', result_json: JSON.stringify(result) };
        }, function () {
            return { outcome: 'closed' };
        }).then(function (said) {
            if (checkState[w.id] === 'told') {
                return null;
            }

            checkState[w.id] = 'told';
            said.request_id = req.id;
            said.call_id = w.id;

            return post('ai_look_check', said);
        }).then(function () { poll(true); }, function () { poll(true); });
    }

    // Closing the Studio answers a line still asked and a check still
    // running: the assistant is told at once instead of waiting out its time.
    if (typeof window.addEventListener === 'function') window.addEventListener('pagehide', function () {
        var b = bridge();

        state.requests.forEach(function (req) {
            var w = consoleWait(req);

            if (w && !consoleDone[w.id] && b) {
                consoleDone[w.id] = true;
                b.post('ai_console_result', { request_id: req.id, call_id: w.id, outcome: 'closed', rows_json: '[]' }, { keepalive: true });
            }

            w = checkWait(req);

            if (w && checkState[w.id] !== 'told') {
                checkState[w.id] = 'told';
                b.post('ai_look_check', { request_id: req.id, call_id: w.id, outcome: 'closed' }, { keepalive: true });
            }
        });
    });

    // The request whose Context the row shows: the newest on the page.
    function current() {
        return state.requests.length ? state.requests[0] : null;
    }

    function pct(n) {
        return Math.max(0, Math.min(100, Math.round(Number(n) || 0)));
    }

    function bar(percent, tone) {
        return '<span class="sd-ai-mt' + (tone ? ' ' + tone : '') + '" aria-hidden="true"><i style="width:' + pct(percent) + '%"></i></span>';
    }

    // Tones: amber from 80 %, red for an allowance used up.
    function toneOf(percent, danger) {
        return danger ? 'sd-ai-bad-tone' : (pct(percent) >= 80 ? 'sd-ai-warn-tone' : '');
    }

    // The ring: the fullest of Context, Today and This month and which one
    // that is, as the panel's column has it (pg_assistant_context.js). Pure.
    function ringOf(percent, usage) {
        var out = { percent: pct(percent), spent: false, which: 'context' };

        ['today', 'month'].forEach(function (key) {
            var one = (usage && usage[key]) || {};

            if (out.spent || !((Number(one.limit) || 0) > 0)) {
                return;
            }

            if (one.tone === 'danger') {
                out = { percent: 100, spent: true, which: key };
            } else if (pct(one.percent) > out.percent) {
                out = { percent: pct(one.percent), spent: false, which: key };
            }
        });

        return out;
    }

    // The Context row, its five kinds, and the ring beside Send with its
    // popover: Today, This month (Pinegrap AI's licence), Context and the
    // conversation against the size at which it is shortened.
    function drawContext() {
        if (!el.ctx) {
            return;
        }

        var req = current();
        var ctx = listContext(req, state.talk);
        var fresh = ctx.fresh;
        var kinds = ctx.kinds;
        var talked = !!(state.talk && state.talk.id) && (state.requests.length > 0 || state.lines.length > 0);
        var who = state.agent || (req && req.agent) || 'ai';
        var tone = toneOf(ctx.percent, false);

        el.ctx.innerHTML = '<b>' + esc(t('context')) + '</b>' + bar(ctx.percent, tone) + '<span>' + pct(ctx.percent) + '%</span>' +
            '<span class="bi bi-chevron-down sd-ai-caret" aria-hidden="true"></span>';
        el.ctx.setAttribute('aria-expanded', state.ctxOpen ? 'true' : 'false');
        el.ctx.title = t('context_hint');

        var open = '';

        [['conversation', 'ctx_conversation'], ['pages', 'ctx_pages'], ['recipes', 'ctx_recipes'], ['tools', 'ctx_tools'], ['rules', 'ctx_rules']].forEach(function (k) {
            open += '<span>' + esc(t(k[1])) + '</span><em>' + pct(kinds[k[0]]) + '%</em>';
        });

        open += '<div class="sd-ai-ctxo-ft"><span>' + esc(t('ctx_auto')) + '</span>' +
            ((req && req.compressible && !fresh) || talked ? '<button type="button" class="sd-ai-btn-ghost" data-act="compress">' + esc(t('compress')) + '</button>' : '') +
            (talked ? '<button type="button" class="sd-ai-link" data-act="new-conversation">' + esc(t('new_conversation')) + '</button>' : '') + '</div>';

        el.ctxOpen.innerHTML = open;
        el.ctxOpen.hidden = !state.ctxOpen;
        el.plans.hidden = !state.ctxOpen || !el.plans.firstChild;

        // The ring: with Pinegrap AI the highest of the three, red once an
        // allowance is used up; Context alone with any other, which has no
        // licence of the site's.
        var rows = [];
        var u = (who === 'ai') ? state.usage : null;
        var ring = ringOf(ctx.percent, u);
        var ringText = t('ring_shows', { k: t(ring.which) + ' ' + ring.percent + '%' });

        if (u && u.today) {
            [['today', u.today], ['month', u.month]].forEach(function (r) {
                var limited = (Number(r[1].limit) || 0) > 0;
                var spent = limited && r[1].tone === 'danger';

                rows.push(row(t(r[0] === 'today' ? 'today' : 'month'), r[1].restart || '',
                    limited ? pct(r[1].percent) + '%' : t('tokens', { n: r[1].figure }), limited ? bar(r[1].percent, toneOf(r[1].percent, spent)) : ''));
            });
        }

        rows.push(row(t('context'), t('ctx_sub'), pct(ctx.percent) + '%', bar(ctx.percent, tone)));

        var told = state.talk && state.talk.context;

        if (told && told.limit) {
            rows.push(row(t('ctx_conversation'), '', t('tokens', { n: Number(told.kinds.conversation || 0).toLocaleString() + ' / ' + Number(told.limit).toLocaleString() }), bar(told.told, '') + '<small class="sd-ai-usg-n">' + esc(t('ctx_limit')) + '</small>'));
        }

        el.ring.setAttribute('style', '--p:' + ring.percent);
        el.ring.className = 'sd-ai-ring' + (ring.spent ? ' sd-ai-bad-tone' : (ring.percent >= 80 ? ' sd-ai-warn-tone' : ''));
        el.ring.setAttribute('aria-expanded', state.ringOpen ? 'true' : 'false');
        el.ring.setAttribute('aria-label', t('usage_hint') + ': ' + t(ring.which) + ' ' + ring.percent + '%');
        el.ring.title = ringText;

        el.usage.innerHTML = '<div class="sd-ai-usg-t">' + esc(agentLabel(who)) +
            (u ? '<small>' + esc(t('usage_sub')) + '</small>' : '') + '</div><div class="sd-ai-usg-k">' + esc(ringText) + '</div>' + rows.join('') +
            (u && u.today && (Number(u.today.limit) || 0) > 0 ? '<div class="sd-ai-usg-f">' + esc(t('usage_foot')) + '</div>' : '');
        el.usage.hidden = !state.ringOpen;
    }

    function row(name, sub, figure, meter) {
        return '<div class="sd-ai-usg-r"><div><b>' + esc(name) + '</b><small>' + esc(sub) + '</small><em>' + esc(figure) + '</em></div>' + meter + '</div>';
    }

    // Compress: the running request's own fold, and the talk's mark from
    // which older turns are told as lines.
    function compress(btn) {
        var req = current();
        var own = req && req.compressible && !listContext(req, state.talk).fresh;

        btn.disabled = true;

        post('ai_compress', { request_id: own ? req.id : 0, agent: state.agent, page_id: state.pageId }).then(function (resp) {
            if (resp.request) {
                replace(resp.request);
            }

            if (resp.usage !== undefined) {
                state.usage = resp.usage;
            }

            state.talk = resp.talk || state.talk;
            draw();
        }).catch(function (err) {
            btn.disabled = false;
            toast(esc(problem(err)), 'danger');
        });
    }

    // "New conversation": the talk's, wherever it is pressed. The next
    // request is told nothing from before it; the lines stay, in the list
    // of conversations.
    function newConversation(btn) {
        btn.disabled = true;

        post('ai_new_conversation', { agent: state.agent }).then(function () {
            state.ctxOpen = false;

            if (tabs) {
                tabs.postMessage({ began: state.agent });
            }

            load();
        }).catch(function (err) {
            btn.disabled = false;
            toast(esc(problem(err)), 'danger');
        });
    }

    // "Show earlier": the talk's lines before the list's oldest; the reader
    // stays where they were, the new lines come in above.
    function showEarlier(btn) {
        var before = state.lines.length ? state.lines[0].id : 0;

        if (state.earlier || !before) {
            return;
        }

        state.earlier = true;
        btn.disabled = true;

        post('ai_earlier', { page_id: state.pageId, agent: state.agent, before: before }).then(function (resp) {
            var from = el.list.scrollHeight - el.list.scrollTop;

            state.earlier = false;
            state.lines = listLines(state.lines, resp.lines || []);
            state.requests = listWithEarlier(state.requests, resp.requests || []);
            state.more = !!resp.more;

            drawList();
            el.list.scrollTop = Math.max(0, el.list.scrollHeight - from);
        }).catch(function (err) {
            state.earlier = false;
            btn.disabled = false;
            toast(esc(problem(err)), 'danger');
        });
    }

    function earlierRow() {
        return '<div class="sd-ai-sum sd-ai-earlier"><button type="button" class="sd-ai-link" data-act="show-earlier">' +
            '<span class="bi bi-chevron-up" aria-hidden="true"></span>' + esc(t('show_earlier')) + '</button></div>';
    }

    var PLACE_ICONS = { studio: 'bi-brush', canvas: 'bi-easel', workspace: 'bi-chat-dots', dashboard: 'bi-speedometer2', panel: 'bi-window' };

    function placeIcon(place) {
        return '<span class="bi ' + (PLACE_ICONS[String(place || '').split(/[: ]/)[0]] || 'bi-geo-alt') + '" aria-hidden="true"></span>';
    }

    function linesCount(n) {
        return n === 1 ? t('one_line') : t('lines_n', { n: n });
    }

    // The permission cards of the markup being drawn, by id.
    var permissions = {};

    // The talk drawn from listTalk()'s rows: a card of the page, a plain
    // line, a place line, a folded run opened in place.
    function talkRows(rows) {
        return rows.map(function (row) {
            if (row.kind === 'place') {
                return '<div class="sd-ai-plc">' + placeIcon(row.place) + '<b>' + esc(row.label) + '</b></div>';
            }

            if (row.kind === 'card') {
                var req = requestById(row.request);

                return req ? drawRequest(req) : '';
            }

            if (row.kind === 'line') {
                return lineHtml(row.line);
            }

            var open = !!state.folds[row.key];

            return '<button type="button" class="sd-ai-plc sd-ai-fold" data-act="fold" data-fold="' + row.key + '" aria-expanded="' + (open ? 'true' : 'false') + '">' +
                placeIcon(row.place) + '<b>' + esc(row.label) + '</b><span>· ' + esc(linesCount(row.count)) + '</span>' +
                '<span class="bi bi-chevron-down sd-ai-caret" aria-hidden="true"></span></button>' +
                (open ? '<div class="sd-ai-folded">' + row.lines.map(lineHtml).join('') + '</div>' : '');
        }).join('');
    }

    function requestById(id) {
        for (var i = 0; i < state.requests.length; i++) {
            if (state.requests[i].id === id) {
                return state.requests[i];
            }
        }

        return null;
    }

    // Under a line written while the assistant works: it waits for the next
    // step, or the work has it.
    function addedMark(state) {
        return state ? '<div class="sd-ai-added"><span class="bi ' + (state === 'taken' ? 'bi-check2' : 'bi-hourglass-split') + '" aria-hidden="true"></span>' +
            esc(t(state === 'taken' ? 'added_taken' : 'added_waiting')) + '</div>' : '';
    }

    // A line asked elsewhere: the person's words a filled bubble at the
    // right, the assistant's plain text with its cards, read only. What
    // waits there or was made there (pictures, results, links) is named
    // under it with a link to the Workspace's talk, where it is finished.
    function lineHtml(l) {
        var text = words(l.text);

        if (l.from === 'me') {
            return '<div class="sd-ai-me">' + text + '</div>' + addedMark(l.added) +
                ((l.added && l.short) ? '<div class="sd-ai-short"><span class="bi bi-chat-left-text" aria-hidden="true"></span><span>' + esc(l.short) + '</span></div>' : '');
        }

        var cards = l.cards || [];
        var waiting = cards.some(function (c) { return !!c.waiting; });

        return '<div class="sd-ai-said' + (l.from === 'note' ? ' sd-ai-muted' : '') + '">' + text + '</div>' +
            cards.map(function (c) {
                return '<div class="sd-ai-ro"><div class="sd-ai-ro-h"><span>' + esc(c.title) + '</span><em>' + esc(c.state) + '</em></div>' +
                    ((c.rows || []).length ? '<ul>' + c.rows.map(function (r) { return '<li>' + esc(r) + '</li>'; }).join('') + '</ul>' : '') + '</div>';
            }).join('') + permissionPlace(l.permission) +
            lineAway(waiting, String(l.pieces || ''));
    }

    // The row under a line asked elsewhere: "Decide it in the Workspace."
    // for a waiting card, the pieces it made, and "Open in Workspace".
    function lineAway(waiting, pieces) {
        var agent = state.talk && state.talk.agent ? String(state.talk.agent) : String(state.agent || '');

        if ((!waiting && !pieces) || !cfg.workspaceUrl || !agent) {
            return '';
        }

        var said = [];

        if (waiting) {
            said.push(esc(t('decide_in_workspace')));
        }

        if (pieces) {
            said.push('<span class="sd-ai-away-pieces">' + esc(pieces) + '</span>');
        }

        return '<div class="sd-ai-away">' + said.join(' · ') +
            ' <a class="sd-ai-link" href="' + esc(cfg.workspaceUrl + encodeURIComponent(agent)) + '" target="_blank" rel="noopener">' +
            esc(t('open_workspace')) + '<span class="bi bi-box-arrow-up-right" aria-hidden="true"></span></a></div>';
    }

    // The writing box's assistant: its name and a caret, a menu of the
    // assistants this site has.
    function drawAgents() {
        if (!el.agentBtn) {
            return;
        }

        // Whether the chosen one is shown pictures.
        if (watch) {
            watch.draw();
        }

        var label = state.agent ? agentLabel(state.agent) : (state.agents.length ? state.agents[0].label : t('title'));

        el.agentBtn.innerHTML = '<span class="bi bi-stars" aria-hidden="true"></span><span class="sd-ai-agent-name">' + esc(label) + '</span><span class="bi bi-chevron-down sd-ai-caret" aria-hidden="true"></span>';
        el.agentBtn.disabled = !state.agents.length;

        var html = '';

        state.agents.forEach(function (a) {
            var on = (a.agent === state.agent);
            // Held back by the page permission its application lacks: a row
            // that can be pressed, its reason in words under the name.
            var held = !a.ready && !!a.lacking;
            var why = held ? '<small class="sd-ai-agent-why">' + esc(a.problem) + '</small>' +
                (state.askAdmin === a.agent ? '<small class="sd-ai-agent-why">' + esc(t('ask_admin')) + '</small>' : '') : '';

            html += '<button type="button" role="menuitemradio" class="sd-ai-agent" data-agent="' + esc(a.agent) + '"' +
                ' aria-checked="' + (on ? 'true' : 'false') + '"' +
                ((a.ready || held) ? '' : ' disabled title="' + esc(t('unavailable', { why: a.problem })) + '"') + '>' +
                '<span class="bi ' + (a.agent === 'claude' ? 'bi-cloud' : 'bi-cpu') + '" aria-hidden="true"></span>' +
                '<span class="sd-ai-agent-txt"><span class="sd-ai-agent-name">' + esc(a.label) + '</span>' + why + '</span>' +
                (on ? '<span class="bi bi-check2 sd-ai-agent-on" aria-hidden="true"></span>' : '') + '</button>';
        });

        el.agentMenu.innerHTML = html;
        // The ring shows the licence with Pinegrap AI alone.
        drawContext();
    }

    function drawScope() {
        if (!el.scope) {
            return;
        }

        el.scope.querySelectorAll('[data-scope]').forEach(function (btn) {
            var on = (btn.getAttribute('data-scope') === state.scope);

            btn.classList.toggle('active', on);
            btn.setAttribute('aria-checked', on ? 'true' : 'false');
            btn.tabIndex = on ? 0 : -1;
        });
    }

    // The line under the scope: what a request touches.
    function drawTarget() {
        if (!el.target) {
            return;
        }

        var b = bridge();
        var tgt = target();
        var page = b ? b.page() : null;
        var pageName = page ? page.page_name : '';
        // Selection without a target, or left for Page by itself, says why.
        var why = (state.scope === 'selection' && !tgt) ? (insideWhy() || t('scope_none'))
            : ((state.scope === 'page' && state.scopeFell) ? insideWhy() + ' ' + t('scope_fell') : '');
        var key = state.scope + '|' + (tgt ? tgt.id + '|' + tgt.label + '|' + tgt.tag : '') + '|' + pageName + '|' + why;

        if (key === state.lastTarget && el.target.innerHTML !== '') {
            return;
        }

        state.lastTarget = key;
        el.target.classList.remove('sd-ai-target-ask');
        el.target.classList.toggle('sd-ai-target-why', why !== '');

        var where = pageName ? '<span class="sd-ai-target-at">· ' + esc(pageName) + '</span>' : '';

        if (why) {
            el.target.textContent = why.trim();
        } else if (state.scope === 'site') {
            var design = b && typeof b.design === 'function' ? b.design() : '';

            el.target.innerHTML = (design ? '<b>' + esc(design) + '</b>' : '') + '<span class="sd-ai-target-at">' + (design ? '· ' : '') + esc(t('scope_site_line')) + '</span>';
        } else if (state.scope === 'page') {
            el.target.innerHTML = (pageName ? '<b>' + esc(pageName) + '</b>' : '') + '<span class="sd-ai-target-at">' + (pageName ? '· ' : '') + esc(t('scope_page_line')) + '</span>';
        } else {
            el.target.innerHTML = (tgt.tag ? '<code>' + esc(tgt.tag) + '</code>' : '') + '<b>' + esc(tgt.label) + '</b>' + where;
        }
    }

    // The person's own request that runs: Stop stands beside Send meanwhile.
    function running() {
        var list = waiting().filter(function (r) { return r.mine; });

        return list.length ? list[0] : null;
    }

    // Whether words sent while a request runs go into its work; those for
    // the whole design ask on their own, and Send is Stop meanwhile.
    function takesLines() {
        return state.scope !== 'site';
    }

    function drawSending() {
        if (!el.send) {
            return;
        }

        var runs = running();
        var joins = !!runs && takesLines();
        var stop = !state.sending && runs && !joins;

        // The focus stays in the box when its button goes.
        if (!joins && document.activeElement === el.halt) {
            el.input.focus();
        }

        el.halt.hidden = !joins;
        el.hint.hidden = !joins || runs.agent !== state.agent;
        el.hint.textContent = t((runs && runs.waits) ? 'hint_waiting' : 'hint_working');
        var blocked = !stop && (state.sending || !state.agent || (state.problem !== ''));

        el.send.disabled = blocked;
        el.input.disabled = (state.problem !== '');

        if (el.plus) {
            el.plus.disabled = (state.problem !== '');
        }

        el.send.classList.toggle('sd-ai-sending', state.sending);
        el.send.classList.toggle('sd-ai-stop', !!stop);
        el.send.innerHTML = state.sending
            ? '<span class="spinner-border spinner-border-sm" aria-hidden="true"></span>'
            : '<span class="bi ' + (stop ? 'bi-stop-fill' : 'bi-arrow-up') + '" aria-hidden="true"></span>';
        el.send.setAttribute('aria-label', state.sending ? t('sending') : (stop ? t('stop') : t('send')));
        el.send.title = stop ? t('stop') : t('send') + ' (Ctrl+Enter)';
    }

    // A refusal: a sentence on an amber ground, with what to do next.
    function note(text, link) {
        return '<div class="sd-ai-note" role="status"><span class="bi bi-exclamation-triangle" aria-hidden="true"></span><span>' + esc(text) + (link ? ' ' + link : '') + '</span></div>';
    }

    // The page a problem sends to, in a new window: a shared component's
    // unsaved change stays in this one.
    function problemLink(page) {
        return page ? '<a class="sd-ai-link" href="' + esc(page.url) + '" target="_blank" rel="noopener">' + esc(t('open_page') + ' · ' + page.name) +
            '<span class="bi bi-box-arrow-up-right" aria-hidden="true"></span></a>' : '';
    }

    // The start, while nothing was asked on this page: what it can do.
    function drawStart() {
        var narrow = bridge() && typeof bridge().narrow === 'function' && bridge().narrow();
        var html = '<div class="sd-ai-hello"><b>' + esc(t('start_title')) + '</b><span>' + esc(t('start_help')) + '</span></div>' +
            '<div class="sd-ai-qas' + (state.allStarts ? ' sd-ai-qas-all' : '') + '">';

        var rows = starts();

        rows.forEach(function (row) {
            html += '<button type="button" class="sd-ai-qa" data-start="' + esc(row.key) + '"><span class="bi ' + esc(row.icon) + '" aria-hidden="true"></span><span class="sd-ai-qa-txt">' + esc(t(row.label)) + '</span></button>';
        });

        if (rows.length > NARROW_ROWS && !state.allStarts) {
            html += '<button type="button" class="sd-ai-qa sd-ai-qa-more" data-act="more-starts"' + (narrow ? '' : ' hidden') + '><span class="bi bi-three-dots" aria-hidden="true"></span><span class="sd-ai-qa-txt">' + esc(t('more')) + '</span></button>';
        }

        if (siteOffered()) {
            html += '<button type="button" class="sd-ai-qa sd-ai-qa-wide" data-act="site-build"><span class="bi bi-stars" aria-hidden="true"></span><span class="sd-ai-qa-txt">' + esc(t('start_site')) + '</span><small>' + esc(t('start_site_small')) + '</small></button>';
        }

        return html + '</div>' + drawRecipes();
    }

    // The start's link "Recipes: how a good page is made" and, opened, the
    // recipes of the guide (pg_design_ai_recipes()); a row writes into the
    // box a sentence naming its recipe, which the assistant reads with
    // read_recipe.
    function drawRecipes() {
        var list = ((cfg && cfg.recipes) || []);

        if (!list.length) {
            return '';
        }

        var html = '<button type="button" class="sd-ai-recipes-link" data-act="recipes" aria-expanded="' + (state.recipesOpen ? 'true' : 'false') + '" aria-controls="sd-ai-recipes">' +
            '<span class="bi bi-journal-text" aria-hidden="true"></span>' + esc(t('recipes_link')) + '</button>';

        if (state.recipesOpen) {
            html += '<div class="sd-ai-qas sd-ai-qas-all sd-ai-recipes" id="sd-ai-recipes">';

            list.forEach(function (r) {
                html += '<button type="button" class="sd-ai-qa" data-recipe="' + esc(r.name) + '"><span class="bi bi-journal-text" aria-hidden="true"></span><span class="sd-ai-qa-txt">' + esc(r.title) + '</span></button>';
            });

            html += '</div>';
        }

        return html;
    }

    function useRecipe(name) {
        ((cfg && cfg.recipes) || []).forEach(function (r) {
            if (r.name === name) {
                el.input.value = t('recipe_use', { title: r.title }) + ' ';
                el.form.classList.add('sd-ai-typed');
                el.input.focus();
                el.input.setSelectionRange(el.input.value.length, el.input.value.length);
            }
        });
    }

    // The tab of a person whose "May use assistants" is off: no writing box,
    // scope, target or Context row; the list holds only the note.
    function drawOff() {
        var off = !!state.off;

        if (el.form) {
            el.form.hidden = off;
        }

        // A shared component alone is no selection, page or design to ask
        // about: its tab has no scope either.
        var alone = componentAlone() > 0;

        // Flex boxes: [hidden] alone would not hide them.
        [el.scope, el.target, el.top].forEach(function (part) {
            if (part && part.style) {
                part.style.display = (off || (alone && part !== el.ctx)) ? 'none' : '';
            }
        });
    }

    function drawList() {
        var html = '';

        if (state.off) {
            el.list.innerHTML = '<div class="sd-ai-note" role="status"><span class="bi bi-slash-circle" aria-hidden="true"></span><span>' + esc(state.off) + '</span></div>';
            return;
        }

        if (state.loading && !state.loaded) {
            html = '<div class="sd-ai-empty"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span></div>';
        } else {
            var none = !state.agents.length || !state.agents.some(function (a) { return a.ready; });


            // The session's grant, with the way to end it (board C3).
            if (consoleGrant.session) {
                html += '<div class="sd-ai-sum sd-ai-grant"><span class="bi bi-terminal" aria-hidden="true"></span>' + esc(t('console_allowed')) +
                    ' · <button type="button" class="sd-ai-link" data-act="console-take-back">' + esc(t('console_take_back')) + '</button></div>';
            }

            if (state.lines.length && state.more) {
                html += earlierRow();
            }

            html += talkRows(listTalk(state.lines, state.requests, state.talk));

            // The start, while nothing was asked on this page since the
            // talk's last New conversation: under what was asked elsewhere.
            if (!state.requests.length && !state.problem && !none && !(state.talk && state.talk.continued)) {
                html += drawStart();
            }

            if (state.problem) {
                html += note(state.problem, problemLink(state.problemPage));
            }

            if (none) {
                var whys = state.agents.filter(function (a) { return !a.ready && a.problem; });
                var urls = cfg.settingsUrls || {};
                var url = (whys.length && urls[whys[0].agent]) ? urls[whys[0].agent] : (cfg.settingsUrl || '#');

                // A reason that is a label's words, without a full stop, gets
                // one here, where the next assistant's follows it.
                html += note([t('none_ready')].concat(whys.map(function (a) { return t('agent_why', { agent: a.label, why: a.problem.replace(/([^.!?…])$/, '$1.') }); })).join(' '),
                    '<a class="sd-ai-link" href="' + esc(url) + '" target="_blank" rel="noopener">' + esc(t('setup')) + '</a>');
            }

            if (state.refusal) {
                html += note(state.refusal.text, state.refusal.retry ? '<button type="button" class="sd-ai-link" data-act="retry">' + esc(t('try_again')) + '</button>' : '');
            }
        }

        var before = el.list.innerHTML === '' ? null : { top: el.list.scrollTop, height: el.list.scrollHeight, client: el.list.clientHeight };

        el.list.innerHTML = html;
        // The conversation the talk goes on from, over its first line.
        if (state.talk && state.talk.continued && !state.more && !state.loading) {
            el.list.insertBefore(pastList().above(state.talk.continued, el.list), el.list.firstChild);
        }
        placePermissions();
        placeRecords();
        watchPieces();
        el.list.scrollTop = listScrollAfter(before, el.list.scrollHeight, state.toEnd);
        state.toEnd = false;
    }

    // The card "Permission needed" (pg_assistant_permission.js) is a node
    // with its own button: a place is left for it in the list's markup.
    function permissionPlace(card) {
        if (!card || !window.pgAssistantPermission) {
            return '';
        }

        permissions[card.id] = card;

        return '<div data-permission="' + esc(card.id) + '"></div>';
    }

    function placePermissions() {
        var look = {
            card: 'sd-ai-ask', decided: 'sd-ai-ask sd-ai-ask-decided', body: 'sd-ai-ask-body',
            title: '', titleTag: 'b', does: '', why: '', foot: 'sd-ai-prop-btns',
            yes: 'sd-ai-btn-primary', other: 'sd-ai-btn-ghost', no: 'sd-ai-quiet sd-ai-ask-no',
            line: '', lineTag: 'small', way: 'sd-ai-quiet', arrow: 'sd-ai-ask-arrow', error: 'sd-ai-note'
        };

        Array.prototype.forEach.call(el.list.querySelectorAll('[data-permission]'), function (place) {
            place.appendChild(window.pgAssistantPermission.card(permissions[place.getAttribute('data-permission')], null, load, look));
        });
        permissions = {};
    }

    function drawRequest(req) {
        var html = '<article class="sd-ai-item" data-request="' + req.id + '">';

        html += '<div class="sd-ai-q">' +
            '<span class="sd-ai-badge">' + esc(agentLabel(req.agent)) + '</span>' +
            (req.node_id ? '<span class="sd-ai-badge sd-ai-badge-muted" title="' + esc(req.node_id) + '"><span class="bi bi-bounding-box" aria-hidden="true"></span></span>' : '') +
            '<span class="sd-ai-time">' + esc(day(req.created_at)) + '</span>' +
            '</div>' +
            chipsHtml(req.attachments || [], false) +
            '<div class="sd-ai-prompt">' + esc(req.prompt) + '</div>';

        if (req.context && req.context.summarised) {
            html += '<div class="sd-ai-sum"><span class="bi bi-arrows-collapse" aria-hidden="true"></span>' + esc(t('summarised')) + '</div>';
        }

        html += drawWork(req);
        html += drawConsoleAsk(req);

        if (req.waiting && req.agent === 'claude') {
            html += '<div class="sd-ai-muted sd-ai-wait">' + esc(t('wait_claude')) + '</div>';
        }

        if (req.status === 'failed' && req.error) {
            html += '<div class="sd-ai-answer">' + words(req.error) + '</div>';
        }

        // Only the newest request offers to take it up: one filled button
        // at a time.
        if (req.resumable && state.requests[0] === req) {
            html += '<div class="sd-ai-prop-btns sd-ai-resume">' +
                '<button type="button" class="sd-ai-btn-primary" data-act="go-on">' + esc((state.agent && state.agent !== req.agent) ? t('go_on_with', { agent: agentLabel(req.agent) }) : t('go_on')) + '</button>' +
                '<button type="button" class="sd-ai-btn-ghost" data-act="again">' + esc(t('start_again')) + '</button>' +
                '</div>';
        }

        if (req.answer) {
            html += '<div class="sd-ai-answer">' + words(req.answer) + '</div>';
        }

        if (req.scope === 'site' && (req.proposals || []).length) {
            html += drawSet(req);
        } else {
            (req.proposals || []).forEach(function (p) {
                html += drawProposal(p, req);
            });
        }

        if (!req.waiting && req.status === 'answered' && !(req.proposals || []).length && !req.records) {
            html += '<div class="sd-ai-muted">' + esc(t('no_proposal')) + '</div>';
        }

        // The cards of the records stand under the request's card, not in
        // it: the design's Apply and theirs are never one press.
        return html + permissionPlace(req.permission) + '</article>' +
            (req.records ? '<div class="sd-ai-records" data-bs-theme="dark" data-records="' + req.id + '"></div>' : '');
    }

    // An answer's words: the line ends kept, a link to a screen of this
    // site ("[Orders](address)") as a link that leaves the Studio open.
    function words(text) {
        return esc(text).replace(/\[([^\]\n]{1,160}|[^[\]\n]{0,300}(?:\[[^[\]\n]{0,300}(?:\[[^[\]\n]{0,300}\](?!\()[^[\]\n]{0,300}){0,4}\](?!\()[^[\]\n]{0,300}){1,5})\]\((https?:\/\/[^\s()]+|\/[^\s()]+)\)/g, function (all, name, address) {
            var url;

            try {
                url = new URL(address.replace(/&amp;/g, '&'), window.location.href);
            } catch (err) {
                return all;
            }

            return url.origin === window.location.origin
                ? '<a class="sd-ai-link" href="' + esc(url.href) + '" target="_blank" rel="noopener">' + name + '</a>' : all;
        }).replace(/\n/g, '<br>');
    }

    // The talk's cards as drawn, by request: what they show and their node.
    var recordNodes = {};

    // The talk's own cards (pg_assistant_cards.js) are nodes with their
    // buttons: a place is left for them in the list's markup. The list is
    // drawn anew at every step of a running request, so cards that did not
    // change keep their node, with an open menu and a file being drawn.
    function placeRecords() {
        var kept = {};

        Array.prototype.forEach.call(el.list.querySelectorAll('[data-records]'), function (place) {
            var id = Number(place.getAttribute('data-records'));
            var req = requestById(id);
            var item = req && req.records;

            if (!item || !window.pgAssistantCards) {
                return;
            }

            var shows = JSON.stringify(item);

            if (recordNodes[id] && recordNodes[id].shows === shows) {
                kept[id] = recordNodes[id];
                place.parentNode.replaceChild(kept[id].node, place);
                return;
            }

            kept[id] = { shows: shows, node: place };
            place.appendChild(window.pgAssistantCards.under(item, cfg.cardWords || {}, function (changeId, decision) {
                return decideRecord(requestById(id) || req, { change_id: changeId, decision: decision });
            }, function (answer, decision) {
                return decideRecord(requestById(id) || req, { all: 1, decision: decision });
            }, { post: window.pgAssistantCards.post, again: askAgain, mend: function (answered) {
                mendFound(requestById(id) || req, answered);
            } }));
            // What waits to be drawn, and what was given up.
            (item.lines || []).forEach(function (line) {
                var p = document.createElement('p');

                p.className = 'sd-ai-muted';
                p.textContent = line;
                place.appendChild(p);
            });
            // A record opens beside the Studio, whose page may hold unsaved work.
            place.addEventListener('click', function (e) {
                var link = e.target.closest ? e.target.closest('a[href]') : null;

                if (link) {
                    link.target = '_blank';
                    link.rel = 'noopener';
                }
            }, true);
        });
        recordNodes = kept;
    }

    // A piece of the talk the server leaves to a browser is drawn by this
    // tab too, and the cards are read again when it is in.
    function watchPieces() {
        var cards = window.pgAssistantCards;
        var waits = state.requests.filter(function (r) { return r.records && r.records.drawing; })[0];

        if (waits && cards && cards.watch) {
            cards.watch({ channel_id: waits.talk_id }, readMade, readMade);
        }
    }

    // The requests whose cards may have changed: one with a piece that
    // waited, one with a canvas, which a later request may have changed, and
    // one with a card that waits, whose place a later one may have taken.
    function readMade() {
        state.requests.filter(function (r) {
            return r.records && (r.records.drawing || (r.records.designs || []).length || (r.records.cards || []).some(function (one) { return one.status === 'pending'; }));
        }).forEach(function (r) {
            post('ai_status', { request_id: r.id }).then(function (resp) {
                replace(resp.request);
                draw();
            }).catch(function () { /* read with the next opening of the tab */ });
        });
    }

    // A press on a card of the talk, decided as in the panel's column. What
    // stands after is kept on the request, so the next drawing shows it.
    function decideRecord(req, press) {
        press.action = 'assistant_talk_decide';
        press.assistant = req.agent;
        press.message_id = req.records.id;

        return window.pgAssistantCards.post(press).then(function (data) {
            // The request may have been read again meanwhile.
            var item = (requestById(req.id) || req).records || req.records;
            var after = data.card;

            // A list or form open in another tab shows it as well.
            window.pgAssistantCards.told(item.cards, data.cards || (after ? [after] : []));

            if (data.cards) {
                // A page's card is drawn by the request, not here.
                item.cards = data.cards.filter(function (one) { return String(one.id).indexOf('design:') !== 0; });
            } else if (after) {
                item.cards = item.cards.map(function (one) { return one.id === after.id ? after : one; });
            }

            if ('bulk' in data) {
                item.bulk = data.bulk || null;
            }

            // The cards of other requests that would have done the same.
            var closed = (data.others || []).filter(function (one) {
                return state.requests.some(function (r) {
                    if (!r.records || (r.records.id !== one.id)) {
                        return false;
                    }

                    r.records.cards = one.cards.filter(function (card) { return String(card.id).indexOf('design:') !== 0; });
                    r.records.bulk = one.bulk || null;

                    return true;
                });
            });

            if (closed.length && !data.cards) {
                window.setTimeout(drawList, 0);
            }

            if (press.all) {
                return { cards: item.cards, bulk: item.bulk, sentence: data.sentence };
            }

            if (!after) {
                throw '';
            }

            // A flow opens beside the Studio, whose page may hold unsaved work.
            if (data.flow_url) {
                window.open(data.flow_url, '_blank', 'noopener');
                after.left = data.left || [];
            }

            if (data.cards) {
                window.setTimeout(drawList, 0);
            }

            return after;
        });
    }

    // The work's list: a line a tool call, a turning mark while it runs, a
    // closed request's end (stopped, not done) last.
    function drawWork(req) {
        var lines = req.work || [];
        var icons = { done: 'bi-check2', proposed: 'bi-check2', refused: 'bi-x', left: 'bi-exclamation-triangle', stopped: 'bi-pause-fill' };
        var html = '';
        var last = '';

        if (!lines.length && !req.waiting && req.status !== 'cancelled' && req.status !== 'failed') {
            return '';
        }

        if (!req.waiting && lines.length) {
            html += '<div class="sd-ai-lh"><span>' + esc(t('work_head')) + '</span><span class="sd-ai-sp"></span><span>' + esc(day(req.answered_at || req.created_at)) + '</span></div>';
        }

        lines.forEach(function (line) {
            last = line.where || last;
            html += '<div class="sd-ai-lr' + (line.state === 'refused' ? ' sd-ai-lr-bad' : ((line.state === 'left' || line.state === 'stopped') ? ' sd-ai-lr-wr' : '')) + '"><span class="bi ' + (icons[line.state] || 'bi-check2') + '" aria-hidden="true"></span>' +
                '<span class="sd-ai-lr-what">' + esc(line.what) + '</span>' +
                ((line.where || line.result) ? '<small>' + esc([line.where, line.result].filter(Boolean).join(' · ')) + '</small>' : '') + '</div>';
        });

        var asked = consoleWait(req);

        if (asked && !consoleDone[asked.id] && !consoleGrant.session) {
            html += '<div class="sd-ai-lr sd-ai-lr-run"><span class="bi bi-hourglass-split" aria-hidden="true"></span><span class="sd-ai-lr-what">' +
                esc(t('console_waiting')) + '</span></div>';
        } else if (req.waiting && req.waits) {
            html += '<div class="sd-ai-lr sd-ai-lr-wr sd-ai-lr-waits"><span class="bi bi-hourglass-split" aria-hidden="true"></span><span class="sd-ai-lr-what">' +
                esc(req.waits) + '</span></div>';
        } else if (req.waiting) {
            html += '<div class="sd-ai-lr sd-ai-lr-run"><span class="bi bi-arrow-repeat" aria-hidden="true"></span><span class="sd-ai-lr-what">' +
                esc(req.status === 'queued' ? t('queued') : ((req.wait && req.wait.kind === 'check') ? t('checking') : t('working'))) + '</span></div>';
        } else if (req.status === 'cancelled') {
            html += '<div class="sd-ai-lr sd-ai-lr-wr"><span class="bi bi-pause-fill" aria-hidden="true"></span><span class="sd-ai-lr-what">' + esc(t('stopped')) + '</span>' +
                (last ? '<small>' + esc(last) + '</small>' : '') + '</div>';
        } else if (req.status === 'failed') {
            html += '<div class="sd-ai-lr sd-ai-lr-bad"><span class="bi bi-x" aria-hidden="true"></span><span class="sd-ai-lr-what">' + esc(t('failed')) + '</span>' +
                (last ? '<small>' + esc(last) + '</small>' : '') + '</div>';
        }

        return '<div class="sd-ai-log" role="list" aria-label="' + esc(t('work_head')) + '">' + html.replace(/class="sd-ai-lr/g, 'role="listitem" class="sd-ai-lr') + '</div>';
    }

    // The lines of a proposal's page and design details: what each writes,
    // then the values.
    // Page and design details, then what the proposal places and the words
    // its finds replace (each with its hits), one line each.
    // A value moved to a variable has a checkbox while the card waits.
    function drawDetails(p) {
        return (p.fixes || []).concat(p.details || [], p.places || []).map(function (d) {
            var vals = (d.values || []).map(function (v) { return v.label + ': ' + v.value; }).join(' · ');
            var pick = (d.pick !== undefined && d.pick !== null && p.status === 'pending')
                ? '<input type="checkbox" class="sd-ai-pick" data-pick="' + esc(d.pick) + '" aria-label="' + esc(d.line) + '"' +
                    ((state.unpicked[p.id] || {})[d.pick] ? '' : ' checked') + '>'
                : '<span class="bi bi-circle-fill" aria-hidden="true"></span>';

            // A photo or a drawing is seen before it is applied.
            var shot = d.preview ? '<span class="sd-ai-card-pic sd-ai-card-shot"><img src="' + esc(d.preview) + '" alt="" loading="lazy"></span>' : '';

            return '<li>' + pick + '<span>' + esc(d.line) +
                (vals ? '<span class="sd-ai-card-val">' + esc(vals) + '</span>' : '') + shot + '</span></li>';
        }).join('');
    }

    // The rules of the page's own CSS a proposal takes away (warned of, as
    // the parts it removes) or changes and adds (lines); a long list is
    // folded until "Show all".
    function drawCss(p, lost) {
        return (p.css || []).filter(function (c) { return (c.kind === 'lost') === lost; }).map(function (c) {
            var shown = (state.showAll[p.id] || c.rules.length <= 6) ? c.rules : c.rules.slice(0, 6);
            var more = shown.length < c.rules.length ? ' … <button type="button" class="sd-ai-link" data-act="show-all">' + esc(t('show_all')) + '</button>' : '';
            var rules = esc(shown.join(' · ')) + more;

            return lost
                ? '<div class="sd-ai-warn"><span class="bi bi-exclamation-triangle" aria-hidden="true"></span> ' + esc(c.line) + ': ' + rules + '</div>'
                : '<li><span class="bi bi-circle-fill" aria-hidden="true"></span><span>' + esc(c.line) + '<span class="sd-ai-card-val">' + rules + '</span></span></li>';
        }).join('');
    }

    // The server's check of the page as the proposal leaves it (board B3):
    // a green line with nothing found, an amber one with what was found
    // listed under it.
    function drawCheck(p) {
        var c = p.check;

        if (!c || !c.line) {
            return '';
        }

        var warn = c.tone === 'warn';
        var html = '<div class="sd-ai-check' + (warn ? ' sd-ai-check-warn' : '') + '">' +
            '<span class="bi ' + (warn ? 'bi-exclamation-triangle' : 'bi-check2-circle') + '" aria-hidden="true"></span><span>' + esc(c.line) + '</span></div>';

        if (warn && c.problems && c.problems.length) {
            html += '<ul class="sd-ai-check-list">' + c.problems.map(function (one) {
                return '<li>' + esc(one) + '</li>';
            }).join('') + '</ul>';
        }

        return html;
    }

    // ── The browser check (designer_ai_check.js, boards C1, C4) ──
    // An open proposal for the page on the canvas that nobody checked yet:
    // drawn in a hidden Preview frame and tried, the result kept on the
    // proposal (ai_check_save), its card's line answers it. A shared
    // component's proposal is not drawn here.
    function checkable(p) {
        var b = bridge();
        var page = b.page();

        return !!(p && p.status === 'pending' && p.browser && !p.browser.tried && !p.component_id && page && page.page_id === p.page_id &&
            window.PgAiCheck && typeof b.previewDoc === 'function');
    }

    function checkAll(req) {
        var chain = Promise.resolve();

        (req.proposals || []).filter(checkable).forEach(function (p) {
            chain = chain.then(function () { return browserCheck(p); });
        });

        return chain;
    }

    function browserCheck(p) {
        if (state.checking[p.id] || !checkable(p)) {
            return Promise.resolve(false);
        }

        var b = bridge();

        state.checking[p.id] = { done: 0, total: 0 };
        draw();

        return post('ai_check_tree', { proposal_id: p.id, tree_json: b.treeJSON() }).then(function (resp) {
            return b.previewDoc(answerTree(resp));
        }).then(function (html) {
            return window.PgAiCheck.run({ html: html, progress: function (done, total) {
                var c = state.checking[p.id];

                if (c && total) {
                    c.done = done;
                    c.total = total;
                    draw();
                }
            } });
        }).then(function (result) {
            return post('ai_check_save', { proposal_id: p.id, result_json: JSON.stringify(result) });
        }).then(function (resp) {
            delete state.checking[p.id];

            [p, findProposal(p.id)].forEach(function (one) {
                if (one && resp.proposal) {
                    one.browser = resp.proposal.browser;
                    one.browser_result = resp.proposal.browser_result;
                }
            });
            draw();

            return true;
        }).catch(function (err) {
            delete state.checking[p.id];
            draw();
            // The site's own sentence when it gave one (a proposal that no
            // longer fits the page), else the panel's.
            toast(esc(t('check_failed') + ((err && err.pgKind === 'server' && err.message) ? ' ' + err.message : '')), 'warning', 8000);

            return false;
        });
    }

    // The browser check's line under the server's: turning while it runs.
    function drawBrowser(p) {
        var c = state.checking[p.id];

        if (c) {
            return '<div class="sd-ai-check sd-ai-check-run"><span class="bi bi-arrow-repeat" aria-hidden="true"></span><span>' +
                esc(c.total ? t('checking_n', { done: Math.min(c.done + 1, c.total), total: c.total }) : t('checking')) + '</span></div>';
        }

        return drawCheck({ check: p.browser });
    }

    // A picture's proposal (board B4): a card for each picture it places.
    // Place on any of them applies the whole proposal.
    function drawPictureCards(p) {
        var pictures = proposalPictures(p);
        var more = (p.ops_count || 0) - pictures.length;

        return pictures.map(function (pic, i) {
            return drawPictureCard(p, pic, i, more);
        }).join('');
    }

    // One picture's card: the picture, its size, what it is made of and
    // where it was saved, then Place, Edit in Artifact Canvas and Draw
    // again. The proposal's other lines (its other changes, its words, the
    // check) are on the first card alone; "more" counts its changes besides
    // its pictures.
    function drawPictureCard(p, pic, index, more) {
        var first = (index === 0);
        var made = pic.width + ' × ' + pic.height + (pic.base ? ' · ' + pic.base : '');
        var html = '<div class="sd-ai-card" data-proposal="' + p.id + '" data-picture="' + index + '">' +
            '<div class="sd-ai-card-head"><span class="bi bi-image" aria-hidden="true"></span><span>' + esc(t('picture_for', { page: p.page_name || '' })) + '</span></div>' +
            '<div class="sd-ai-card-pic" style="aspect-ratio: ' + (pic.width || 2) + ' / ' + (pic.height || 1) + '">' +
            (pic.pending ? '<span class="sd-ai-card-pic-wait"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> ' + esc(t('picture_drawing')) + '</span>'
                : '<img src="' + esc(pic.url) + '" alt="" loading="lazy">') +
            '</div>';

        made += pic.texts ? (pic.base ? ', ' : ' · ') + (pic.texts === 1 ? t('picture_one_text') : t('picture_texts', { n: pic.texts })) : '';
        html += '<ul class="sd-ai-card-lines">' +
            '<li><span class="bi bi-circle-fill" aria-hidden="true"></span><span>' + esc(made) + '</span></li>' +
            '<li><span class="bi bi-circle-fill" aria-hidden="true"></span><span>' + esc(t('picture_saved', { folder: pic.folder })) + '</span></li>' +
            // Place applies the request's other changes of the page too.
            (first && more > 0 ? '<li><span class="bi bi-circle-fill" aria-hidden="true"></span><span>' + esc(more === 1 ? t('picture_one_more') : t('picture_more', { n: more })) + '</span></li>' : '') +
            (first ? drawDetails(p) : '') +
            '</ul>';
        html += first ? drawWords(p) + drawCheck(p) : '';

        if (p.status === 'pending') {
            html += '<div class="sd-ai-card-foot">' +
                '<button type="button" class="sd-ai-btn-primary" data-act="apply">' + esc(t('place')) + '</button>' +
                '<button type="button" class="sd-ai-btn-ghost" data-act="picture-edit">' + esc(t('picture_edit')) + '</button>' +
                '<button type="button" class="sd-ai-quiet" data-act="picture-again">' + esc(t('picture_draw_again')) + '</button>' +
                '</div>';
        } else if (p.status === 'applied') {
            html += '<div class="sd-ai-ok"><span class="bi bi-check2-circle" aria-hidden="true"></span> ' + esc(t('picture_placed')) + '</div>';
        } else {
            html += '<div class="sd-ai-muted">' + esc(p.status === 'dismissed' ? t('dismissed') : (p.status === 'stale' ? t('stale') : (p.status === 'reverted' ? t('reverted') : p.status))) + '</div>';
        }

        return html + '</div>';
    }

    // One page's proposal (board B3): the count and the page in the head,
    // a line a change, the words it changes, then Apply and Dismiss.
    function drawProposal(p, req) {
        if (p.picture) {
            return drawPictureCards(p);
        }

        var n = p.ops_count || 0;
        var page = p.page_name || (bridge().page() ? bridge().page().page_name : '');
        var head = page ? (n === 1 ? t('one_change_on', { page: page }) : t('changes_on', { n: n, page: page })) : (n === 1 ? t('one_change') : t('changes', { n: n }));
        var html = '<div class="sd-ai-card" data-proposal="' + p.id + '">' +
            '<div class="sd-ai-card-head"><span class="bi bi-file-earmark-diff" aria-hidden="true"></span><span>' + esc(head) + '</span></div>';

        // The answer above already says what the proposal does.
        if (p.summary && !(req && req.answer)) {
            html += '<div class="sd-ai-card-sum">' + esc(p.summary) + '</div>';
        }

        var lines = drawDetails(p) + drawCss(p, false);

        if (p.whole_page) {
            lines += '<li><span class="bi bi-circle-fill" aria-hidden="true"></span><span>' + esc(t('whole')) + '</span></li>';
        }

        if (lines) {
            html += '<ul class="sd-ai-card-lines">' + lines + '</ul>';
        }

        html += drawWords(p) + drawCss(p, true);

        if (p.removed && p.removed.length) {
            html += '<div class="sd-ai-warn"><span class="bi bi-exclamation-triangle" aria-hidden="true"></span> ' + esc(t('removes', { list: p.removed.join(', ') })) + '</div>';
        }

        if (p.dropped && p.dropped.length) {
            html += '<div class="sd-ai-warn"><span class="bi bi-shield-exclamation" aria-hidden="true"></span> ' + esc(t('dropped', { list: p.dropped.join(', ') })) + '</div>';
        }

        html += drawCheck(p) + drawBrowser(p);

        // Not tried yet (board C4): "Check it now" is the filled button,
        // Apply stands quiet beside it until the check has run.
        var untried = checkable(p);

        if (p.status === 'pending') {
            html += '<div class="sd-ai-card-foot">' +
                (untried ? '<button type="button" class="sd-ai-btn-primary" data-act="check"' + (state.checking[p.id] ? ' disabled' : '') + '>' + esc(t('check_now')) + '</button>' : '') +
                '<button type="button" class="' + (untried ? 'sd-ai-btn-ghost' : 'sd-ai-btn-primary') + '" data-act="apply">' + esc(t('apply')) + '</button>' +
                compareButton(p) +
                '<button type="button" class="sd-ai-quiet" data-act="dismiss">' + esc(t('dismiss')) + '</button>' +
                '</div>';
        } else if (p.status === 'applied') {
            html += '<div class="sd-ai-ok"><span class="bi bi-check2-circle" aria-hidden="true"></span> ' + esc(p.applied_to === 'page' ? t('applied_page') : t((p.details && p.details.length) ? 'applied_details' : 'applied')) + '</div>';

            if (p.applied_to === 'editor') {
                html += '<div class="sd-ai-card-foot"><button type="button" class="sd-ai-btn-ghost" data-act="apply">' + esc(t('reapply')) + '</button>' + compareButton(p) + '</div>';
            }
        } else {
            html += '<div class="sd-ai-muted">' + esc(p.status === 'dismissed' ? t('dismissed') : (p.status === 'stale' ? t('stale') : (p.status === 'reverted' ? t('reverted') : p.status))) + '</div>';
        }

        return html + '</div>';
    }

    function count(list, test) {
        return list.filter(test).length;
    }

    // The set of a request for the whole site: a head line with what is
    // done and the buttons that act on every page, then a card a page.
    function drawSet(req) {
        var list = req.proposals || [];
        var pending = count(list, function (p) { return p.status === 'pending'; });
        var applied = count(list, function (p) { return p.status === 'applied'; });
        var open = count(list, function (p) { return p.status === 'pending' || p.status === 'stale'; });
        var back = count(list, function (p) { return !!p.revertible; });
        var busy = !!state.setBusy[req.id];
        var head = (list.length === 1) ? t('set_head_one') : t('set_head', { n: list.length });

        if (applied) {
            head += ' · ' + t('set_done', { applied: applied, waiting: pending });
        }

        var html = '<div class="sd-ai-set-head"><span class="sd-ai-set-title">' + esc(head) + '</span>';

        if (pending || open || back) {
            html += '<span class="sd-ai-prop-btns">' +
                (pending ? '<button type="button" class="sd-ai-btn-primary" data-act="apply-all"' + (busy ? ' disabled' : '') + '><span class="bi bi-magic" aria-hidden="true"></span> ' + esc(t('apply_all')) + '</button>' : '') +
                (open ? '<button type="button" class="sd-ai-btn-ghost" data-act="dismiss-all"' + (busy ? ' disabled' : '') + '>' + esc(t('dismiss_all')) + '</button>' : '') +
                (back ? '<button type="button" class="sd-ai-btn-ghost" data-act="take-back-all"' + (busy ? ' disabled' : '') + '><span class="bi bi-arrow-counterclockwise" aria-hidden="true"></span> ' + esc(t('take_back_all')) + '</button>' : '') +
                '</span>';
        }

        html += '</div>';

        list.forEach(function (p) {
            html += drawSetCard(p);
        });

        return html;
    }

    function drawWords(p) {
        var words = p.words || [];
        var shown = state.showAll[p.id] ? words : words.slice(0, 3);
        var html = '';

        shown.forEach(function (w) {
            html += '<div class="sd-ai-word">';

            if (w.before === '') {
                html += '<span class="sd-ai-muted">' + esc(t('words_added')) + ':</span> ' + esc(w.after);
            } else if (w.after === '') {
                html += '<span class="sd-ai-muted">' + esc(t('words_removed')) + ':</span> <s>' + esc(w.before) + '</s>';
            } else {
                html += '<span class="sd-ai-muted">' + esc(w.before) + '</span> <span class="bi bi-arrow-right" aria-hidden="true"></span> ' + esc(w.after);
            }

            html += '</div>';
        });

        if (words.length > shown.length) {
            html += '<button type="button" class="sd-ai-link" data-act="show-all">' + esc(t('show_all')) + '</button>';
        }

        return html;
    }

    // One page of a set: its name, its count of changes, the words it
    // changes, its state in words and what can still be done with it.
    // A shared component's card names it and the pages that show it.
    function drawSetCard(p) {
        var component = p.component_id > 0;
        var here = !component && (p.page_id === state.pageId);
        var n = p.changes || p.ops_count || 0;
        var title = component ? t('component', { name: p.page_name || ('#' + p.component_id) }) : (p.page_name || ('#' + p.page_id));
        var facts = [];

        if (component) {
            facts.push(p.component_pages === 1 ? t('on_page_one') : t('on_pages', { n: p.component_pages || 0 }));
        }

        if (p.designs_told) {
            facts.push(p.designs_told);
        }

        facts.push(n === 1 ? t('one_change') : t('changes', { n: n }));

        var html = '<div class="sd-ai-prop" data-proposal="' + p.id + '">' +
            '<div class="sd-ai-prop-sum"><strong>' + esc(title) + '</strong> ' +
            '<span class="sd-ai-muted">· ' + esc(facts.join(' · ')) + '</span></div>';

        var details = drawDetails(p) + drawCss(p, false);

        if (details) {
            html += '<ul class="sd-ai-card-lines sd-ai-set-lines">' + details + '</ul>';
        }

        html += drawWords(p) + drawCss(p, true);

        if (p.removed && p.removed.length) {
            html += '<div class="sd-ai-warn"><span class="bi bi-exclamation-triangle" aria-hidden="true"></span> ' + esc(t('removes', { list: p.removed.join(', ') })) + '</div>';
        }

        if (p.dropped && p.dropped.length) {
            html += '<div class="sd-ai-warn"><span class="bi bi-shield-exclamation" aria-hidden="true"></span> ' + esc(t('dropped', { list: p.dropped.join(', ') })) + '</div>';
        }

        html += drawCheck(p);

        var open = '<button type="button" class="sd-ai-btn-ghost" data-act="open"><span class="bi bi-box-arrow-up-right" aria-hidden="true"></span> ' + esc(t(component ? 'open_component' : 'open_page')) + '</button>';

        if (p.status === 'pending') {
            // The page on this canvas is open here, not somewhere else.
            if (p.held && !here) {
                html += '<div class="sd-ai-muted"><span class="bi bi-hourglass-split" aria-hidden="true"></span> ' + esc(t('held')) + '</div>';
            }

            // The set's head holds the one filled button, Apply all.
            html += '<div class="sd-ai-prop-btns">' + open +
                '<button type="button" class="sd-ai-btn-ghost" data-act="apply"><span class="bi bi-magic" aria-hidden="true"></span> ' + esc(t('apply')) + '</button>' +
                compareButton(p) +
                '<button type="button" class="sd-ai-btn-ghost" data-act="dismiss">' + esc(t('dismiss')) + '</button>' +
                '</div>';
        } else if (p.status === 'applied') {
            html += '<div class="sd-ai-ok"><span class="bi bi-check2-circle" aria-hidden="true"></span> ' + esc(p.applied_to === 'editor' ? t('applied') : t('set_applied')) + '</div>';
        } else if (p.status === 'stale') {
            html += '<div class="sd-ai-muted"><span class="bi bi-exclamation-circle" aria-hidden="true"></span> ' + esc(t('stale')) + '</div>' +
                '<div class="sd-ai-prop-btns"><button type="button" class="sd-ai-btn-ghost" data-act="dismiss">' + esc(t('dismiss')) + '</button></div>';
        } else {
            html += '<div class="sd-ai-muted">' + esc(p.status === 'dismissed' ? t('dismissed') : (p.status === 'reverted' ? t('reverted') : p.status)) + '</div>';
        }

        return html + '</div>';
    }

    // The list's head: the time today, the date before.
    function day(unix) {
        if (!unix) {
            return '';
        }

        var dates = window.PGWsDates;

        return dates.text(unix, dates.text(unix, 'iso') === dates.text(Date.now() / 1000, 'iso') ? 'time' : 'date');
    }

    /* ------------------------------------------------------------------
       Clicks
       ------------------------------------------------------------------ */

    function onListClick(e) {
        var row = e.target.closest ? e.target.closest('[data-start]') : null;

        if (row) {
            startRow(row.getAttribute('data-start'));
            return;
        }

        var recipe = e.target.closest ? e.target.closest('[data-recipe]') : null;

        if (recipe) {
            useRecipe(recipe.getAttribute('data-recipe'));
            return;
        }

        var btn = e.target.closest ? e.target.closest('[data-act]') : null;

        if (!btn) {
            return;
        }

        var act = btn.getAttribute('data-act');
        var propEl = btn.closest('[data-proposal]');

        if (act === 'more-starts') {
            state.allStarts = true;
            drawList();
            return;
        }

        if (act === 'recipes') {
            state.recipesOpen = !state.recipesOpen;
            drawList();
            return;
        }

        if (act === 'site-build') {
            siteAsk();
            return;
        }

        if (act === 'fold') {
            var key = btn.getAttribute('data-fold');

            state.folds[key] = !state.folds[key];
            drawList();
            return;
        }

        if (act === 'show-earlier') {
            showEarlier(btn);
            return;
        }

        if (act === 'retry') {
            state.refusal = null;
            send();
            return;
        }

        if (act === 'console-take-back') {
            consoleGrant.session = false;
            draw();
            return;
        }
        var reqEl = btn.closest('[data-request]');

        if (propEl && (act === 'apply' || act === 'compare' || act === 'dismiss' || act === 'open' || act === 'show-all' || act === 'check' || act === 'picture-edit' || act === 'picture-again')) {
            var proposal = findProposal(parseInt(propEl.getAttribute('data-proposal'), 10));

            if (!proposal) {
                return;
            }

            if (act === 'show-all') {
                state.showAll[proposal.id] = true;
                draw();
            } else if (act === 'open') {
                openPage(proposal);
            } else if (act === 'check') {
                browserCheck(proposal);
            } else if (act === 'picture-edit') {
                editPicture(proposalPictures(proposal)[parseInt(propEl.getAttribute('data-picture'), 10) || 0]);
            } else if (act === 'picture-again') {
                pictureAgain();
            } else if (act === 'compare') {
                compare(proposal, btn);
            } else if (act === 'apply') {
                btn.disabled = true;
                applyCard(proposal).then(function () { btn.disabled = false; });
            } else {
                dismiss(proposal);
            }

            return;
        }

        if (reqEl && (act === 'apply-all' || act === 'dismiss-all' || act === 'take-back-all')) {
            var setId = parseInt(reqEl.getAttribute('data-request'), 10);

            state.requests.forEach(function (r) {
                if (r.id === setId) {
                    setAction(r, act);
                }
            });

            return;
        }

        if (reqEl && (act === 'console-session' || act === 'console-once' || act === 'console-no')) {
            var asking = parseInt(reqEl.getAttribute('data-request'), 10);

            state.requests.forEach(function (r) {
                if (r.id === asking) {
                    consoleChoose(r, act);
                }
            });

            return;
        }

        if (reqEl && (act === 'go-on' || act === 'again')) {
            var id = parseInt(reqEl.getAttribute('data-request'), 10);

            state.requests.forEach(function (r) {
                if (r.id === id) {
                    takeUp(r, act === 'go-on' ? 'go_on' : 'again');
                }
            });
        }
    }

    // "Go on" asks the stopped request's words again with what it did and
    // said, by the request's own assistant, whose transcript it carries;
    // "Start again" asks them afresh, by the assistant chosen in the picker.
    // The page is read again either way.
    function takeUp(req, mode) {
        if (state.sending) {
            return;
        }

        var agent = (mode === 'go_on') ? req.agent : (agentReady(state.agent) ? state.agent : req.agent);

        ask({
            scope: req.scope === 'site' ? 'site' : (req.node_id ? 'selection' : 'page'),
            node_id: req.scope === 'site' ? '' : (req.node_id || ''),
            agent: agent,
            prompt: req.prompt,
            continues: req.id,
            mode: mode
        }, false);
    }

    // "Fix what is found" on an applied card: the same assistant is asked,
    // and the server hands it what was found.
    function mendFound(req, answered) {
        if (state.sending) {
            return;
        }

        ask({
            scope: req.scope === 'site' ? 'site' : 'page',
            node_id: '',
            agent: req.agent,
            prompt: cfg.cardWords.found_fix,
            mends: answered
        }, false);
    }

    /* ------------------------------------------------------------------
       Build the site from a description (the start's wide row)
       ------------------------------------------------------------------ */

    // A designer's, with Pinegrap AI writing (the editor says).
    function siteOffered() {
        var b = bridge();

        return !!(b && typeof b.siteBuildOn === 'function' && b.siteBuildOn());
    }

    // The box's text is the description. A design with pages asks first:
    // the run adds pages and replaces none.
    function siteAsk() {
        var text = el.input.value.trim();

        // A run under way keeps its line; its Stop is the way out.
        if (el.site.querySelector('.sd-sr:not(.sd-sr-end)')) {
            return;
        }

        if (!text) {
            siteSay('<div class="sd-ai-note" role="status"><span class="bi bi-info-circle" aria-hidden="true"></span><span>' + esc(t('site_empty')) + '</span></div>');
            el.input.focus();
            return;
        }

        if (bridge().hasPages()) {
            siteSay('<div class="sd-ai-ask" role="group" aria-label="' + esc(t('start_site')) + '">' +
                '<b><span class="bi bi-stars" aria-hidden="true"></span>' + esc(t('start_site')) + '</b>' +
                '<p>' + esc(t('site_adds')) + '</p>' +
                '<div class="sd-ai-prop-btns">' +
                    '<button type="button" class="sd-ai-btn-primary" data-site="go">' + esc(t('site_go')) + '</button>' +
                    '<button type="button" class="sd-ai-btn-ghost sd-ai-ask-no" data-site="close">' + esc(t('site_cancel')) + '</button>' +
                '</div></div>');
            var go = el.site.querySelector('[data-site="go"]');

            if (go) {
                go.focus();
            }

            return;
        }

        siteGo(text);
    }

    function siteSay(html) {
        el.site.innerHTML = html;
    }

    // The plan of pages for the description (designer/site_plan, as the
    // New design window asks it), then the run makes them.
    function siteGo(text) {
        var b = bridge();

        siteSay('<div class="sd-ai-site-wait" role="status"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span>' + esc(t('site_planning')) + '</div>');

        // The design's id tells the plan which capabilities it has already.
        b.post('site_plan', { text: text, name: b.design(), design: (window.sdDesign && window.sdDesign.styleId) || 0 }).then(null, function () {
            throw new Error(t('site_lost'));
        }).then(function (resp) {
            if (!resp || resp.status !== 'success' || !resp.plan || !Array.isArray(resp.plan.pages)) {
                throw new Error((resp && resp.message) || t('site_failed'));
            }

            var d = resp.drafts || {};

            // The run would stop half way: the day's drafts are too few.
            if (d.run > d.left) {
                throw new Error(t('site_drafts', { run: d.run, left: d.left }));
            }

            siteSay('');

            // The pages the site needs to work and what the description asks
            // for, as the plan screen's "Make my site" hands them over; they
            // are not drawn, so they take none of the drafts counted above.
            var run = resp.plan.run || {};

            return b.siteBuild({ brief: resp.plan.brief || {}, pages: resp.plan.pages, theme: resp.plan.theme || {}, kit: run.kit || null, capabilities: run.capabilities || null, held: run.held || {} }, el.site).then(function (r) {
                if (!r || !r.ok) {
                    throw new Error((r && r.message) || t('site_failed'));
                }

                el.input.value = '';
                el.form.classList.remove('sd-ai-typed');
            });
        }).catch(function (err) {
            siteSay('<div class="sd-ai-note" role="alert"><span class="bi bi-exclamation-triangle" aria-hidden="true"></span><span>' + esc((err && err.message) || t('site_failed')) +
                ' <button type="button" class="sd-ai-link" data-site="close">' + esc(t('site_close')) + '</button></span></div>');
        });
    }

    function onSiteClick(e) {
        var btn = e.target.closest ? e.target.closest('[data-site]') : null;

        if (!btn) {
            return;
        }

        if (btn.getAttribute('data-site') === 'go') {
            var text = el.input.value.trim();

            if (text) {
                siteGo(text);
            } else {
                siteAsk();
            }

            return;
        }

        siteSay('');
        el.input.focus();
    }

    // A row of the start writes its sentence into the box for the scope
    // chosen; Send is still the person's.
    function startRow(key) {
        starts().forEach(function (row) {
            if (row.key === key) {
                var size = (row.found && state.scope !== 'site' && typeof bridge().size === 'function') ? bridge().size() : null;

                el.input.value = (size ? t('start_found_size', { size: size.label }) : t(row.text[state.scope] || row.text.page)) + ' ';
                state.found = !!row.found;
                drawChips();
                el.form.classList.add('sd-ai-typed');
                el.input.focus();
                el.input.setSelectionRange(el.input.value.length, el.input.value.length);
            }
        });
    }

    function setScope(scope) {
        state.scopeFell = false;

        if (scope === state.scope) {
            drawTarget();
            return;
        }

        state.scope = scope;

        // Page and Whole design leave the element; Selection keeps it.
        if (scope !== 'selection') {
            var b = bridge();

            if (b && b.selected()) {
                state.lastSelected = '';
                b.select(null);
            }
        }

        drawScope();
        drawTarget();
        drawSending();
    }

    function onScopeClick(e) {
        var btn = e.target.closest ? e.target.closest('[data-scope]') : null;

        if (btn) {
            setScope(btn.getAttribute('data-scope'));
            el.input.focus();
        }
    }

    // Left and Right move between the scopes, as in a radio group.
    function onScopeKey(e) {
        if (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight') {
            return;
        }

        var opts = Array.prototype.slice.call(el.scope.querySelectorAll('[data-scope]'));
        var at = opts.indexOf(document.activeElement);

        if (at === -1) {
            return;
        }

        e.preventDefault();

        var next = opts[(at + (e.key === 'ArrowRight' ? 1 : opts.length - 1)) % opts.length];

        setScope(next.getAttribute('data-scope'));
        next.focus();
    }

    function agentRow(agent) {
        for (var i = 0; i < state.agents.length; i++) {
            if (state.agents[i].agent === agent) {
                return state.agents[i];
            }
        }

        return null;
    }

    // A row held back by the page permission: a person who may give it is
    // asked, and on yes it is given and the assistant chosen; anybody else
    // reads who gives it, and nothing changes.
    function give(agent) {
        var a = agentRow(agent);

        if (!a || !a.lacking) {
            return;
        }

        if (!a.may_give) {
            state.askAdmin = a.agent;
            drawAgents();
            agentMenu(true);
            return;
        }

        agentMenu(false);

        var message = t('give_app', { app: a.app_name, perm: (a.lacking || []).join(', ') });
        var asked = (typeof window.pgConfirm === 'function')
            ? window.pgConfirm({ title: a.question, message: message, confirmText: t('give'), variant: 'primary', look: 'a', afterClose: true })
            : Promise.resolve(window.confirm(a.question + '\n' + message));

        asked.then(function (ok) {
            if (!ok) {
                el.agentBtn.focus();
                return;
            }

            post('ai_give', { agent: a.agent }).then(function (resp) {
                state.agents = resp.agents || state.agents;

                if (agentReady(a.agent)) {
                    state.agent = a.agent;
                    storeSet(AGENT_KEY, a.agent);
                    toast(esc(t('given', { agent: a.label })), 'success', 5000);
                }

                draw();
                el.agentBtn.focus();
            }, function (err) {
                toast(esc(problem(err)), 'error', 8000);
            });
        });
    }

    function onAgentClick(e) {
        var btn = e.target.closest ? e.target.closest('[data-agent]') : null;

        if (btn && !btn.disabled && !agentReady(btn.getAttribute('data-agent'))) {
            give(btn.getAttribute('data-agent'));
            return;
        }

        if (btn && !btn.disabled) {
            var was = state.agent;

            state.agent = btn.getAttribute('data-agent');
            storeSet(AGENT_KEY, state.agent);
            drawAgents();
            drawSending();
            agentMenu(false);
            el.agentBtn.focus();

            // Each assistant has its own talk with the person.
            if (state.agent !== was) {
                load();
            }
        }
    }

    /* ------------------------------------------------------------------
       Start
       ------------------------------------------------------------------ */

    // A new selection on the canvas is a new target: the scope goes to
    // Selection, unless Whole design was chosen; with the selection gone,
    // Selection goes back to Page and the line says so.
    function watchSelection() {
        setInterval(function () {
            if (!state.open) {
                return;
            }

            var b = bridge();
            var node = b ? b.selected() : null;
            var id = node ? node._id : '';
            var last = state.lastSelected || '';

            if (id && id !== last && state.scope === 'page') {
                state.scope = 'selection';
                state.scopeFell = false;
                drawScope();
                drawTarget();
            } else if (!id && last && state.scope === 'selection') {
                state.scope = 'page';
                state.scopeFell = true;
                drawScope();
                drawTarget();
            } else if (!id) {
                // Another element of a component may be outlined by now.
                drawTarget();
            }

            state.lastSelected = id;
        }, 500);
    }

    // "Compare in the designer" (…&ai_compare=1): the tab on the card and
    // the window open, once the page lock is known, so a page somebody else
    // has open keeps Apply off with the held card's sentence.
    function compareFromLink(proposal) {
        var b = bridge();
        var card = el.list ? el.list.querySelector('[data-proposal="' + proposal.id + '"]') : null;
        var tries = 0;

        if (card && typeof card.scrollIntoView === 'function') {
            card.scrollIntoView({ block: 'nearest' });
        }

        var wait = setInterval(function () {
            if (b && typeof b.lockKnown === 'function' && !b.lockKnown() && ++tries < 20) {
                return;
            }

            clearInterval(wait);
            compare(proposal);
        }, 250);
    }

    // Opened from a workspace answer (…&ai_proposal=ID): the proposal goes on
    // the canvas once the page is there, as one undo step; with Compare
    // asked for, the window opens on it instead and nothing is applied.
    function openProposalFromLink() {
        var id = linkedId();

        if (!id) {
            return;
        }

        var tries = 0;
        var wait = setInterval(function () {
            var b = bridge();
            var ready = b && b.tree() && document.querySelector('#sd-canvas iframe');

            if (!ready && ++tries < 40) {
                return;
            }

            clearInterval(wait);
            open();

            post('ai_state', { page_id: b.page() ? b.page().page_id : 0, proposal_id: id, agent: state.agent || storeGet(AGENT_KEY) || '' }).then(function (resp) {
                state.pageId = b.page() ? b.page().page_id : 0;
                state.usage = resp.usage || state.usage;

                if (resp.requests) {
                    keepTalk(resp);
                }
                var found = null;

                (resp.requests || []).forEach(function (r) {
                    (r.proposals || []).forEach(function (p) { if (p.id === id) { found = p; } });
                });

                // A proposal made from a channel is not among the editor's
                // requests: it is applied by its id alone.
                var proposal = found || { id: id, page_id: b.page() ? b.page().page_id : 0, node_id: '', status: 'pending' };

                if (cfg.compare) {
                    draw();

                    if (window.PgDesignerAICompare.offered(proposal, inSet(proposal))) {
                        compareFromLink(proposal);
                    }

                    return;
                }

                if (proposal.status === 'pending' || (proposal.status === 'applied' && proposal.applied_to === 'editor')) {
                    apply(proposal, true).then(function (ok) {
                        if (ok) {
                            toast(esc(t('from_workspace')), 'success', 9000);
                        }
                    });
                }

                draw();
            }).catch(function (err) {
                toast(esc(problem(err)), 'error', 8000);
            });
        }, 250);
    }

    function boot() {
        watchSelection();
        openProposalFromLink();

        // Requests still waiting from an earlier visit are carried on.
        setTimeout(function () {
            if (!state.loaded) {
                var b = bridge();
                var page = b ? b.page() : null;

                if (page && page.page_id > 0) {
                    state.pageId = page.page_id;
                    post('ai_state', { page_id: page.page_id, proposal_id: linkedId(), agent: state.agent || storeGet(AGENT_KEY) || '' }).then(function (resp) {
                        state.loaded = true;
                        state.agents = resp.agents || [];
                        state.problem = resp.page_ok ? '' : (resp.problem || '');
                        state.usage = resp.usage || null;
                        state.off = resp.switched_off ? String(resp.off_note || '') : '';
                        keepTalk(resp);

                        if (retireIfUnset()) {
                            return;
                        }

                        // The assistant this browser saved, as load() picks it:
                        // the tab opened later is not read again.
                        state.agent = listAgent(state.agents, (resp.talk && resp.talk.agent) || state.agent, storeGet(AGENT_KEY));
                        poll();
                        setBusyDot();
                    }).catch(function () { /* the panel asks again when opened */ });
                }
            }
        }, 1500);
    }

    window.PgDesignerAI = { open: open, close: close, toggle: toggle, shown: shown, hidden: hidden };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () { setTimeout(boot, 0); });
    } else {
        setTimeout(boot, 0);
    }
})();
