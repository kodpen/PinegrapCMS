/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a task's cover and labels reached from the task menu
 * (taskMenu() in workspace.js) and the Board card's "⋯":
 *   PGWsTaskCover.rows(task)
 *     The two rows the menu adds after "Open the task" for who may change
 *     the task: "Add a cover…" ("Change the cover…" while the card shows
 *     one) and "Labels…".
 *   PGWsTaskCover.open(h, task, anchor, changed)
 *     "Add a cover…": a task with no picture opens the file chooser at once;
 *     with pictures, a floating box of tiles three a row (nine at most),
 *     "Upload a picture" and "No cover". A chosen picture is written with
 *     ws_task_cover, an uploaded one is sent as the drawer's "Add a file"
 *     sends it (ws_attach, then tagged at the end of the description).
 *   PGWsTaskCover.floatBox(h, anchor, className, label)
 *     The floating box both open: under the card, over it when there is no
 *     room; a sheet from the bottom edge under 768 px. Esc and a press
 *     outside close it and the focus goes back where it was.
 *
 * The label picker itself is the drawer's (PGWsTaskLabels.float()). The
 * pure parts (the rows, the tiles, the toast's words) are tested in
 * tests/workspace_task_cover_menu_test.php. Served minified inside
 * assets/js/workspace.min.js (pg_js_bundles()); after editing run
 * `php tools/build_js.php`.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    // The pictures a card can show, as ws_task_file_is_picture() reads them.
    var PICTURES = ['jpg', 'jpeg', 'jpe', 'png', 'gif', 'webp', 'avif'];
    var TILES_MAX = 9;

    // The floating box open now, closed before another opens.
    var open = null;

    function node(tag, className, text) {
        var item = document.createElement(tag);

        if (className) {
            item.className = className;
        }

        if (text !== undefined && text !== null) {
            item.textContent = String(text);
        }

        return item;
    }

    // ── The pure parts ───────────────────────────────────────────────────

    // The rows the task menu adds: none for a task the reader may not
    // change; the cover row reads "Change the cover…" while one shows.
    function rows(task) {
        if (!task || !task.can_edit) {
            return [];
        }

        return [
            { key: 'cover', icon: 'bi-image', label: task.cover ? 'cv_change' : 'cv_add' },
            { key: 'labels', icon: 'bi-tag', label: 'cv_labels' }
        ];
    }

    function isPicture(name) {
        var parts = String(name || '').toLowerCase().split('.');

        return (parts.length > 1) && (PICTURES.indexOf(parts.pop()) !== -1);
    }

    // The tiles of the cover box: the task's pictures in the order of the
    // drawer's "Files", nine at most; on is the cover shown. none: no
    // picture shows, so "No cover" wears the tick.
    function tiles(files) {
        var pictures = (files || []).filter(function (file) {
            return file && file.picture && (file.thumb || file.url);
        });
        var shown = pictures.slice(0, TILES_MAX).map(function (file) {
            return { id: file.id, name: file.name || '', src: file.thumb || file.url, on: !!file.cover };
        });
        var cover = pictures.filter(function (file) { return !!file.cover; })[0] || null;

        return { tiles: shown, rest: Math.max(0, pictures.length - TILES_MAX), cover: cover ? cover.id : 0, none: !cover };
    }

    // The toast after a choice: what happened, and where to show covers
    // again while "Show covers" is off.
    function toastText(t, kind, number, hidden) {
        var words = (kind === 'removed') ? t('cv_removed') : ((kind === 'changed') ? t('cv_changed') : t('cv_added', number || ''));

        return hidden && (kind !== 'removed') ? words + ' ' + t('cv_hidden') : words;
    }

    // ── The floating box ─────────────────────────────────────────────────

    function phone() {
        return !!(window.matchMedia && window.matchMedia('(max-width: 767.98px)').matches);
    }

    function close(giveBack) {
        if (!open) {
            return;
        }

        var was = open;

        open = null;
        was.box.remove();
        was.scrim.remove();
        document.removeEventListener('mousedown', was.outside, true);
        window.removeEventListener('resize', was.resize);

        if (giveBack && was.back && was.back.isConnected && was.back.focus) {
            was.back.focus({ preventScroll: true });
        }
    }

    // Under the anchor, its left edge on the anchor's; over it when there
    // is no room below. A phone's sheet is placed by the stylesheet.
    function place(box, anchor) {
        if (phone()) {
            box.style.left = '';
            box.style.top = '';
            return;
        }

        // A board drawn again after a save holds a new card for the task.
        var key = (anchor && anchor.getAttribute) ? anchor.getAttribute('data-ws-cb-card') : '';

        if (anchor && !anchor.isConnected && key) {
            anchor = document.querySelector('[data-ws-cb-card="' + key + '"]');
        }

        var rect = (anchor && anchor.isConnected) ? anchor.getBoundingClientRect() : null;
        var width = box.offsetWidth;
        var height = box.offsetHeight;
        var left = rect ? rect.left : (window.innerWidth - width) / 2;
        var top = rect ? rect.bottom + 6 : (window.innerHeight - height) / 2;

        if (rect && (top + height > window.innerHeight - 8) && (rect.top - 6 - height >= 8)) {
            top = rect.top - 6 - height;
        }

        box.style.left = Math.max(8, Math.min(left, window.innerWidth - width - 8)) + 'px';
        box.style.top = Math.max(8, Math.min(top, window.innerHeight - height - 8)) + 'px';
    }

    function floatBox(h, anchor, className, label) {
        close(false);

        var host = window.pgUI ? window.pgUI.overlayHost() : document.body;
        var box = node('div', 'ws-fl-box ' + (className || ''));
        var scrim = node('div', 'ws-fl-scrim');
        var active = document.activeElement;
        var shell = {
            box: box,
            scrim: scrim,
            back: (active && active !== document.body) ? active : anchor,
            place: function () { place(box, anchor); },
            close: function () { if (open === shell) { close(true); } }
        };

        box.setAttribute('role', 'dialog');
        box.setAttribute('aria-label', label || '');
        // A press outside closes it; the press itself takes the focus.
        shell.outside = function (event) {
            if (!box.contains(event.target)) {
                close(false);
            }
        };
        shell.resize = function () { place(box, anchor); };
        box.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                event.preventDefault();
                event.stopPropagation();
                close(true);
            }
        });
        scrim.addEventListener('click', function () { close(true); });

        host.appendChild(scrim);
        host.appendChild(box);
        document.addEventListener('mousedown', shell.outside, true);
        window.addEventListener('resize', shell.resize);
        open = shell;

        return shell;
    }

    // ── Choosing the cover ───────────────────────────────────────────────

    function coversHidden() {
        return document.documentElement.classList.contains('ws-covers-off');
    }

    function say(h, kind, task) {
        h.toast(toastText(h.t, kind, task.number || '', coversHidden()), 'success');
    }

    // The computer's file chooser, pictures only; the chosen one is added
    // to the task and becomes its cover.
    function choose(h, task, full, changed) {
        var input = node('input');

        input.type = 'file';
        input.accept = PICTURES.map(function (ext) { return '.' + ext; }).join(',') + ',image/*';
        input.hidden = true;
        input.addEventListener('change', function () {
            var file = input.files && input.files[0];

            input.remove();

            if (file) {
                upload(h, task, full, file, changed);
            }
        });
        document.body.appendChild(input);
        input.click();
    }

    // Saves the description with the new file's tag, asking first when the
    // save meets somebody away, as the drawer asks.
    function tagFile(h, taskId, description, force) {
        return h.api('ws_task_save', { task_id: taskId, description: description, force: force ? 1 : 0 }).then(function (result) {
            if (!result.needs_confirm) {
                return true;
            }

            if (result.check.hard && !result.check.may_override) {
                h.ask(h.t('leave_blocks'), h.t('ok'), false, h.warningList(result.check));
                return false;
            }

            return h.ask(h.t('save_despite'), h.t('save_anyway'), true, h.warningList(result.check)).then(function (yes) {
                return yes ? tagFile(h, taskId, description, true) : false;
            });
        });
    }

    // Sent as the drawer's "Add a file" sends it: to the channel with the
    // task's tag for words, then tagged at the end of the description; then
    // chosen, unless the card shows it already (a press on the cover shown
    // would take it off).
    function upload(h, task, full, file, changed) {
        var max = (h.boot().upload || {}).max || 0;

        if (!isPicture(file.name)) {
            h.toast(h.t('cv_not_picture'), 'danger');
            return;
        }

        if (max && (file.size > max)) {
            h.toast(file.name + ': ' + h.t('file_too_large', Math.floor(max / 1048576)), 'danger');
            return;
        }

        var request = null;
        var had = false;
        var card = h.uploadCard(h.t('uploading'), file.name, function () {
            if (request) {
                request.xhr.abort();
            }
        });
        var detail = full ? Promise.resolve(full) : h.api('ws_task_get', { task_id: task.id }).then(function (got) { return got.task; });

        detail.then(function (current) {
            if (!current.channel) {
                throw new Error(h.t('error_generic'));
            }

            had = !tiles(current.files).none || !!current.cover;
            request = h.apiUpload('ws_attach', { channel_id: current.channel.id, name: file.name, body: '<#task:' + task.id + '>' }, file, file.name, function (loaded, total) {
                card.progress(loaded, total);
            });

            return request.done.then(function (data) {
                card.remove();

                if (!data.file_id) {
                    return null;
                }

                var text = String(current.description || '').replace(/\s+$/, '');

                return tagFile(h, task.id, text + (text ? '\n' : '') + '<#file:' + data.file_id + '>', false).then(function (saved) {
                    return saved ? data.file_id : null;
                });
            });
        }).then(function (fileId) {
            if (!fileId) {
                return null;
            }

            return h.api('ws_task_get', { task_id: task.id }).then(function (got) {
                var now = tiles(got.task.files);

                if (now.cover === fileId) {
                    return true;
                }

                return h.api('ws_task_cover', { task_id: task.id, file_id: fileId });
            }).then(function () {
                say(h, had ? 'changed' : 'added', task);
                changed();
            });
        }).catch(function (error) {
            card.remove();

            if (error && error.aborted) {
                h.toast(h.t('upload_cancelled'), 'secondary');
            } else {
                h.fail(error);
            }
        });
    }

    // Writes the pressed picture as the cover; for "No cover", the cover
    // shown is pressed again (ws_task_cover_pressed() stores none).
    function write(h, task, fileId, kind, changed) {
        h.api('ws_task_cover', { task_id: task.id, file_id: fileId }).then(function () {
            say(h, kind, task);
            changed();
        }).catch(h.fail);
    }

    function coverBox(h, task, full, anchor, changed) {
        var t = h.t;
        var list = tiles(full.files);
        var shell = floatBox(h, anchor, 'ws-cv-box', t('cv_title'));
        var box = shell.box;
        var grid = node('div', 'ws-cv-tiles');

        box.appendChild(node('div', 'ws-cv-title', t('cv_title')));

        list.tiles.forEach(function (item) {
            var tile = node('button', 'ws-cv-tile' + (item.on ? ' is-on' : ''));
            var img = node('img');

            tile.type = 'button';
            tile.title = item.name;
            tile.setAttribute('aria-label', item.name);
            tile.setAttribute('aria-pressed', item.on ? 'true' : 'false');
            img.src = item.src;
            img.alt = '';
            img.loading = 'lazy';
            img.draggable = false;
            tile.appendChild(img);

            if (item.on) {
                tile.appendChild(h.icon('bi-check-lg', 'ws-cv-tick'));
            }

            tile.addEventListener('click', function () {
                shell.close();

                if (!item.on) {
                    write(h, task, item.id, list.none ? 'added' : 'changed', changed);
                }
            });
            grid.appendChild(tile);
        });

        var add = node('button', 'ws-cv-tile ws-cv-upload');

        add.type = 'button';
        add.title = t('cv_upload');
        add.setAttribute('aria-label', t('cv_upload'));
        add.appendChild(h.icon('bi-upload', ''));
        add.addEventListener('click', function () {
            shell.close();
            choose(h, task, full, changed);
        });
        grid.appendChild(add);
        box.appendChild(grid);

        if (list.rest) {
            box.appendChild(node('div', 'ws-cv-rest', t('cv_rest', list.rest)));
        }

        var none = node('button', 'ws-tr-opt ws-cv-none' + (list.none ? ' is-on' : ''));

        none.type = 'button';
        none.setAttribute('aria-pressed', list.none ? 'true' : 'false');
        none.appendChild(h.icon('bi-slash-circle', ''));
        none.appendChild(node('span', '', t('cv_none')));
        none.appendChild(h.icon('bi-check-lg', 'ws-tr-opt-check'));
        none.addEventListener('click', function () {
            shell.close();

            if (!list.none) {
                write(h, task, list.cover, 'removed', changed);
            }
        });
        box.appendChild(none);

        shell.place();

        var first = box.querySelector('.ws-cv-tile.is-on') || box.querySelector('.ws-cv-tile');

        if (first) {
            first.focus({ preventScroll: true });
        }
    }

    // "Add a cover…": a task known to have no file opens the chooser at
    // once, while the press still counts; otherwise its pictures are read.
    function openCover(h, task, anchor, changed) {
        if (task.files_count === 0) {
            choose(h, task, null, changed);
            return;
        }

        h.api('ws_task_get', { task_id: task.id }).then(function (got) {
            if (tiles(got.task.files).tiles.length) {
                coverBox(h, task, got.task, anchor, changed);
            } else {
                choose(h, task, got.task, changed);
            }
        }).catch(h.fail);
    }

    window.PGWsTaskCover = {
        rows: rows,
        tiles: tiles,
        toastText: toastText,
        isPicture: isPicture,
        open: openCover,
        floatBox: floatBox,
        close: function () { close(true); }
    };
}());
