/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - "From a Trello board" in the New channel window: the row
 * after the channel templates and its dialog in three states (Choose the
 * file, Check, Importing), talking to workspace_board_import.php in steps.
 * The board's JSON export is staged and previewed, each list takes a
 * status and each board member a team member, then the channel is made
 * with the window's fields and the cards are written a batch at a time.
 *
 * assets/js/workspace.js asks for it through window.PGWsBoardImport and
 * hands over its helpers (the page token, the window's fields, toast, the
 * channel to open). Every text comes from the #ws-config block.
 *
 * Served minified inside assets/js/workspace.min.js (pg_js_bundles());
 * after editing run `php tools/build_js.php`.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    var configNode = document.getElementById('ws-config');
    var CFG = {};

    try {
        CFG = JSON.parse((configNode && configNode.textContent) || '{}');
    } catch (error) {
        CFG = {};
    }

    var S = CFG.strings || {};
    var URL_IMPORT = (CFG.urls && CFG.urls.board_import) || '';
    var LIMITS = CFG.board_import || {};
    // The rows a part shows before "n more" opens the rest.
    var ROWS_SHOWN = 6;

    function t(key) {
        var text = Object.prototype.hasOwnProperty.call(S, key) ? String(S[key]) : key;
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

    function icon(name) {
        var node = el('i', 'bi ' + name);
        node.setAttribute('aria-hidden', 'true');
        return node;
    }

    function button(className, label) {
        var node = el('button', className, label);
        node.type = 'button';
        return node;
    }

    function clear(node) {
        while (node && node.firstChild) {
            node.removeChild(node.firstChild);
        }

        return node;
    }

    // A select of [value, label] pairs, the given value chosen.
    function select(options, value, label) {
        var node = el('select', 'pg-input pg-input-sm ws-bi-select');

        node.setAttribute('aria-label', label);

        options.forEach(function (option) {
            var item = el('option', '', option[1]);

            item.value = String(option[0]);
            item.selected = (String(option[0]) === String(value));
            node.appendChild(item);
        });

        return node;
    }

    // ── Talking to workspace_board_import.php ─────────────────────────

    function answer(json) {
        if (!json || json.status !== 'success') {
            var error = new Error((json && json.message) ? json.message : t('error_generic'));

            error.field = (json && json.field) || '';
            throw error;
        }

        return json.data || {};
    }

    function sendJson(helpers, payload) {
        payload.token = helpers.token();

        return fetch(URL_IMPORT, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        }).then(function (response) {
            return response.json().catch(function () {
                throw new Error(t('error_generic'));
            });
        }, function () {
            throw new Error(t('bi_request_failed'));
        }).then(answer);
    }

    function sendFile(helpers, file) {
        var form = new FormData();

        form.append('step', 'upload');
        form.append('token', helpers.token());
        form.append('files[]', file, file.name);

        return fetch(URL_IMPORT, { method: 'POST', credentials: 'same-origin', body: form }).then(function (response) {
            return response.json().catch(function () {
                throw new Error((response.status === 413) ? t('bi_too_large') : t('error_generic'));
            });
        }, function () {
            throw new Error(t('bi_request_failed'));
        }).then(answer);
    }

    // ── The dialog ─────────────────────────────────────────────────────

    function open(helpers) {
        var node = el('dialog', 'dialog pg-dialog-centered ws-bi-dialog md-down:dialog-fullscreen');
        var stage = '';
        var preview = null;
        var running = false;
        var finished = false;

        node.tabIndex = -1;
        node.setAttribute('data-bs-backdrop', 'static');
        node.innerHTML = '<div class="dialog-header"><h2 class="dialog-title h6"></h2><button type="button" class="btn-close" data-bs-dismiss="dialog"></button></div>'
            + '<div class="dialog-body"></div><div class="dialog-footer"></div>';
        node.querySelector('.dialog-title').textContent = t('bi_title');
        node.querySelector('.btn-close').setAttribute('aria-label', t('close'));

        var closeX = node.querySelector('.btn-close');
        var body = node.querySelector('.dialog-body');
        var footer = node.querySelector('.dialog-footer');

        function cancelButton() {
            var cancel = button('pg-button pg-button-ghost pg-button-sm', t('cancel'));

            cancel.setAttribute('data-bs-dismiss', 'dialog');
            return cancel;
        }

        // "Choose the file": one drop place that is also a button.
        function drawChoose(message) {
            clear(body);
            clear(footer);
            closeX.hidden = false;

            var input = el('input', 'visually-hidden');
            var drop = button('ws-bi-drop');
            var refusal = el('div', 'ws-bi-refusal', message || '');

            input.type = 'file';
            input.accept = '.json,application/json';
            input.tabIndex = -1;
            drop.appendChild(icon('bi-filetype-json'));
            drop.appendChild(el('b', '', t('bi_drop')));
            drop.appendChild(el('span', '', t('bi_choose')));
            refusal.hidden = !message;
            refusal.setAttribute('role', 'alert');

            drop.addEventListener('click', function () {
                input.click();
            });
            input.addEventListener('change', function () {
                if (input.files && input.files[0]) {
                    upload(input.files[0]);
                }
            });
            drop.addEventListener('dragover', function (event) {
                event.preventDefault();
                drop.classList.add('is-over');
            });
            drop.addEventListener('dragleave', function () {
                drop.classList.remove('is-over');
            });
            drop.addEventListener('drop', function (event) {
                event.preventDefault();
                drop.classList.remove('is-over');

                var files = (event.dataTransfer && event.dataTransfer.files) || [];

                if (files.length !== 1) {
                    drawChoose(t('bi_one_file'));
                    return;
                }

                upload(files[0]);
            });

            body.appendChild(input);
            body.appendChild(drop);
            body.appendChild(refusal);
            body.appendChild(el('p', 'ws-bi-how', t('bi_how', Math.max(1, Math.floor((LIMITS.max || 0) / 1048576)))));
            footer.appendChild(cancelButton());
        }

        function upload(file) {
            if (LIMITS.max && (file.size > LIMITS.max)) {
                drawChoose(t('bi_too_large'));
                return;
            }

            clear(body);
            body.appendChild(el('div', 'ws-bi-how', t('bi_reading')));

            sendFile(helpers, file).then(function (data) {
                stage = data.stage;
                preview = data;
                drawCheck('');
            }).catch(function (error) {
                drawChoose(error.message);
            });
        }

        // A part's rows: six shown, the rest behind "n more".
        function part(title, rows) {
            var box = el('div', 'ws-bi-part');
            var list = el('div', 'ws-bi-rows');

            box.appendChild(el('div', 'ws-bi-sect', title));
            rows.forEach(function (row, index) {
                row.hidden = (index >= ROWS_SHOWN);
                list.appendChild(row);
            });
            box.appendChild(list);

            if (rows.length > ROWS_SHOWN) {
                var more = button('pg-button pg-button-ghost pg-button-sm ws-bi-more', t('bi_more', rows.length - ROWS_SHOWN));

                more.addEventListener('click', function () {
                    rows.forEach(function (row) {
                        row.hidden = false;
                    });
                    more.remove();
                });
                box.appendChild(more);
            }

            return box;
        }

        function mapRow(name, count, control) {
            var row = el('div', 'ws-bi-row');
            var words = el('span', 'ws-bi-name', name);

            if (count !== '') {
                words.appendChild(el('small', '', ' ' + count));
            }

            row.appendChild(words);
            row.appendChild(control);

            return row;
        }

        // "Check": the counts, a status a list, a team member a board
        // member, the archived cards' switch, the warnings folded.
        function drawCheck(message) {
            clear(body);
            clear(footer);
            closeX.hidden = false;

            var counts = preview.counts || {};
            var pills = el('div', 'ws-bi-pills');

            // The lists below count open cards alone: archived ones are named.
            var cards = (preview.archived > 0) ? t('bi_cards_archived', counts.cards || 0, preview.archived) : t('bi_cards', counts.cards || 0);

            [t('bi_lists', counts.lists || 0), cards, t('bi_labels', counts.labels || 0), (counts.members === 1) ? t('bi_people_one') : t('bi_people', counts.members || 0), t('bi_fields', counts.fields || 0)].forEach(function (text) {
                pills.appendChild(el('span', 'ws-bi-pill', text));
            });
            body.appendChild(pills);

            var refusal = el('div', 'ws-bi-refusal', message || '');

            refusal.hidden = !message;
            refusal.setAttribute('role', 'alert');
            body.appendChild(refusal);

            var statusOptions = (preview.statuses || []).map(function (status) {
                return [status.value, status.label];
            });
            var listSelects = {};

            body.appendChild(part(t('bi_part_lists'), (preview.lists || []).map(function (list) {
                var control = select(statusOptions, list.status, list.name);

                listSelects[list.key] = control;
                return mapRow(list.name, t('bi_card_count', list.cards), control);
            })));

            var peopleOptions = [[0, t('bi_nobody')]].concat((preview.people || []).map(function (person) {
                return [person.id, person.name];
            }));
            var memberSelects = {};

            if ((preview.members || []).length) {
                body.appendChild(part(t('bi_part_people'), preview.members.map(function (member) {
                    var control = select(peopleOptions, member.person || 0, member.name);

                    memberSelects[member.key] = control;
                    return mapRow(member.name || member.username, '', control);
                })));
            }

            var archived = null;

            if (preview.archived > 0) {
                var switchRow = el('label', 'ws-bi-switch-row');

                archived = el('input', 'pg-switch');
                archived.type = 'checkbox';
                archived.checked = false;
                switchRow.appendChild(el('span', 'flex-grow-1', t('bi_archived', preview.archived)));
                switchRow.appendChild(archived);
                body.appendChild(switchRow);
            }

            if ((preview.warnings || []).length) {
                var fold = el('details', 'ws-bi-warnings');
                var summary = el('summary', '');

                summary.appendChild(icon('bi-exclamation-triangle'));
                summary.appendChild(document.createTextNode(' ' + t('bi_warnings', preview.warnings.length)));
                fold.appendChild(summary);

                var lines = el('ul', '');

                preview.warnings.forEach(function (line) {
                    lines.appendChild(el('li', '', line));
                });
                fold.appendChild(lines);
                body.appendChild(fold);
            }

            var cancel = cancelButton();
            var go = button('pg-button pg-button-fill pg-button-sm', t('bi_import'));

            go.addEventListener('click', function () {
                var lists = {};
                var members = {};

                Object.keys(listSelects).forEach(function (key) {
                    lists[key] = listSelects[key].value;
                });
                Object.keys(memberSelects).forEach(function (key) {
                    members[key] = parseInt(memberSelects[key].value, 10) || 0;
                });

                run({
                    step: 'import',
                    stage: stage,
                    lists: lists,
                    members: members,
                    archived: !!(archived && archived.checked),
                    channel: helpers.fields()
                });
            });

            footer.appendChild(cancel);
            footer.appendChild(go);
        }

        // "Importing": the bar and the count; the dialog stays until the end.
        function drawProgress(next, total) {
            clear(body);
            clear(footer);
            closeX.hidden = true;

            var bar = el('div', 'ws-bi-bar');
            var fill = el('b', '');

            bar.setAttribute('role', 'progressbar');
            bar.setAttribute('aria-valuemin', '0');
            bar.setAttribute('aria-valuemax', String(total));
            bar.setAttribute('aria-valuenow', String(next));
            fill.style.width = (total > 0 ? Math.round(next * 100 / total) : 0) + '%';
            bar.appendChild(fill);
            body.appendChild(bar);
            body.appendChild(el('div', 'ws-bi-how', t('bi_progress', next, total)));
        }

        function drawDone(data) {
            clear(body);
            clear(footer);
            closeX.hidden = false;

            var line = el('div', 'ws-bi-done');

            line.appendChild(icon('bi-check-circle-fill'));
            line.appendChild(document.createTextNode(data.text || ''));
            body.appendChild(line);

            // Tasks on days their person is away, and the plan's list of them.
            if (data.away_text) {
                var away = el('p', 'fg-secondary mt-4 mb-0', data.away_text + ' ');

                if (data.away_url) {
                    var clashes = el('a', '', t('bi_clashes'));

                    clashes.href = data.away_url;
                    away.appendChild(clashes);
                }

                body.appendChild(away);
            }

            var go = button('pg-button pg-button-fill pg-button-sm', t('bi_open'));

            go.addEventListener('click', function () {
                pgUI.dialog.get(node).hide();
            });
            footer.appendChild(go);
            go.focus();
        }

        function run(payload) {
            running = true;
            drawProgress(0, (preview.counts || {}).cards || 0);

            var step = function (request) {
                return sendJson(helpers, request).then(function (data) {
                    drawProgress(data.next || 0, data.total || 0);

                    if (!data.done) {
                        return step({ step: 'import', stage: stage });
                    }

                    return sendJson(helpers, { step: 'finish', stage: stage });
                });
            };

            step(payload).then(function (data) {
                running = false;
                finished = true;
                stage = '';
                helpers.created(data.channel_id);
                drawDone(data);
            }).catch(function (error) {
                running = false;

                // Refused before anything was written (a name already in
                // use, too many columns): back to "Check" with the reason.
                if (error.field === 'name') {
                    pgUI.dialog.get(node).hide();
                    helpers.nameRefused(error.message);
                    return;
                }

                drawCheck(error.message);
            });
        }

        document.body.appendChild(node);

        var instance = pgUI.dialog.get(node);

        pgUI.dialog.on(node, 'hide', function (event) {
            if (running && event && event.preventDefault) {
                event.preventDefault();
            }
        });
        pgUI.dialog.on(node, 'hidden', function () {
            // A stage nobody imported goes at once.
            if (stage && !finished) {
                sendJson(helpers, { step: 'discard', stage: stage }).catch(function () {});
            }

            node.remove();

            if (finished) {
                helpers.done();
            }
        });

        drawChoose('');
        instance.show();
    }

    // The row after the templates in the New channel window.
    function row(helpers) {
        var node = el('button', 'ws-tpl-card ws-bi-start');
        var badge = el('span', 'ws-tpl-icon');
        var text = el('span', 'ws-tpl-card-text');

        node.type = 'button';
        badge.style.background = 'var(--pg-tone-violet)';
        badge.appendChild(icon('bi-box-arrow-in-down'));
        text.appendChild(el('span', 'ws-tpl-card-name', t('bi_row')));
        text.appendChild(el('span', 'ws-tpl-card-desc', t('bi_row_help')));
        node.appendChild(badge);
        node.appendChild(text);
        node.appendChild(icon('bi-chevron-right'));

        node.addEventListener('click', function () {
            open(helpers);
        });

        return node;
    }

    window.PGWsBoardImport = {
        ready: !!(URL_IMPORT && LIMITS.ready),
        row: row,
        open: open
    };
})();
