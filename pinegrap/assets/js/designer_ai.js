/**
 * Pinegrap - Enterprise Website Platform
 *
 * Visual Page Editor - the assistant panel.
 *
 * A designer asks Claude or Pinegrap AI to change the element selected on the
 * canvas, the whole page when nothing is selected, or the whole site. A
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

    var cfg = (window.sdDesign && window.sdDesign.ai) ? window.sdDesign.ai : null;

    // StyleDesigner is a top-level const: a global binding, not a property
    // of window.
    var editor = (typeof StyleDesigner !== 'undefined') ? StyleDesigner : null;

    if (!cfg || !cfg.enabled || !editor || typeof editor.aiBridge !== 'function') {
        return;
    }

    var B = null;
    var TEXT = cfg.text || {};
    var AGENT_KEY = 'pg_sd_ai_agent';

    var state = {
        open: false,
        pageId: 0,
        loaded: false,
        loading: false,
        agents: [],
        agent: '',
        requests: [],
        wholePage: false,
        site: false,
        showAll: {},
        setBusy: {},
        pollTimer: null,
        polling: false,
        sending: false,
        problem: '',
        syncTimer: null,
        lastTarget: ''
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

    function build() {
        if (el.panel) {
            return;
        }

        var panel = document.createElement('section');
        panel.className = 'sd-ai-panel d-none';
        panel.id = 'sd-ai-panel';
        panel.setAttribute('aria-labelledby', 'sd-ai-title');
        panel.innerHTML =
            '<header class="sd-ai-head">' +
                '<span class="bi bi-stars" aria-hidden="true"></span>' +
                '<h2 class="sd-ai-title" id="sd-ai-title">' + esc(t('title')) + '</h2>' +
                '<button type="button" class="sd-ai-close" title="' + esc(t('close')) + '" aria-label="' + esc(t('close')) + '"><span class="bi bi-x-lg" aria-hidden="true"></span></button>' +
            '</header>' +
            '<div class="sd-ai-list" aria-live="polite"></div>' +
            // Not a <form>: the panel's shortcut handler (Ctrl+S in
            // backend.js) submits the form around the focused field natively,
            // which would navigate the editor away with the tab unsaved.
            '<div class="sd-ai-compose" role="group" aria-label="' + esc(t('title')) + '">' +
                '<div class="sd-ai-target"></div>' +
                '<div class="sd-ai-agents" role="radiogroup" aria-label="' + esc(t('title')) + '"></div>' +
                '<label class="visually-hidden" for="sd-ai-input">' + esc(t('placeholder')) + '</label>' +
                '<textarea id="sd-ai-input" class="sd-ai-input" rows="3" maxlength="4000" placeholder="' + esc(t('placeholder')) + '"></textarea>' +
                '<div class="sd-ai-actions">' +
                    '<span class="sd-ai-hint">' + esc(t('agent_hint')) + ' · Ctrl+Enter</span>' +
                    '<button type="button" class="sd-ai-send"><span class="bi bi-send" aria-hidden="true"></span><span class="sd-ai-send-txt">' + esc(t('send')) + '</span></button>' +
                '</div>' +
            '</div>';

        document.body.appendChild(panel);

        el.panel = panel;
        el.list = panel.querySelector('.sd-ai-list');
        el.form = panel.querySelector('.sd-ai-compose');
        el.target = panel.querySelector('.sd-ai-target');
        el.agents = panel.querySelector('.sd-ai-agents');
        el.input = panel.querySelector('.sd-ai-input');
        el.send = panel.querySelector('.sd-ai-send');

        panel.querySelector('.sd-ai-close').addEventListener('click', close);

        el.send.addEventListener('click', function (e) {
            e.preventDefault();
            send();
        });

        el.input.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) {
                e.preventDefault();
                send();
            } else if (e.key === 'Escape') {
                e.preventDefault();
                close();
            }
        });

        // "@claude ..." / "@ai ..." at the start picks who answers.
        el.input.addEventListener('input', function () {
            var m = /^\s*[@\/](claude|ai)\b/i.exec(el.input.value);

            if (m) {
                var agent = m[1].toLowerCase();

                if (agent !== state.agent && agentReady(agent)) {
                    state.agent = agent;
                    drawAgents();
                }
            }
        });

        el.input.addEventListener('focus', drawTarget);

        el.list.addEventListener('click', onListClick);
        el.target.addEventListener('click', onTargetClick);
        el.agents.addEventListener('click', onAgentClick);
    }

    function open(nodeId) {
        build();

        var b = bridge();

        if (nodeId && b) {
            b.select(nodeId);
            state.wholePage = false;
        }

        state.open = true;
        el.panel.classList.remove('d-none');
        setButton(true);
        drawTarget();

        // The tab may have changed since the panel was last open.
        var page = b ? b.page() : null;
        var pageId = page ? page.page_id : 0;

        if (!state.loaded || pageId !== state.pageId) {
            load();
        } else {
            draw();
        }

        clearInterval(state.syncTimer);
        // The target follows the canvas selection while the panel is open.
        state.syncTimer = setInterval(syncWithEditor, 700);

        setTimeout(function () { el.input.focus(); }, 30);
    }

    function close() {
        if (!el.panel) {
            return;
        }

        state.open = false;
        el.panel.classList.add('d-none');
        setButton(false);
        clearInterval(state.syncTimer);
    }

    function toggle() {
        if (state.open) {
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

        return b.post(sub, extra || {}).then(function (resp) {
            if (resp && resp.status === 'success') {
                return resp;
            }

            if (resp && typeof resp.message === 'string' && resp.message !== '') {
                throw failure(resp.message, 'server');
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
            close();
        }

        var btn = document.getElementById('sd-ai-btn');

        if (btn) {
            btn.hidden = true;
        }

        window.PgDesignerAI = null;

        return true;
    }

    function load() {
        var b = bridge();
        var page = b ? b.page() : null;

        state.pageId = page ? page.page_id : 0;
        state.loading = true;
        draw();

        post('ai_state', { page_id: state.pageId }).then(function (resp) {
            state.loaded = true;
            state.loading = false;
            state.agents = resp.agents || [];
            state.problem = resp.page_ok ? '' : (resp.problem || '');
            state.requests = resp.requests || [];

            if (retireIfUnset()) {
                return;
            }

            var saved = storeGet(AGENT_KEY);

            if (!agentReady(state.agent)) {
                state.agent = agentReady(saved) ? saved : '';
            }

            if (!state.agent) {
                state.agents.forEach(function (a) {
                    if (!state.agent && a.ready) {
                        state.agent = a.agent;
                    }
                });
            }

            draw();
            poll();
        }).catch(function (err) {
            state.loading = false;
            state.problem = problem(err);
            draw();
        });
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

        return agent === 'claude' ? 'Claude' : 'Pinegrap AI';
    }

    function target() {
        var b = bridge();
        var node = (!state.wholePage && !state.site && b) ? b.selected() : null;

        return node ? { id: node._id, label: b.label(node) } : null;
    }

    function send() {
        if (state.sending) {
            return;
        }

        var prompt = el.input.value.trim();
        var m = /^\s*[@\/](claude|ai)\b/i.exec(prompt);

        if (m && agentReady(m[1].toLowerCase())) {
            state.agent = m[1].toLowerCase();
        }

        if (!prompt || !state.agent) {
            el.input.focus();
            return;
        }

        var b = bridge();
        var tgt = target();

        state.sending = true;
        drawSending();

        post('ai_ask', {
            page_id: state.pageId,
            scope: state.site ? 'site' : 'page',
            node_id: tgt ? tgt.id : '',
            agent: state.agent,
            prompt: prompt,
            tree_json: b.treeJSON()
        }).then(function (resp) {
            state.sending = false;
            storeSet(AGENT_KEY, state.agent);
            el.input.value = '';
            state.requests.unshift(resp.request);
            draw();
            poll(true);
        }).catch(function (err) {
            state.sending = false;
            drawSending();
            toast(esc(problem(err)), 'error', 7000);
        });
    }

    function waiting() {
        return state.requests.filter(function (r) { return r && r.waiting; });
    }

    // One status call at a time. For Pinegrap AI the call is what carries
    // the request on, so the next one follows right after; Claude is only
    // looked in on.
    function poll(soon) {
        if (state.polling) {
            return;
        }

        clearTimeout(state.pollTimer);
        setBusyDot();

        var list = waiting();

        if (!list.length) {
            return;
        }

        var req = list[list.length - 1];
        var delay = soon ? 400 : (req.agent === 'ai' ? 1500 : 12000);

        state.pollTimer = setTimeout(function () {
            state.polling = true;

            post('ai_status', { request_id: req.id }).then(function (resp) {
                state.polling = false;
                replace(resp.request);
                draw();
                announce(req, resp.request);
                poll();
            }).catch(function () {
                state.polling = false;
                state.pollTimer = setTimeout(function () { poll(); }, 15000);
            });
        }, delay);
    }

    function replace(req) {
        for (var i = 0; i < state.requests.length; i++) {
            if (state.requests[i].id === req.id) {
                state.requests[i] = req;
                return;
            }
        }

        state.requests.unshift(req);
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
            toast(esc(t('view_only')), 'warning', 6000);
            return Promise.resolve(false);
        }

        var page = b.page();

        if (!page || page.page_id !== proposal.page_id) {
            toast(esc(t('other_page')), 'warning', 6000);
            return Promise.resolve(false);
        }

        return post('ai_apply', { proposal_id: proposal.id, tree_json: b.treeJSON() }).then(function (resp) {
            var tree = answerTree(resp);

            b.apply(tree, proposal.node_id || null);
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
                toast(esc(t('applied')) + (notes.length ? '<br>' + esc(notes.join(' · ')) : ''), notes.length ? 'warning' : 'success', 7000);
            }

            return true;
        }).catch(function (err) {
            // The proposal keeps its state, so its button offers the same
            // Apply again.
            toast(esc(applyProblem(err)), 'error', 8000);
            return false;
        });
    }

    function dismiss(proposal) {
        post('ai_dismiss', { proposal_id: proposal.id }).then(function (resp) {
            proposal.status = resp.proposal ? resp.proposal.status : 'dismissed';
            draw();
        }).catch(function (err) {
            toast(esc(problem(err)), 'error', 6000);
        });
    }

    function cancel(req) {
        post('ai_cancel', { request_id: req.id }).then(function () {
            req.status = 'cancelled';
            req.waiting = false;
            draw();
            setBusyDot();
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
            var here = null;

            (resp.pages || []).forEach(function (item) {
                merge(item);

                if (item.outcome === 'applied' || item.outcome === 'reverted') {
                    redrawComponent(item);
                }

                // The page on this canvas is held by this editor: its change
                // goes on the canvas, as its card's Apply does.
                if (act === 'apply-all' && item.page_id === state.pageId && item.status === 'pending') {
                    here = item;
                } else if (item.outcome_error && item.outcome !== 'held' && notes.indexOf(item.outcome_error) < 0) {
                    notes.push(item.outcome_error);
                }
            });

            done();

            if (notes.length) {
                toast(esc(notes.join(' ')), 'warning', 9000);
            }

            if (here) {
                apply(here, true);
            }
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
        drawTarget();
        drawSending();
        drawList();
        setBusyDot();
    }

    function drawAgents() {
        if (!el.agents) {
            return;
        }

        var html = '';

        state.agents.forEach(function (a) {
            var on = (a.agent === state.agent);

            html += '<button type="button" role="radio" class="sd-ai-agent' + (on ? ' active' : '') + '" data-agent="' + esc(a.agent) + '"' +
                ' aria-checked="' + (on ? 'true' : 'false') + '"' +
                (a.ready ? '' : ' disabled title="' + esc(t('unavailable', { why: a.problem })) + '"') + '>' +
                '<span class="bi ' + (a.agent === 'claude' ? 'bi-cloud' : 'bi-cpu') + '" aria-hidden="true"></span>' + esc(a.label) + '</button>';
        });

        el.agents.innerHTML = html;
    }

    function drawTarget() {
        if (!el.target) {
            return;
        }

        var tgt = target();
        var key = (tgt ? tgt.id + '|' + tgt.label : '') + '|' + (state.wholePage ? 1 : 0) + '|' + (state.site ? 1 : 0);

        if (key === state.lastTarget && el.target.innerHTML !== '') {
            return;
        }

        state.lastTarget = key;

        var siteLink = '<button type="button" class="sd-ai-link" data-act="site">' + esc(t('use_site')) + '</button>';

        if (state.site) {
            el.target.innerHTML = '<span class="sd-ai-chip sd-ai-chip-page"><span class="bi bi-globe2" aria-hidden="true"></span>' + esc(t('whole_site')) + '</span>' +
                '<button type="button" class="sd-ai-link" data-act="page">' + esc(t('use_page')) + '</button>' +
                '<span class="sd-ai-muted">' + esc(t('site_help')) + '</span>';
        } else if (tgt) {
            el.target.innerHTML = '<span class="sd-ai-chip"><span class="bi bi-bounding-box" aria-hidden="true"></span>' + esc(t('selected', { name: tgt.label })) + '</span>' +
                '<button type="button" class="sd-ai-link" data-act="page">' + esc(t('use_page')) + '</button>' + siteLink;
        } else {
            el.target.innerHTML = '<span class="sd-ai-chip sd-ai-chip-page"><span class="bi bi-file-earmark-richtext" aria-hidden="true"></span>' + esc(t('whole_page')) + '</span>' +
                siteLink +
                '<span class="sd-ai-muted">' + esc(t('use_selection')) + '</span>';
        }
    }

    function drawSending() {
        if (!el.send) {
            return;
        }

        var blocked = state.sending || !state.agent || (state.problem !== '');

        el.send.disabled = blocked;
        el.input.disabled = (state.problem !== '');
        el.send.querySelector('.sd-ai-send-txt').textContent = state.sending ? t('sending') : t('send');
    }

    function drawList() {
        var html = '';

        if (state.loading && !state.loaded) {
            html = '<div class="sd-ai-empty"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span></div>';
        } else {
            if (state.problem) {
                html += '<div class="sd-ai-problem"><span class="bi bi-exclamation-triangle" aria-hidden="true"></span> ' + esc(state.problem) + '</div>';
            }

            var none = state.agents.length && !state.agents.some(function (a) { return a.ready; });

            if (none) {
                html += '<div class="sd-ai-problem">';

                state.agents.forEach(function (a) {
                    html += '<div><strong>' + esc(a.label) + ':</strong> ' + esc(a.problem) + '</div>';
                });

                html += '<a class="sd-ai-link" href="' + esc(cfg.settingsUrl || '#') + '" target="_blank" rel="noopener">' + esc(t('setup')) + '</a></div>';
            }

            if (!state.requests.length && !state.problem) {
                html += '<div class="sd-ai-empty">' + esc(t('empty')) + '</div>';
            }

            state.requests.forEach(function (req) {
                html += drawRequest(req);
            });
        }

        el.list.innerHTML = html;
    }

    function drawRequest(req) {
        var html = '<article class="sd-ai-item" data-request="' + req.id + '">';

        html += '<div class="sd-ai-q">' +
            '<span class="sd-ai-badge">' + esc(agentLabel(req.agent)) + '</span>' +
            (req.node_id ? '<span class="sd-ai-badge sd-ai-badge-muted" title="' + esc(req.node_id) + '"><span class="bi bi-bounding-box" aria-hidden="true"></span></span>' : '') +
            '<span class="sd-ai-time">' + esc(when(req.created_at)) + '</span>' +
            '</div>' +
            '<div class="sd-ai-prompt">' + esc(req.prompt) + '</div>';

        if (req.waiting) {
            html += '<div class="sd-ai-state"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> ' +
                esc(req.status === 'queued' ? t('queued') + ' · ' + (req.agent === 'claude' ? t('wait_claude') : t('wait_ai')) : (req.agent === 'claude' ? t('wait_claude') : t('wait_ai'))) +
                (req.status === 'queued' ? ' <button type="button" class="sd-ai-link" data-act="cancel">' + esc(t('cancel')) + '</button>' : '') +
                '</div>';
        } else if (req.status === 'failed') {
            html += '<div class="sd-ai-state sd-ai-state-bad"><span class="bi bi-x-circle" aria-hidden="true"></span> ' + esc(t('failed')) + (req.error ? ': ' + esc(req.error) : '') + '</div>';
        } else if (req.status === 'cancelled') {
            html += '<div class="sd-ai-state"><span class="bi bi-slash-circle" aria-hidden="true"></span> ' + esc(t('cancelled')) + '</div>';
        }

        if (req.answer) {
            html += '<div class="sd-ai-answer">' + esc(req.answer).replace(/\n/g, '<br>') + '</div>';
        }

        if (req.scope === 'site' && (req.proposals || []).length) {
            html += drawSet(req);
        } else {
            (req.proposals || []).forEach(function (p) {
                html += drawProposal(p, req);
            });
        }

        if (!req.waiting && req.status === 'answered' && !(req.proposals || []).length) {
            html += '<div class="sd-ai-muted">' + esc(t('no_proposal')) + '</div>';
        }

        return html + '</article>';
    }

    function drawProposal(p, req) {
        var html = '<div class="sd-ai-prop" data-proposal="' + p.id + '">';
        var facts = [t('changes', { n: p.ops_count })];

        if (p.whole_page) {
            facts.push(t('whole'));
        }

        // The answer above already says what the proposal does.
        if (p.summary && !(req && req.answer)) {
            html += '<div class="sd-ai-prop-sum">' + esc(p.summary) + '</div>';
        }

        html += '<div class="sd-ai-muted">' + esc(facts.join(' · ')) + '</div>';

        if (p.removed && p.removed.length) {
            html += '<div class="sd-ai-warn"><span class="bi bi-exclamation-triangle" aria-hidden="true"></span> ' + esc(t('removes', { list: p.removed.join(', ') })) + '</div>';
        }

        if (p.dropped && p.dropped.length) {
            html += '<div class="sd-ai-warn"><span class="bi bi-shield-exclamation" aria-hidden="true"></span> ' + esc(t('dropped', { list: p.dropped.join(', ') })) + '</div>';
        }

        if (p.status === 'pending') {
            html += '<div class="sd-ai-prop-btns">' +
                '<button type="button" class="sd-ai-btn-primary" data-act="apply"><span class="bi bi-magic" aria-hidden="true"></span> ' + esc(t('apply')) + '</button>' +
                '<button type="button" class="sd-ai-btn-ghost" data-act="dismiss">' + esc(t('dismiss')) + '</button>' +
                '</div>';
        } else if (p.status === 'applied') {
            html += '<div class="sd-ai-ok"><span class="bi bi-check2-circle" aria-hidden="true"></span> ' + esc(p.applied_to === 'page' ? t('applied_page') : t('applied')) + '</div>';

            if (p.applied_to === 'editor') {
                html += '<div class="sd-ai-prop-btns"><button type="button" class="sd-ai-btn-ghost" data-act="apply">' + esc(t('reapply')) + '</button></div>';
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

        facts.push(n === 1 ? t('one_change') : t('changes', { n: n }));

        var html = '<div class="sd-ai-prop" data-proposal="' + p.id + '">' +
            '<div class="sd-ai-prop-sum"><strong>' + esc(title) + '</strong> ' +
            '<span class="sd-ai-muted">· ' + esc(facts.join(' · ')) + '</span></div>';

        html += drawWords(p);

        if (p.removed && p.removed.length) {
            html += '<div class="sd-ai-warn"><span class="bi bi-exclamation-triangle" aria-hidden="true"></span> ' + esc(t('removes', { list: p.removed.join(', ') })) + '</div>';
        }

        if (p.dropped && p.dropped.length) {
            html += '<div class="sd-ai-warn"><span class="bi bi-shield-exclamation" aria-hidden="true"></span> ' + esc(t('dropped', { list: p.dropped.join(', ') })) + '</div>';
        }

        var open = '<button type="button" class="sd-ai-btn-ghost" data-act="open"><span class="bi bi-box-arrow-up-right" aria-hidden="true"></span> ' + esc(t(component ? 'open_component' : 'open_page')) + '</button>';

        if (p.status === 'pending') {
            // The page on this canvas is open here, not somewhere else.
            if (p.held && !here) {
                html += '<div class="sd-ai-muted"><span class="bi bi-hourglass-split" aria-hidden="true"></span> ' + esc(t('held')) + '</div>';
            }

            html += '<div class="sd-ai-prop-btns">' + open +
                '<button type="button" class="sd-ai-btn-primary" data-act="apply"><span class="bi bi-magic" aria-hidden="true"></span> ' + esc(t('apply')) + '</button>' +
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

    function when(unix) {
        if (!unix) {
            return '';
        }

        var d = new Date(unix * 1000);
        var pad = function (n) { return (n < 10 ? '0' : '') + n; };

        return pad(d.getHours()) + ':' + pad(d.getMinutes());
    }

    /* ------------------------------------------------------------------
       Clicks
       ------------------------------------------------------------------ */

    function onListClick(e) {
        var btn = e.target.closest ? e.target.closest('[data-act]') : null;

        if (!btn) {
            return;
        }

        var act = btn.getAttribute('data-act');
        var propEl = btn.closest('[data-proposal]');
        var reqEl = btn.closest('[data-request]');

        if (propEl && (act === 'apply' || act === 'dismiss' || act === 'open' || act === 'show-all')) {
            var proposal = findProposal(parseInt(propEl.getAttribute('data-proposal'), 10));

            if (!proposal) {
                return;
            }

            if (act === 'show-all') {
                state.showAll[proposal.id] = true;
                draw();
            } else if (act === 'open') {
                openPage(proposal);
            } else if (act === 'apply') {
                btn.disabled = true;
                (inSet(proposal) && proposal.page_id !== state.pageId ? applyToPage(proposal) : apply(proposal)).then(function () { btn.disabled = false; });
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

        if (reqEl && act === 'cancel') {
            var id = parseInt(reqEl.getAttribute('data-request'), 10);

            state.requests.forEach(function (r) {
                if (r.id === id) {
                    cancel(r);
                }
            });
        }
    }

    function onTargetClick(e) {
        var btn = e.target.closest ? e.target.closest('[data-act]') : null;

        if (btn) {
            var site = (btn.getAttribute('data-act') === 'site');

            state.wholePage = !site;
            state.site = site;
            var b = bridge();

            if (b) {
                b.select(null);
            }

            drawTarget();
            el.input.focus();
        }
    }

    function onAgentClick(e) {
        var btn = e.target.closest ? e.target.closest('[data-agent]') : null;

        if (btn && !btn.disabled) {
            state.agent = btn.getAttribute('data-agent');
            storeSet(AGENT_KEY, state.agent);
            drawAgents();
            drawSending();
        }
    }

    /* ------------------------------------------------------------------
       Start
       ------------------------------------------------------------------ */

    // A new selection on the canvas is a new target: the "whole page"
    // choice only lasts until something is selected again.
    function watchSelection() {
        var last = '';

        setInterval(function () {
            if (!state.open) {
                return;
            }

            var b = bridge();
            var node = b ? b.selected() : null;
            var id = node ? node._id : '';

            if (id && id !== last) {
                state.wholePage = false;
                state.site = false;
            }

            last = id;
        }, 500);
    }

    // Opened from a workspace answer (…&ai_proposal=ID): the proposal goes on
    // the canvas once the page is there, as one undo step.
    function openProposalFromLink() {
        var id = parseInt(cfg.proposal, 10) || 0;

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

            post('ai_state', { page_id: b.page() ? b.page().page_id : 0 }).then(function (resp) {
                state.requests = resp.requests || state.requests;
                var found = null;

                (resp.requests || []).forEach(function (r) {
                    (r.proposals || []).forEach(function (p) { if (p.id === id) { found = p; } });
                });

                // A proposal made from a channel is not among the editor's
                // requests: it is applied by its id alone.
                var proposal = found || { id: id, page_id: b.page() ? b.page().page_id : 0, node_id: '', status: 'pending' };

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
        var btn = document.getElementById('sd-ai-btn');

        if (btn) {
            btn.addEventListener('click', toggle);
        }

        watchSelection();
        openProposalFromLink();

        // Requests still waiting from an earlier visit are carried on.
        setTimeout(function () {
            if (!state.loaded) {
                var b = bridge();
                var page = b ? b.page() : null;

                if (page && page.page_id > 0) {
                    state.pageId = page.page_id;
                    post('ai_state', { page_id: page.page_id }).then(function (resp) {
                        state.loaded = true;
                        state.agents = resp.agents || [];
                        state.requests = resp.requests || [];
                        state.problem = resp.page_ok ? '' : (resp.problem || '');

                        if (retireIfUnset()) {
                            return;
                        }

                        state.agents.forEach(function (a) { if (!state.agent && a.ready) { state.agent = a.agent; } });
                        poll();
                        setBusyDot();
                    }).catch(function () { /* the panel asks again when opened */ });
                }
            }
        }, 1500);
    }

    window.PgDesignerAI = { open: open, close: close, toggle: toggle };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () { setTimeout(boot, 0); });
    } else {
        setTimeout(boot, 0);
    }
})();
