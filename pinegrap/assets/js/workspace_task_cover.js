/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a task's cover and labels reached from the task menu
 * (taskMenu() in workspace.js) and the Board card's "⋯":
 *   PGWsTaskCover.rows(task)
 *     The two rows the menu adds after "Open the task" for who may change
 *     the task: "Select a cover…" ("Change the cover…" while the card shows
 *     one) and "Labels…".
 *   PGWsTaskCover.open(h, task, anchor, changed)
 *     "Select a cover…": a small menu of "Add" (the device's file chooser)
 *     and "Select" (an existing picture). Select shows a floating box of
 *     the task's pictures, tiles three a row (nine at most), "From the file
 *     manager" and "No cover"; a task with no picture opens the file
 *     manager's picker at once. A chosen tile is written with ws_task_cover;
 *     an uploaded picture is sent as the drawer's "Add a file" sends it
 *     (ws_attach, then tagged at the end of the description), a picked one
 *     as the paperclip's "From the file manager" sends it (ws_library_attach,
 *     a copy posted into the task's channel), then tagged the same way.
 *   PGWsTaskCover.drop(h, task, files, view, changed)
 *     Files dropped on a Board card (workspace_board_channel.js): all sent
 *     as "Add a file" sends them, the first picture chosen as the cover; the
 *     toast's "Undo" puts back the choice the task held (ws_task_cover with
 *     restore). dropTakes(), dropCard() and dragPicture() say which drags
 *     and cards take one.
 *   PGWsTaskCover.tag(h, taskId, ids)
 *     Tags files just posted at the end of the task's description; resolves
 *     to whether it was saved. The task page's "Add" uses it too.
 *   PGWsTaskCover.floatBox(h, anchor, className, label)
 *     The floating box both open: under the card, over it when there is no
 *     room; a sheet from the bottom edge under 768 px. Esc and a press
 *     outside close it and the focus goes back where it was.
 *
 * The label picker itself is the drawer's (PGWsTaskLabels.float()). The
 * pure parts (the rows, the tiles, the toast's words, which drops are
 * taken, what Undo stores) are tested in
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
            { key: 'cover', icon: 'bi-image', label: task.cover ? 'cv_change' : 'cv_select' },
            { key: 'labels', icon: 'bi-tag', label: 'cv_labels' }
        ];
    }

    // The cover row's own menu: "Add" from this device always; "Select"
    // while there is something to select from, the task's files (a count
    // not known counts as some) or the file manager.
    function choices(task, library) {
        var list = [{ key: 'add', icon: 'bi-upload', label: 'cv_choice_add' }];

        if (library || !task || (task.files_count !== 0)) {
            list.push({ key: 'select', icon: 'bi-images', label: 'cv_choice_select' });
        }

        return list;
    }

    // What "Select" opens once the task's files are read: the box of its
    // pictures when it has any, else the file manager's picker, else
    // nothing to choose from.
    function selectPlan(files, library) {
        if (tiles(files).tiles.length) {
            return 'box';
        }

        return library ? 'picker' : 'none';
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
    // again while "Show covers" is off. A dropped file that is not a
    // picture ('file', 'files') leaves the cover alone.
    function toastText(t, kind, number, hidden) {
        if ((kind === 'file') || (kind === 'files')) {
            return t((kind === 'files') ? 'cv_files_added' : 'cv_file_added', number || '');
        }

        var words = (kind === 'removed') ? t('cv_removed') : ((kind === 'changed') ? t('cv_changed') : t('cv_added', number || ''));

        return hidden && (kind !== 'removed') ? words + ' ' + t('cv_hidden') : words;
    }

    // ── A file dropped on a card: the pure parts ─────────────────────────

    // Only files dragged from the computer; a card being moved keeps the
    // columns' drop places. types is an array or a DOMStringList.
    function dropTakes(types, moving) {
        if (moving || !types) {
            return false;
        }

        if (typeof types.contains === 'function') {
            return !!types.contains('Files');
        }

        return Array.prototype.indexOf.call(types, 'Files') !== -1;
    }

    // Which cards take a drop: a task the reader may change, on the
    // channel's own Board (not a source's: a workflow table's rows, My
    // Tasks), in a channel they may write to, not on a phone, and not while
    // its last drop is still on its way.
    function dropCard(item, board) {
        board = board || {};

        return !!(item && (item.kind === 'task') && item.can_edit && board.can_post && !board.source && !board.phone && !board.busy);
    }

    // While dragging only the files' types are known: a picture among them
    // shows the cover place, else the foot line. SVG is not a picture.
    function dragPicture(items) {
        return Array.prototype.some.call(items || [], function (item) {
            return !!item && (item.kind === 'file') && /^image\/(jpeg|pjpeg|png|gif|webp|avif)$/i.test(String(item.type || ''));
        });
    }

    // Every dropped file is added; the first picture becomes the cover.
    function dropPlan(files) {
        var cover = -1;
        var count = 0;

        Array.prototype.forEach.call(files || [], function (file, index) {
            if (file && isPicture(file.name)) {
                count++;

                if (cover === -1) {
                    cover = index;
                }
            }
        });

        return { cover: cover, pictures: count };
    }

    // What "Undo" stores: the choice the task held before the drop, a
    // chosen picture, 0 (the first picture shows) or -1 (none). The task
    // read before the drop (ws_task_get) also says what its card showed:
    // with no cover shown, 0 would show the dropped picture as the first
    // one, so -1 hides it; a stored picture that no longer showed (untagged)
    // gives 0, since the check refuses a picture the task does not tag.
    function undoValue(before) {
        var value = parseInt(before && before.cover_file_id, 10);

        value = isNaN(value) ? 0 : value;

        if (!before || (before.cover === undefined) || (value < 0)) {
            return value;
        }

        if (!before.cover) {
            return -1;
        }

        return ((value > 0) && (parseInt(before.cover.file_id, 10) !== value)) ? 0 : value;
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

    // One file sent as the drawer's "Add a file" sends it: to the task's
    // channel with the task's tag for words. Resolves to the new file's id,
    // 0 when none came back; before: the files of the same drop sent already;
    // started() is handed the request (to abort it).
    function attach(h, current, taskId, file, before, onProgress, started) {
        var request = h.apiUpload('ws_attach', { task_id: taskId, task_files: before, channel_id: current.channel.id, name: file.name, body: '<#task:' + taskId + '>' }, file, file.name, onProgress);

        if (started) {
            started(request);
        }

        return request.done.then(function (data) {
            return data.file_id || 0;
        });
    }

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

    // Tags the new files at the end of the task's description, as it is
    // stored by then (ws_task_files_tagged()), asking first when the save
    // meets somebody away, as the drawer asks.
    function tagFiles(h, taskId, ids, force) {
        return h.api('ws_task_save', { task_id: taskId, add_files: ids, force: force ? 1 : 0 }).then(function (result) {
            if (!result.needs_confirm) {
                return true;
            }

            if (result.check.hard && !result.check.may_override) {
                h.ask(h.t('leave_blocks'), h.t('ok'), false, h.warningList(result.check));
                return false;
            }

            return h.ask(h.t('save_despite'), h.t('save_anyway'), true, h.warningList(result.check)).then(function (yes) {
                return yes ? tagFiles(h, taskId, ids, true) : false;
            });
        });
    }

    // Chooses a new picture as the cover, unless the card shows it already
    // (a press on the cover shown would take it off).
    function makeCover(h, taskId, fileId) {
        return h.api('ws_task_get', { task_id: taskId }).then(function (got) {
            return (tiles(got.task.files).cover === fileId) ? true : h.api('ws_task_cover', { task_id: taskId, file_id: fileId });
        });
    }

    // Adds one file to the task and makes it the cover: send(current, card)
    // posts it into the task's channel and resolves to the new file's id;
    // then it is tagged at the end of the description (a clash asks as the
    // drawer asks) and chosen, unless the card shows it already (a press on
    // the cover shown would take it off). card is the upload card, or null.
    function addAndCover(h, task, full, card, send, changed) {
        var had = false;
        var detail = full ? Promise.resolve(full) : h.api('ws_task_get', { task_id: task.id }).then(function (got) { return got.task; });

        detail.then(function (current) {
            if (!current || !current.channel) {
                throw new Error(h.t('error_generic'));
            }

            had = !tiles(current.files).none || !!current.cover;

            return send(current).then(function (fileId) {
                if (card) {
                    card.remove();
                }

                if (!fileId) {
                    return null;
                }

                return tagFiles(h, task.id, [fileId], false).then(function (saved) {
                    return saved ? fileId : null;
                });
            });
        }).then(function (fileId) {
            if (!fileId) {
                return null;
            }

            return makeCover(h, task.id, fileId).then(function () {
                say(h, had ? 'changed' : 'added', task);
                changed();
            });
        }).catch(function (error) {
            if (card) {
                card.remove();
            }

            if (error && error.aborted) {
                h.toast(h.t('upload_cancelled'), 'secondary');
            } else {
                h.fail(error);
            }
        });
    }

    // "Add": a picture of this device, sent as the drawer's "Add a file"
    // sends it, to the channel with the task's tag for words.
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
        var card = h.uploadCard(h.t('uploading'), file.name, function () {
            if (request) {
                request.xhr.abort();
            }
        });

        addAndCover(h, task, full, card, function (current) {
            return attach(h, current, task.id, file, 0, function (loaded, total) {
                card.progress(loaded, total);
            }, function (started) {
                request = started;
            });
        }, changed);
    }

    // Whether the file manager can be picked from on this screen: the one
    // picker is printed where the writing box offers it (screen.php).
    function libraryHere() {
        return !!(window.pgPicker && window.pgPicker.open);
    }

    // "From the file manager": the paperclip's picker (kind channel_file,
    // the same closed folders and refused files); the picked picture is
    // posted into the task's channel as a copy, as the paperclip posts it
    // (ws_library_attach, which checks the file again), then tagged and
    // chosen like an upload.
    function fromLibrary(h, task, full, changed) {
        if (!libraryHere()) {
            return;
        }

        window.pgPicker.open({ kind: 'channel_file', title: h.t('lib_from_manager') }).then(function (file) {
            if (!file || !file.id) {
                return;
            }

            if (!isPicture(String(file.text || file.name || ''))) {
                h.toast(h.t('cv_not_picture'), 'danger');
                return;
            }

            addAndCover(h, task, full, null, function (current) {
                return h.api('ws_library_attach', { task_id: task.id, channel_id: current.channel.id, file_id: file.id, body: '<#task:' + task.id + '>' }).then(function (data) {
                    return (data && data.file_id) || 0;
                });
            }, changed);
        });
    }

    // Files dropped on a Board card: each sent as "Add a file" sends it,
    // all tagged in one save of the description; the first picture becomes
    // the cover, and the toast's "Undo" stores the choice the task held
    // before (the files stay on the task). view draws the card's part:
    // start(picture or null), progress(loaded, total), end().
    function drop(h, task, files, view, changed) {
        var max = (h.boot().upload || {}).max || 0;
        var list = Array.prototype.slice.call(files || []).filter(function (file) {
            if (max && (file.size > max)) {
                h.toast(file.name + ': ' + h.t('file_too_large', Math.floor(max / 1048576)), 'danger');
                return false;
            }

            return true;
        });

        if (!list.length) {
            view.end();
            return;
        }

        var plan = dropPlan(list);
        var total = list.reduce(function (sum, file) { return sum + (file.size || 0); }, 0);
        var sent = 0;
        var before = null;
        var refused = null;

        view.start(plan.cover >= 0 ? list[plan.cover] : null);

        h.api('ws_task_get', { task_id: task.id }).then(function (got) {
            var current = got.task;
            var ids = [];
            var coverId = 0;

            if (!current || !current.channel) {
                throw new Error(h.t('error_generic'));
            }

            before = current;

            // One after another, so the bar reads the whole drop. A file
            // the store refuses leaves the others going: each one sent is
            // posted in the channel already and must be tagged on the task.
            return list.reduce(function (chain, file) {
                return chain.then(function () {
                    return attach(h, current, task.id, file, ids.length, function (loaded) {
                        view.progress(sent + loaded, total);
                    }).then(function (fileId) {
                        sent += file.size || 0;

                        if (fileId) {
                            ids.push(fileId);

                            if (!coverId && isPicture(file.name)) {
                                coverId = fileId;
                            }
                        }
                    }, function (error) {
                        sent += file.size || 0;

                        if (!refused) {
                            refused = new Error(file.name + ': ' + ((error && error.message) ? error.message : h.t('error_generic')));
                        }
                    });
                });
            }, Promise.resolve()).then(function () {
                if (!ids.length) {
                    return null;
                }

                return tagFiles(h, task.id, ids, false).then(function (saved) {
                    return saved ? { cover: coverId, count: ids.length } : null;
                });
            });
        }).then(function (done) {
            if (refused) {
                h.fail(refused);
            }

            if (!done) {
                view.end();
                return null;
            }

            if (!done.cover) {
                view.end();
                h.toast(toastText(h.t, (done.count > 1) ? 'files' : 'file', task.number || ''), 'success');
                changed();
                return null;
            }

            return makeCover(h, task.id, done.cover).then(function () {
                var restore = undoValue(before);

                view.end();
                h.toast(toastText(h.t, 'added', task.number || '', coversHidden()), 'success', {
                    label: h.t('cv_undo'),
                    delay: 6000,
                    onClick: function () {
                        h.api('ws_task_cover', { task_id: task.id, file_id: restore, restore: 1 }).then(function () {
                            changed();
                        }).catch(h.fail);
                    }
                });
                changed();
            });
        }).catch(function (error) {
            view.end();
            h.fail(error);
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

        box.appendChild(grid);

        if (list.rest) {
            box.appendChild(node('div', 'ws-cv-rest', t('cv_rest', list.rest)));
        }

        if (libraryHere()) {
            var library = node('button', 'ws-tr-opt ws-cv-library');

            library.type = 'button';
            library.appendChild(h.icon('bi-folder2-open', ''));
            library.appendChild(node('span', '', t('lib_from_manager')));
            library.addEventListener('click', function () {
                shell.close();
                fromLibrary(h, task, full, changed);
            });
            box.appendChild(library);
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

    // "Select": the task's pictures in the cover box; a task known to have
    // no file, or whose files hold no picture, goes to the file manager at
    // once.
    function select(h, task, anchor, changed) {
        var library = libraryHere();

        if ((task.files_count === 0) && library) {
            fromLibrary(h, task, null, changed);
            return;
        }

        h.api('ws_task_get', { task_id: task.id }).then(function (got) {
            var plan = selectPlan(got.task.files, library);

            if (plan === 'box') {
                coverBox(h, task, got.task, anchor, changed);
            } else if (plan === 'picker') {
                fromLibrary(h, task, got.task, changed);
            } else {
                h.toast(h.t('cv_no_pictures'), 'secondary');
            }
        }).catch(h.fail);
    }

    // Where the cover row's menu opens: under the card's left edge, found
    // again after a redraw; the middle of the window without one.
    function menuPoint(anchor) {
        var key = (anchor && anchor.getAttribute) ? anchor.getAttribute('data-ws-cb-card') : '';

        if (anchor && !anchor.isConnected && key) {
            anchor = document.querySelector('[data-ws-cb-card="' + key + '"]');
        }

        if (!anchor || !anchor.isConnected) {
            return { x: window.innerWidth / 2, y: window.innerHeight / 3 };
        }

        var rect = anchor.getBoundingClientRect();

        return { x: rect.left, y: rect.bottom + 6 };
    }

    // "Select a cover…": a small menu of "Add" and "Select", a sheet on a
    // phone. Add opens the chooser from the press itself, so the browser
    // lets it.
    function openCover(h, task, anchor, changed) {
        var at = menuPoint(anchor);
        var items = [{ header: h.t(task.cover ? 'cv_change' : 'cv_select').replace(/…$/, ''), sheet: true }];

        choices(task, libraryHere()).forEach(function (row) {
            items.push({ icon: row.icon, label: h.t(row.label), action: function () {
                if (row.key === 'add') {
                    choose(h, task, null, changed);
                } else {
                    select(h, task, anchor, changed);
                }
            } });
        });

        h.ctxMenu(at.x, at.y, items);
    }

    window.PGWsTaskCover = {
        rows: rows,
        tiles: tiles,
        choices: choices,
        selectPlan: selectPlan,
        toastText: toastText,
        isPicture: isPicture,
        dropTakes: dropTakes,
        dropCard: dropCard,
        dragPicture: dragPicture,
        dropPlan: dropPlan,
        undoValue: undoValue,
        drop: drop,
        tag: function (h, taskId, ids) { return tagFiles(h, taskId, ids, false); },
        open: openCover,
        floatBox: floatBox,
        close: function () { close(true); }
    };
}());
