/**
 * Pinegrap - Enterprise Website Platform
 *
 * A record dragged into a talk's writing box. A row of the Workspace's own
 * things (a message, a task's list row and Board card, a plan item), of a
 * panel list (a product, an order, a contact, a page, a submitted form) or
 * a File Manager file or page carries its tag in
 * data-pg-ref; dragged, it sets a drag type of its own
 * (application/x-pg-ref) beside whatever the row's own drag sets, so a drop
 * anywhere else does nothing new. While such a drag is over the page, each
 * writing box that takes it (a channel's or a discussion's box, the field
 * of the panel's Assistant column) shows
 * the drop state with "Drop to talk about it"; dropped there, the record's
 * tag goes in at the caret: the chip the # list puts there in a formatted
 * box, the tag's text in a talk's plain field. The line then carries the
 * tag as any tagged line does.
 *
 * A row that is one of several picked carries the tags of them all, in the
 * order of the list: the list says what is picked through pgRefPicked(row)
 * on an element around its rows, which answers {refs: [{token, label,
 * icon}], count: how many are picked}, or null for a row not among them. At
 * most LIMIT go in; one notice says how many stayed behind.
 *
 *   PGWsRefDrag.mark(node, kind, id, label, icon)
 *     Gives a row its tag; draggable only with a mouse (no drag on a touch
 *     screen; the # list and the row menu's "Ask the assistant" are the
 *     other roads). A row that drags already keeps its own drag. A row the
 *     server drew with data-pg-ref (pg_list_table_row_html()) is made
 *     draggable when the mouse first comes over it.
 *     The link that opens the row's record carries the tag too.
 *   PGWsRefDrag.intoTalk(field, ref)
 *     Puts a tag ({token, label, icon}), or those of gather(), into a
 *     talk's field: "Ask the
 *     assistant" of a row's menu (workspace.js, or [data-pg-ref-ask] in a
 *     panel list's row menu), in the Assistant column
 *     (pgAssistantPanel.ask(), pg_assistant_panel.js).
 *   PGWsRefDrag.gather(refs, count, first)
 *     One ref of several picked records, as a drag carries them: the record
 *     named first (else the first of the list) with refs, the tags that go
 *     in, and left, how many of the count picked do not. Null without one.
 *   PGWsRefDrag.pure
 *     The pure parts, tested in tests/workspace_ref_drag_test.php.
 *
 * Served minified inside assets/js/backend.min.js (pg_js_bundles()), on
 * every panel screen, the Workspace's included; after editing run
 * `php tools/build_js.php`.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    // The drag type of a dragged record: its JSON {token, label, icon}, the
    // row pressed. Of several picked it holds {refs, left} besides; a page
    // that reads one record finds the pressed one as before.
    var TYPE = 'application/x-pg-ref';

    // A record tag of one kind and id, as the # list writes it.
    var TOKEN = /^<#([a-z][a-z_]{0,29}):([1-9][0-9]{0,9})>$/;

    // How many records go into a box at a time.
    var LIMIT = 10;

    // ── Pure parts ─────────────────────────────────────────────────────

    // The tag of a record, or '' when the kind or the id is not one.
    function token(kind, id) {
        kind = String(kind || '');
        id = String(id === undefined || id === null ? '' : id);

        if (!/^[1-9][0-9]{0,9}$/.test(id)) {
            return '';
        }

        var made = '<#' + kind + ':' + id + '>';

        return TOKEN.test(made) ? made : '';
    }

    // One record as a drag names it, or null: a record tag and nothing
    // else, its shown words (the tag itself without any) and an icon class.
    function readOne(got) {
        if (!got || (typeof got.token !== 'string') || !TOKEN.test(got.token)) {
            return null;
        }

        var label = (typeof got.label === 'string') ? got.label.replace(/\s+/g, ' ').trim() : '';
        var iconName = (typeof got.icon === 'string') && /^bi-[a-z0-9-]{1,60}$/.test(got.icon) ? got.icon : '';

        return { token: got.token, label: label || got.token, icon: iconName };
    }

    // What a drop reads back from the drag, or null: the record, and of
    // several picked the ones that go in (each once, LIMIT at most) with the
    // number that stayed behind.
    function parse(text) {
        var got = null;

        try {
            got = JSON.parse(String(text || ''));
        } catch (error) {
            return null;
        }

        var one = readOne(got);

        if (!one || !Array.isArray(got.refs)) {
            return one;
        }

        var seen = {};

        one.refs = got.refs.map(readOne).filter(function (each) {
            if (!each || seen[each.token]) {
                return false;
            }

            seen[each.token] = true;
            return true;
        }).slice(0, LIMIT);
        one.left = Math.max(0, Math.floor(Number(got.left)) || 0);

        return one;
    }

    function gather(refs, count, first) {
        var kept = refs.slice(0, LIMIT);
        var top = first || kept[0];

        if (!kept.length) {
            return null;
        }

        return { token: top.token, label: top.label, icon: top.icon, refs: kept, left: Math.max(0, count - kept.length) };
    }

    // The records of a ref that are not in a box yet, has(token) telling.
    function missing(ref, has) {
        return (ref.refs || [ref]).filter(function (one) {
            return TOKEN.test(one.token || '') && !has(one.token);
        });
    }

    // A plain box's text with the tag in place of the selection: a space
    // between it and the words before it, a space after it unless one
    // follows; the caret after that space.
    function textInsert(value, start, end, tag) {
        value = String(value || '');
        start = Math.max(0, Math.min(value.length, start | 0));
        end = Math.max(start, Math.min(value.length, end | 0));

        var before = value.slice(0, start);
        var after = value.slice(end);
        var lead = (before !== '' && !/\s$/.test(before)) ? ' ' : '';
        var put = lead + tag + (/^\s/.test(after) ? '' : ' ');

        return { value: before + put + after, caret: before.length + put.length };
    }

    // The drop effect a writing box asks for: one the drag allows (a Board
    // card's own drag allows only a move).
    function dropEffect(allowed) {
        allowed = String(allowed || 'uninitialized');

        if (allowed === 'none') {
            return 'none';
        }

        if ((allowed === 'all') || (allowed === 'uninitialized') || (allowed.toLowerCase().indexOf('copy') !== -1)) {
            return 'copy';
        }

        if (allowed.toLowerCase().indexOf('move') !== -1) {
            return 'move';
        }

        return 'link';
    }

    // Whether a press on a tagged row starts the record's drag: with a
    // mouse, while a box on the page takes a record, and not on words the
    // press selects (a message's text, a field's). A draggable row's words cannot be
    // selected, so the row drags only where a drop can land.
    function rowDrags(mouse, boxesShown, onWords) {
        return !!mouse && (boxesShown > 0) && !onWords;
    }

    var pure = { token: token, parse: parse, textInsert: textInsert, dropEffect: dropEffect, rowDrags: rowDrags };

    // Under Node (the tests) only the pure parts.
    if (typeof document === 'undefined') {
        window.PGWsRefDrag = { pure: pure };
        return;
    }

    // The words: the Workspace's (ws-config), else the Assistant column's
    // (data-pg-ref-words). Read when first needed: the panel's script runs
    // in the head, before either is drawn.
    var S = null;

    function t(key) {
        if (!S || !Object.prototype.hasOwnProperty.call(S, key)) {
            var configNode = document.getElementById('ws-config');
            var column = document.getElementById('assistant_panel');

            try {
                S = (JSON.parse((configNode && configNode.textContent) || '{}') || {}).strings || {};

                if (!Object.prototype.hasOwnProperty.call(S, key) && column) {
                    S = JSON.parse(column.getAttribute('data-pg-ref-words') || '{}') || {};
                }
            } catch (error) {
                S = {};
            }
        }

        return Object.prototype.hasOwnProperty.call(S, key) ? String(S[key]) : '';
    }

    // A mouse: a touch screen gets no drag.
    function canDrag() {
        return !!(window.matchMedia && window.matchMedia('(hover: hover) and (pointer: fine)').matches);
    }

    function carries(event) {
        var types = (event.dataTransfer && event.dataTransfer.types) || [];

        return Array.prototype.indexOf.call(types, TYPE) !== -1;
    }

    // ── Rows ───────────────────────────────────────────────────────────

    // The record a row names, or null for a row with no tag.
    function refOf(row) {
        var tag = row.getAttribute('data-pg-ref');

        return !tag ? null : {
            token: tag,
            label: row.getAttribute('data-pg-ref-label') || '',
            icon: row.getAttribute('data-pg-ref-icon') || ''
        };
    }

    // What a dragged row carries: every picked record when it is one of
    // those, else its own; null with neither.
    function carried(row) {
        var own = refOf(row);

        for (var node = row; node; node = node.parentElement) {
            if (typeof node.pgRefPicked === 'function') {
                var picked = node.pgRefPicked(row);

                return picked ? gather(picked.refs, picked.count, own) : own;
            }
        }

        return own;
    }

    function mark(node, kind, id, label, iconName) {
        var tag = token(kind, id);

        if (!node || !tag) {
            return node;
        }

        node.setAttribute('data-pg-ref', tag);
        node.setAttribute('data-pg-ref-label', String(label || ''));

        if (iconName) {
            node.setAttribute('data-pg-ref-icon', String(iconName));
        }

        if (canDrag() && !node.draggable) {
            node.draggable = true;
            node.classList.add('ws-ref-drag');
        }

        return node;
    }

    // A row the server drew with its tag becomes draggable once a mouse is
    // over it: the list's rows come with the page and with each further
    // page the list reads.
    document.addEventListener('mouseover', function (event) {
        var row = (event.target && event.target.closest) ? event.target.closest('[data-pg-ref]:not([draggable])') : null;

        // Only where a box could take it: elsewhere a draggable row would
        // only stop its words being selected.
        if (row && canDrag() && document.querySelector('#assistant_panel, .ws-composer')) {
            row.draggable = true;
            row.classList.add('ws-ref-drag');
        }
    });

    // The words of a row a press selects rather than drags: a message's
    // text. Its face, name and time still drag the message.
    var WORDS = '.ws-msg-body';

    // A field in a row (a list's quick edit), whose text a press selects.
    var FIELDS = 'input, textarea, select, [contenteditable="true"]';

    // Each press decides whether the row it lands on drags: the Assistant
    // column may have closed, or the channel's Board tab shows no box,
    // since the row was made draggable. A Board card keeps its own drag
    // (it carries no ws-ref-drag).
    document.addEventListener('mousedown', function (event) {
        var row = (event.target && event.target.closest) ? event.target.closest('.ws-ref-drag[data-pg-ref]') : null;

        if (!row) {
            return;
        }

        var words = event.target.closest(WORDS + ', ' + FIELDS);

        row.draggable = rowDrags(canDrag(), boxes().length, !!(words && row.contains(words)));

        // A picture in the row (a product's, a person's face) would drag as
        // a file of its own: the row, or the link around it, drags instead.
        var picture = row.draggable ? event.target.closest('img') : null;

        if (picture && row.contains(picture)) {
            picture.draggable = false;
        }
    }, true);

    // "Ask the assistant" of a panel list's row menu: the column opens with
    // the row's tag in its field.
    document.addEventListener('click', function (event) {
        var item = (event.target && event.target.closest) ? event.target.closest('[data-pg-ref-ask]') : null;
        var row = item ? item.closest('[data-pg-ref]') : null;

        if (!row || !window.pgAssistantPanel || !window.pgAssistantPanel.ask) {
            return;
        }

        event.preventDefault();

        var ref = readOne(refOf(row));

        if (ref) {
            window.pgAssistantPanel.ask(ref, row.querySelector('[data-bs-toggle="menu"]'));
        }
    });

    // Whether a link dragged inside a row stands for the row's record: the
    // link that opens it (its name) or any other to the same address. The
    // browser drags a link on its own, and a drop gave the address of the
    // record's screen. A link elsewhere and one among a message's words do
    // not stand for it.
    function standsForRow(node, row) {
        var link = node.closest(FIELDS + ', img, ' + WORDS) ? null : node.closest('a');
        var opens = link ? row.querySelector('a[data-pg-open]') : null;

        return !!opens && (opens.href === link.href);
    }

    document.addEventListener('dragstart', function (event) {
        // A row with no tag (a folder) may be one of several picked.
        var row = (event.target && event.target.closest)
            ? (event.target.closest('[data-pg-ref]') || event.target.closest('[draggable="true"]')) : null;

        if (!row || !event.dataTransfer || !canDrag()) {
            return;
        }

        // Something inside the row that drags itself, and is not the record.
        if ((event.target !== row) && !standsForRow(event.target, row)) {
            return;
        }

        var ref = carried(row);

        if (!ref) {
            return;
        }

        event.dataTransfer.setData(TYPE, JSON.stringify(ref));

        // A link's own drag keeps every effect, for a tab or a bookmark.
        if ((event.target === row) && (event.dataTransfer.effectAllowed === 'uninitialized')) {
            event.dataTransfer.effectAllowed = 'copy';
        }
    });

    // ── Writing boxes ──────────────────────────────────────────────────

    // The plain field of a talk: the panel's Assistant column's
    // (pg_assistant_panel.js, shut while hidden).
    var TALK_FIELDS = '#assistant_panel #pg_assistant_field';

    // The boxes that take a dragged record: a channel's or a discussion's
    // (a formatted box), a talk's field.
    function boxes() {
        var found = [];

        Array.prototype.forEach.call(document.querySelectorAll('.ws-composer'), function (box) {
            var rich = box.querySelector('.ws-rich');

            if (rich && rich.wsEditor && (rich.getAttribute('contenteditable') === 'true') && box.getClientRects().length) {
                found.push(box);
            }
        });

        Array.prototype.forEach.call(document.querySelectorAll(TALK_FIELDS), function (talk) {
            var talkBox = talk.closest('form');

            if (talkBox && !talk.disabled && talkBox.getClientRects().length) {
                found.push(talkBox);
            }
        });

        return found;
    }

    function boxOf(node) {
        var list = boxes();

        for (var i = 0; i < list.length; i++) {
            if (list[i].contains(node)) {
                return list[i];
            }
        }

        return null;
    }

    var shown = [];

    function show() {
        if (shown.length) {
            return;
        }

        boxes().forEach(function (box) {
            var overlay = document.createElement('div');
            var inner = document.createElement('div');
            var mark = document.createElement('i');
            var words = document.createElement('b');

            overlay.className = 'ws-drop-overlay ws-ref-drop';
            inner.className = 'ws-drop-inner';
            mark.className = 'bi bi-hash';
            mark.setAttribute('aria-hidden', 'true');
            words.textContent = t('as_drop');
            inner.appendChild(mark);
            inner.appendChild(words);
            overlay.appendChild(inner);
            box.classList.add('ws-ref-drop-box');
            box.appendChild(overlay);
            shown.push(box);
        });
    }

    function hide() {
        shown.forEach(function (box) {
            box.classList.remove('ws-ref-drop-box');
            Array.prototype.forEach.call(box.querySelectorAll(':scope > .ws-ref-drop'), function (overlay) {
                overlay.remove();
            });
        });
        shown = [];
    }

    function lit(box) {
        shown.forEach(function (one) {
            var overlay = one.querySelector(':scope > .ws-ref-drop');

            if (overlay) {
                overlay.classList.toggle('is-over', one === box);
            }
        });
    }

    document.addEventListener('dragenter', function (event) {
        if (carries(event)) {
            show();
        }
    });

    document.addEventListener('dragover', function (event) {
        if (!carries(event)) {
            return;
        }

        show();

        var box = boxOf(event.target);

        lit(box);

        if (box) {
            event.preventDefault();
            event.dataTransfer.dropEffect = dropEffect(event.dataTransfer.effectAllowed);
        }
    }, true);

    // Out of the window: the state goes until the drag comes back.
    document.addEventListener('dragleave', function (event) {
        if (carries(event) && !event.relatedTarget) {
            hide();
        }
    });

    document.addEventListener('dragend', hide);

    // The caret where the record was let go in a formatted box.
    function caretAt(node, x, y) {
        var range = null;

        if (document.caretRangeFromPoint) {
            range = document.caretRangeFromPoint(x, y);
        } else if (document.caretPositionFromPoint) {
            var spot = document.caretPositionFromPoint(x, y);

            if (spot) {
                range = document.createRange();
                range.setStart(spot.offsetNode, spot.offset);
                range.collapse(true);
            }
        }

        if (range && node.contains(range.startContainer)) {
            // On a chip the caret goes after it: what lies inside a chip is
            // not sent with the line.
            var at = range.startContainer;
            var chip = ((at.nodeType === 1) ? at : at.parentElement).closest('[data-token], [contenteditable="false"]');

            if (chip && (chip !== node) && node.contains(chip)) {
                range.setStartAfter(chip);
                range.collapse(true);
            }

            var selection = window.getSelection();

            selection.removeAllRanges();
            selection.addRange(range);
            return true;
        }

        return false;
    }

    // One notice for the picked records that did not go in.
    function sayLeft(ref) {
        if (ref.left && window.pgToast && t('as_left')) {
            window.pgToast({ message: t('as_left').replace('{var:1}', String(ref.left)).replace('{var:2}', String(LIMIT)), variant: 'warning' });
        }
    }

    function intoRich(editor, ref, x, y) {
        var there = Array.prototype.map.call(editor.node.querySelectorAll('[data-token]') || [], function (chip) {
            return chip.getAttribute('data-token');
        });
        var records = missing(ref, function (tag) { return there.indexOf(tag) !== -1; });

        editor.node.focus();
        sayLeft(ref);

        if (!records.length) {
            return;
        }

        if (!caretAt(editor.node, x, y)) {
            editor.restore();
        }

        // What was typed just before is a step of its own: an undo takes
        // back the chip alone.
        if (editor.history && editor.history.pending) {
            editor.record();
        }

        // The # list's words: "#" before a record's label; a message's chip
        // says "Message #12" itself. Put in one after another without a
        // pause, they are one step of undo.
        records.forEach(function (one) {
            var plain = (one.label.charAt(0) === '#') || (one.token.indexOf('<#message:') === 0);

            editor.replaceTyped(0, { token: one.token, shown: plain ? one.label : '#' + one.label, icon: one.icon });
        });
    }

    // Types text at the caret of the field with the focus.
    function typed(text) {
        try {
            return document.execCommand('insertText', false, text);
        } catch (error) {
            return false;
        }
    }

    function intoTalk(field, ref) {
        if (!field || !ref || !TOKEN.test(ref.token || '')) {
            return;
        }

        var records = missing(ref, function (tag) { return field.value.indexOf(tag) !== -1; });

        if (!records.length) {
            field.focus();
            sayLeft(ref);
            return;
        }

        // The press on the row took the focus from the field, which keeps its
        // caret all the same. Words left selected in it stay: the tag goes
        // in after them.
        var at = field.selectionEnd;
        var got = textInsert(field.value, at, at, records.map(function (one) { return one.token; }).join(' '));

        if (field.maxLength > 0 && got.value.length > field.maxLength) {
            field.focus();

            if (window.pgToast && t('as_full')) {
                window.pgToast({ message: t('as_full'), variant: 'warning' });
            }

            return;
        }

        field.focus();
        field.setSelectionRange(at, at);

        // Typed in, so that the browser's undo takes it back; a value
        // written over clears the field's undo steps.
        if (!typed(got.value.slice(at, got.caret))) {
            field.value = got.value;
            field.dispatchEvent(new Event('input', { bubbles: true }));
        }

        field.setSelectionRange(got.caret, got.caret);
        sayLeft(ref);
    }

    document.addEventListener('drop', function (event) {
        if (!carries(event)) {
            return;
        }

        var box = boxOf(event.target);
        var ref = parse(event.dataTransfer.getData(TYPE));

        hide();

        if (!box) {
            return;
        }

        event.preventDefault();
        event.stopPropagation();

        if (!ref) {
            return;
        }

        var rich = box.querySelector('.ws-rich');

        if (rich && rich.wsEditor) {
            intoRich(rich.wsEditor, ref, event.clientX, event.clientY);
        } else {
            intoTalk(box.querySelector(TALK_FIELDS), ref);
        }
    }, true);

    window.PGWsRefDrag = { mark: mark, intoTalk: intoTalk, gather: gather, pure: pure };
})();
