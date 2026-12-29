/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the search box of every workspace screen: Ctrl+K (⌘K on a
 * Mac) or the magnifier of the rail opens it, and what is typed is looked
 * for in the channels, messages, decisions, tasks, notes, files and records
 * at once (ws_palette, includes/workspace/palette.php). The answer comes in
 * groups; the arrow keys move through it, Enter opens a line, Esc closes.
 * The last group is the panel's screens and settings, those the panel's own
 * box finds (window.pgPanelScreens, assets/js/pg_panel_search.js).
 *
 * # looks only among the records, @ among the people of the team, / among
 * the commands of the writing box (a command picked is written into the box
 * of the channel open on the screen). Words such as "new product" offer to
 * make one in the record drawer's new mode. The last five searches are kept
 * in the browser, per person, and shown while the box is empty.
 *
 * The window itself, its keys, marks and states are the panel's search
 * window (assets/js/pg_search_window.js); this file gives it the source, the
 * filters and what a choice does. assets/js/workspace.js opens the box
 * (window.PGWsPalette.open()) and lends it its helpers through
 * window.PGWsKit. Every text comes from the #ws-config block.
 *
 * Served minified as assets/js/workspace_palette.min.js (pg_js_bundles(),
 * includes/fn/output.php); after editing run `php tools/build_js.php`.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    var KINDS = [
        ['channels', 'bi-hash'],
        ['messages', 'bi-chat-left-text'],
        ['decisions', 'bi-patch-check'],
        ['tasks', 'bi-check2-square'],
        ['notes', 'bi-journal-text'],
        ['files', 'bi-paperclip'],
        ['records', 'bi-tags'],
        ['screens', 'bi-window-sidebar']
    ];

    // The kinds that belong to one channel, for "only in this channel".
    var CHANNEL_KINDS = ['messages', 'decisions', 'tasks', 'files'];
    var RECENT_MAX = 5;

    // The lines "Show more" adds to a group, and the most one is read to
    // (WS_PALETTE_MOST, palette.php).
    var MORE_STEP = 50;
    var MORE_MAX = 500;

    // The window's words, by their keys in the #ws-config block.
    var TEXTS = {
        label: 'pal_open',
        placeholder: 'pal_placeholder',
        hint: 'pal_hint',
        nothing: 'nothing_found',
        count: 'pal_count',
        failed: 'error_generic',
        waiting: 'searching'
    };

    var box = null;

    // The panel's screens and settings this person may open, read once an
    // opening: {asked: a Promise of the list, list: null until it is here}.
    var screens = null;
    var state = {
        scope: 'all',
        kind: '',
        here: null
    };

    function kit() {
        return window.PGWsKit || null;
    }

    function t() {
        var k = kit();

        return k ? k.t.apply(null, arguments) : String(arguments[0]);
    }

    // ── Recent searches (this browser, this person) ──

    function recentKey() {
        var k = kit();

        return 'pg-ws-palette-recent-' + ((k && k.cfg) ? k.cfg.me : 0);
    }

    function recentList() {
        try {
            var list = JSON.parse(window.localStorage.getItem(recentKey()) || '[]');

            return Array.isArray(list) ? list.filter(function (item) { return typeof item === 'string'; }).slice(0, RECENT_MAX) : [];
        } catch (error) {
            return [];
        }
    }

    function remember(query) {
        query = String(query || '').trim();

        if (window.pgTyping.length(query) < 2) {
            return;
        }

        var list = recentList().filter(function (item) { return item !== query; });
        list.unshift(query);

        try {
            window.localStorage.setItem(recentKey(), JSON.stringify(list.slice(0, RECENT_MAX)));
        } catch (error) {
            // A browser that keeps nothing: the box works without its memory.
        }
    }

    function forget() {
        try {
            window.localStorage.removeItem(recentKey());
        } catch (error) {
            // Nothing kept, nothing to forget.
        }
    }

    // ── What the window is given ──

    function build() {
        if (!box) {
            box = window.pgSearchWindow({
                id: 'ws-palette',
                text: function (key, count) { return t(TEXTS[key], count); },
                delay: 300,
                refuse: tooShort,
                before: recentAnswer,
                source: ask,
                filters: filters,
                face: face,
                side: accountLink,
                choose: choose
            });
        }

        return box;
    }

    // Whether a kind can be searched in the scope picked.
    function kindOff(kind) {
        return (state.scope === 'here') && !!kind && (CHANNEL_KINDS.indexOf(kind) === -1);
    }

    function filters() {
        var here = state.here;
        var rows = [];

        if (here) {
            rows.push({
                look: 'segment',
                value: state.scope,
                options: [{ key: 'all', label: t('pal_everywhere') }, { key: 'here', label: here.direct ? t('pal_here_direct') : t('pal_here', here.name) }],
                pick: function (key) { state.scope = key; }
            });
        }

        rows.push({
            look: 'chips',
            value: state.kind,
            options: [{ key: '', label: t('pal_all_kinds'), icon: 'bi-asterisk' }].concat(KINDS.map(function (kind) {
                return { key: kind[0], label: t('pal_kind_' + kind[0]), icon: kind[1], off: kindOff(kind[0]) };
            })),
            pick: function (key) { state.kind = key; }
        });

        return rows;
    }

    // One letter finds too much, unless it is a word ("茶"); after #, @ or /
    // it is enough.
    function tooShort(typed) {
        return ((window.pgTyping.length(typed) < 2) && ('#@/'.indexOf(typed) === -1)) ? t('pal_short') : '';
    }

    // ── The panel's screens and settings ──

    // A list that did not come is asked for again with the next words.
    function readScreens() {
        var read = { list: null };

        read.asked = window.pgPanelScreens.list().then(function (list) {
            read.list = list;

            return list;
        }, function (error) {
            if (screens === read) {
                screens = null;
            }

            throw error;
        });

        // One nobody waits for yet is no script error.
        read.asked.catch(function () {});

        return read;
    }

    // The group the words find in the list, as an array: empty when none.
    function screensFound(typed, list) {
        var group = window.pgPanelScreens.group(typed, list);

        // Every heading of this box says how many lines stand under it.
        group.count = true;

        return group.items.length ? [group] : [];
    }

    // The Workspace's answer with the screens under it. They hold nothing
    // back: a list still on its way joins the lines when it comes, and is
    // waited for only where there is no line to show.
    function withScreens(typed, answer) {
        if (screens.list) {
            answer.groups = answer.groups.concat(screensFound(typed, screens.list));

            return answer;
        }

        var later = screens.asked.then(function (list) { return screensFound(typed, list); });

        if (answer.groups.length) {
            answer.later = later;

            return answer;
        }

        return later.catch(function () { return []; }).then(function (groups) {
            answer.groups = groups;

            return answer;
        });
    }

    // The lines of a longer answer that are not on the screen yet: a message
    // written meanwhile moves every line down, so they are told by their kind
    // and id, not by their place.
    function linesAfter(items, shown) {
        var key = function (item) { return [item.type, item.record_type || '', item.id].join(':'); };
        var known = shown.map(key);

        return items.filter(function (item) { return known.indexOf(key(item)) === -1; });
    }

    // "Show more" under a group: the group alone is asked for again, further
    // down. question: the request that brought it. Nothing when the answer
    // holds all there is.
    function moreOf(group, question) {
        if (!group.more) {
            return null;
        }

        return {
            label: t('pal_more'),
            load: function () {
                var shown = group.items;

                if (shown.length >= MORE_MAX) {
                    return Promise.reject(new Error(t('pal_more_end', MORE_MAX)));
                }

                var next = Object.assign({}, question, { types: [group.key], limit: Math.min(MORE_MAX, shown.length + MORE_STEP) });

                return kit().api('ws_palette', next).then(function (data) {
                    var found = (data.groups || []).filter(function (one) { return one.key === group.key; })[0] || { items: [] };
                    var fresh = linesAfter(found.items, shown);

                    return { items: fresh, more: moreOf({ key: group.key, items: shown.concat(fresh), more: found.more }, question) };
                });
            }
        };
    }

    function ask(typed) {
        var k = kit();

        if (!k) {
            return null;
        }

        var kind = kindOff(state.kind) ? '' : state.kind;

        screens = screens || readScreens();

        // The screens alone: nothing for the Workspace's server to look for.
        // After #, @ or / the character says what is looked for.
        if ((kind === 'screens') && ('#@/'.indexOf(typed.charAt(0)) === -1)) {
            return screens.asked.then(function (list) {
                return { query: typed, groups: screensFound(typed, list) };
            });
        }

        var everything = (state.scope === 'all') && !kind;

        var question = {
            q: typed,
            channel_id: ((state.scope === 'here') && state.here) ? state.here.id : 0,
            here: state.here ? state.here.id : 0,
            types: (kind && (kind !== 'screens')) ? [kind] : [],
            limit: 8
        };

        return k.api('ws_palette', question).then(function (data) {
            var commands = (data.mode === 'commands');

            var answer = {
                query: data.query || '',
                marks: data.marks || [],
                groups: (data.groups || []).map(function (group) {
                    return Object.assign({}, group, { more: moreOf(group, question) });
                }),
                plain: commands,
                note: (commands && !(state.here && state.here.canPost)) ? t('pal_no_composer') : ''
            };

            return (everything && (data.mode === 'all')) ? withScreens(typed, answer) : answer;
        });
    }

    // The empty field: the last searches, a pick writes one into it.
    function recentAnswer() {
        return {
            empty: t('pal_placeholder'),
            groups: [{
                title: t('pal_recent'),
                icon: 'bi-clock-history',
                count: false,
                action: { label: t('pal_clear_recent'), run: forget },
                items: recentList().map(function (query) {
                    return { type: 'recent', title: query, icon: 'bi-clock-history' };
                })
            }]
        };
    }

    // A person's picture, or a channel's own icon with the mark of its kind
    // in its corner (includes/workspace/channel_icons.php).
    function face(item) {
        var k = kit();

        if (!k) {
            return null;
        }

        if ((item.type === 'person') && item.avatar) {
            var picture = k.avatar({ avatar: item.avatar, avatar_kind: item.avatar_kind, initials: item.initials, tone: item.tone, name: item.title }, '1.6rem');
            picture.classList.add('pg-search-window-face');

            return picture;
        }

        if (!item.badge) {
            return null;
        }

        var sign = k.el('span', 'pg-search-window-icon');
        var badged = sign.appendChild(k.el('span', 'ws-icon-badged'));
        badged.setAttribute('aria-hidden', 'true');
        badged.appendChild(k.el('i', 'bi ' + (item.icon || 'bi-dot')));
        badged.appendChild(k.el('i', 'bi ' + item.badge + ' ws-icon-badge'));

        return sign;
    }

    // A person line that carries the account link beside the conversation.
    function hasAccount(item) {
        return (item.type === 'person') && !item.me && !!item.url && (typeof window.pgChatOpenWith === 'function');
    }

    // A colleague: the conversation with them, and their account where the
    // reader may open it. The link sits inside the option, so it is a mouse
    // shortcut only: no Tab stop and no part of the option's name; the
    // keyboard opens the account with Shift+Enter (choose()).
    function accountLink(item) {
        var k = kit();

        if (!k || !hasAccount(item)) {
            return null;
        }

        var account = k.el('a', 'pg-icon-button pg-icon-button-sm');
        account.href = item.url;
        account.title = t('pal_profile');
        account.tabIndex = -1;
        account.setAttribute('aria-hidden', 'true');
        account.appendChild(k.icon('bi-person-gear'));
        account.addEventListener('click', function (event) { event.stopPropagation(); });

        return account;
    }

    // ── Going where a line points ──

    function go(url) {
        if (url) {
            window.location.href = url;
        }
    }

    // What a line does once the window has closed; null keeps it open.
    function choose(item, how) {
        var k = kit();
        var here = state.here;

        if (!k) {
            return null;
        }

        if (item.type === 'recent') {
            box.query(item.title);
            return null;
        }

        if ((item.type === 'command') && !(here && here.canPost)) {
            k.toast(t('pal_no_composer'), 'warning');
            return null;
        }

        remember(box.query());

        // A screen or a setting opens as from the panel's own box.
        if (item.screen) {
            return window.pgPanelScreens.choose(item);
        }

        // Shift+Enter on a colleague opens their account, the keyboard's
        // way to the link drawn on the line.
        if (how.shift && hasAccount(item)) {
            go(item.url);
            return null;
        }

        switch (item.type) {
            case 'channel':
                return function () {
                    if (here && here.openChannel) {
                        here.openChannel(item.channel_id, 0);
                    } else {
                        go(item.url);
                    }
                };

            case 'message':
            case 'decision':
                return function () {
                    if (here && here.openChannel) {
                        here.openChannel(item.channel_id, item.message_id);
                    } else {
                        go(item.url);
                    }
                };

            case 'file':
                return function () {
                    if (item.url) {
                        window.open(item.url, '_blank', 'noopener');
                    } else if (here && here.openChannel) {
                        here.openChannel(item.channel_id, item.message_id);
                    } else {
                        go(item.message_url);
                    }
                };

            case 'task':
                return function () { k.openTask(item.id, null, null); };

            case 'person':
                return function () {
                    if (!item.me && (typeof window.pgChatOpenWith === 'function')) {
                        k.directMessage(item.id);
                    } else {
                        go(item.url);
                    }
                };

            case 'command':
                return function () { here.insert(item.insert); };

            // A new product or product group: the record drawer's new mode.
            case 'create':
                return function () { k.openCreate(item.kind); };

            default:
                return function () { go(item.url); };
        }
    }

    // ── Opening ──

    // What the screen says about itself: the channel open on it, and its
    // ways to open another or write into its box (assets/js/workspace.js).
    function readHere() {
        var k = kit();
        var here = (k && k.here) ? k.here() : null;

        return (here && here.id) ? here : null;
    }

    // options.scope 'here': searched in the open channel only, as the
    // channel header's search asks. options.query: the words to search
    // for at once (/search in the writing box).
    function open(options) {
        if (!window.pgUI || !kit()) {
            return;
        }

        state.here = readHere();
        screens = readScreens();

        // Ctrl+K and the rail's magnifier search everywhere, also after the
        // channel header's search or /search kept the last one to a channel.
        state.scope = (state.here && options && (options.scope === 'here')) ? 'here' : 'all';

        build().open(options);
    }

    window.PGWsPalette = {
        open: open,
        close: function () {
            if (box) {
                box.close();
            }
        },
        isOpen: function () { return !!box && box.isOpen(); }
    };
})();
