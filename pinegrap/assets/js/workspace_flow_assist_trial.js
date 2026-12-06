/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the Try tab of the flow box "Complete with an assistant": the
 * trial of its job on the first three records, nothing written
 * (includes/workspace/assist_trial.php, panel action ws_flow_assist_trial).
 * Before the start the panel says what it costs and how many records the
 * filters match; then a row for each record tried, "See the difference"
 * for a proposal, the arrow it would leave by and what the boxes after it
 * would send, what it wanted outside its permission, its tokens and time,
 * "Correct the instruction", "Next 3 records" and its job record marked
 * "Trial".
 *
 * window.PGWsFlowAssistTrial.draw(box, node, h) draws the tab into box for
 * the box node: h.K is window.PGWsKit, h.flow the flow, h.flush() saves the
 * draft first and h.toJob() opens the Job tab. Every word comes from the
 * server's answer.
 *
 * Served in assets/js/workspace_flow.min.js after workspace_flow.js
 * (includes/asset_lists/js/workspace_flow.txt); after editing run
 * `php tools/build_js.php`.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    // A row's state as the run view's badge: its tone and mark.
    var BADGES = {
        ok: ['done', 'bi-check2'],
        skip: ['skipped', 'bi-dash'],
        question: ['waiting', 'bi-question'],
        failed: ['failed', 'bi-x-lg'],
        working: ['running', 'bi-hourglass-split']
    };

    // The trial shown for each box, kept while the panel is drawn again.
    var shown = {};

    // The poll of a trial still working.
    var timer = null;

    function draw(box, node, h) {
        var K = h.K;
        var part = K.el('div', 'wsf-assist-trial d-flex flex-column gap-4 mb-5');
        var kept = shown[node.id];

        part.setAttribute('aria-live', 'polite');
        box.appendChild(part);

        if (kept && kept.trial) {
            fill(part, node, h, kept.trial);
            return;
        }

        part.appendChild(K.el('p', 'pg-text-meta mb-0', '…'));
        ask(node, h, { do: 'look' }).then(function (trial) {
            fill(part, node, h, trial);
        }).catch(function (error) {
            failed(part, h, error);
        });
    }

    function ask(node, h, data) {
        return h.K.api('ws_flow_assist_trial', Object.assign({ flow_id: h.flow.id, node_id: node.id }, data)).then(function (answer) {
            var trial = (answer && answer.trial) || {};

            shown[node.id] = { trial: trial };

            return trial;
        });
    }

    function failed(part, h, error) {
        h.K.clear(part);
        part.appendChild(h.K.el('p', 'fg-danger mb-0', (error && error.message) || h.K.t('error_generic')));
    }

    // Starts a trial after the cursor (0: the first three), the draft saved first.
    function start(part, node, h, after) {
        clearTimeout(timer);
        h.flush().then(function () {
            return ask(node, h, { do: 'start', after: after });
        }).then(function (trial) {
            fill(part, node, h, trial);
        }).catch(function (error) {
            failed(part, h, error);
        });
    }

    // Reads a trial still working again a little later, while its panel is shown.
    function poll(part, node, h, trial) {
        clearTimeout(timer);
        timer = setTimeout(function () {
            if (!part.isConnected) {
                return;
            }

            ask(node, h, { do: 'read', job_id: trial.job_id }).then(function (again) {
                if (part.isConnected) {
                    fill(part, node, h, again);
                }
            }).catch(function (error) {
                failed(part, h, error);
            });
        }, 3000);
    }

    function head(K, labels, title) {
        var row = K.el('div', 'd-flex align-items-center gap-3');
        var tile = K.el('span', 'pg-icon-tile pg-tone-amber');
        var words = K.el('div', 'd-flex flex-column');

        tile.setAttribute('aria-hidden', 'true');
        tile.appendChild(K.icon('bi-play'));
        words.appendChild(K.el('span', 'pg-text-meta text-uppercase fw-semibold', labels.kicker || ''));
        words.appendChild(K.el('strong', '', title || ''));
        row.appendChild(tile);
        row.appendChild(words);

        return row;
    }

    function badge(K, state) {
        var spec = BADGES[state] || BADGES.skip;
        var mark = K.el('span', 'wsf-run-badge wsf-run-' + spec[0]);

        mark.appendChild(K.icon(spec[1]));

        return mark;
    }

    function step(K, state, title, text) {
        var item = K.el('li', 'd-flex align-items-start gap-2 mb-3');
        var words = K.el('div', 'd-flex flex-column gap-1 text-break');

        item.appendChild(badge(K, state));
        words.appendChild(K.el('span', 'fw-semibold text-break', title));

        if (text) {
            words.appendChild(K.el('span', 'text-break', text));
        }

        item.appendChild(words);

        return { item: item, words: words };
    }

    function fill(part, node, h, trial) {
        var K = h.K;
        var labels = trial.labels || {};
        var list = K.el('ol', 'list-unstyled small mb-0');

        K.clear(part);
        part.appendChild(head(K, labels, trial.title));

        // Before the start: the cost line, the records the filters match
        // and Start the trial.
        if (!trial.job_id) {
            part.appendChild(note(K, trial.cost));

            if (trial.list) {
                list.appendChild(step(K, 'ok', labels.found, trial.found_line).item);
                part.appendChild(list);
            }

            var go = K.lookButton('pg-button pg-button-fill pg-button-sm align-self-start', labels.start, 'bi-play');

            go.disabled = trial.list && !trial.found;
            go.addEventListener('click', function () {
                go.disabled = true;
                start(part, node, h, 0);
            });
            part.appendChild(go);

            return;
        }

        if (trial.list) {
            list.appendChild(step(K, 'ok', labels.found, trial.found).item);
        }

        (trial.rows || []).forEach(function (row) {
            var one = step(K, row.state, row.title, row.text);

            if (row.change) {
                var see = K.lookButton('pg-button pg-button-ghost pg-button-sm align-self-start', labels.see, 'bi-file-diff');

                see.addEventListener('click', function () {
                    difference(h, labels, row.change);
                });
                one.words.appendChild(see);
            }

            list.appendChild(one.item);
        });

        if (trial.state === 'working') {
            list.appendChild(step(K, 'working', labels.working, '').item);
        } else if (trial.arrow) {
            list.appendChild(step(K, 'ok', trial.arrow, trial.sends).item);
        }

        part.appendChild(list);

        if (trial.error) {
            part.appendChild(K.el('p', 'fg-danger small mb-0', trial.error));
        }

        var foot = K.el('div', 'd-flex flex-wrap gap-3 pg-text-meta border-top pt-3');

        [trial.refused, trial.tokens, trial.time].forEach(function (text) {
            if (text) {
                foot.appendChild(K.el('span', '', text));
            }
        });
        part.appendChild(foot);

        if (trial.state === 'working') {
            poll(part, node, h, trial);
        } else {
            part.appendChild(buttons(part, node, h, trial, labels));
        }

        if (trial.record) {
            part.appendChild(record(K, labels, trial.record));
        }
    }

    function note(K, text) {
        var row = K.el('div', 'd-flex align-items-start gap-2 small border rounded-3 p-3');
        var mark = K.icon('bi-info-circle');

        mark.classList.add('fg-warning');
        row.appendChild(mark);
        row.appendChild(K.el('span', '', text || ''));

        return row;
    }

    // Correct the instruction (the Job tab) and Next 3 records.
    function buttons(part, node, h, trial, labels) {
        var K = h.K;
        var row = K.el('div', 'd-flex flex-wrap gap-2');
        var correct = K.lookButton('pg-button pg-button-fill pg-button-sm', labels.correct, 'bi-pencil');

        correct.addEventListener('click', function () {
            h.toJob();
        });
        row.appendChild(correct);

        var next = K.lookButton('pg-button pg-button-quiet pg-button-sm', trial.list ? labels.next : labels.again, trial.list ? 'bi-skip-forward' : 'bi-arrow-repeat');

        next.addEventListener('click', function () {
            next.disabled = true;
            start(part, node, h, Math.max(0, trial.next || 0));
        });
        row.appendChild(next);

        return row;
    }

    // The trial's job record, folded, with its "Trial" pill.
    function record(K, labels, data) {
        var fold = K.el('details', 'pg-card-inner small');
        var summary = K.el('summary', 'd-flex align-items-center gap-2 fw-semibold');
        var lines = K.el('ol', 'list-unstyled mb-0 mt-3');

        summary.appendChild(K.el('span', '', labels.record));
        summary.appendChild(K.el('span', 'pg-pill pg-tone-amber', data.trial_label));

        if (data.pill) {
            summary.appendChild(K.el('span', 'pg-pill pg-tone-' + data.pill.tone, data.pill.label));
        }

        fold.appendChild(summary);

        if (data.empty) {
            lines.appendChild(K.el('li', 'pg-text-meta', data.empty));
        }

        (data.lines || []).forEach(function (line) {
            var item = K.el('li', 'mb-1');

            if (line.time) {
                item.appendChild(K.el('span', 'pg-text-meta me-2', line.time));
            }

            item.appendChild(K.el('span', 'fw-semibold', line.text || ''));

            if (line.detail) {
                item.appendChild(K.el('span', 'pg-text-meta', ' · ' + line.detail));
            }

            lines.appendChild(item);
        });
        fold.appendChild(lines);

        return fold;
    }

    // See the difference: the proposal's drawer as the work card opens it,
    // drawn on the server (assist_diff.php), with no button to decide it.
    function difference(h, labels, changeId) {
        var K = h.K;
        var drawer = K.drawer.make('ws-assist-trial-diff', '');
        var body = drawer.querySelector('.drawer-body');

        drawer.style.width = 'min(60rem, 100vw)';
        body.setAttribute('aria-busy', 'true');
        K.drawer.show(drawer);
        K.api('ws_assist_diff', { change_id: changeId }).then(function (answer) {
            var header = drawer.querySelector('.drawer-header');
            var close = header.querySelector('.btn-close');
            var foot = drawer.querySelector('.drawer-footer');

            Array.prototype.slice.call(header.children).forEach(function (child) {
                if (child !== close) {
                    child.remove();
                }
            });
            // Server-drawn: every word was escaped in assist_diff.php.
            close.insertAdjacentHTML('beforebegin', answer.head || '');
            body.removeAttribute('aria-busy');
            body.innerHTML = answer.body || '';

            if (foot) {
                foot.classList.remove('justify-content-end');
                foot.innerHTML = answer.foot || '';
                foot.classList.toggle('d-none', !answer.foot);
            }
        }).catch(function () {
            body.removeAttribute('aria-busy');
            K.clear(body);
            body.appendChild(K.el('p', 'pg-text-2', labels.gone));
        });
    }

    window.PGWsFlowAssistTrial = { draw: draw };
}());
