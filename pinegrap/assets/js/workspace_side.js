/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the list in the main menu's Workspace panel, on every panel
 * page: the search of the workspace with a new channel and the settings
 * beside it, Today, one section of channels (pinned, the groups, the rest),
 * each with the discussions the person follows in it as a branch under its
 * row, then the talks; at the foot the tools dock with the workspace's other
 * screens (My Tasks first), the rarer ones behind More.
 *
 * What is in it comes from the server only (ws_side_payload(),
 * includes/workspace/nav.php), which leaves out whatever the person may not
 * see; this script draws what it is given and hides nothing itself. The
 * workspace's own screens print the data with the page (#ws-side-data);
 * anywhere else it is asked for (the ws_side action) the first time the
 * panel opens.
 *
 * Every entry is a link, so it opens its screen, a new tab or a channel from
 * any page. The workspace's screens hand in what they answer on the spot
 * (PGWsSide.attach(): assets/js/workspace.js): the channel screen opens a
 * channel, a discussion or the overview in place and adds the pin, the
 * dragging and the right-click menus. The list has no inbox of its own (the
 * panel's bell is the one inbox, backend.src.js): a notification is counted
 * on the row of the channel or discussion it is in (notices), a closed fold
 * carries the sum under it, and the menu row's count is their sum. Which
 * sections and groups are closed is the person's, on this browser, the same
 * on every page.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    // The page's language, which is the panel's; '' on a page without one.
    function pageLanguage() {
        return document.documentElement.lang || '';
    }

    // Two names in the order of the page's language. One the browser refuses
    // ("tr_TR") leaves the browser's own order.
    function byName(a, b) {
        try {
            return String(a || '').localeCompare(String(b || ''), pageLanguage() || undefined);
        } catch (e) {
            return String(a || '').localeCompare(String(b || ''));
        }
    }

    // First letters in capitals as the page's language writes them: "irem"
    // is İ in Turkish, I elsewhere.
    function upperLetters(text) {
        try {
            return String(text).toLocaleUpperCase(pageLanguage() || undefined);
        } catch (e) {
            return String(text).toUpperCase();
        }
    }

    // ── The composer's unsent text, kept on this browser ──
    // One slot per site, viewer, channel and discussion, so two people on one
    // browser or two sites on one host never read each other's text. The
    // composer (workspace.js) writes it; the list marks a row that holds one.
    // Set before the list looks for its box: the composer needs it on a page
    // whatever the list does.
    var DRAFT_PREFIX = 'ws-draft:';
    var DRAFT_DAYS = 14;

    function draftKey(site, viewer, channelId, threadId) {
        var thread = parseInt(threadId, 10) || 0;

        return DRAFT_PREFIX + String(site || '') + '|' + (parseInt(viewer, 10) || 0)
            + ':c' + (parseInt(channelId, 10) || 0) + (thread ? ':t' + thread : '');
    }

    // A kept value as { raw, labels, at } while it is younger than DRAFT_DAYS
    // and holds words; null otherwise.
    function draftFresh(stored, now) {
        var value = null;

        try {
            value = JSON.parse(String(stored || ''));
        } catch (error) {
            return null;
        }

        if (!value || (typeof value.raw !== 'string') || (value.raw.trim() === '') || (typeof value.at !== 'number')) {
            return null;
        }

        if (!(value.at > now - DRAFT_DAYS * 86400000)) {
            return null;
        }

        var labels = (value.labels && (typeof value.labels === 'object') && !Array.isArray(value.labels)) ? value.labels : {};

        return { raw: value.raw, labels: labels, at: value.at };
    }

    window.PGWsDraft = {
        prefix: DRAFT_PREFIX,
        days: DRAFT_DAYS,
        key: draftKey,
        fresh: draftFresh
    };

    // Whether a row holds something new for the list's Unread filter: any
    // row with a notification of the reader (notices), joined or not, muted
    // or not; otherwise a discussion, or a joined channel that is not muted
    // (notify none), with an unread count.
    function sideUnread(item, isThread) {
        if (!item) {
            return false;
        }

        if ((parseInt(item.notices, 10) || 0) > 0) {
            return true;
        }

        if (!((parseInt(item.unread, 10) || 0) > 0)) {
            return false;
        }

        return isThread || (!!item.joined && (item.notify !== 'none'));
    }

    // What a place out of sight carries for the rows under it: the sum of
    // their notifications, and the unread messages of those the reader
    // hears from (a discussion, a joined channel that is not muted).
    function sideSum(rows, isThread) {
        var out = { notices: 0, unread: 0 };

        (rows || []).forEach(function (row) {
            if (!row) {
                return;
            }

            out.notices += parseInt(row.notices, 10) || 0;

            if (isThread || (row.joined && (row.notify !== 'none'))) {
                out.unread += parseInt(row.unread, 10) || 0;
            }
        });

        return out;
    }

    // A channel's branch: its followed discussions (threads, the latest
    // activity first, as ws_threads_for() sends them) as the list draws them
    // under its row. { shown, hidden, more, fold }: with All, five or fewer
    // all; over five the first BRANCH_FIRST and the rest behind a "more" row
    // (all of them once asked for, the row then reading "Show less"); the
    // open one (openThread) is never behind it and never moves. With Unread
    // (unreadOnly) only the new ones and the open one, with no fold and no
    // "more", so nothing new hides behind either.
    function sideBranch(threads, openThread, unreadOnly, all) {
        var rows = threads || [];
        var BRANCH_LIMIT = 5;
        var BRANCH_FIRST = 4;

        if (unreadOnly) {
            return {
                shown: rows.filter(function (thread) { return (thread.id === openThread) || sideUnread(thread, true); }),
                hidden: [],
                more: false,
                fold: false
            };
        }

        if (rows.length <= BRANCH_LIMIT || all) {
            return { shown: rows.slice(), hidden: [], more: rows.length > BRANCH_LIMIT, fold: true };
        }

        var shown = [];
        var hidden = [];

        rows.forEach(function (thread, index) {
            ((index < BRANCH_FIRST) || (thread.id === openThread) ? shown : hidden).push(thread);
        });

        return { shown: shown, hidden: hidden, more: true, fold: true };
    }

    // What a channel's row carries while its branch is shut: its own count
    // and its discussions' together (sideSum()).
    function sideBranchSum(channel, threads) {
        var own = sideSum([channel], false);
        var branch = sideSum(threads, true);

        return { notices: own.notices + branch.notices, unread: own.unread + branch.unread };
    }

    // Whether Unread lists a channel: it holds something new itself, it is
    // the open one, or a discussion of its branch is new or open. A read
    // channel kept for its discussions shows no count of its own.
    function sideBranchKeeps(channel, threads, openChannel, openThread) {
        if (!channel) {
            return false;
        }

        if ((channel.id === openChannel) || sideUnread(channel, false)) {
            return true;
        }

        return (threads || []).some(function (thread) {
            return (thread.id === openThread) || sideUnread(thread, true);
        });
    }

    // The stops of Alt+Up / Alt+Down a channel's row and its branch add, as
    // drawn: the channel (joined, or holding a notification), then its
    // discussions in the branch's order; a shut branch is passed.
    function sideBranchOrder(channel, threads, shut) {
        var out = [];

        if (channel.joined || ((parseInt(channel.notices, 10) || 0) > 0)) {
            out.push({ key: 'c:' + channel.id, unread: sideUnread(channel, false), channel: channel.id, thread: 0 });
        }

        if (!shut) {
            (threads || []).forEach(function (thread) {
                out.push({ key: 't:' + thread.id, unread: sideUnread(thread, true), channel: channel.id, thread: thread.id });
            });
        }

        return out;
    }

    // The row Alt+Up / Alt+Down go to. rows are the list's rows in their
    // order, each { key, unread }; step is 1 (down) or -1 (up); unreadOnly
    // (with Shift) passes over the rows with nothing new. From the open row
    // the next that fits, '' past the first or the last; with no row open,
    // from the top whichever the direction.
    function sideStep(rows, currentKey, step, unreadOnly) {
        var list = rows || [];
        var at = -1;
        var i;

        for (i = 0; i < list.length; i++) {
            if (currentKey && (list[i].key === currentKey)) {
                at = i;
                break;
            }
        }

        if (at < 0) {
            step = 1;
        }

        for (i = at + step; (i >= 0) && (i < list.length); i += step) {
            if (!unreadOnly || list[i].unread) {
                return list[i].key;
            }
        }

        return '';
    }

    // The key of the open row the keys start from (now: { channel, thread }):
    // a discussion's, else the channel's, or a direct message's "d:" row
    // when that is how the list walks it; '' with nothing open.
    function sideStepFrom(rows, now) {
        var at = now || {};
        var channel = parseInt(at.channel, 10) || 0;
        var thread = parseInt(at.thread, 10) || 0;

        if (thread) {
            return 't:' + thread;
        }

        if (!channel) {
            return '';
        }

        var direct = (rows || []).some(function (row) { return row.key === 'd:' + channel; });

        return (direct ? 'd:' : 'c:') + channel;
    }

    // The Unread filter's own count: the rows holding something new. The
    // channels and discussions as sideUnread() says, the people with unread
    // messages and the assistants whose answer waits unread.
    function sideUnreadCount(channels, threads, directs, assistants) {
        var count = 0;

        (channels || []).forEach(function (channel) {
            count += sideUnread(channel, false) ? 1 : 0;
        });

        (threads || []).forEach(function (thread) {
            count += sideUnread(thread, true) ? 1 : 0;
        });

        ((directs && directs.rows) || []).forEach(function (row) {
            count += ((parseInt(row.unread, 10) || 0) > 0) ? 1 : 0;
        });

        ((assistants && assistants.rows) || []).forEach(function (row) {
            count += row.unread ? 1 : 0;
        });

        return count;
    }

    // The sections under the channels, by the key each folds with in
    // ws-side-closed. parts: { talks (the Workspace off: no channels and no
    // assistants), directs (direct messages on), door (off, the way to the
    // Chat switch), assistants (how many), ai (AI Chat offered), visitors
    // (the chat's conversations with a visitor), unread (the Unread filter:
    // assistants then counts those whose answer waits), aiOpen (AI Chat is
    // the open talk) }. "Chats" (directs) holds the people or the door, the
    // assistants and AI Chat; with Unread neither the door nor a closed AI
    // Chat is drawn, so they alone draw no heading over nothing. "Site
    // visitors" is drawn only while a conversation exists.
    function sideSections(parts) {
        var p = parts || {};
        var out = [];
        var door = p.door && !p.unread;
        var ai = p.ai && (!p.unread || p.aiOpen);

        if (!p.talks) {
            out.push('channels');
        }

        if (p.directs || (door && !p.talks) || ((p.assistants > 0) && !p.talks) || ai) {
            out.push('directs');
        }

        if (p.visitors > 0) {
            out.push('visitors');
        }

        return out;
    }

    // Which sections the person shut (ws-side-closed): only the sections'
    // own keys are read, so a "My discussions" (threads) or an "Assistants"
    // (assistants) shut before shuts nothing now.
    function sideFolds(kept) {
        var k = kept || {};

        return {
            channels: !!k.channels,
            directs: !!k.directs,
            visitors: !!k.visitors
        };
    }

    // What the "Chats" heading carries while shut: the unread direct
    // messages' count, else a dot while an assistant's answer waits.
    function sideChatsSum(directs, assistants) {
        var unread = (directs && (parseInt(directs.unread, 10) || 0)) || 0;
        var waiting = ((assistants && assistants.rows) || []).some(function (row) { return !!row.unread; });

        return { unread: unread, dot: !unread && waiting };
    }

    var root = document.getElementById('ws-menu-side');

    if (!root) {
        return;
    }

    var panel = root.closest('.pg-menu-panel');
    var API_URL = root.getAttribute('data-ws-side-api') || '';
    var TARGET = root.getAttribute('data-ws-side-target') || '';

    // Each part of the workspace has its own colour in the list (the
    // [data-ws-nav] rules of backend.src.css); the channels take theirs.
    var state = {
        data: null,
        hooks: null,
        // "Site visitors": the box the chat's own script draws its rows
        // into, kept across draws, and that mount (chatMount()).
        chatBox: null,
        chatMount: null,
        // How many conversations that mount holds, null until it has said:
        // "Site visitors" is shown only with one.
        chatTalks: null,
        // Whether the person may close or delete one of them.
        chatPickable: false,
        loading: false,
        // The branches whose discussions are all shown ("Show less"), by
        // channel, on this page.
        branchAll: {},
        directsAll: false,
        // More's card: open or shut on this page; null until the first draw,
        // which opens it on one of its own screens.
        moreOpen: null,
        // Drawn once while on the screen (draw()).
        shown: false,
        // The rows the keys walk, in the list's order, from the last draw.
        order: [],
        // A key pressed before the list's data had come (load()).
        pendingStep: null,
        // "Mark all as read" on its way.
        reading: false,
        // The talks-only list's search field: its words, kept across draws.
        find: ''
    };

    var FILTER_KEY = 'ws-side-filter';
    // The channels whose discussion branch the person shut, on this browser.
    var BRANCH_KEY = 'ws-branches-closed';

    var S = {};

    // ── Small helpers, as workspace.js has them ─────────────────────────

    function t(key) {
        var text = Object.prototype.hasOwnProperty.call(S, key) ? S[key] : key;
        var values = Array.prototype.slice.call(arguments, 1);

        values.forEach(function (value, index) {
            text = text.split('{' + (index + 1) + '}').join(String(value));
            // {s1}: the English plural's ending beside the count {1}.
            text = text.split('{s' + (index + 1) + '}').join((String(value) === '1') ? '' : 's');
        });

        return text;
    }

    function el(tag, className, text) {
        var node = document.createElement(tag);

        if (className) {
            node.className = className;
        }

        if ((text !== undefined) && (text !== null) && (text !== '')) {
            node.textContent = String(text);
        }

        return node;
    }

    function icon(name, extra) {
        var node = el('i', 'bi ' + name + (extra ? ' ' + extra : ''));
        node.setAttribute('aria-hidden', 'true');
        return node;
    }

    // A place's icon: the main menu row's drawing the server sent (svg, a
    // place that stands for a row), else its bi icon.
    function navIcon(item) {
        if (item.svg) {
            var box = document.createElement('span');

            box.innerHTML = item.svg;

            if (box.firstChild) {
                return box.firstChild;
            }
        }

        return icon(item.icon);
    }

    // An icon with a small mark in its corner (ws_icon_badged_html() in
    // includes/workspace/channel_icons.php); the plain icon without one.
    function badgedIcon(name, badge, extra) {
        if (!badge) {
            return icon(name, extra);
        }

        var node = el('span', 'ws-icon-badged' + (extra ? ' ' + extra : ''));
        node.setAttribute('aria-hidden', 'true');
        node.appendChild(el('i', 'bi ' + name));
        node.appendChild(el('i', 'bi ' + badge + ' ws-icon-badge'));
        return node;
    }

    // A channel's icon on its 18 px tile: the one it was given, with the mark
    // of its kind in the corner (a lock, a door, a person), or the one its
    // kind gives. The tile takes the row's --ws-ch (the channel's colour)
    // as its tone; without one it is grey.
    function channelIcon(channel, extra) {
        var name = channel.icon || (channel.kind === 'private' ? 'bi-lock' : (channel.contact_id ? 'bi-person-vcard' : 'bi-hash'));
        var tile = el('span', 'pg-icon-tile ws-side-ch-tile' + (extra ? ' ' + extra : ''));

        tile.setAttribute('aria-hidden', 'true');
        tile.appendChild(badgedIcon(name, channel.icon_badge || '', ''));

        return tile;
    }

    // A person as a Bootstrap 6 Avatar with the presence dot, the twin of
    // avatar() in workspace.js: the photo, else the letters on their tone.
    var AVATAR_THEMES = ['theme-primary', 'theme-info', 'theme-warning', 'theme-accent', 'theme-danger', 'theme-secondary', 'theme-success', 'theme-inverse'];

    function personFace(person) {
        var data = person || {};
        var src = data.avatar ? String(data.avatar) : '';
        var face = el('span', 'avatar ws-side-face');

        if (src && (src.indexOf('data:image/svg+xml') !== 0) && (data.avatar_kind !== 'contact') && (data.avatar_kind !== 'user')) {
            var img = el('img', 'avatar-img');

            img.src = src;
            img.alt = '';
            img.loading = 'lazy';
            face.appendChild(img);
        } else if (data.avatar_kind === 'user') {
            // A login without a name: the grey rounded square.
            face.classList.add('avatar-subtle', 'theme-secondary', 'pg-avatar-user');
            face.textContent = data.initials ? String(data.initials) : upperLetters(String(data.name || '?').charAt(0));
        } else {
            face.classList.add(AVATAR_THEMES[((parseInt(data.tone, 10) || 0) % 8 + 8) % 8]);
            face.textContent = data.initials ? String(data.initials) : upperLetters(String(data.name || '?').charAt(0));
        }

        if (['online', 'away', 'offline'].indexOf(data.presence) !== -1) {
            face.appendChild(el('span', 'avatar-status status-' + data.presence));
        }

        face.setAttribute('aria-hidden', 'true');

        return face;
    }

    // The menu row's count: the notifications placed on the list's rows,
    // the direct messages' unread lines and the chat's unread talks.
    function rowSum(data) {
        return (data.notices || 0) + ((data.directs && data.directs.unread) || 0) + ((data.chat && data.chat.unread) || 0);
    }

    // Whether the reader keeps an unsent text for a channel or a discussion
    // on this browser (the composer's slot, draftKey()).
    function hasDraft(channelId, threadId) {
        var data = state.data || {};

        if (!data.draft) {
            return false;
        }

        try {
            return !!draftFresh(window.localStorage.getItem(draftKey(data.draft.site, data.draft.me, channelId, threadId)), Date.now());
        } catch (error) {
            return false;
        }
    }

    function button(className, label, iconName, title) {
        var node = el('button', className);
        node.type = 'button';

        if (iconName) {
            // A button of the look's recipes spaces its icon with its gap.
            node.appendChild(icon(iconName, (label && !/\bpg-button\b/.test(className)) ? 'me-1' : ''));
        }

        if (label) {
            node.appendChild(document.createTextNode(label));
        }

        if (title) {
            node.title = title;
            node.setAttribute('aria-label', title);
            node.classList.add('no-popover');
        }

        return node;
    }

    function clear(node) {
        while (node.firstChild) {
            node.removeChild(node.firstChild);
        }

        return node;
    }

    // A count at a row's or a fold's end: the reader's notifications in the
    // accent, named as such for a screen reader; unread messages quiet.
    function countBadge(count, notice) {
        if (!count) {
            return null;
        }

        var shown = (count > 99) ? '99+' : String(count);

        if (!notice) {
            return el('span', 'ws-count', shown);
        }

        var badge = el('span', 'ws-count ws-count-mention');
        var number = el('span', '', shown);

        number.setAttribute('aria-hidden', 'true');
        badge.appendChild(number);
        badge.appendChild(el('span', 'visually-hidden', t('side_notices', shown)));

        return badge;
    }

    // What a fold shows for the rows behind it (sideSum()): their
    // notifications in the accent, else their unread messages quiet.
    function foldBadge(sum) {
        return sum.notices ? countBadge(sum.notices, true) : countBadge(sum.unread, false);
    }

    function workspaceUrl(query) {
        var base = (state.data && state.data.urls && state.data.urls.workspace) || '';

        return base + (query ? '?' + query : '');
    }

    // An entry that leaves for its screen. In the page toolbar's frame the
    // whole window goes, not the frame.
    function link(className, href) {
        var node = el('a', className);

        node.href = href;

        if (TARGET) {
            node.target = TARGET;
        }

        return node;
    }

    function go(href) {
        var win = (TARGET === '_parent') ? window.parent : window;

        win.location.href = href;
    }

    function menu() {
        return window.pgMenu || null;
    }

    // An entry this page answers itself: a plain click is taken, the
    // widened rail or the phone's drawer steps aside, the hook runs. A click
    // with a modifier or the middle button still opens the address in a new
    // tab. The loading curtain leaves it alone (pg_preloader_markup()).
    function inPlace(node, handler) {
        if (typeof handler !== 'function') {
            return;
        }

        node.setAttribute('data-pg-no-curtain', '');
        node.addEventListener('click', function (event) {
            if (event.defaultPrevented || (event.button !== 0) || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
                return;
            }

            event.preventDefault();

            if (menu()) {
                menu().dismiss();
            }

            handler();
        });
    }

    // ── What is kept on this browser ────────────────────────────────────

    function readKept(key) {
        try {
            return JSON.parse(window.localStorage.getItem(key) || '{}') || {};
        } catch (error) {
            return {};
        }
    }

    function writeKept(key, id, shut) {
        var kept = readKept(key);

        if (shut) {
            kept[id] = 1;
        } else {
            delete kept[id];
        }

        try {
            window.localStorage.setItem(key, JSON.stringify(kept));
        } catch (error) {
            // Not kept: it opens again next time.
        }
    }

    // The list's filter, the person's on every page: 'unread' or 'all'.
    function readFilter() {
        try {
            return (window.localStorage.getItem(FILTER_KEY) === 'unread') ? 'unread' : 'all';
        } catch (error) {
            return 'all';
        }
    }

    function writeFilter(value) {
        try {
            window.localStorage.setItem(FILTER_KEY, (value === 'unread') ? 'unread' : 'all');
        } catch (error) {
            // Not kept: this page still shows the choice.
        }
    }

    // Which group of the list holds a place (ws_nav_groups()), '' for none.
    function navGroupOf(key) {
        var nav = (state.data && state.data.nav) || {};
        var found = '';

        Object.keys(nav).some(function (group) {
            return (nav[group] || []).some(function (item) {
                if (item.key === key) {
                    found = group;
                }

                return found !== '';
            });
        });

        return found;
    }

    // ── The groups of channels (includes/workspace/groups.php) ──────────

    function groupTree(groups) {
        var children = {};

        (groups || []).forEach(function (group) {
            (children[group.parent_id] = children[group.parent_id] || []).push(group);
        });

        Object.keys(children).forEach(function (key) {
            children[key].sort(function (a, b) { return (a.sort - b.sort) || byName(a.name, b.name); });
        });

        return children;
    }

    function groupTreeIds(children, id) {
        var out = [];
        var queue = [id];

        while (queue.length) {
            var next = queue.shift();

            if (out.indexOf(next) === -1) {
                out.push(next);
                (children[next] || []).forEach(function (child) { queue.push(child.id); });
            }
        }

        return out;
    }

    // What a group and the groups inside it hold, for its closed heading
    // (sideSum()): the channels drawn under it, joined or not, and their
    // branches' discussions (branches, by channel); a pinned channel is
    // drawn above the groups.
    function groupSum(channels, children, id, branches) {
        var tree = groupTreeIds(children, id);
        var out = { notices: 0, unread: 0 };

        channels.forEach(function (channel) {
            if ((tree.indexOf(channel.group_id) !== -1) && !channel.pinned) {
                var sum = sideBranchSum(channel, (branches || {})[channel.id] || []);

                out.notices += sum.notices;
                out.unread += sum.unread;
            }
        });

        return out;
    }

    // ── Drawing ─────────────────────────────────────────────────────────

    // The data drawn: the channel screen's own, kept current by its sync,
    // or what the server sent for this page.
    function current() {
        var data = state.data || {};
        var hooks = state.hooks || {};
        var live = (typeof hooks.data === 'function') ? hooks.data() : null;

        return {
            channels: (live && live.channels) || data.channels || [],
            groups: (live && live.groups) || data.groups || [],
            threads: (live && live.threads) || data.threads || [],
            notices: (live && (typeof live.notices === 'number')) ? live.notices : (data.notices || 0),
            // The person's direct messages (null while they are off) and the
            // chat's "Site visitors" row (null while the chat is off).
            directs: (live && live.directs) || data.directs || null,
            // The person's talks with the assistants (null with none to
            // ask): the group "Assistants".
            assistants: (live && live.assistants) || data.assistants || null,
            // While they are off, the way to the Chat switch for a person
            // who may turn it on (ws_direct_door()).
            directDoor: data.direct_door || '',
            chat: data.chat || null,
            tasksDue: (live && (typeof live.tasks_due === 'number')) ? live.tasks_due : (data.tasks_due || 0),
            toolNotices: (live && live.tool_notices && (typeof live.tool_notices === 'object')) ? live.tool_notices : cellNotices(data)
        };
    }

    // The notifications each cell of the tools dock counts, as the server
    // wrote them on the cells (ws_side_payload()): key => count.
    function cellNotices(data) {
        var out = {};

        ((data.nav && data.nav.tools) || []).forEach(function (item) {
            out[item.key] = item.notices || 0;
        });

        return out;
    }

    // A screen read what its cell counted and says what is left
    // (PGWsSide.notices(key, count, menuCount)): the cell and the sum follow,
    // and the menu row with them. With the list not loaded (the menu folded
    // to its rail) the row takes the menu's count the answer gave.
    function setCellNotices(key, count, menuCount) {
        if ((typeof count !== 'number') || (count < 0)) {
            return;
        }

        if (!state.data) {
            if ((typeof menuCount === 'number') && (menuCount >= 0)) {
                paintRowBadge(menuCount);
            }

            return;
        }

        var now = current();
        var was = now.toolNotices[key];

        if ((typeof was !== 'number') || (was === count)) {
            return;
        }

        var sum = Math.max(0, now.notices - (was - count));
        var live = (state.hooks && (typeof state.hooks.data === 'function')) ? state.hooks.data() : null;

        if (live && live.tool_notices && (typeof live.tool_notices === 'object')) {
            live.tool_notices[key] = count;
        }

        ((state.data.nav && state.data.nav.tools) || []).forEach(function (item) {
            if (item.key === key) {
                item.notices = count;
            }
        });

        state.data.notices = sum;

        // On a Workspace screen the list draws the channel screen's data
        // (hooks.data()): the sum goes back there too, else the draw below
        // paints the menu row from the old one, and the next cell read
        // lowers that old one.
        if (live && state.hooks && (typeof state.hooks.notices === 'function')) {
            state.hooks.notices(sum);
        }

        // The direct messages and the chat keep their part of the row.
        paintRowBadge(sum + rowSum(now) - (now.notices || 0));
        draw();
    }

    // The sum of the notifications the list counts changed (the bell read or
    // deleted a row): the menu row follows at once and a list already drawn
    // is asked again. With the list not loaded the row's direct messages and
    // chat are not known here: the row takes its whole count the answer gave
    // (menuCount).
    function setNotices(count, menuCount) {
        if ((typeof count !== 'number') || (count < 0)) {
            return;
        }

        if (!state.data) {
            paintRowBadge(((typeof menuCount === 'number') && (menuCount >= 0)) ? menuCount : count);

            return;
        }

        // The direct messages and the chat keep their part of the row.
        paintRowBadge(count + rowSum(current()) - (current().notices || 0));

        if (current().notices !== count) {
            state.data.notices = count;
            refresh();
        }
    }

    // The Assistant column opened, shut or went to the other assistant
    // (pg_assistant_panel.js): its row is marked, and an answer that waited
    // is read once the talk is on the screen.
    document.addEventListener('pg-assistant-shown', function (event) {
        var shown = event.detail || {};

        if (!state.data) {
            return;
        }

        ((current().assistants || {}).rows || []).forEach(function (row) {
            if (shown.read && (row.key === shown.assistant)) {
                row.unread = false;
            }
        });
        refresh();
    });

    // What is on the screen: the channel screen says (hooks.current());
    // before it has, the address does.
    function here() {
        var hooks = state.hooks || {};

        if (typeof hooks.current === 'function') {
            return hooks.current() || {};
        }

        var screen = (state.data && state.data.screen) || '';

        if (screen !== 'channels') {
            return { view: '', channel: 0, thread: 0, screen: screen };
        }

        var query = new URLSearchParams(window.location.search);

        return {
            view: query.get('view') || '',
            channel: parseInt(query.get('channel') || '0', 10) || 0,
            thread: parseInt(query.get('thread') || '0', 10) || 0,
            screen: screen
        };
    }

    // The menu row's count: the sum of the notifications the list counts on
    // its rows and its tools dock's cells (notices), so every one of them
    // has a place in the panel the row opens. The server printed the same
    // rule (ws_notice_count()); once the list's data is here its sum is
    // painted.
    // The row in its "Chat" form (data-pg-chat-dot): on a phone, where the
    // menu is out of sight in its drawer, a dot on the menu button while
    // its count is above 0 (backend.src.css, .pg-chat-unread).
    function chatDot(row, count) {
        var toggle = document.getElementById('menu_mode_toggle');

        if (toggle && row.hasAttribute('data-pg-chat-dot')) {
            toggle.classList.toggle('pg-chat-unread', count > 0);
        }
    }

    function paintRowBadge(count) {
        var row = panel ? document.getElementById(panel.getAttribute('data-pg-menu-row')) : null;

        if (!row) {
            return;
        }

        var badge = row.querySelector('.pg-menu-badge');

        chatDot(row, count);

        if (!count) {
            if (badge) {
                badge.parentNode.removeChild(badge);
            }

            return;
        }

        if (!badge) {
            badge = el('span', 'pg-menu-badge badge rounded-pill theme-danger');

            var hint = row.querySelector('.pg-menu-hint');

            row.insertBefore(badge, hint || null);
        }

        var shown = (count > 99) ? '99+' : String(count);

        // The hover sentence follows the number: the server wrote it for the
        // count the page was drawn with, and a pill added here has none.
        badge.textContent = shown;
        badge.title = t('side_row_new', shown);
    }

    // The talk of the chat's open in the frame (workspace.php?chat=N): the
    // key of its row, '' elsewhere.
    function chatCurrent() {
        if (!/\/workspace\.php$/.test(window.location.pathname)) {
            return '';
        }

        return (window.location.search.match(/[?&]chat=(\d+|ai)(?:&|$)/) || [])[1] || '';
    }

    // The chat's own script draws the rows of "Site visitors" (window.PGChat,
    // chat_backend.src.js), loaded the first time the list holds them. Its
    // count of unread conversations is the chat's part of the row's sum.
    function chatMount(chat) {
        if (state.chatBox) {
            return state.chatBox;
        }

        state.chatBox = el('div', 'ws-side-chat-rows');

        var start = function () {
            state.chatMount = window.PGChat.mount({
                root: state.chatBox,
                parts: 'list',
                config: chat.config,
                frame: {
                    current: chatCurrent(),
                    // AI Chat is drawn by the list, among the assistants.
                    ai: false,
                    href: function (key) { return chat.url + encodeURIComponent(key); },
                    rows: function (count, pickable) {
                        if ((state.chatTalks === count) && (state.chatPickable === !!pickable)) {
                            return;
                        }

                        state.chatTalks = count;
                        state.chatPickable = !!pickable;
                        draw();
                    },
                    // Its "Select" mode went on or off: the heading's
                    // button says so, and takes the focus when it is left.
                    picking: function (on) {
                        draw();

                        var toggle = on ? null : root.querySelector('[data-ws-side-key="visitors-pick"]');

                        if (toggle) {
                            toggle.focus({ preventScroll: true });
                        }
                    },
                    count: function (count) {
                        if (!state.data || !state.data.chat || (state.data.chat.unread === count)) {
                            return;
                        }

                        state.data.chat.unread = count;
                        paintRowBadge(rowSum(current()));
                        draw();
                    }
                }
            });
        };

        if (window.PGChat) {
            start();
        } else if (chat.script) {
            var script = document.createElement('script');

            script.src = chat.script;
            script.onload = function () {
                if (window.PGChat) {
                    start();
                }
            };
            document.head.appendChild(script);
        }

        return state.chatBox;
    }

    function draw() {
        if (!state.data) {
            return;
        }

        S = state.data.strings || {};

        var hooks = state.hooks || {};
        var navHooks = hooks.nav || {};
        var manage = !!hooks.manage;
        var data = current();
        var now = here();
        var scroller = root.closest('.menu-body');
        var focused = document.activeElement && root.contains(document.activeElement) ? document.activeElement.getAttribute('data-ws-side-key') : '';
        // The chat's box moves into the new list with its rows: a tick or a
        // field in it that has the focus keeps it.
        var chatFocus = (state.chatBox && state.chatBox.contains(document.activeElement)) ? document.activeElement : null;
        var keep = {
            top: scroller ? scroller.scrollTop : 0
        };
        var closedParts = sideFolds(readKept('ws-side-closed'));
        var closedGroups = readKept('ws-groups-closed');
        var fragment = document.createDocumentFragment();
        // Unread: only the channels and discussions holding something new,
        // and the open one; Today stays.
        // The Workspace off (ws_side_talks_payload()): talks only, the
        // search field filtering the rows, the card at the foot.
        var talksOnly = !!state.data.talks;
        var unreadOnly = !talksOnly && (readFilter() === 'unread');
        var unreadRows = sideUnreadCount(data.channels, data.threads, data.directs, talksOnly ? null : data.assistants);
        var order = [];

        var nav = state.data.nav || {};
        var titles = state.data.titles || {};

        // ── Head: one search field for the whole workspace, the row to
        // itself; a new channel and the settings beside the panel's name
        // over it (the tour is played from the channel's header) ──

        var head = el('div', 'ws-side-head');
        var tools = el('span', 'ws-side-head-tools');
        var find;

        // The workspace search (workspace_palette.js) finds channels,
        // people, messages, decisions, tasks, notes and files; a page
        // without it goes to the overview, which opens it. The talks-only
        // list has a field filtering its rows instead.
        if (talksOnly) {
            find = talkFind();
        } else if (typeof hooks.palette === 'function') {
            find = button('ws-side-find no-popover', '', '', '');
            find.title = t('pal_shortcut');
            find.addEventListener('click', function () {
                if (menu()) {
                    menu().dismiss();
                }

                hooks.palette();
            });
        } else {
            // Ctrl+K is the panel's own search on such a page: the way to
            // the workspace's names no key.
            find = link('ws-side-find no-popover', workspaceUrl('view=home&palette=1'));
            find.title = t('pal_open');
            find.setAttribute('data-pg-menu-skip', '');
        }

        // The field's words say both ways it serves: a search, and going to
        // a channel or a screen by its name.
        if (!talksOnly) {
            find.setAttribute('aria-label', t('side_find'));
            find.setAttribute('data-ws-side-key', 'palette');
            find.appendChild(icon('bi-search'));
            find.appendChild(el('span', 'ws-side-find-text', t('side_find')));
        }

        // Its key where Ctrl+K opens it; a touch screen has none to show.
        if (!talksOnly && (typeof hooks.palette === 'function')) {
            find.appendChild(el('kbd', 'ws-side-find-key', /Mac|iPhone|iPad/.test(navigator.platform || '') ? '\u2318K' : 'Ctrl K'));
        }

        head.appendChild(find);

        var add = null;

        if (talksOnly) {
            // No channel to make: New direct message is the section's "+".
        } else if (typeof hooks.newChannel === 'function') {
            add = button('pg-icon-button pg-icon-button-sm ws-side-tool', '', 'bi-plus-lg', t('new_channel'));
            add.addEventListener('click', function () {
                if (menu()) {
                    menu().dismiss();
                }

                hooks.newChannel();
            });
        } else {
            add = link('pg-icon-button pg-icon-button-sm ws-side-tool no-popover', workspaceUrl('view=home&new=channel'));
            add.title = t('new_channel');
            add.setAttribute('aria-label', add.title);
            add.setAttribute('data-pg-menu-skip', '');
            add.appendChild(icon('bi-plus-lg'));
        }

        if (add) {
            add.setAttribute('data-ws-side-key', 'new');
            tools.appendChild(add);
        }

        // Workspace Settings, for whoever holds the right (ws_nav_groups()).
        (nav.head || []).forEach(function (item) {
            var gear = link('pg-icon-button pg-icon-button-sm ws-side-tool no-popover' + (navActive(item) ? ' active' : ''), item.url);

            gear.setAttribute('data-ws-nav', item.key);
            gear.setAttribute('data-ws-side-key', 'nav:' + item.key);
            gear.title = item.label;
            gear.setAttribute('aria-label', item.label);
            gear.appendChild(icon('bi-gear'));

            if (navActive(item)) {
                gear.setAttribute('aria-current', 'page');
            }

            inPlace(gear, navHooks[item.key]);
            tools.insertBefore(gear, add || null);
        });

        // In the panel's head when there is one, the tool that had the
        // focus keeping it; else at the end of the search row.
        var panelHead = panel ? panel.querySelector('.pg-menu-panel-head') : null;

        if (panelHead) {
            var oldTools = panelHead.querySelector('.ws-side-head-tools');
            var focusedTool = (oldTools && oldTools.contains(document.activeElement)) ? document.activeElement.getAttribute('data-ws-side-key') : '';

            if (oldTools) {
                oldTools.parentNode.removeChild(oldTools);
            }

            panelHead.appendChild(tools);

            if (focusedTool) {
                var again = tools.querySelector('[data-ws-side-key="' + focusedTool + '"]');

                if (again) {
                    again.focus({ preventScroll: true });
                }
            }
        } else {
            head.appendChild(tools);
        }

        fragment.appendChild(head);

        // ── All / Unread across the width; Unread counts the rows holding
        // something new, and its title names the keys ──

        var filter = el('div', 'pg-seg ws-side-filter');

        filter.setAttribute('role', 'group');
        filter.setAttribute('aria-label', t('side_filter'));

        [['all', t('side_all')], ['unread', t('side_unread_tab')]].forEach(function (choice) {
            var chosen = (choice[0] === 'unread') === unreadOnly;
            var item = el('button', 'pg-seg-item no-popover');

            item.type = 'button';
            item.setAttribute('aria-pressed', chosen ? 'true' : 'false');
            item.setAttribute('data-ws-side-key', 'filter:' + choice[0]);
            item.appendChild(document.createTextNode(choice[1]));

            if (choice[0] === 'unread') {
                item.title = t('side_keys');

                if (unreadRows) {
                    item.appendChild(el('span', 'pg-seg-count', (unreadRows > 99) ? '99+' : String(unreadRows)));
                }
            }

            item.addEventListener('click', function () {
                if (!chosen) {
                    writeFilter(choice[0]);
                    draw();
                }
            });
            filter.appendChild(item);
        });

        if (!talksOnly) {
            fragment.appendChild(filter);
        }

        var scroll = el('div', 'ws-side-scroll');

        fragment.appendChild(scroll);

        // A heading that opens and closes its section: its name as written
        // (no capitals), the chevron at its end, shown on pointing, on focus
        // and while the section is closed; closed, it still says how much is
        // new inside.
        function sectionToggle(box, key, title, iconName, shut, badge) {
            var toggle = el('button', 'ws-side-toggle no-popover');

            toggle.type = 'button';
            toggle.setAttribute('aria-expanded', shut ? 'false' : 'true');
            toggle.setAttribute('data-ws-side-key', 'section:' + key);
            toggle.title = shut ? t('side_expand') : t('side_collapse');

            if (iconName) {
                toggle.appendChild(icon(iconName));
            }

            toggle.appendChild(el('span', 'ws-side-toggle-name', title));
            toggle.appendChild(icon(shut ? 'bi-chevron-right' : 'bi-chevron-down', 'ws-side-toggle-chevron'));
            toggle.addEventListener('click', function () {
                writeKept('ws-side-closed', key, !shut);
                draw();
            });
            box.appendChild(toggle);

            if (shut && badge) {
                box.appendChild(badge);
            }
        }

        // An entry of a place of the workspace (ws_nav_groups()).
        function navLink(box, item, active) {
            var node = link('ws-channel-link' + (active ? ' active' : ''), item.url);

            node.setAttribute('data-ws-nav', item.key);
            node.setAttribute('data-pg-menu-label', item.label);
            node.appendChild(navIcon(item));
            node.appendChild(el('span', 'ws-channel-name', item.label));
            inPlace(node, navHooks[item.key]);
            box.appendChild(node);
        }

        // A cell of the tools dock: the screen's icon on a tile in its own
        // tone over its short name; the full name is its title. A number
        // the server counted stands at the tile's corner: the reader's
        // notifications the cell counts in the accent, as on a channel's
        // row, else the tasks due today or before quiet; the name says both.
        function navCell(item, active, count, notices) {
            var node = link('ws-side-cell no-popover' + (active ? ' active' : ''), item.url);
            var tile = el('span', 'pg-icon-tile ws-side-cell-tile');

            node.setAttribute('data-ws-nav', item.key);
            node.setAttribute('data-ws-side-key', 'nav:' + item.key);
            node.setAttribute('data-pg-menu-label', item.label);
            node.title = item.label;

            if (active) {
                node.setAttribute('aria-current', 'page');
            }

            tile.setAttribute('aria-hidden', 'true');
            tile.appendChild(navIcon(item));
            node.appendChild(tile);
            node.appendChild(el('span', 'ws-side-cell-name', item.short || item.label));

            var said = [];

            if (notices > 0) {
                var noticed = (notices > 99) ? '99+' : String(notices);

                node.appendChild(el('span', 'ws-side-cell-count ws-side-cell-notice', noticed));
                said.push(t('side_notices', noticed));
            }

            if (count > 0) {
                var shown = (count > 99) ? '99+' : String(count);

                if (!(notices > 0)) {
                    node.appendChild(el('span', 'ws-side-cell-count', shown));
                }

                said.push((item.key === 'tasks') ? t('side_due', shown) : shown);
            }

            if (said.length) {
                node.setAttribute('aria-label', item.label + ', ' + said.join(', '));
            }

            inPlace(node, navHooks[item.key]);

            return node;
        }

        function navActive(item) {
            if (typeof hooks.current === 'function') {
                return ((item.key === 'home') && (now.view === 'home')) || ((item.key === 'scheduled') && (now.view === 'scheduled'));
            }

            return item.key === (now.screen || '');
        }

        // A section of entries, and whether it is closed.
        function group(title, key) {
            var box = el('div', 'ws-side-section');
            var shut = !!(key && closedParts[key]);

            if (title && key) {
                var heading = el('div', 'ws-side-title');

                sectionToggle(heading, key, title, '', shut, null);
                box.appendChild(heading);
            }

            scroll.appendChild(box);
            return { box: box, shut: shut };
        }

        function emptyLine(kind, text, extra) {
            if (typeof hooks.emptyState === 'function') {
                return hooks.emptyState(kind, text, extra);
            }

            var box = el('div', 'ws-empty ws-empty-friendly ' + extra);

            box.appendChild(el('div', 'ws-empty-line', text));
            return box;
        }

        // ── Today, without a heading, over the channels ──

        var top = group('', '').box;

        (nav.top || []).forEach(function (item) {
            navLink(top, item, navActive(item));
        });

        // Channels in a group are listed under it (pinned ones stay pinned).
        var groupKnown = {};

        data.groups.forEach(function (item) { groupKnown[item.id] = item; });

        function inGroup(channel) {
            return !channel.pinned && channel.group_id && groupKnown[channel.group_id];
        }

        // The discussions the person follows (ws_threads_for(), the latest
        // activity first), by their channel: each channel draws them as a
        // branch under its row. A discussion whose channel is not in the
        // list (a private one the person reads but is not in) brings its
        // channel in, not joined.
        var branches = {};
        var channelKnown = {};

        data.channels.forEach(function (channel) { channelKnown[channel.id] = true; });
        data.threads.forEach(function (thread) {
            if (!channelKnown[thread.channel_id]) {
                channelKnown[thread.channel_id] = true;
                data.channels = data.channels.concat([{ id: thread.channel_id, name: thread.channel, kind: 'private', joined: false, unread: 0, notices: 0 }]);
            }

            (branches[thread.channel_id] = branches[thread.channel_id] || []).push(thread);
        });

        var closedBranches = readKept(BRANCH_KEY);

        // Whether a channel is drawn: every one with All; with Unread those
        // holding something new, the open one, and those whose branch holds
        // a new or the open discussion.
        function listed(channel) {
            return !unreadOnly || sideBranchKeeps(channel, branches[channel.id], now.channel, now.thread);
        }

        var joined = data.channels.filter(function (channel) { return channel.joined; });
        var pinned = joined.filter(function (channel) { return channel.pinned && listed(channel); });
        var mine = joined.filter(function (channel) { return !channel.pinned && !inGroup(channel) && listed(channel); });
        // A channel not joined where the person follows a discussion stands
        // in place with its branch, not behind "N channels you could join".
        var followed = data.channels.filter(function (channel) { return !channel.joined && !inGroup(channel) && branches[channel.id] && listed(channel); });
        var others = data.channels.filter(function (channel) { return !channel.joined && !inGroup(channel) && !branches[channel.id]; });
        var byGroup = {};

        data.channels.forEach(function (channel) {
            if (inGroup(channel)) {
                (byGroup[channel.group_id] = byGroup[channel.group_id] || []).push(channel);
            }
        });

        // A mouse shortcut at the end of a row (the pin, "⋯", Join). It sits
        // inside the link, so it is hidden from the link's name and out of
        // the Tab order; the keyboard reaches the same action from the
        // channel's context menu (Shift+F10 or the menu key on the link) or
        // on the channel's own screen (workspace/workspace-nested-controls.md).
        function rowShortcut(className, iconName, title, handler) {
            var node = el('span', className + ' no-popover');

            node.setAttribute('aria-hidden', 'true');
            node.title = title;

            if (iconName) {
                node.appendChild(icon(iconName));
            } else {
                node.textContent = title;
            }

            node.addEventListener('click', function (event) {
                event.preventDefault();
                event.stopPropagation();
                handler(node);
            });

            return node;
        }

        // A row of 30 px: the channel's tile, its name, then its marks at the
        // end. Unread: the name in weight and the count in a quiet pill; the
        // reader's notifications in it (notices) in the accent instead.
        // Muted (notify none): the name quiet, a struck bell and, for
        // something unread, a dot in the count's place; a notification still
        // shows its pill. A kept draft: a pencil. Pointing at a row where the
        // screen can pin shows the pin and "⋯" in the count's place, a
        // pinned channel's pin included. A shut branch (shutThreads) adds its
        // discussions' counts to the row's own (sideBranchSum()).
        function channelLink(channel, box, sortable, shutThreads) {
            var muted = channel.notify === 'none';
            var notices = parseInt(channel.notices, 10) || 0;
            var shutSum = shutThreads ? sideBranchSum(channel, shutThreads) : null;
            var node = link('ws-channel-link'
                + ((now.channel === channel.id) ? ' active' : '')
                + ((notices || (channel.unread && !muted) || (shutSum && (shutSum.notices || shutSum.unread))) ? ' ws-unread' : '')
                + (muted ? ' ws-side-muted' : '')
                + (channel.joined ? '' : ' ws-notjoined') + ' no-popover', workspaceUrl('channel=' + channel.id));

            node.setAttribute('data-ws-channel', channel.id);
            // draw() gives the focus back to the row holding it by this key.
            node.setAttribute('data-ws-side-key', 'c:' + channel.id);
            node.setAttribute('data-pg-menu-label', channel.name);
            // The name whole, where the column cuts it.
            node.title = channel.name;

            if (now.channel === channel.id) {
                node.setAttribute('aria-current', 'page');
            }

            // The channel's own colour on its tile.
            if (channel.hex) {
                node.style.setProperty('--ws-ch', channel.hex);
                node.setAttribute('data-ws-colored', '1');
            }

            node.appendChild(channelIcon(channel, 'ws-ch-icon'));
            node.appendChild(el('span', 'ws-channel-name', channel.name));

            var marks = el('span', 'ws-side-marks');

            if (hasDraft(channel.id, 0)) {
                marks.appendChild(icon('bi-pencil', 'ws-side-draft'));
                marks.appendChild(el('span', 'visually-hidden', t('side_draft')));
            }

            if (muted) {
                marks.appendChild(icon('bi-bell-slash', 'ws-side-muted-bell'));
            }

            if (shutSum && (shutSum.notices || shutSum.unread)) {
                marks.appendChild(foldBadge(shutSum));
            } else if (notices) {
                marks.appendChild(countBadge(notices, true));
            } else if (channel.unread && !muted) {
                marks.appendChild(countBadge(channel.unread, false));
            } else if (channel.unread && channel.joined) {
                marks.appendChild(el('span', 'ws-side-dot'));
                marks.appendChild(el('span', 'visually-hidden', t('side_unread')));
            }

            // Join, on a channel not joined, where the screen can join it;
            // elsewhere the row opens the channel, which offers it.
            if (!channel.joined && (channel.kind === 'public') && (typeof hooks.joinChannel === 'function')) {
                marks.appendChild(rowShortcut('ws-side-join-now', '', t('join'), function () {
                    hooks.joinChannel(channel);
                }));
                // Kept while the row is pointed at, beside "⋯" (backend.src.css).
                marks.classList.add('ws-side-marks-join');
            }

            if (marks.firstChild) {
                node.appendChild(marks);
            }

            var tools = el('span', 'ws-side-row-tools');

            if (channel.joined && (typeof hooks.pin === 'function')) {
                tools.appendChild(rowShortcut('ws-pin' + (channel.pinned ? ' ws-pinned' : ''), channel.pinned ? 'bi-pin-angle-fill' : 'bi-pin-angle', channel.pinned ? t('unpin') : t('pin'), function () {
                    hooks.pin(channel, !channel.pinned);
                }));
            }

            if (typeof hooks.channelMenu === 'function') {
                tools.appendChild(rowShortcut('ws-side-row-menu', 'bi-three-dots', t('more'), function (anchor) {
                    var rect = anchor.getBoundingClientRect();

                    hooks.channelMenu(channel, rect.left, rect.bottom);
                }));
            }

            if (tools.firstChild) {
                node.classList.add('ws-side-has-tools');
                node.appendChild(tools);
            }

            if (typeof hooks.openChannel === 'function') {
                inPlace(node, function () { hooks.openChannel(channel.id); });
            }

            // The channel screen's own: the person's order, dragging into a
            // group, the right-click menu.
            if (typeof hooks.decorateChannel === 'function') {
                hooks.decorateChannel(node, channel, box, sortable);
            }

            return node;
        }

        // A discussion's row in a branch: one line, its title only (whole in
        // its tooltip), the marks of a channel's row at its end.
        function branchLink(thread) {
            var notices = parseInt(thread.notices, 10) || 0;
            var open = now.thread === thread.id;
            var item = link('ws-channel-link ws-branch-link no-popover' + (open ? ' active' : '') + ((thread.unread || notices) ? ' ws-unread' : ''),
                workspaceUrl('channel=' + thread.channel_id + '&thread=' + thread.id));

            item.title = thread.title;
            item.setAttribute('data-pg-menu-label', thread.title);
            item.setAttribute('data-ws-side-key', 'thread:' + thread.id);

            if (open) {
                item.setAttribute('aria-current', 'page');
            }

            item.appendChild(el('span', 'ws-channel-name', thread.title));

            var marks = el('span', 'ws-side-marks');

            if (hasDraft(thread.channel_id, thread.id)) {
                marks.appendChild(icon('bi-pencil', 'ws-side-draft'));
                marks.appendChild(el('span', 'visually-hidden', t('side_draft')));
            }

            if (notices) {
                marks.appendChild(countBadge(notices, true));
            } else if (thread.unread) {
                marks.appendChild(countBadge(thread.unread, false));
            }

            if (marks.firstChild) {
                item.appendChild(marks);
            }

            if (typeof hooks.openThread === 'function') {
                inPlace(item, function () { hooks.openThread(thread); });
            }

            return item;
        }

        // A channel as the list draws it: its row, and when the person
        // follows discussions in it, the row in a box (div.ws-side-ch, the
        // channel's colour on it) with the branch's fold beside the row (not
        // inside the link) and the branch under it (sideBranch()). Both add
        // the keys' stops, in drawn order (sideBranchOrder()).
        function channelEntry(channel, box, sortable) {
            var threads = branches[channel.id] || [];
            var branch = sideBranch(threads, now.thread, unreadOnly, !!state.branchAll[channel.id]);
            var shut = branch.fold && !!closedBranches[channel.id];
            var walked = unreadOnly ? branch.shown : threads;

            sideBranchOrder(channel, walked, shut).forEach(function (stop) {
                stop.href = workspaceUrl('channel=' + stop.channel + (stop.thread ? '&thread=' + stop.thread : ''));
                order.push(stop);
            });

            if (!branch.shown.length && !branch.hidden.length) {
                return channelLink(channel, box, sortable);
            }

            var entry = el('div', 'ws-side-ch');
            var branchBox = el('div', 'ws-side-branch');

            if (channel.hex) {
                entry.style.setProperty('--ws-ch', channel.hex);
            }

            branchBox.id = 'ws-side-branch-' + channel.id;
            entry.appendChild(channelLink(channel, box, sortable, shut ? threads : null));

            if (branch.fold) {
                var toggle = el('button', 'ws-branch-toggle no-popover');
                var name = shut ? t('side_branch_show') : t('side_branch_hide');

                toggle.type = 'button';
                toggle.title = name;
                toggle.setAttribute('aria-label', name);
                toggle.setAttribute('aria-expanded', shut ? 'false' : 'true');
                toggle.setAttribute('data-ws-side-key', 'branch:' + channel.id);

                if (!shut) {
                    toggle.setAttribute('aria-controls', branchBox.id);
                }

                toggle.appendChild(icon(shut ? 'bi-chevron-right' : 'bi-chevron-down'));
                toggle.addEventListener('click', function () {
                    writeKept(BRANCH_KEY, channel.id, !shut);
                    draw();
                });
                entry.appendChild(toggle);
            }

            if (!shut) {
                branch.shown.forEach(function (thread) {
                    branchBox.appendChild(branchLink(thread));
                });

                if (branch.more) {
                    var all = !!state.branchAll[channel.id];
                    var more = button('ws-branch-more no-popover', '');

                    more.setAttribute('data-ws-side-key', 'branch-more:' + channel.id);
                    more.setAttribute('aria-expanded', all ? 'true' : 'false');
                    more.appendChild(el('span', 'ws-branch-more-name', all ? t('side_branch_less') : t('side_branch_more', branch.hidden.length)));

                    // The notifications of the discussions behind the row.
                    var hidden = countBadge(sideSum(branch.hidden, true).notices, true);

                    if (hidden) {
                        more.appendChild(hidden);
                    }

                    more.addEventListener('click', function () {
                        state.branchAll[channel.id] = !all;
                        draw();
                    });
                    branchBox.appendChild(more);
                }

                entry.appendChild(branchBox);
            }

            return entry;
        }

        // One part of the Channels section, without a heading of its own.
        function part(box, list, sortable, className) {
            if (!list.length) {
                return;
            }

            var inner = el('div', 'ws-side-part ' + className + (sortable ? ' ws-sortable' : ''));

            list.forEach(function (channel) {
                inner.appendChild(channelEntry(channel, inner, sortable));
            });

            box.appendChild(inner);
        }

        var children = groupTree(data.groups);

        function groupListed(id) {
            return groupTreeIds(children, id).some(function (groupId) {
                return (byGroup[groupId] || []).some(listed);
            });
        }

        function groupBox(item, parent, depth) {
            // With Unread a group is drawn when something under it is
            // listed, and its fold is set aside so nothing new hides in it.
            if (unreadOnly && !groupListed(item.id)) {
                return;
            }

            var box = el('div', 'ws-side-group' + (depth ? ' ws-side-subgroup' : ''));
            var heading = el('div', 'ws-side-title ws-group-title');
            var inner = el('div', 'ws-group-inner ws-sortable');
            var shut = !unreadOnly && !!closedGroups[item.id];
            var toggle = el('button', 'ws-group-toggle no-popover');
            var channels = (byGroup[item.id] || []).filter(listed);
            var kids = children[item.id] || [];

            box.setAttribute('data-ws-group-box', item.id);

            if (item.hex) {
                box.style.setProperty('--ws-group', item.hex);
            }

            // A folder in the channels' own column, its name as it was
            // written; the chevron at the end of the line.
            toggle.type = 'button';
            toggle.setAttribute('aria-expanded', shut ? 'false' : 'true');
            toggle.setAttribute('data-ws-side-key', 'group:' + item.id);
            // The name whole, where the column cuts it, then what a click does.
            toggle.title = item.name + ' \u00b7 ' + (shut ? t('grp_expand') : t('grp_collapse'));
            toggle.disabled = unreadOnly;
            toggle.appendChild(icon(shut ? 'bi-folder2' : 'bi-folder2-open', 'ws-group-icon'));
            toggle.appendChild(el('span', 'ws-group-name', item.name));

            // Closed, a group still says what is new inside.
            var inside = shut ? foldBadge(groupSum(data.channels, children, item.id, branches)) : null;

            if (inside) {
                toggle.appendChild(inside);
            }

            if (manage && item.access) {
                var key = el('span', 'ws-group-access');

                key.title = t('grp_access');
                key.appendChild(icon('bi-key'));
                key.appendChild(document.createTextNode(String(item.access)));
                toggle.appendChild(key);
            }

            toggle.appendChild(icon(shut ? 'bi-chevron-right' : 'bi-chevron-down', 'ws-group-chevron'));
            toggle.addEventListener('click', function () {
                writeKept('ws-groups-closed', item.id, !shut);
                draw();
            });
            heading.appendChild(toggle);
            heading.setAttribute('data-ws-group', item.id);

            // The managers' tools on the heading: its menu, dragging it,
            // dropping a channel or a group on it.
            if (manage && (typeof hooks.decorateGroup === 'function')) {
                hooks.decorateGroup(heading, item);
            }

            box.appendChild(heading);

            if (!shut) {
                channels.forEach(function (channel) {
                    inner.appendChild(channelEntry(channel, inner, channel.joined));
                });

                kids.forEach(function (child) {
                    groupBox(child, inner, depth + 1);
                });

                // An empty group: one quiet line for everybody; while a
                // channel is dragged it is the drop place (.ws-drop-into).
                if (!channels.length && !kids.length && !unreadOnly) {
                    var empty = el('div', 'ws-group-empty ws-group-empty-line', t('side_group_none'));

                    if (manage && (typeof hooks.dropTarget === 'function')) {
                        hooks.dropTarget(empty, item.id, null);
                    }

                    inner.appendChild(empty);
                }

                box.appendChild(inner);
            }

            parent.appendChild(box);
        }

        // ── Channels, under one heading: pinned, the groups, the person's
        // other channels, then those they are not in (dimmed) ──

        var channelsBox = el('div', 'ws-side-section ws-side-channels');
        var channelsHead = el('div', 'ws-side-title');
        var channelsShut = !!closedParts.channels;

        // Closed, the heading carries every channel under it, joined or not,
        // and every discussion of their branches.
        var channelsSum = sideSum(data.channels, false);
        var threadsSum = sideSum(data.threads, true);

        sectionToggle(channelsHead, 'channels', t('channels'), '', channelsShut, foldBadge({ notices: channelsSum.notices + threadsSum.notices, unread: channelsSum.unread + threadsSum.unread }));
        channelsHead.querySelector('.ws-side-toggle').title += ' \u00b7 ' + t('side_keys');

        // Mark all as read, at the heading's right while Unread is chosen
        // and something is new.
        if (unreadOnly && unreadRows) {
            var readAll = button('pg-button pg-button-ghost pg-button-sm ws-side-read-all no-popover', t('side_read_all'));

            readAll.setAttribute('data-ws-side-key', 'read-all');
            readAll.disabled = state.reading;
            readAll.addEventListener('click', function () {
                markAllRead(unreadRows);
            });
            channelsHead.appendChild(readAll);
        }

        // The heading's "+", the button "Chats" has: for whoever manages the
        // groups a menu under it, New channel and New group (the Workspace's
        // context menu); for anybody else a new channel at once.
        var channelsAdd;

        if (manage && (typeof hooks.addMenu === 'function') && (typeof hooks.newGroup === 'function') && (typeof hooks.newChannel === 'function')) {
            channelsAdd = button('pg-icon-button pg-icon-button-sm ws-side-section-add no-popover', '', 'bi-plus-lg', t('side_channels_add'));
            channelsAdd.setAttribute('aria-haspopup', 'menu');
            channelsAdd.setAttribute('aria-expanded', 'false');
            channelsAdd.addEventListener('click', function (event) {
                event.stopPropagation();
                hooks.addMenu(channelsAdd, [
                    { icon: 'bi-hash', label: t('new_channel'), action: function () { hooks.newChannel(); } },
                    { icon: 'bi-folder-plus', label: t('grp_new'), action: function () { hooks.newGroup(); } }
                ]);
            });
        } else if (typeof hooks.newChannel === 'function') {
            channelsAdd = button('pg-icon-button pg-icon-button-sm ws-side-section-add no-popover', '', 'bi-plus-lg', t('new_channel'));
            channelsAdd.addEventListener('click', function () {
                if (menu()) {
                    menu().dismiss();
                }

                hooks.newChannel();
            });
        } else {
            channelsAdd = link('pg-icon-button pg-icon-button-sm ws-side-section-add no-popover', workspaceUrl('view=home&new=channel'));
            channelsAdd.title = t('new_channel');
            channelsAdd.setAttribute('aria-label', channelsAdd.title);
            channelsAdd.setAttribute('data-pg-menu-skip', '');
            channelsAdd.appendChild(icon('bi-plus-lg'));
        }

        channelsAdd.setAttribute('data-ws-side-key', 'section-add:channels');
        channelsHead.appendChild(channelsAdd);
        channelsBox.appendChild(channelsHead);

        // A channel dropped on the heading comes out of its group.
        if (manage && (typeof hooks.dropTarget === 'function')) {
            hooks.dropTarget(channelsHead, 0, null);
        }

        if (channelsShut) {
            // Closed, the section still shows the one that is on the screen.
            data.channels.forEach(function (channel) {
                if (now.channel === channel.id) {
                    channelsBox.appendChild(channelEntry(channel, channelsBox, false));
                }
            });
        } else {
            part(channelsBox, pinned, true, 'ws-side-pinned');

            if ((children[0] || []).length) {
                var groupSection = el('div', 'ws-side-part ws-side-groups');

                (children[0] || []).forEach(function (item) {
                    groupBox(item, groupSection, 0);
                });

                channelsBox.appendChild(groupSection);
            }

            part(channelsBox, mine, true, 'ws-side-mine');
            part(channelsBox, followed, false, 'ws-side-followed');

            // The channels not joined that stand in no group, behind one row
            // that opens them in place; open or shut is the person's
            // (ws-side-open). Shut, the one on the screen still shows.
            if (unreadOnly) {
                // No join row: the open channel when it is not joined, and
                // those holding a notification, in place.
                part(channelsBox, others.filter(listed), false, 'ws-side-others');

                if (!unreadRows) {
                    var allRead = el('div', 'ws-side-all-read');

                    allRead.setAttribute('role', 'status');
                    allRead.appendChild(icon('bi-check2-circle'));
                    allRead.appendChild(el('span', '', t('side_all_read')));
                    channelsBox.appendChild(allRead);
                }
            } else if (others.length) {
                var joinOpen = !!readKept('ws-side-open').join;
                var joinRow = el('button', 'ws-side-join no-popover');
                var shown = joinOpen ? others : others.filter(function (channel) { return now.channel === channel.id; });
                // Shut, the row carries the notifications of the channels
                // behind it; open, each row carries its own.
                var behind = joinOpen ? null : countBadge(sideSum(others.filter(function (channel) {
                    return shown.indexOf(channel) === -1;
                }), false).notices, true);

                joinRow.type = 'button';
                joinRow.setAttribute('aria-expanded', joinOpen ? 'true' : 'false');

                if (joinOpen) {
                    joinRow.setAttribute('aria-controls', 'ws-side-others');
                }

                joinRow.setAttribute('data-ws-side-key', 'join');
                joinRow.appendChild(icon('bi-plus-circle-dotted', 'ws-side-join-icon'));
                joinRow.appendChild(el('span', 'ws-channel-name', t('side_join', others.length)));

                if (behind) {
                    joinRow.appendChild(behind);
                }

                joinRow.appendChild(icon(joinOpen ? 'bi-chevron-down' : 'bi-chevron-right', 'ws-side-join-chevron'));
                joinRow.addEventListener('click', function () {
                    writeKept('ws-side-open', 'join', !joinOpen);
                    draw();
                });
                channelsBox.appendChild(joinRow);

                part(channelsBox, shown, false, 'ws-side-others');

                var othersBox = channelsBox.querySelector('.ws-side-others');

                if (othersBox) {
                    othersBox.id = 'ws-side-others';
                }
            }

            if (!data.channels.length && !unreadOnly) {
                channelsBox.appendChild(emptyLine('channels', t('no_channels'), 'ws-empty-side'));
            }

        }

        if (!talksOnly) {
            scroll.appendChild(channelsBox);
        }

        // ── Chats: one section, one heading, folded by the directs key.
        // First the people (includes/workspace/direct.php): talks of two,
        // newest line first, a few until the rest are asked for, no drag,
        // pin or group; while direct messages are off the way to the Chat
        // switch stands in their place. Under a hairline the assistants
        // (includes/workspace/assistant_talk_side.php): the last line's
        // time, a dot while an answer waits; staff's AI Chat last ──

        var finding = talksOnly ? window.pgFoldTR(state.find.trim()) : '';
        var chatAi = (data.chat && data.chat.config && data.chat.config.ai) ? data.chat.config.ai : null;
        var assistantRows = (!talksOnly && data.assistants && data.assistants.rows) ? data.assistants.rows : [];
        // Before the chat's script has said how many conversations it
        // holds, an unread one tells that there is at least one.
        var visitorTalks = (state.chatTalks === null) ? ((data.chat && (data.chat.unread > 0)) ? 1 : 0) : state.chatTalks;
        // The assistant whose talk the panel's Assistant column shows now.
        var openAssistant = window.pgAssistantPanel ? window.pgAssistantPanel.shown() : '';
        var aiOpen = chatCurrent() === 'ai';
        var sections = sideSections({
            talks: talksOnly,
            directs: !!data.directs,
            door: !!data.directDoor,
            assistants: unreadOnly ? assistantRows.filter(function (row) { return row.unread || (openAssistant === row.key); }).length : assistantRows.length,
            ai: !!chatAi,
            visitors: data.chat ? visitorTalks : 0,
            unread: unreadOnly,
            aiOpen: aiOpen
        });

        function nameFits(name) {
            return !finding || (window.pgFoldTR(name).indexOf(finding) !== -1);
        }

        if (sections.indexOf('directs') !== -1) {
            var chats = el('div', 'ws-side-section ws-side-directs ws-side-chats');
            var chatsHead = el('div', 'ws-side-title');
            var chatsShut = closedParts.directs;
            var chatsSum = sideChatsSum(data.directs, { rows: assistantRows });
            var people = el('div', 'ws-side-run ws-side-people');
            var helpers = el('div', 'ws-side-run ws-side-assistants');

            sectionToggle(chatsHead, 'directs', t('side_chats'), '', chatsShut,
                chatsSum.unread ? countBadge(chatsSum.unread, false) : (chatsSum.dot ? el('span', 'ws-side-dot') : null));

            if (data.directs) {
                var newDirect;

                if (typeof hooks.newDirect === 'function') {
                    newDirect = button('pg-icon-button pg-icon-button-sm ws-side-section-add', '', 'bi-plus-lg', t('dm_new'));
                    newDirect.addEventListener('click', function () {
                        if (menu()) {
                            menu().dismiss();
                        }

                        hooks.newDirect();
                    });
                } else {
                    // The Workspace off, the screen opens no view by address.
                    newDirect = link('pg-icon-button pg-icon-button-sm ws-side-section-add no-popover', talksOnly ? workspaceUrl('new=direct') : workspaceUrl('view=home&new=direct'));
                    newDirect.title = t('dm_new');
                    newDirect.setAttribute('aria-label', newDirect.title);
                    newDirect.setAttribute('data-pg-menu-skip', '');
                    newDirect.appendChild(icon('bi-plus-lg'));
                }

                newDirect.setAttribute('data-ws-side-key', 'direct-new');
                chatsHead.appendChild(newDirect);
            }

            chats.appendChild(chatsHead);

            var directRows = data.directs ? data.directs.rows.filter(function (row) {
                return (!unreadOnly || (now.channel === row.id) || (row.unread > 0)) && nameFits((row.person || {}).name);
            }) : [];
            var directsShown = chatsShut ? directRows.filter(function (row) { return now.channel === row.id; })
                : (state.directsAll ? directRows : directRows.slice(0, (data.directs && data.directs.shown) || 20));

            if (!chatsShut) {
                directRows.forEach(function (row) {
                    order.push({ key: 'd:' + row.id, unread: row.unread > 0, channel: row.id, thread: 0, href: workspaceUrl('channel=' + row.id) });
                });
            }

            directsShown.forEach(function (row) {
                var person = row.person || {};
                var item = link('ws-channel-link ws-direct-link' + ((now.channel === row.id) ? ' active' : '') + (row.unread ? ' ws-unread' : ''),
                    workspaceUrl('channel=' + row.id));

                item.classList.add('no-popover');
                item.title = person.name || '';
                item.setAttribute('data-ws-side-key', 'd:' + row.id);
                item.setAttribute('data-pg-menu-label', person.name || '');

                if (now.channel === row.id) {
                    item.setAttribute('aria-current', 'page');
                }

                item.appendChild(personFace(person));
                item.appendChild(el('span', 'ws-channel-name', person.name || ''));

                // The other person live in a call now, after the name.
                if (person.in_call) {
                    var inCall = el('span', 'ws-person-status-mark pg-tone-teal');

                    inCall.title = t('side_in_call');
                    inCall.appendChild(icon('bi-telephone-fill', 'ws-person-status-ink'));
                    inCall.appendChild(el('span', 'visually-hidden', ' (' + t('side_in_call') + ')'));
                    item.appendChild(inCall);
                }

                if (hasDraft(row.id, 0)) {
                    item.appendChild(icon('bi-pencil', 'ws-side-draft'));
                    item.appendChild(el('span', 'visually-hidden', t('side_draft')));
                }

                if (row.unread) {
                    item.appendChild(countBadge(row.unread, false));
                }

                // "⋯" with Voice call and Video call, where the channel
                // screen offers them for this person (hooks.directMenu()).
                if ((typeof hooks.directMenu === 'function') && hooks.directMenu(row, null)) {
                    var directTools = el('span', 'ws-side-row-tools');

                    directTools.appendChild(rowShortcut('ws-side-row-menu', 'bi-three-dots', t('more'), function (anchor) {
                        var rect = anchor.getBoundingClientRect();

                        hooks.directMenu(row, { x: rect.left, y: rect.bottom });
                    }));
                    item.classList.add('ws-side-has-tools');
                    item.appendChild(directTools);
                }

                if (typeof hooks.openChannel === 'function') {
                    inPlace(item, function () { hooks.openChannel(row.id); });
                }

                people.appendChild(item);
            });

            if (data.directs && !chatsShut && (directRows.length > (data.directs.shown || 20))) {
                var directsMore = button('pg-button pg-button-ghost pg-button-sm ws-side-more', state.directsAll ? t('th_show_fewer') : t('th_show_all', directRows.length));

                directsMore.setAttribute('data-ws-side-key', 'directs-more');
                directsMore.addEventListener('click', function () {
                    state.directsAll = !state.directsAll;
                    draw();
                });
                people.appendChild(directsMore);
            }

            // Direct messages off: one row to the Chat switch in Site
            // Settings, for a person who may turn it on.
            if (!data.directs && data.directDoor && !talksOnly && !chatsShut && !unreadOnly) {
                var doorRow = link('ws-channel-link ws-side-direct-door no-popover', data.directDoor);

                doorRow.title = t('dm_door');
                doorRow.setAttribute('data-ws-side-key', 'direct-door');
                doorRow.setAttribute('data-pg-menu-label', t('dm_door'));
                doorRow.appendChild(icon('bi-chat-dots', 'ws-ch-icon'));
                doorRow.appendChild(el('span', 'ws-channel-name', t('dm_door')));
                people.appendChild(doorRow);
            }

            assistantRows.filter(function (row) {
                return (!chatsShut || (openAssistant === row.key)) && (!unreadOnly || row.unread || (openAssistant === row.key));
            }).forEach(function (row) {
                var item = link('ws-channel-link ws-assistant-link' + ((openAssistant === row.key) ? ' active' : '') + (row.unread ? ' ws-unread' : ''),
                    workspaceUrl('assistant=' + encodeURIComponent(row.key)));
                var face = el('span', 'avatar ws-side-face ws-assistant-face');
                var img = el('img', 'avatar-img');

                img.src = row.avatar || '';
                img.alt = '';
                face.setAttribute('aria-hidden', 'true');
                face.appendChild(img);

                item.classList.add('no-popover');
                item.title = row.name;
                item.setAttribute('data-ws-side-key', 'a:' + row.key);
                item.setAttribute('data-pg-menu-label', row.name);

                // Beside the page, so not the page itself.
                if (openAssistant === row.key) {
                    item.setAttribute('aria-current', 'true');
                }

                item.appendChild(face);
                item.appendChild(el('span', 'ws-channel-name', row.name));

                var marks = el('span', 'ws-side-marks');

                if (row.time) {
                    marks.appendChild(el('span', 'ws-assistant-time', row.time));
                }

                if (row.unread) {
                    marks.appendChild(el('span', 'ws-side-dot'));
                    marks.appendChild(el('span', 'visually-hidden', t('side_unread')));
                }

                item.appendChild(marks);

                // In the Assistant column beside the screen; where none is
                // drawn the address leads to a screen that has it.
                if (window.pgAssistantPanel) {
                    inPlace(item, function () { window.pgAssistantPanel.open(item, false, row.key); });
                }

                helpers.appendChild(item);
            });

            // Staff's AI Chat, the assistants' last row; its address stays
            // the chat's (?chat=ai).
            if (chatAi && (!chatsShut || aiOpen) && (!unreadOnly || aiOpen) && nameFits(chatAi.label)) {
                var aiRow = link('ws-channel-link ws-assistant-link ws-side-ai-chat no-popover' + (aiOpen ? ' active' : ''), data.chat.url + 'ai');
                var robot = el('span', 'avatar ws-side-face ws-assistant-face');

                robot.setAttribute('aria-hidden', 'true');
                robot.appendChild(icon('bi-robot'));
                aiRow.title = chatAi.label;
                aiRow.setAttribute('data-ws-side-key', 'a:chat-ai');
                aiRow.setAttribute('data-pg-menu-label', chatAi.label);

                if (aiOpen) {
                    aiRow.setAttribute('aria-current', 'page');
                }

                aiRow.appendChild(robot);
                aiRow.appendChild(el('span', 'ws-channel-name', chatAi.label));
                helpers.appendChild(aiRow);
            }

            if (people.childNodes.length) {
                chats.appendChild(people);
            }

            if (helpers.childNodes.length) {
                chats.appendChild(helpers);
            }

            if (finding && !people.childNodes.length && !helpers.childNodes.length) {
                chats.appendChild(el('div', 'ws-side-none', t('talk_none')));
            }

            scroll.appendChild(chats);
        }

        // ── Site visitors (includes/workspace/nav.php, ws_side_chat()):
        // the person's chat conversations with a visitor, a customer or an
        // account outside the team, drawn by the chat's own script; each
        // opens its talk in the frame. Shown only while one exists: with
        // none it stays in the list hidden, so the script goes on counting ──

        if (data.chat) {
            var visitors = el('div', 'ws-side-section ws-side-visitors');
            var visitorsHead = el('div', 'ws-side-title');
            var visitorsShut = closedParts.visitors;
            var visitorRows = chatMount(data.chat);

            visitors.hidden = sections.indexOf('visitors') === -1;
            sectionToggle(visitorsHead, 'visitors', t('dm_visitors'), '', visitorsShut, countBadge(data.chat.unread, false));

            // Several conversations closed or deleted together: the chat's
            // own script turns its rows into ticks.
            if (!visitorsShut && state.chatMount && (state.chatPickable || state.chatMount.picking())) {
                var picking = state.chatMount.picking();
                var pickToggle = button('pg-icon-button pg-icon-button-sm ws-side-section-add no-popover', '', 'bi-check2-square', t('chat_pick'));

                pickToggle.setAttribute('aria-pressed', picking ? 'true' : 'false');
                pickToggle.setAttribute('data-ws-side-key', 'visitors-pick');
                pickToggle.addEventListener('click', function () {
                    state.chatMount.pick(!state.chatMount.picking());
                });
                visitorsHead.appendChild(pickToggle);
            }

            visitors.appendChild(visitorsHead);
            // Kept in the list while shut, so the rows go on counting.
            visitorRows.hidden = visitorsShut;
            visitors.appendChild(visitorRows);

            if (state.chatMount) {
                state.chatMount.filter(talksOnly ? state.find.trim() : '');
            }

            scroll.appendChild(visitors);
        }

        // ── "New channel" at the list's foot: a pill across its width, the
        // same way as the head's "+" ──

        if (!talksOnly) {
            var footNew = null;

            if (typeof hooks.newChannel === 'function') {
                footNew = button('pg-button pg-button-quiet pg-button-sm ws-side-new no-popover', t('new_channel'), 'bi-plus-lg');
                footNew.addEventListener('click', function () {
                    if (menu()) {
                        menu().dismiss();
                    }

                    hooks.newChannel();
                });
            } else {
                footNew = link('pg-button pg-button-quiet pg-button-sm ws-side-new no-popover', workspaceUrl('view=home&new=channel'));
                footNew.setAttribute('data-pg-menu-skip', '');
                footNew.appendChild(icon('bi-plus-lg'));
                footNew.appendChild(document.createTextNode(t('new_channel')));
            }

            footNew.setAttribute('data-ws-side-key', 'new-foot');

            var footRow = el('div', 'ws-side-new-row pg-round');

            footRow.appendChild(footNew);
            scroll.appendChild(footRow);
        }

        // ── The talks-only list's foot: the Workspace gives more, with the
        // way to its switch for a person who may change it; closed per
        // person (ws_talks_card()) ──

        if (talksOnly && state.data.card) {
            fragment.appendChild(talkCard(state.data.card));
        }

        // ── Tools: a dock at the list's foot that stays, never folded: the
        // screens of a working day four across with their names; "⋯" opens
        // More, the screens visited now and then, as a card over the list ──

        var tools = nav.tools || [];
        var more = nav.more || [];

        if (tools.length || more.length) {
            var dock = el('div', 'ws-side-dock');
            var dockHead = el('div', 'ws-side-dock-head');
            var moreActive = more.some(navActive);

            // The card opens by itself on one of its own screens, once per
            // page; after that it stays as the person left it.
            if (state.moreOpen === null) {
                state.moreOpen = moreActive;
            }

            dock.setAttribute('role', 'group');
            dock.setAttribute('aria-label', titles.tools || '');
            dockHead.appendChild(el('span', 'ws-side-dock-title', titles.tools || ''));
            dock.appendChild(dockHead);

            if (more.length) {
                var moreButton = button('pg-icon-button pg-icon-button-sm ws-side-dock-more', '', 'bi-three-dots', titles.more || t('more'));

                moreButton.setAttribute('aria-expanded', state.moreOpen ? 'true' : 'false');
                moreButton.setAttribute('aria-controls', 'ws-side-more');
                moreButton.setAttribute('data-ws-side-key', 'more');
                moreButton.addEventListener('click', function () {
                    state.moreOpen = !state.moreOpen;
                    draw();

                    var first = state.moreOpen ? root.querySelector('#ws-side-more a') : null;

                    if (first) {
                        first.focus({ preventScroll: true });
                    }
                });
                dockHead.appendChild(moreButton);
            }

            // Next to its button in the page's order, so Tab goes from "⋯"
            // into it; drawn over the list above the dock. It keeps the
            // widened rail open while it is used (data-pg-menu-hold).
            if (more.length && state.moreOpen) {
                var card = el('div', 'ws-side-more-card');

                card.id = 'ws-side-more';
                card.setAttribute('role', 'group');
                card.setAttribute('aria-label', titles.more || t('more'));
                card.setAttribute('data-pg-menu-hold', '');

                more.forEach(function (item) {
                    navLink(card, item, navActive(item));
                });

                // A place chosen closes the card; one opened in place draws
                // the list again at once.
                card.addEventListener('click', function (event) {
                    if (event.target.closest && event.target.closest('a')) {
                        state.moreOpen = false;

                        if (event.defaultPrevented) {
                            draw();
                        }
                    }
                });
                dock.appendChild(card);
            }

            var cells = el('div', 'ws-side-cells');
            var due = data.tasksDue;
            var noticed = data.toolNotices || {};

            tools.forEach(function (item) {
                cells.appendChild(navCell(item, navActive(item), (item.key === 'tasks') ? due : (item.count || 0), noticed[item.key] || 0));
            });

            if (cells.firstChild) {
                dock.appendChild(cells);
            }

            fragment.appendChild(dock);
        }

        clear(root).appendChild(fragment);
        root.removeAttribute('aria-busy');
        state.order = order;

        if (scroller) {
            scroller.scrollTop = keep.top;
        }

        // The first time the list is drawn on the screen it is about, the
        // entry that is open is brought into the menu's view.
        if (!state.shown && root.offsetParent) {
            var open = root.querySelector('.ws-channel-link.active');

            state.shown = true;

            if (open && (typeof open.scrollIntoView === 'function')) {
                open.scrollIntoView({ block: 'nearest' });
            }
        }

        if (chatFocus && root.contains(chatFocus)) {
            chatFocus.focus({ preventScroll: true });
        }

        if (focused) {
            var again = root.querySelector('[data-ws-side-key="' + focused + '"]');

            if (again) {
                again.focus({ preventScroll: true });
            }
        }

        // The menu row's count is the sum of what the list counts.
        paintRowBadge(rowSum(data));

        if (menu()) {
            menu().refreshCurrent();
        }
    }

    // The talks-only list's search field: it filters the drawn rows by the
    // person's name as it is typed, the caret kept across the draw.
    function talkFind() {
        var box = el('label', 'ws-side-find ws-side-talk-find');
        var field = el('input', 'ws-side-talk-input');

        field.type = 'search';
        field.value = state.find;
        field.placeholder = t('talk_find');
        field.setAttribute('aria-label', t('talk_find'));
        field.setAttribute('data-ws-side-key', 'talk-find');
        field.addEventListener('input', function () {
            var caret = field.selectionStart;

            state.find = field.value;
            draw();

            var again = root.querySelector('.ws-side-talk-input');

            if (again) {
                again.focus({ preventScroll: true });
                again.setSelectionRange(caret, caret);
            }
        });
        box.appendChild(icon('bi-search'));
        box.appendChild(field);

        return box;
    }

    // The card at the talks-only list's foot. Close marks its key as a
    // closed hint (the panel's tour_seen) and takes it away at once.
    function talkCard(card) {
        var box = el('div', 'ws-side-talk-card');
        var head = el('div', 'ws-side-talk-card-head');
        var close = button('pg-icon-button pg-icon-button-sm ws-side-talk-card-close', '', 'bi-x-lg', t('talk_card_close'));

        box.setAttribute('role', 'note');
        box.setAttribute('data-pg-menu-hold', '');
        head.appendChild(el('span', 'ws-side-talk-card-title', t('talk_card_title')));
        close.setAttribute('data-ws-side-key', 'talk-card-close');
        close.addEventListener('click', function () {
            state.data.card = null;
            draw();

            if (API_URL) {
                request('tour_seen', { key: card.key }).catch(function () {});
            }
        });
        head.appendChild(close);
        box.appendChild(head);
        box.appendChild(el('p', 'ws-side-talk-card-text', t('talk_card_text')));

        if (card.url) {
            var on = link('pg-button pg-button-primary pg-button-sm ws-side-talk-card-on no-popover', card.url);

            on.setAttribute('data-pg-menu-skip', '');
            on.setAttribute('data-ws-side-key', 'talk-card-on');
            on.appendChild(el('span', 'pg-btn-label', t('talk_card_on')));
            box.appendChild(on);
        }

        return box;
    }

    // The list could not be read: what happened, and the way to ask again.
    function drawError(message) {
        var box = el('div', 'ws-side-error');

        box.setAttribute('role', 'alert');
        box.appendChild(el('div', '', message || root.getAttribute('data-ws-side-error') || ''));

        var again = button('pg-button pg-button-quiet pg-button-sm', root.getAttribute('data-ws-side-retry') || '', 'bi-arrow-clockwise');

        again.addEventListener('click', function () {
            load();
        });
        box.appendChild(again);
        clear(root).appendChild(box);
    }

    function drawLoading() {
        var box = el('div', 'ws-skeleton ws-side-loading');

        box.setAttribute('role', 'status');
        box.setAttribute('aria-busy', 'true');
        box.appendChild(el('span', 'visually-hidden', root.getAttribute('data-ws-side-loading') || ''));

        for (var i = 0; i < 6; i++) {
            var row = el('div', 'ws-skeleton-row');

            row.setAttribute('aria-hidden', 'true');
            row.appendChild(el('span', 'ws-skeleton-dot'));
            row.appendChild(el('span', 'ws-skeleton-bar'));
            box.appendChild(row);
        }

        clear(root).appendChild(box);
    }

    // Asked for once per page, the first time the panel opens (ws_side,
    // includes/workspace/actions.php); a failed try can be made again.
    function load() {
        if (state.loading || state.data || !API_URL) {
            return;
        }

        state.loading = true;
        drawLoading();

        request('ws_side').then(function (json) {
            state.loading = false;

            if (!json || (json.status !== 'success') || !json.data || !json.data.v) {
                drawError((json && json.message) ? String(json.message) : '');
                return;
            }

            state.data = json.data;
            draw();

            // A key pressed while the list was being asked for.
            if (state.pendingStep) {
                var pending = state.pendingStep;

                state.pendingStep = null;
                stepTo(pending.step, pending.unread);
            }
        }).catch(function () {
            state.loading = false;
            state.pendingStep = null;
            drawError('');
        });
    }

    // One action of the panel's api.php (includes/workspace/actions.php),
    // sent again once when the page's token had gone stale
    // (window.pgPanelToken, backend.src.js).
    function request(action, data) {
        return window.pgPanelToken ? window.pgPanelToken.ask(function () {
            return requestOnce(action, data);
        }) : requestOnce(action, data);
    }

    function requestOnce(action, data) {
        return fetch(API_URL, {
            method: 'POST',
            credentials: 'same-origin',
            cache: 'no-store',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(Object.assign({}, data, { action: action, token: (typeof window.software_token !== 'undefined') ? window.software_token : '' }))
        }).then(function (response) {
            return response.json();
        });
    }

    // The list asked for again, the rows drawn so far staying until the
    // answer comes: through the channel screen where it keeps the list,
    // else with ws_side.
    function refresh() {
        var hooks = state.hooks || {};

        if (typeof hooks.reload === 'function') {
            hooks.reload();
            return;
        }

        if (!API_URL) {
            return;
        }

        request('ws_side').then(function (json) {
            if (json && (json.status === 'success') && json.data && json.data.v) {
                state.data = json.data;
                draw();
            }
        }).catch(function () {});
    }

    // "Mark all as read" (ws_read_all): asked once, then every channel,
    // discussion, direct message and assistant talk the person is in is read
    // and the list asked again.
    function markAllRead(count) {
        if (state.reading || !API_URL) {
            return;
        }

        var ask = (typeof window.pgConfirm === 'function')
            ? window.pgConfirm({ title: t('side_read_all'), message: t('side_read_ask', count), confirmText: t('side_read_yes'), variant: 'primary' })
            : Promise.resolve(window.confirm(t('side_read_ask', count)));

        ask.then(function (agreed) {
            // The dialog took the pointer off the widened rail or the phone's
            // drawer, which closed: the list comes back to show the answer.
            if (panel && menu() && !root.offsetParent) {
                menu().openPanel(panel.id, {});
            }

            if (!agreed) {
                return;
            }

            state.reading = true;
            draw();

            request('ws_read_all').then(function (json) {
                state.reading = false;

                if (!json || (json.status !== 'success')) {
                    draw();

                    if (typeof window.pgToast === 'function') {
                        window.pgToast({ message: (json && json.message) ? String(json.message) : t('error_generic'), variant: 'danger' });
                    }

                    return;
                }

                refresh();

                // The button is gone with what it read: the focus waits on
                // the filter.
                var unread = root.querySelector('[data-ws-side-key="filter:unread"]');

                if (unread) {
                    unread.focus({ preventScroll: true });
                }
            }).catch(function () {
                state.reading = false;
                draw();
            });
        });
    }

    // The keys: Alt+Up and Alt+Down the row before and after the open one,
    // with Shift the next holding something new. On the channel screen in
    // place, elsewhere by the row's address.
    function stepTo(step, unreadOnly) {
        var key = sideStep(state.order, sideStepFrom(state.order, here()), step, unreadOnly);
        var hooks = state.hooks || {};
        var row = null;

        state.order.some(function (item) {
            if (item.key === key) {
                row = item;
            }

            return !!row;
        });

        if (!row) {
            return;
        }

        if (row.thread && (typeof hooks.openThread === 'function')) {
            hooks.openThread({ id: row.thread, channel_id: row.channel });
        } else if (!row.thread && (typeof hooks.openChannel === 'function')) {
            hooks.openChannel(row.channel);
        } else {
            go(row.href);
        }
    }

    // Whether the keys are left to the page: a dialog, a drawer or the Flows
    // editor is open, the field already uses Alt and an arrow (a select, a
    // date or time field), or a writing box holds a selection.
    function keysBusy(target) {
        if ((window.pgUI && (window.pgUI.anyOpen('dialog') || window.pgUI.anyOpen('drawer'))) || document.querySelector('.wsf-app:not(.d-none)')) {
            return true;
        }

        if (!target || (target.nodeType !== 1)) {
            return false;
        }

        var tag = target.tagName;

        if ((tag === 'SELECT') || target.closest('[data-pg-date], [data-pg-datetime], [data-pg-time], .flatpickr-calendar')) {
            return true;
        }

        if ((tag === 'INPUT') && /^(date|datetime-local|time|month|week|number|range)$/i.test(target.type || '')) {
            return true;
        }

        if ((tag === 'TEXTAREA') || (tag === 'INPUT')) {
            try {
                return target.selectionStart !== target.selectionEnd;
            } catch (error) {
                return false;
            }
        }

        if (target.isContentEditable) {
            var selection = window.getSelection ? window.getSelection() : null;

            return !!(selection && !selection.isCollapsed);
        }

        return false;
    }

    function inlineData() {
        var node = document.getElementById('ws-side-data');

        if (!node) {
            return null;
        }

        try {
            var parsed = JSON.parse(node.textContent || '{}');

            return (parsed && parsed.v) ? parsed : null;
        } catch (error) {
            return null;
        }
    }

    // More's card closes with Esc, the focus going back to "⋯", and with a
    // click outside it. Esc is taken on the window's capture phase and
    // stopped there, before the menu's own (which would close the widened
    // rail or step the phone drawer back), as the bell's row menu does; only
    // while the focus is in the list or nowhere, so a dialog of the page
    // keeps its own Esc.
    window.addEventListener('keydown', function (event) {
        if (!state.moreOpen || (event.key !== 'Escape') || event.defaultPrevented) {
            return;
        }

        var active = document.activeElement;

        if (active && (active !== document.body) && !root.contains(active)) {
            return;
        }

        event.preventDefault();
        event.stopPropagation();
        state.moreOpen = false;
        draw();

        var toggle = root.querySelector('.ws-side-dock-more');

        if (toggle) {
            toggle.focus({ preventScroll: true });
        }
    }, true);

    document.addEventListener('click', function (event) {
        if (!state.moreOpen) {
            return;
        }

        // The path, as the toggle that was clicked has been drawn again.
        var path = (typeof event.composedPath === 'function') ? event.composedPath() : [event.target];
        var inside = path.some(function (node) {
            return !!(node && (node.nodeType === 1) && ((node.id === 'ws-side-more') || node.classList.contains('ws-side-dock-more') || node.hasAttribute('data-pg-menu-hold')));
        });

        if (!inside) {
            state.moreOpen = false;
            draw();
        }
    });

    window.addEventListener('keydown', function (event) {
        if (event.defaultPrevented || !event.altKey || event.ctrlKey || event.metaKey
            || ((event.key !== 'ArrowUp') && (event.key !== 'ArrowDown')) || keysBusy(event.target)) {
            return;
        }

        event.preventDefault();

        var step = (event.key === 'ArrowUp') ? -1 : 1;

        if (!state.data) {
            // Asked for the first time; the step waits for it.
            state.pendingStep = { step: step, unread: event.shiftKey };
            load();
            return;
        }

        stepTo(step, event.shiftKey);
    });

    // A draft kept or dropped in another tab marks or clears its row here.
    window.addEventListener('storage', function (event) {
        if (state.data && ((event.key === null) || (String(event.key).indexOf(DRAFT_PREFIX) === 0))) {
            draw();
        }
    });

    var inline = inlineData();

    if (inline) {
        state.data = inline;
        draw();
    }

    if (panel) {
        panel.addEventListener('pg:menu-panel-open', function () {
            load();
        });

        if (panel.classList.contains('is-open')) {
            load();
        }
    }

    window.PGWsSide = {
        // The data printed with the page, for the screen's own start
        // (ws_bootstrap asked without what this already holds).
        inline: function () {
            return inline;
        },

        // What the screen answers itself (see the head of this file);
        // drawn again with it.
        attach: function (hooks) {
            state.hooks = hooks || null;
            draw();
        },

        attached: function () {
            return !!(state.hooks && state.data);
        },

        redraw: function () {
            draw();
        },

        // The sum of the notifications the list counts, as the bell's answer
        // to a read or a delete gives it (pg_notification_notice_count()):
        // the menu row follows at once, and a list already drawn is asked
        // again so its rows lose what was read. Anything but a number (the
        // Workspace off) changes nothing. With a cell's key first, the count
        // a screen's answer gives for its own cell (cell_notices) once it
        // read what the cell counted, then the menu's (menu_notices): that
        // cell and the sum follow.
        // A number first, the menu row's whole count may follow
        // (menu_notices), painted while the list is not loaded.
        notices: function (count, cellCount, menuCount) {
            if (typeof count === 'string') {
                setCellNotices(count, cellCount, menuCount);

                return;
            }

            setNotices(count, cellCount);
        },

        // The count of tasks due today or before, read again by a screen
        // that changes tasks without the channel screen's sync (My Tasks);
        // drawn again only when it changed.
        due: function (count) {
            if (!state.data || (typeof count !== 'number') || (state.data.tasks_due === count)) {
                return;
            }

            state.data.tasks_due = count;
            draw();
        },

        // The list on the screen: the menu's drawer on a phone, the rail
        // widened over the page where the menu is narrow or hidden.
        reveal: function (options) {
            if (panel && menu()) {
                menu().openPanel(panel.id, options || {});
            }
        },

        // Sections opened again before something points at them (the tour).
        openSections: function (keys) {
            (keys || []).forEach(function (key) {
                writeKept('ws-side-closed', key, false);
            });
            draw();
        },

        // Whether the list holds a place of the workspace (ws_nav_groups()),
        // drawn or waiting behind More.
        has: function (key) {
            return navGroupOf(key) !== '';
        },

        // Opens what keeps a place out of sight: More's card for one of its
        // screens (the tools dock is never folded); then draws the list
        // again (the tour).
        openFor: function (key) {
            var group = navGroupOf(key);

            if (group === 'more') {
                state.moreOpen = true;
            }

            if (group !== '') {
                draw();
            }
        },

        root: function () {
            return root;
        }
    };
})();
