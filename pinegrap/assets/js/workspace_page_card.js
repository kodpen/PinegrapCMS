/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the card of a live page an agent made (file.page of a
 * message, includes/workspace/page_card.php): its name, the agent that made
 * it or the application connected by sign-in a person made it with, Open
 * (the guarded frame in the card), Full screen, View source, Download, the
 * versions, and "Edited by @handle" or "Edited through" the application
 * with Undo after an edit.
 *
 * The page runs only once a person opens it: the frame (live_page.php,
 * sandboxed by file.page.sandbox) is made on Open and removed on Close and
 * when the channel is left (stopAll()). The panel gives the frame its size
 * and takes nothing from it but its height and the data bridge's requests,
 * and only from the frame's own window (includes/fn/guarded_frame.php); a
 * request is answered by the site for this card's canvas (ws_page_call,
 * includes/workspace/page_bridge.php). Before a page's first write in the
 * reader's name the card asks them (ws_page_consent,
 * includes/workspace/canvas_consents.php). The line naming the agent sits
 * outside the frame, so nothing in the page can cover it, in full screen
 * too.
 *
 * assets/js/workspace.js calls card() from filePreview() with its own
 * helpers, and joined() for a canvas with a drawing and a page
 * (file.joined, includes/workspace/canvas_card.php).
 *
 * Served minified inside assets/js/workspace.min.js (pg_js_bundles(),
 * includes/fn/output.php); after editing run `php tools/build_js.php`.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    // A button of the look's recipes (.pg-button): its gap spaces the icon,
    // so the icon carries no margin.
    function lookButton(h, className, label, iconName, title) {
        var node = h.button(className, label, '', title);

        if (iconName) {
            node.insertBefore(h.icon(iconName, ''), node.firstChild);
        }

        return node;
    }

    // The line naming the page's maker: an agent, or the application
    // connected by sign-in the person's page was made with.
    function makerLine(page, h) {
        return (!page.by && page.app) ? h.t('page_by_app', page.app) : h.t('page_by', page.by || '?');
    }

    // Who wrote a version: an agent, or a person and the application it came
    // through (none on a version kept before the application was named).
    function versionMaker(agent, person, app) {
        return agent ? '@' + agent : [person, app].filter(Boolean).join(' · ');
    }

    // The frame's height in the card: what the page reports, within these,
    // and never more than MAX_SHARE of the window's height. On a phone the
    // whole frame then fits in the conversation, so the page's own sticky
    // bar stays on the screen and there is room beside the frame to scroll
    // the channel; a taller page scrolls inside the frame.
    var MIN_HEIGHT = 120;
    var MAX_HEIGHT = 640;
    var MAX_SHARE = 0.6;

    // The frame's height in the card for a reported page height and the
    // window's height (0 when unknown: the plain 120-640 bounds). Pure.
    function cardHeight(reported, windowHeight) {
        var top = MAX_HEIGHT;

        if ((typeof windowHeight === 'number') && isFinite(windowHeight) && (windowHeight > 0)) {
            top = Math.min(MAX_HEIGHT, Math.round(windowHeight * MAX_SHARE));
        }

        var height = ((typeof reported === 'number') && isFinite(reported)) ? Math.round(reported) : MIN_HEIGHT;

        return Math.max(MIN_HEIGHT, Math.min(top, height));
    }

    // The open frames: { frame, box } by message id. A message drawn again
    // (an edit, a reaction) opens its page again with the newest version.
    var open = {};

    function frameOf(source) {
        var found = null;

        Object.keys(open).forEach(function (id) {
            if (open[id].frame.contentWindow === source) {
                found = open[id];
            }
        });

        return found;
    }

    function isFull(entry) {
        return !!entry.full;
    }

    // The panel tells the shell its size; nothing else goes in.
    function sendSize(entry) {
        var win = entry.frame.contentWindow;

        if (win) {
            win.postMessage({ pg: 'guarded-frame', width: entry.frame.clientWidth, height: entry.frame.clientHeight }, '*');
        }
    }

    // The data bridge (includes/workspace/page_bridge.php): the shell passes
    // a page's request; the site is asked for the canvas of the card that
    // made this frame, whatever the request says, and the answer goes back
    // to the same shell. A shell that stopped its page is closed here.
    function bridge(entry, data) {
        if (data.stopped) {
            close(entry.message.id);

            if (entry.onStop) {
                entry.onStop();
            }

            return;
        }

        var id = data.id;
        var answer = function (reply) {
            // The frame may have been closed or opened again meanwhile.
            if ((open[entry.message.id] === entry) && entry.frame.contentWindow) {
                reply.pg = 'canvas-data';
                reply.id = id;
                entry.frame.contentWindow.postMessage(reply, '*');
            }
        };

        function ask() {
            entry.h.api('ws_page_call', {
                message_id: entry.message.id,
                call: String(data.call || ''),
                args: JSON.stringify((data.args && (typeof data.args === 'object')) ? data.args : {})
            }).then(function (result) {
                var reply = (result && result.answer) || {};
                var question = result && result.ask;

                // A write waiting for the reader's answer: the panel asks,
                // never the page; Allow sends the same request again.
                if (question && (question.state === 'ask') && entry.onAsk) {
                    entry.onAsk(question).then(function (allowed) {
                        if (allowed) {
                            ask();
                        } else {
                            answer({ ok: false, error: reply.error });
                        }
                    });
                    return;
                }

                if (question && (question.state === 'no') && entry.onRefused) {
                    entry.onRefused(question);
                }

                answer(reply.ok ? { ok: true, data: reply.data } : { ok: false, error: reply.error || { code: 'failed', text: '' } });
            }).catch(function (error) {
                answer({ ok: false, error: { code: 'failed', text: String((error && error.message) || error || '') } });
            });
        }

        ask();
    }

    // The first-write question, drawn by the panel over the page: the
    // tables with what the page does to each, Don't allow and Allow. The
    // answer is kept for this page version (ws_page_consent); the promise
    // gives whether the page may write now. One question at a time a card:
    // writes asked meanwhile wait for the same answer.
    function consentDialog(message, h, question) {
        var dialog = document.createElement('dialog');
        var narrow = window.matchMedia && window.matchMedia('(max-width: 575.98px)').matches;
        var name = question.name || message.file.name.replace(/\.html$/i, '');

        dialog.className = 'ws-page-consent border rounded-3 p-4 bg-body fg-body';
        dialog.setAttribute('aria-labelledby', 'ws-page-consent-' + message.id);
        // On a phone a sheet from the bottom, both buttons full width.
        dialog.style.maxWidth = narrow ? '100vw' : '28rem';
        dialog.style.width = narrow ? '100vw' : 'calc(100vw - 2rem)';

        if (narrow) {
            dialog.style.margin = 'auto 0 0';
            dialog.style.borderBottomLeftRadius = '0';
            dialog.style.borderBottomRightRadius = '0';
        }

        var title = h.el('h2', 'h6 mb-3', h.t('page_consent_title', name));

        title.id = 'ws-page-consent-' + message.id;
        dialog.appendChild(title);

        var list = h.el('div', 'd-flex flex-column gap-2 mb-3');

        (question.tables || []).forEach(function (table) {
            var writes = (table.access === 'write');
            var row = h.el('div', 'd-flex align-items-center gap-2 border rounded px-3 py-2');
            var text = h.el('div', 'flex-grow-1');

            text.style.minWidth = '0';
            row.appendChild(h.icon('bi-table'));
            text.appendChild(h.el('div', 'text-truncate', table.name));
            text.appendChild(h.el('div', 'small fg-secondary', writes ? h.t('page_consent_write') : h.t('page_consent_read')));
            row.appendChild(text);
            row.appendChild(h.el('span', 'badge rounded-pill ' + (writes ? 'badge-subtle theme-warning' : 'badge-subtle theme-secondary'),
                writes ? h.t('page_consent_writes') : h.t('page_consent_reads')));
            list.appendChild(row);
        });
        dialog.appendChild(list);
        dialog.appendChild(h.el('p', 'small fg-secondary mb-4', h.t('page_consent_hint', name)));

        var buttons = h.el('div', 'd-flex gap-2 ' + (narrow ? '' : 'justify-content-end'));
        var deny = h.button('pg-button pg-button-ghost pg-button-sm' + (narrow ? ' flex-fill' : ''), h.t('page_consent_deny'));
        var allow = h.button('pg-button pg-button-fill pg-button-sm' + (narrow ? ' flex-fill' : ''), h.t('page_consent_allow'));

        buttons.appendChild(deny);
        buttons.appendChild(allow);
        dialog.appendChild(buttons);
        document.body.appendChild(dialog);

        return new Promise(function (resolve) {
            var done = false;

            function finish(yes) {
                if (done) {
                    return;
                }

                done = true;
                allow.disabled = true;
                deny.disabled = true;
                h.api('ws_page_consent', { message_id: message.id, answer: yes ? 'yes' : 'no', version: question.version }).then(function () {
                    resolve(yes);
                }).catch(function (error) {
                    h.fail(error);
                    resolve(false);
                }).then(function () {
                    if (dialog.open) {
                        dialog.close();
                    }

                    dialog.remove();
                });
            }

            allow.addEventListener('click', function () { finish(true); });
            deny.addEventListener('click', function () { finish(false); });
            // Escape is no answer: nothing is kept and the write is refused.
            dialog.addEventListener('cancel', function (event) {
                event.preventDefault();
                finish(false);
            });

            if (dialog.showModal) {
                dialog.showModal();
            } else {
                dialog.setAttribute('open', '');
            }
        });
    }

    // What the shell posts, taken only from a frame this card made: its
    // height and the bridge's requests. The page itself may post to the
    // panel too, and that is dropped.
    window.addEventListener('message', function (event) {
        var data = event.data;
        var entry = frameOf(event.source);

        if (!entry || !data || (typeof data !== 'object')) {
            return;
        }

        if (data.pg === 'canvas-data') {
            bridge(entry, data);
            return;
        }

        if (data.pg !== 'guarded-frame') {
            return;
        }

        var height = (typeof data.height === 'number') && isFinite(data.height) ? Math.round(data.height) : -1;

        if (!document.contains(entry.frame)) {
            return;
        }

        if (height >= 0) {
            entry.reported = height;

            if (!isFull(entry)) {
                entry.frame.style.height = cardHeight(height, window.innerHeight) + 'px';
                sendSize(entry);
            }
        }
    });

    window.addEventListener('resize', function () {
        Object.keys(open).forEach(function (id) {
            var entry = open[id];

            if (!isFull(entry) && (entry.reported >= 0)) {
                entry.frame.style.height = cardHeight(entry.reported, window.innerHeight) + 'px';
            }

            sendSize(entry);
        });
    });

    // Full screen is a layer over the whole window holding the box (the
    // agent's line and the frame); where the browser has a full screen, the
    // document goes into it behind the layer. The root goes full screen,
    // never the box: a phone's browser sized a box of its own narrower than
    // the screen, and an iPhone has no full screen for an element at all,
    // where the layer alone stands in for it. The frame stays where it is
    // in the document, so the page is not loaded again and keeps its state.
    // The layer goes into the browser's top layer as a manual popover: the
    // conversation sits in a fixed stacking context (.ws-app) under the
    // panel's top bar, which no z-index inside it can rise above.
    var LAYER_STYLE = ['position', 'top', 'right', 'bottom', 'left', 'z-index', 'overscroll-behavior',
        'width', 'height', 'max-width', 'max-height', 'margin', 'padding', 'border', 'overflow'];

    function enterFull(entry) {
        if (entry.full) {
            return;
        }

        var style = entry.box.style;
        var root = document.documentElement;

        entry.full = true;
        entry.screen = false;
        entry.box.classList.remove('mt-2');
        entry.box.classList.add('bg-body', 'd-flex', 'flex-column');
        style.position = 'fixed';
        style.top = '0';
        style.right = '0';
        style.bottom = '0';
        style.left = '0';
        style.zIndex = '1080';
        style.overscrollBehavior = 'contain';
        style.width = 'auto';
        style.height = 'auto';
        style.maxWidth = 'none';
        style.maxHeight = 'none';
        style.margin = '0';
        style.padding = '0';
        style.border = '0';
        style.overflow = 'hidden';
        entry.frame.style.flex = '1 1 auto';
        entry.frame.style.height = 'auto';

        if (entry.box.showPopover) {
            entry.box.setAttribute('popover', 'manual');

            try {
                entry.box.showPopover();
            } catch (error) {
                entry.box.removeAttribute('popover');
            }
        }

        if (entry.exit) {
            entry.exit.hidden = false;
        }

        if (document.fullscreenEnabled && root.requestFullscreen && !document.fullscreenElement) {
            root.requestFullscreen().catch(function () { /* the layer alone */ });
        }

        sendSize(entry);
    }

    function leaveFull(entry) {
        if (!entry || !entry.full) {
            return;
        }

        var style = entry.box.style;
        var screen = entry.screen;

        entry.full = false;
        entry.screen = false;
        entry.box.classList.remove('bg-body', 'd-flex', 'flex-column');
        entry.box.classList.add('mt-2');

        if (entry.box.hasAttribute('popover')) {
            try {
                entry.box.hidePopover();
            } catch (error) { /* already hidden */ }

            entry.box.removeAttribute('popover');
        }

        LAYER_STYLE.forEach(function (name) {
            style.removeProperty(name);
        });
        entry.frame.style.flex = '';
        entry.frame.style.height = cardHeight(entry.reported, window.innerHeight) + 'px';

        if (entry.exit) {
            entry.exit.hidden = true;
        }

        if (screen && document.fullscreenElement && document.exitFullscreen) {
            document.exitFullscreen().catch(function () { /* already left */ });
        }

        sendSize(entry);
    }

    // The browser's full screen left (Escape, the back gesture) closes the
    // layer with it.
    document.addEventListener('fullscreenchange', function () {
        Object.keys(open).forEach(function (id) {
            var entry = open[id];

            if (!entry.full) {
                return;
            }

            if (document.fullscreenElement) {
                entry.screen = true;
            } else if (entry.screen) {
                entry.screen = false;
                leaveFull(entry);
            }
        });
    });

    // Escape closes a layer the browser's full screen does not hold.
    document.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape') {
            return;
        }

        Object.keys(open).forEach(function (id) {
            if (open[id].full && !open[id].screen) {
                leaveFull(open[id]);
            }
        });
    });

    function close(id) {
        var entry = open[id];

        if (!entry) {
            return;
        }

        leaveFull(entry);

        // Taking the frame out of the document stops the page's script.
        entry.frame.remove();
        entry.box.hidden = true;
        delete open[id];
    }

    // Every open page stops: the channel is left.
    function stopAll() {
        Object.keys(open).forEach(close);
    }

    // onStop: the shell stopped the page at a bound. hooks.onAsk(question)
    // asks the first-write question (a promise of whether it was allowed);
    // hooks.onRefused(question) shows that the reader said no.
    function startFrame(message, box, h, onStop, hooks) {
        var page = message.file.page;
        var exit = box.querySelector('[data-page-exit]');
        var frame = h.el('iframe', 'd-block w-100 border-0');

        frame.setAttribute('sandbox', page.sandbox);
        frame.setAttribute('referrerpolicy', 'no-referrer');
        frame.title = message.file.name;
        frame.style.height = MIN_HEIGHT + 'px';
        frame.src = page.frame;

        var entry = { frame: frame, box: box, message: message, h: h, onStop: onStop, reported: -1,
            full: false, screen: false, exit: exit,
            onAsk: hooks && hooks.onAsk, onRefused: hooks && hooks.onRefused };

        frame.addEventListener('load', function () { sendSize(entry); });
        open[message.id] = entry;
        box.appendChild(frame);
        box.hidden = false;

        return entry;
    }

    // In the site's date order, clock and time zone, as the rest of the
    // Workspace writes times.
    function formatTime(seconds, h) {
        return window.PGWsDates.text(seconds, 'date_and_time', ((h && h.cfg) || {}).timezone);
    }

    // Copies the source: the clipboard API needs a secure page, so on a
    // site without HTTPS, or when the browser refuses it, the text is copied
    // from a field inside the drawer (an open drawer takes the focus back
    // from anything outside it); when even that is refused, the source is
    // selected to be copied by hand.
    function copySource(text, host, code, h) {
        var done = function () { h.toast(h.t('page_copied')); };

        function fallback() {
            var area = document.createElement('textarea');
            var copied = false;

            area.value = text;
            area.setAttribute('readonly', '');
            area.style.cssText = 'position:fixed;top:0;left:-9999px;font-size:16px;';
            host.appendChild(area);
            area.select();
            area.setSelectionRange(0, text.length);

            try {
                copied = document.execCommand('copy');
            } catch (error) {
                copied = false;
            }

            area.remove();

            if (copied) {
                done();
                return;
            }

            var range = document.createRange();
            var selection = window.getSelection();

            range.selectNodeContents(code);
            selection.removeAllRanges();
            selection.addRange(range);
        }

        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(done).catch(fallback);
            return;
        }

        fallback();
    }

    // The newest View source request: an answer to an older one (a version
    // picked again before it came) is dropped.
    var sourceAsked = 0;

    // View source: one version's HTML as the agent wrote it, the versions
    // to choose from, Copy.
    function showSource(message, h, version) {
        var drawer = h.offcanvas('ws-page-source', message.file.name);
        var body = drawer.querySelector('.drawer-body');

        drawer.style.setProperty('--pg-drawer-width', '48rem');
        drawer.querySelector('.drawer-title').textContent = message.file.name;
        h.clear(body);
        body.appendChild(h.el('div', 'spinner-border spinner-border-sm'));
        h.showOffcanvas(drawer);

        var asked = ++sourceAsked;

        h.api('ws_page_source', { message_id: message.id, version: version || 0 }).then(function (data) {
            if (asked !== sourceAsked) {
                return;
            }

            h.clear(body);

            var bar = h.el('div', 'd-flex align-items-center gap-2 mb-3');
            var pick = h.el('select', 'pg-input pg-input-sm w-auto');

            pick.setAttribute('aria-label', h.t('page_versions'));
            (data.versions || []).slice().reverse().forEach(function (row) {
                var option = h.el('option', '', h.t('page_version', row.version) + ' · '
                    + (row.source === 'restore' ? h.t('page_restored') : versionMaker(row.agent, row.person, row.app)) + ' · ' + formatTime(row.created_at, h));

                option.value = row.version;
                option.selected = (row.version === data.version);
                pick.appendChild(option);
            });
            pick.addEventListener('change', function () {
                showSource(message, h, parseInt(pick.value, 10) || 0);
            });
            bar.appendChild(pick);

            var copy = lookButton(h, 'pg-button pg-button-quiet pg-button-sm ms-auto', h.t('page_copy'), 'bi-clipboard');
            var code = h.el('code', '', data.html);

            copy.addEventListener('click', function () {
                copySource(data.html, body, code, h);
            });
            bar.appendChild(copy);
            body.appendChild(bar);

            // Shown as text, never as markup.
            var pre = h.el('pre', 'small border rounded p-3 mb-0 text-break');

            pre.style.whiteSpace = 'pre-wrap';
            pre.appendChild(code);
            body.appendChild(pre);
        }).catch(function (error) {
            if (asked !== sourceAsked) {
                return;
            }

            h.clear(body);
            h.fail(error);
        });
    }

    // Bind a table: the tables the person may change, each bound for
    // reading or for reading and writing, or taken off
    // (includes/workspace/canvas_tables.php). The card is drawn again from
    // the message the server sends back.
    function showBind(message, h, opts) {
        var drawer = h.offcanvas('ws-page-bind', h.t('page_bind'));
        var body = drawer.querySelector('.drawer-body');

        drawer.querySelector('.drawer-title').textContent = h.t('page_bind');
        h.clear(body);
        body.appendChild(h.el('div', 'spinner-border spinner-border-sm'));
        h.showOffcanvas(drawer);

        function send(action, params) {
            params.message_id = message.id;
            h.api(action, params).then(function (data) {
                opts.replace(data.message);
                showBind(data.message, h, opts);
            }).catch(h.fail);
        }

        h.api('ws_page_tables', { message_id: message.id }).then(function (data) {
            h.clear(body);

            var tables = data.tables || [];

            if (!tables.length) {
                body.appendChild(h.el('p', 'fg-secondary small mb-0', h.t('page_bind_none')));
                return;
            }

            var list = h.el('div', 'd-flex flex-column gap-2');

            tables.forEach(function (table) {
                // The name keeps at least 12rem: on a narrow drawer it takes
                // its own line and the switch and Remove wrap under it.
                var row = h.el('div', 'd-flex flex-wrap align-items-center gap-2 border rounded px-3 py-2');
                var name = h.el('div', 'd-flex align-items-center gap-2');
                var segment = h.el('div', 'pg-seg ms-auto');

                name.style.flex = '1 1 12rem';
                name.style.minWidth = '0';
                name.appendChild(h.icon('bi-table'));
                name.appendChild(h.el('span', 'text-truncate', table.name));
                row.appendChild(name);

                [['read', h.t('page_bind_read')], ['write', h.t('page_bind_write')]].forEach(function (pair) {
                    var on = (table.bound === pair[0]);
                    var button = h.el('button', 'pg-seg-item' + (on ? ' is-active' : ''), pair[1]);

                    button.type = 'button';
                    button.setAttribute('aria-pressed', on ? 'true' : 'false');
                    button.addEventListener('click', function () {
                        if (!on) {
                            send('ws_page_bind', { table_id: table.id, access: pair[0] });
                        }
                    });
                    segment.appendChild(button);
                });
                row.appendChild(segment);

                if (table.bound) {
                    var remove = lookButton(h, 'pg-button pg-button-quiet pg-button-sm', h.t('page_unbind'), 'bi-x-lg');

                    remove.addEventListener('click', function () {
                        send('ws_page_unbind', { table_id: table.id });
                    });
                    row.appendChild(remove);
                }

                list.appendChild(row);
            });
            body.appendChild(list);
        }).catch(function (error) {
            h.clear(body);
            h.fail(error);
        });
    }

    // The line of tables the canvas uses: each with what the page may do
    // with it; a table the reader does not reach shows nameless. Bind a
    // table for whoever may write in the channel.
    function tablesLine(message, h, opts) {
        var page = message.file.page;
        var tables = page.tables || [];

        if (!tables.length && !page.can_bind) {
            return null;
        }

        var line = h.el('div', 'd-flex flex-wrap align-items-center gap-2 mt-2 small');

        line.appendChild(h.el('span', 'fg-secondary', h.t('page_tables')));

        tables.forEach(function (table) {
            var chip = h.el('span', 'badge badge-subtle theme-secondary d-inline-flex align-items-center gap-1');

            chip.appendChild(h.icon('bi-table'));
            chip.appendChild(h.el('span', '', table.reached ? table.name : h.t('page_table_hidden')));
            chip.appendChild(h.el('span', 'fg-secondary', table.access === 'write' ? h.t('page_table_write') : h.t('page_table_read')));
            line.appendChild(chip);
        });

        if (page.can_bind) {
            var bind = lookButton(h, 'pg-button pg-button-ghost pg-button-sm', h.t('page_bind'), 'bi-plus-lg');

            bind.addEventListener('click', function () {
                showBind(message, h, opts);
            });
            line.appendChild(bind);
        }

        return line;
    }

    // The card. opts.replace(message) draws a message the server sent back.
    function card(message, h, opts) {
        var file = message.file;
        var page = file.page;
        var root = h.el('div', 'ws-page-card border rounded p-3');
        var head = h.el('div', 'd-flex align-items-center gap-2');

        root.dataset.pageMessage = message.id;

        // Inside the joined card (joined()) the card's own name and maker
        // line give way to the joined card's.
        if (opts.bare) {
            root.className = 'ws-page-card';
        } else {
            head.appendChild(h.icon('bi-window-stack'));
            var pageName = h.el('strong', 'text-truncate', file.name.replace(/\.html$/i, ''));

            pageName.title = pageName.textContent;
            head.appendChild(pageName);
            root.appendChild(head);
            root.appendChild(h.el('div', 'small fg-secondary mt-1', (page.by || page.app) ? makerLine(page, h) : ''));
        }

        if (page.edited_by || page.edited_app) {
            var mark = h.el('div', 'small fg-secondary d-flex align-items-center gap-2 mt-1');

            mark.appendChild(h.icon('bi-robot'));
            mark.appendChild(h.el('span', '', page.edited_by ? h.t('page_edited_by', page.edited_by) : h.t('page_edited_app', page.edited_app)));

            if (page.can_undo) {
                var undo = lookButton(h, 'pg-button pg-button-ghost pg-button-sm', h.t('page_undo'), 'bi-arrow-counterclockwise');

                undo.addEventListener('click', function () {
                    h.ask(h.t('page_undo_ask'), h.t('page_undo')).then(function (yes) {
                        if (!yes) {
                            return;
                        }

                        undo.disabled = true;
                        h.api('ws_page_undo', { message_id: message.id, version: page.version }).then(function (data) {
                            h.toast(h.t('page_undone'));
                            opts.replace(data.message);
                        }).catch(function (error) {
                            undo.disabled = false;
                            h.fail(error);
                        });
                    });
                });
                mark.appendChild(undo);
            }

            root.appendChild(mark);
        }

        var tables = tablesLine(message, h, opts);

        if (tables) {
            root.appendChild(tables);
        }

        var tools = h.el('div', 'd-flex flex-wrap gap-2 mt-2');
        var openButton = lookButton(h, 'pg-button pg-button-quiet pg-button-sm', h.t('page_open'), 'bi-play-fill');
        var fullButton = lookButton(h, 'pg-button pg-button-quiet pg-button-sm', h.t('page_full_screen'), 'bi-arrows-fullscreen');
        var sourceButton = lookButton(h, 'pg-button pg-button-quiet pg-button-sm', h.t('page_source'), 'bi-code-slash');
        var download = h.el('a', 'pg-button pg-button-quiet pg-button-sm');

        download.href = file.url;
        download.setAttribute('download', file.name);
        download.appendChild(h.icon('bi-download', ''));
        download.appendChild(document.createTextNode(h.t('page_download')));

        // The frame's box: the agent's line above the frame, so the page can
        // never cover it, in the card and in full screen.
        var box = h.el('div', 'mt-2');
        var line = h.el('div', 'small fg-secondary d-flex align-items-center gap-1 px-1 py-1');

        box.hidden = true;
        line.appendChild(h.icon('bi-robot'));
        line.appendChild(h.el('span', '', makerLine(page, h)));

        // Shown in full screen only: on a phone there is no Escape key.
        var exitButton = lookButton(h, 'pg-button pg-button-quiet pg-button-sm ms-auto', h.t('page_full_exit'), 'bi-fullscreen-exit');

        exitButton.hidden = true;
        exitButton.dataset.pageExit = '1';
        exitButton.addEventListener('click', function () {
            leaveFull(open[message.id]);
        });
        line.appendChild(exitButton);
        box.appendChild(line);

        // Shown when the shell stopped the page at a bound.
        var stopped = h.el('div', 'small fg-danger d-flex align-items-center gap-2 mt-2');

        stopped.hidden = true;
        stopped.appendChild(h.icon('bi-stop-circle'));
        stopped.appendChild(h.el('span', '', h.t('page_stopped')));

        var again = lookButton(h, 'pg-button pg-button-ghost pg-button-sm', h.t('page_open_again'), 'bi-arrow-repeat');

        stopped.appendChild(again);

        function onStop() {
            setOpen(false);
            stopped.hidden = false;
        }

        // The reader said no to the page's writes: an amber band, with
        // Change to answer again.
        var refused = h.el('div', 'alert theme-warning small d-flex flex-wrap align-items-center gap-2 py-2 px-3 mt-2 mb-0');
        var refusedQuestion = null;
        var asking = null;

        refused.hidden = true;
        refused.appendChild(h.icon('bi-shield-exclamation'));
        refused.appendChild(h.el('span', '', h.t('page_consent_refused')));

        var change = h.button('pg-button pg-button-ghost pg-button-sm ms-auto', h.t('page_consent_change'));

        refused.appendChild(change);

        function onAsk(question) {
            if (!asking) {
                asking = consentDialog(message, h, question).then(function (yes) {
                    asking = null;
                    refusedQuestion = question;
                    refused.hidden = yes;

                    return yes;
                });
            }

            return asking;
        }

        function onRefused(question) {
            refusedQuestion = question;
            refused.hidden = false;
        }

        change.addEventListener('click', function () {
            if (refusedQuestion) {
                onAsk(refusedQuestion);
            }
        });

        function start() {
            stopped.hidden = true;
            close(message.id);
            startFrame(message, box, h, onStop, { onAsk: onAsk, onRefused: onRefused });
            setOpen(true);
        }

        again.addEventListener('click', start);

        // The look's button spaces its icon with its gap: the icon takes no
        // margin of its own.
        function setOpen(on) {
            openButton.lastChild.textContent = on ? h.t('page_close') : h.t('page_open');
            openButton.firstChild.className = 'bi ' + (on ? 'bi-stop-fill' : 'bi-play-fill');
        }

        openButton.addEventListener('click', function () {
            if (open[message.id] && (open[message.id].box === box)) {
                close(message.id);
                setOpen(false);
                return;
            }

            start();
        });

        fullButton.dataset.pageFull = '1';

        // Inside the joined card a phone finds Full screen at the card's
        // foot (joined()).
        if (opts.bare) {
            fullButton.classList.add('d-none', 'sm:d-inline-flex');
        }
        fullButton.addEventListener('click', function () {
            if (!open[message.id] || (open[message.id].box !== box)) {
                start();
            }

            enterFull(open[message.id]);
        });

        sourceButton.addEventListener('click', function () {
            showSource(message, h, 0);
        });

        tools.appendChild(openButton);
        tools.appendChild(fullButton);
        tools.appendChild(sourceButton);

        // A page added beside a drawing has no address of its own here.
        if (!opts.bare) {
            tools.appendChild(download);
        }
        root.appendChild(tools);
        root.appendChild(stopped);
        root.appendChild(refused);
        root.appendChild(box);

        // Drawn again while it was open (an edit, Undo): open again, with
        // the newest version.
        if (open[message.id]) {
            start();
        }

        return root;
    }

    // The tab each joined card shows, by message id, kept while the
    // conversation draws the card again.
    var tabs = {};

    function partLabel(h, part) {
        return (part === 'page') ? h.t('canvas_part_page') : h.t('canvas_part_drawing');
    }

    // The one list of versions over both parts (canvas_card.php): All, Page
    // or Drawing; a page version shows its source, any older version is put
    // back as the newest one (ws_canvas_restore).
    // listed: versions and can_restore (by part), from the joined card or read by
    // openVersions().
    function showVersions(message, listed, h, opts, filter) {
        var drawer = h.offcanvas('ws-canvas-versions', h.t('page_versions'));
        var body = drawer.querySelector('.drawer-body');
        var versions = listed.versions || [];
        var counts = { all: versions.length, page: 0, drawing: 0 };

        filter = filter || 'all';
        drawer.querySelector('.drawer-title').textContent = h.t('page_versions');
        h.clear(body);

        versions.forEach(function (row) {
            counts[row.part] = (counts[row.part] || 0) + 1;
        });

        // Look A's segmented control of icon segments, each with its count.
        var segment = h.el('div', 'pg-seg pg-seg-icons mb-3');

        segment.setAttribute('role', 'group');
        [['all', h.t('canvas_all'), 'bi-collection'], ['page', h.t('canvas_part_page'), 'bi-window'], ['drawing', h.t('canvas_part_drawing'), 'bi-vector-pen']].forEach(function (pair) {
            var on = (pair[0] === filter);
            var choice = h.el('button', 'pg-seg-item' + (on ? ' is-active' : ''));
            var label = h.el('span', 'pg-seg-label', pair[1]);

            label.appendChild(h.el('em', 'pg-seg-count', String(counts[pair[0]] || 0)));
            choice.type = 'button';
            choice.title = pair[1];
            choice.appendChild(h.icon(pair[2]));
            choice.appendChild(label);
            choice.setAttribute('aria-pressed', on ? 'true' : 'false');
            choice.addEventListener('click', function () {
                showVersions(message, listed, h, opts, pair[0]);
            });
            segment.appendChild(choice);
        });

        // A canvas of one part has nothing to choose between.
        if (counts.page && counts.drawing) {
            body.appendChild(segment);
        }

        var list = h.el('div', 'd-flex flex-column gap-2');

        versions.forEach(function (row) {
            if ((filter !== 'all') && (row.part !== filter)) {
                return;
            }

            var item = h.el('div', 'd-flex align-items-start gap-2 border rounded px-3 py-2');
            var text = h.el('div', 'flex-grow-1');
            var top = h.el('div', 'd-flex align-items-center gap-2');
            var who = (row.source === 'restore') ? h.t('page_restored') : versionMaker(row.by, row.person, row.app);

            text.style.minWidth = '0';
            item.appendChild(h.icon(row.part === 'page' ? 'bi-window' : 'bi-vector-pen'));
            top.appendChild(h.el('strong', 'small', h.t('canvas_part_version', partLabel(h, row.part), row.version)));
            top.appendChild(h.el('span', 'small fg-secondary ms-auto', formatTime(row.created_at, h)));
            text.appendChild(top);

            if (who) {
                text.appendChild(h.el('div', 'small fg-secondary text-truncate', who));
            }

            var actions = h.el('div', 'd-flex flex-wrap gap-2 mt-1');

            if (row.current) {
                actions.appendChild(h.el('span', 'badge badge-subtle theme-success', h.t('canvas_now')));
            }

            if (row.part === 'page') {
                var show = h.button('pg-button pg-button-quiet pg-button-sm', h.t('canvas_show'));

                show.addEventListener('click', function () {
                    h.hideOffcanvas(drawer);
                    showSource(pageMessageOf(message), h, row.version);
                });
                actions.appendChild(show);
            }

            if (!row.current && listed.can_restore && listed.can_restore[row.part]) {
                var restore = lookButton(h, 'pg-button pg-button-quiet pg-button-sm', h.t('canvas_restore'), 'bi-arrow-counterclockwise');

                restore.addEventListener('click', function () {
                    h.ask(h.t('canvas_restore_ask'), h.t('canvas_restore')).then(function (yes) {
                        if (!yes) {
                            return;
                        }

                        restore.disabled = true;
                        h.api('ws_canvas_restore', { message_id: message.id, part: row.part, version: row.version }).then(function (data) {
                            h.toast(h.t('canvas_restored'));
                            opts.replace(data.message);
                            openVersions(data.message, h, opts, filter);
                        }).catch(function (error) {
                            restore.disabled = false;
                            h.fail(error);
                        });
                    });
                });
                actions.appendChild(restore);
            }

            if (actions.childNodes.length) {
                text.appendChild(actions);
            }

            item.appendChild(text);
            list.appendChild(item);
        });
        body.appendChild(list);
        h.showOffcanvas(drawer);
    }

    // The message as the page card and View source take it: a page beside a
    // drawing goes by the canvas's name and has no address of its own here.
    function pageMessageOf(message) {
        var joinedCard = message.file.joined;

        return joinedCard ? { id: message.id, file: { name: joinedCard.name + '.html', url: '', page: joinedCard.page } } : message;
    }

    // The newest request of the drawer: an answer to an older one is dropped.
    var versionsAsked = 0;

    // The versions drawer of any canvas: a joined card brings its list with
    // it, a canvas of one part asks for its own (ws_canvas_versions).
    function openVersions(message, h, opts, filter) {
        var asked = ++versionsAsked;

        if (message.file.joined) {
            showVersions(message, message.file.joined, h, opts, filter);
            return;
        }

        h.api('ws_canvas_versions', { message_id: message.id }).then(function (data) {
            if (asked === versionsAsked) {
                showVersions(message, data, h, opts, filter);
            }
        }).catch(h.fail);
    }

    // The joined card of a canvas with a drawing and a live page
    // (file.joined, includes/workspace/canvas_card.php): its name, the
    // parts as chips, the agent's line, a switch between Drawing and Page,
    // and one Versions drawer. The page tab holds the page card itself, so
    // its frame, bridge and first-write question stay as they are; leaving
    // the tab stops the page.
    function joined(message, h, opts) {
        var joinedCard = message.file.joined;
        var page = joinedCard.page;
        var root = h.el('div', 'ws-page-card ws-canvas-card border rounded p-3');
        var head = h.el('div', 'd-flex flex-wrap align-items-center gap-2');
        var name = h.el('strong', 'text-truncate', joinedCard.name);
        // The part chips: beside the name, and on a phone (below 576 px)
        // under it, where the name keeps the row.
        var chips = h.el('div', 'd-none sm:d-flex flex-wrap gap-1 ms-auto');
        var chipsUnder = h.el('div', 'd-flex sm:d-none flex-wrap gap-1 mt-2');
        var pageMessage = pageMessageOf(message);
        // The drawing part as the canvas picture's helpers take a file: its
        // drawing of the reader's rows (drawn) stays across the tabs.
        var drawingFile = { canvas_pending: joinedCard.drawing.pending, canvas_part: 'drawing', canvas_data: !!joinedCard.drawing.data, url: joinedCard.drawing.url };

        root.dataset.pageMessage = message.id;
        // The canvas's own drawing in one colour (CFG.canvas_icon); the
        // easel glyph where the screen's config has none.
        head.appendChild(h.icon('pg-design-canvas'));
        // The name keeps the icon's row and at least 8rem of it: in a
        // narrow column (a discussion panel) the chips take the next line
        // instead of pushing the name under the icon. Cut, it keeps its
        // whole text as its title.
        name.style.minWidth = '0';
        name.style.flex = '1 1 8rem';
        name.title = joinedCard.name;
        head.appendChild(name);

        [['bi-vector-pen', h.t('canvas_part_drawing')], ['bi-window', h.t('canvas_part_page')]].concat(
            (page.tables || []).length ? [['bi-table', h.t('canvas_part_data', page.tables.length)]] : []
        ).forEach(function (pair) {
            var chip = h.el('span', 'badge badge-subtle theme-secondary d-inline-flex align-items-center gap-1');

            chip.appendChild(h.icon(pair[0]));
            chip.appendChild(h.el('span', '', pair[1]));
            chips.appendChild(chip);
            chipsUnder.appendChild(chip.cloneNode(true));
        });
        head.appendChild(chips);
        root.appendChild(head);
        root.appendChild(chipsUnder);

        // The agent's line, outside any frame.
        var maker = h.el('div', 'small fg-secondary d-flex align-items-center gap-1 mt-1');

        maker.appendChild(h.icon('bi-robot'));
        maker.appendChild(h.el('span', '', makerLine(page, h)));
        root.appendChild(maker);

        // Look A's segmented control of icon segments: below 576 px only the
        // chosen part keeps its label (.pg-seg-icons).
        var segment = h.el('div', 'pg-seg pg-seg-icons mt-2');
        var stage = h.el('div', 'mt-2');
        var tab = tabs[message.id] || (open[message.id] ? 'page' : 'drawing');

        segment.setAttribute('role', 'group');
        segment.setAttribute('aria-label', joinedCard.name);

        function show(which) {
            tab = which;
            tabs[message.id] = which;

            // The page runs only while its tab is shown.
            if (which !== 'page') {
                close(message.id);
            }

            Array.prototype.forEach.call(segment.children, function (choice) {
                var on = (choice.dataset.tab === which);

                choice.className = 'pg-seg-item' + (on ? ' is-active' : '');
                choice.setAttribute('aria-pressed', on ? 'true' : 'false');
            });

            h.clear(stage);

            if (which === 'page') {
                stage.appendChild(card(pageMessage, h, { replace: opts.replace, bare: true }));
                return;
            }

            var link = h.el('a', 'ws-image-link');
            var img = h.el('img');

            link.href = joinedCard.drawing.url;
            link.target = '_blank';
            link.rel = 'noopener';
            img.src = joinedCard.drawing.url;
            img.alt = joinedCard.name;
            img.loading = 'lazy';
            link.appendChild(img);
            link.addEventListener('click', function (event) {
                if (event.ctrlKey || event.metaKey || event.shiftKey || event.button === 1) {
                    return;
                }

                // A drawing of two scenes or more opens as Slides.
                if (opts.scenes && (drawingFile.scenes >= 2)) {
                    event.preventDefault();
                    opts.scenes(drawingFile, false);
                    return;
                }

                if (opts.showImage) {
                    event.preventDefault();
                    opts.showImage(drawingFile.drawn || joinedCard.drawing.url);
                }
            });

            // An agent's drawing still blank: this browser draws its picture
            // (assets/js/workspace_canvas_picture.js) for the drawing part.
            if (joinedCard.drawing.pending && window.PGWsCanvasPicture) {
                window.PGWsCanvasPicture.mount({ id: message.id, file: drawingFile }, img, link, h);
            }

            stage.appendChild(link);

            // A drawing with a list of scenes: from two scenes on, its first
            // scene, the pill and Present under it; with data layers drawn
            // again from the rows this reader may read.
            if (joinedCard.drawing.scenes && opts.scenes && opts.scenesBar && window.PGWsCanvasPicture && window.PGWsCanvasPicture.scenes) {
                var scenesBar = null;

                window.PGWsCanvasPicture.scenes({ id: message.id, file: drawingFile }, img, h, function (count) {
                    drawingFile.scenes = count;

                    if (!scenesBar && link.parentNode) {
                        scenesBar = opts.scenesBar(count, function () { opts.scenes(drawingFile, true); });
                        link.parentNode.insertBefore(scenesBar, link.nextSibling);
                    }
                });
            } else if (joinedCard.drawing.data && window.PGWsCanvasPicture) {
                window.PGWsCanvasPicture.follow({ id: message.id, file: drawingFile }, img, h);
            }
        }

        [['drawing', 'bi-vector-pen'], ['page', 'bi-window']].forEach(function (pair) {
            var choice = h.el('button', 'pg-seg-item');
            var label = partLabel(h, pair[0]);

            choice.type = 'button';
            choice.title = label;
            choice.appendChild(h.icon(pair[1]));
            choice.appendChild(h.el('span', 'pg-seg-label', label));
            choice.dataset.tab = pair[0];
            choice.addEventListener('click', function () {
                if (tab !== pair[0]) {
                    show(pair[0]);
                }
            });
            segment.appendChild(choice);
        });
        root.appendChild(segment);
        root.appendChild(stage);

        var foot = h.el('div', 'd-flex flex-wrap gap-2 mt-2');
        var versionsButton = lookButton(h, 'pg-button pg-button-quiet pg-button-sm', h.t('page_versions'), 'bi-clock-history');

        versionsButton.addEventListener('click', function () {
            openVersions(message, h, opts, 'all');
        });

        // On a phone Full screen sits at the card's foot beside Versions
        // (the page's own row keeps it from 576 px): it shows the page and
        // presses the page card's own button, so the frame is one.
        var fullFoot = lookButton(h, 'pg-button pg-button-quiet pg-button-sm sm:d-none', h.t('page_full_screen'), 'bi-arrows-fullscreen');

        fullFoot.addEventListener('click', function () {
            if (tab !== 'page') {
                show('page');
            }

            var full = stage.querySelector('[data-page-full]');

            if (full) {
                full.click();
            }
        });
        foot.appendChild(fullFoot);

        foot.appendChild(versionsButton);
        root.appendChild(foot);
        show(tab);

        return root;
    }

    window.PGWsPageCard = { card: card, joined: joined, versions: openVersions, stopAll: stopAll, cardHeight: cardHeight };
})();
