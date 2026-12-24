/**
 * Pinegrap - Enterprise Website Platform
 *
 * Ticket check-in screen (event_check_in.php): the pick, the camera read
 * through the browser's own barcode reader (BarcodeDetector), the typed
 * code, the guest list with its filter and search, and the undo. Every action is a POST to the same
 * page, answered in JSON; texts come from the page (data-texts) and are
 * written with textContent only.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function () {
    'use strict';

    var root = document.getElementById('check_in');
    var pick = document.getElementById('check_in_pick');

    if (!root || !pick) {
        return;
    }

    var texts = {};

    try {
        texts = JSON.parse(root.getAttribute('data-texts') || '{}');
    } catch (e) {
        texts = {};
    }

    var work = document.getElementById('check_in_work');
    var counts = document.getElementById('check_in_counts');
    var video = document.getElementById('check_in_video');
    var cameraButton = document.getElementById('check_in_camera');
    var codeForm = document.getElementById('check_in_code_form');
    var codeInput = document.getElementById('check_in_code');
    var hint = document.getElementById('check_in_hint');
    var answer = document.getElementById('check_in_answer');
    var undoButton = document.getElementById('check_in_undo');
    var search = document.getElementById('check_in_search');
    var results = document.getElementById('check_in_results');
    var notes = document.getElementById('check_in_notes');
    var said = document.getElementById('check_in_said');
    var listNote = document.getElementById('check_in_list_note');
    var moreButton = document.getElementById('check_in_more');
    var reloadButton = document.getElementById('check_in_reload');
    var csvLink = document.getElementById('check_in_csv');
    var excelLink = document.getElementById('check_in_excel');
    var filters = {};

    ['all', 'not_in', 'in'].forEach(function (value) {
        filters[value] = document.getElementById('check_in_show_' + value);
    });

    var stream = null;
    var detector = null;
    var reading = false;
    var busy = false;
    var lastCode = '';
    var lastSeenAt = 0;
    var readAgainAt = 0;
    var lastTicketId = 0;
    var searchTimer = 0;
    var countsDrawn = 0;
    var show = 'all';

    // The rows on the screen by ticket id, the ticket the next page starts
    // after, and the number of the last list asked for.
    var rows = {};
    var listNext = 0;
    var listAsked = 0;
    var listClosed = false;

    // A button that takes the place of the one just pressed waits this long:
    // the second tap of a double tap would undo the check-in of the first.
    var PRESS_GAP = 1200;

    // How long a request may go without an answer: a dropped connection
    // leaves it hanging for minutes, and the queue at the door with it.
    var ANSWER_LIMIT = 10000;

    // A QR code may carry the code alone or inside a longer text: the first
    // group of twelve code letters, with or without its dashes, is the code.
    function codeFrom(raw) {
        var match = String(raw || '').toUpperCase().match(/[0-9A-Z]{4}-?[0-9A-Z]{4}-?[0-9A-Z]{4}/);

        return match ? match[0] : String(raw || '').trim();
    }

    function post(request, values) {
        var body = new URLSearchParams();
        var stop = new AbortController();
        var limit = 0;

        body.append('request', request);
        body.append('pick', pick.value);

        Object.keys(values || {}).forEach(function (name) {
            body.append(name, values[name]);
        });

        // Read as it leaves: the page's keeper (pg_token_retry.js) renews a
        // token that ran out while the screen was left open and sends again.
        var asked = window.pgPanelToken.ask(function () {
            body.set('token', window.software_token);

            return fetch(window.location.pathname, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: body,
                signal: stop.signal
            }).then(function (response) {
                return response.json().catch(function () {
                    return { ok: false, message: texts.failed };
                });
            });
        });
        var late = new Promise(function (resolve, reject) {
            limit = window.setTimeout(function () {
                stop.abort();
                reject(new Error('late'));
            }, ANSWER_LIMIT);
        });

        return Promise.race([asked, late]).then(function (data) {
            window.clearTimeout(limit);

            return data;
        }, function (error) {
            window.clearTimeout(limit);

            throw error;
        });
    }

    function showCounts(data) {
        if (data && data.counts && counts) {
            counts.textContent = data.counts.text;
            countsDrawn++;
        }
    }

    // The numbers move with the other telephones too. An answer that was
    // overtaken by a later one (a scan's) or by a new pick is dropped.
    function readCounts() {
        var asked = pick.value;
        var drawn = countsDrawn;

        if ((asked === '') || document.hidden) {
            return;
        }

        post('counts', {}).then(function (data) {
            if ((pick.value === asked) && (countsDrawn === drawn)) {
                showCounts(data);
            }
        }, function () {});
    }

    function showHint(text) {
        if (hint) {
            hint.textContent = text || '';
        }
    }

    // The answer card: the whole of it in the answer's tone, read at arm's
    // length in the sun, and in view wherever the page was scrolled to.
    function drawCard(state, title, detail, tone) {
        var pill = document.getElementById('check_in_answer_pill');

        ['gray', 'teal', 'amber', 'rose'].forEach(function (name) {
            answer.classList.toggle('pg-tone-' + name, name === tone);
        });
        pill.className = 'pg-pill pg-tone-' + tone;
        pill.textContent = state;
        document.getElementById('check_in_answer_title').textContent = title;
        document.getElementById('check_in_answer_detail').textContent = detail;
        answer.classList.remove('d-none');
        answer.scrollIntoView({ block: 'nearest' });
    }

    // Typing goes on in the code field, but on a touch screen the focus
    // would open the keyboard over the answer.
    function focusCode() {
        if (window.matchMedia('(pointer: coarse)').matches) {
            codeInput.blur();
        } else {
            codeInput.focus();
        }
    }

    // The last guest's answer goes the moment the next ticket is sent: left
    // on a slow connection it lets the next guest in as "Valid ticket".
    function showNote(state, title, detail, tone) {
        // Said once, not on every frame of the camera.
        if (!answer.classList.contains('d-none') && (document.getElementById('check_in_answer_title').textContent === title)) {
            return;
        }

        drawCard(state, title, detail, tone);
        lastTicketId = 0;

        if (undoButton) {
            undoButton.classList.add('d-none');
        }
    }

    function showAnswer(data) {
        var text = data.text || { pill: '!', title: data.message || texts.failed, detail: '', tone: 'rose' };

        drawCard(text.pill || '', text.title || '', text.detail || '', text.tone || 'gray');

        lastTicketId = (data.ticket && data.ticket.state === 'used') ? data.ticket.id : 0;

        // No answer, or a write that failed, asks for the ticket again: the
        // camera reads it after one second though it never left the view,
        // and not every frame while the connection is down.
        if (!data.text || (data.answer === 'failed')) {
            readAgainAt = Date.now() + 1000;
        }

        if (undoButton) {
            undoButton.classList.toggle('d-none', lastTicketId === 0);
        }

        if (navigator.vibrate) {
            navigator.vibrate(data.answer === 'valid' ? 120 : [80, 60, 80]);
        }

        showCounts(data);
        followRow(data);
    }

    // Resolves true once the ticket was sent and answered, false when another
    // check was still running and this one was not sent.
    function check(request, values) {
        if (busy) {
            return Promise.resolve(false);
        }

        busy = true;
        showNote('…', texts.checking, '', 'gray');

        // An answer that comes after the pick changed belongs to the old
        // pick: it and its counts are not drawn under the new one.
        var asked = pick.value;

        return post(request, values).then(function (data) {
            if (pick.value !== asked) {
                return;
            }

            showAnswer(data);
        }, function () {
            if (pick.value !== asked) {
                return;
            }

            showAnswer({ message: texts.failed });
        }).then(function () {
            busy = false;

            return true;
        });
    }

    function stopCamera() {
        reading = false;

        if (stream) {
            stream.getTracks().forEach(function (track) {
                track.stop();
            });
            stream = null;
        }

        video.classList.add('d-none');
        cameraButton.querySelector('.pg-btn-label').textContent = texts.scan;
        showHint('');
    }

    // The different ticket codes the helper sees: the camera's picture is cut
    // to a square on the screen, and a code outside it is not shown.
    function codesInView(found) {
        var width = video.videoWidth || 0;
        var height = video.videoHeight || 0;
        var side = Math.min(width, height);
        var seen = [];

        found.forEach(function (one) {
            var box = one.boundingBox;

            if (box && side && ((Math.abs(box.x + box.width / 2 - width / 2) > side / 2) || (Math.abs(box.y + box.height / 2 - height / 2) > side / 2))) {
                return;
            }

            var code = codeFrom(one.rawValue);

            if (seen.indexOf(code) === -1) {
                seen.push(code);
            }
        });

        return seen;
    }

    // The tickets page shows every code of an order: which of them this
    // guest came with is theirs to show. The answer of a ticket read just
    // now stays while the next one slides into view.
    function showSeveral(codes, now) {
        if (hint.textContent !== texts.several) {
            showHint(texts.several);
        }

        if (busy || ((codes.indexOf(lastCode) !== -1) && (now - lastSeenAt <= 2000))) {
            lastSeenAt = now;

            return;
        }

        showNote(texts.undone, texts.several, texts.several_help, 'amber');
    }

    function readFrame() {
        if (!reading) {
            return;
        }

        detector.detect(video).then(function (found) {
            var now = Date.now();
            var codes = codesInView(found);

            if (!codes.length) {
                return;
            }

            if (codes.length > 1) {
                showSeveral(codes, now);

                return;
            }

            if (hint.textContent === texts.several) {
                showHint(texts.aim);
            }

            var code = codes[0];

            // One showing of a ticket is read once, however long it is held;
            // out of view for two seconds, it is shown again.
            var held = (code === lastCode) && (now - lastSeenAt <= 2000) && !(readAgainAt && (now >= readAgainAt));

            if (held) {
                lastSeenAt = now;
            } else if (!busy) {
                lastCode = code;
                lastSeenAt = now;
                readAgainAt = 0;
                check('scan', { code: code });
            }
        }).catch(function () {
            // A frame the reader cannot take yet (the video still starting) is skipped.
        }).then(function () {
            window.setTimeout(readFrame, 250);
        });
    }

    function startCamera() {
        if (!('BarcodeDetector' in window) || !navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            showHint(texts.no_reader);
            codeInput.focus();

            return;
        }

        Promise.resolve(window.BarcodeDetector.getSupportedFormats ? window.BarcodeDetector.getSupportedFormats() : ['qr_code']).then(function (formats) {
            if (formats.indexOf('qr_code') === -1) {
                throw new Error('qr');
            }

            detector = detector || new window.BarcodeDetector({ formats: ['qr_code'] });

            return navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false });
        }).then(function (media) {
            stream = media;
            video.srcObject = media;
            video.classList.remove('d-none');
            cameraButton.querySelector('.pg-btn-label').textContent = texts.stop;
            showHint(texts.aim);
            work.scrollIntoView({ block: 'start' });

            return video.play();
        }).then(function () {
            reading = true;
            readFrame();
        }).catch(function (error) {
            stopCamera();
            showHint(error && error.message === 'qr' ? texts.no_reader : texts.no_camera);
        });
    }

    // Takes a check-in back; the button that asked waits for the answer.
    function undo(ticketId, button) {
        var asked = pick.value;

        button.disabled = true;
        post('undo', { ticket_id: String(ticketId) }).then(function (data) {
            if (pick.value !== asked) {
                return;
            }

            // The pill said "Checked in" or "Used" over "Check-in undone.".
            drawCard((data && data.undone) ? texts.undone : '!', data.message || texts.failed, '', 'gray');
            undoButton.classList.add('d-none');
            lastTicketId = 0;
            showCounts(data);
            followRow(data);
        }, function () {
            showHint(texts.failed);
        }).then(function () {
            button.disabled = false;
        });
    }

    function make(tag, classes, text) {
        var el = document.createElement(tag);

        el.className = classes;
        el.textContent = text || '';

        return el;
    }

    // A row of the list, drawn again in its place whenever its ticket
    // changes. `problem` is said in the row when a press did not go through.
    function drawRow(row, problem) {
        var drawn = rows[row.id];
        var head = make('div', 'pg-list-row-head pg-list-row-head-wrap');
        var main = make('div', 'pg-list-row-main');

        drawn.row = row;
        drawn.button = null;
        head.appendChild(make('span', 'pg-list-row-title', row.name));

        if (problem) {
            head.appendChild(make('span', 'pg-pill pg-tone-rose', '!'));
        } else if (row.pill) {
            head.appendChild(make('span', 'pg-pill pg-tone-' + row.tone, row.pill));
        }

        main.appendChild(head);

        // Whole lines, not .pg-list-row-text: that one cuts the text off after
        // two lines, and on a phone the name of who let the guest in went
        // with the rest.
        [row.of, row.came, row.note, problem].forEach(function (text) {
            if (text) {
                main.appendChild(make('div', 'pg-text-2 text-break', text));
            }
        });

        drawn.el.textContent = '';
        drawn.el.appendChild(main);

        // A void ticket has nothing to press, and a wrong check-in is taken
        // back by whoever may undo.
        if (((row.state === 'valid') && !listClosed) || ((row.state === 'used') && undoButton)) {
            var used = row.state === 'used';
            var button = make('button', 'pg-button flex-shrink-0 h-auto py-5 align-self-start pg-print-none ' + (used ? 'pg-button-ghost' : 'pg-button-quiet'), used ? texts.undo : texts.check_in);

            button.type = 'button';
            button.setAttribute('aria-label', button.textContent + ': ' + row.name + ', ' + row.of);
            button.addEventListener('click', function () {
                press(row.id);
            });
            drawn.el.appendChild(button);
            drawn.button = button;
        }
    }

    // The answer to a scan, a press or an undo moves the ticket's row where
    // it stands, and "2 of 4 checked in" on the other rows of its
    // reservation. The row stays under a filter it no longer fits, so that
    // the helper sees what the press did and can take it back.
    function followRow(data, problem) {
        var row = data && data.row;

        if (!row) {
            return;
        }

        Object.keys(rows).forEach(function (id) {
            var other = rows[id].row;

            if ((other.id !== row.id) && (other.line === row.line) && (other.came !== row.came)) {
                other.came = row.came;
                drawRow(other);
            }
        });

        if (rows[row.id]) {
            drawRow(row, problem);
        }
    }

    // A row's button checks its guest in or takes the check-in back. It has
    // its own wait: the camera goes on, and the page is not moved from under
    // the thumb.
    function press(id) {
        var drawn = rows[id];
        var undoes = drawn.row.state === 'used';
        var asked = pick.value;

        if (drawn.waiting || (Date.now() < (drawn.pressAfter || 0))) {
            return;
        }

        drawn.waiting = true;
        drawn.button.textContent = texts.checking;

        post(undoes ? 'undo' : 'check_in', { ticket_id: String(id) }).catch(function () {
            return { message: texts.failed };
        }).then(function (data) {
            data = data || {};
            drawn.waiting = false;

            if (pick.value !== asked) {
                return;
            }

            // The list was loaded again meanwhile and may have left it out.
            var now = rows[id];
            var text = data.text || {};
            var went = undoes ? (data.undone === true) : (data.answer === 'valid');
            var clear = went || (data.answer === 'used');
            var problem = clear ? '' : (data.message || [text.title, text.detail].filter(Boolean).join(' '));
            var focused = drawn.button && (document.activeElement === drawn.button);

            showCounts(data);

            if (data.row) {
                followRow(data, problem);
            } else if (now) {
                drawRow(now.row, problem || texts.failed);
            }

            if (now) {
                now.pressAfter = Date.now() + PRESS_GAP;

                if (focused && now.button) {
                    now.button.focus();
                }

                said.textContent = [now.row.name, problem || now.row.pill || texts.undone, problem ? '' : now.row.note].filter(Boolean).join(', ');
            }

            // The card above still offered to undo what the row took back.
            if (went && undoes && (lastTicketId === id)) {
                lastTicketId = 0;
                answer.classList.add('d-none');
                undoButton.classList.add('d-none');
            }

            if (!undoes && navigator.vibrate) {
                navigator.vibrate(went ? 120 : [80, 60, 80]);
            }
        });
    }

    function showListNote(text) {
        listNote.textContent = text || '';
        listNote.classList.toggle('d-none', !text);
    }

    // The list's own address: kept in the bar, and what the files hold.
    function followAddress() {
        var address = window.location.pathname + '?pick=' + encodeURIComponent(pick.value) + '&show=' + show;
        var file = address + '&q=' + encodeURIComponent(search.value.trim()) + '&csv=1';
        var excel = excelLink.querySelector('a');

        csvLink.setAttribute('href', file);

        if (excel) {
            excel.setAttribute('href', file + '&excel=1');
        }

        try {
            window.history.replaceState(null, '', address);
        } catch (e) {
            // The address keeps its old pick.
        }
    }

    // Reads the list: from the start, or the page after the last row. An
    // answer overtaken by a later question or a new pick is dropped.
    function loadList(more) {
        var asked = pick.value;
        var number = ++listAsked;

        window.clearTimeout(searchTimer);
        followAddress();
        moreButton.disabled = true;
        showListNote(texts.loading);

        post('list', { show: show, q: search.value.trim(), after: String(more ? listNext : 0) }).then(function (data) {
            if ((pick.value !== asked) || (number !== listAsked)) {
                return;
            }

            moreButton.disabled = false;

            if (!data || !data.ok) {
                showListNote((data && data.message) || texts.list_failed);

                return;
            }

            if (!more) {
                rows = {};
                results.textContent = '';
                notes.textContent = '';
                (data.notes || []).forEach(function (text) {
                    notes.appendChild(make('p', 'mb-3', text));
                });
            }

            listClosed = data.closed === true;
            listNext = data.next || listNext;

            (data.rows || []).forEach(function (row) {
                if (rows[row.id]) {
                    return;
                }

                rows[row.id] = { el: make('div', 'pg-list-row') };
                results.appendChild(rows[row.id].el);
                drawRow(row);
            });

            moreButton.classList.toggle('d-none', data.more !== true);
            showListNote(Object.keys(rows).length ? '' : data.empty);
        }, function () {
            if ((pick.value === asked) && (number === listAsked)) {
                moreButton.disabled = false;
                showListNote(texts.list_failed);
            }
        });
    }

    // Rows of another question are not left under the new one while it is
    // answered.
    function clearList() {
        rows = {};
        listNext = 0;
        results.textContent = '';
        notes.textContent = '';
        said.textContent = '';
        moreButton.classList.add('d-none');
    }

    function choose() {
        var chosen = pick.value !== '';

        // A ticket read under the last pick is read again under this one.
        lastCode = '';
        lastTicketId = 0;
        work.classList.toggle('d-none', !chosen);
        answer.classList.add('d-none');
        clearList();
        listAsked++;
        search.value = '';
        counts.textContent = '';

        if (!chosen) {
            stopCamera();

            return;
        }

        readCounts();
        loadList(false);
    }

    pick.addEventListener('change', choose);

    cameraButton.addEventListener('click', function () {
        if (stream) {
            stopCamera();
        } else {
            startCamera();
        }
    });

    codeForm.addEventListener('submit', function (event) {
        event.preventDefault();

        var code = codeFrom(codeInput.value);

        if (code === '') {
            codeInput.focus();

            return;
        }

        // A code sent while a camera scan is answered stays in the field.
        check('scan', { code: code }).then(function (ran) {
            if (ran) {
                codeInput.value = '';
            }

            focusCode();
        });
    });

    if (undoButton) {
        undoButton.addEventListener('click', function () {
            if (!lastTicketId) {
                return;
            }

            undo(lastTicketId, undoButton);
        });
    }

    search.addEventListener('input', function () {
        window.clearTimeout(searchTimer);
        searchTimer = window.setTimeout(function () {
            clearList();
            loadList(false);
        }, 300);
    });

    Object.keys(filters).forEach(function (value) {
        if (filters[value].getAttribute('aria-pressed') === 'true') {
            show = value;
        }

        filters[value].addEventListener('click', function () {
            show = value;
            Object.keys(filters).forEach(function (other) {
                filters[other].setAttribute('aria-pressed', (other === value) ? 'true' : 'false');
            });
            clearList();
            loadList(false);
        });
    });

    moreButton.addEventListener('click', function () {
        loadList(true);
    });

    // What the other doors did meanwhile.
    reloadButton.addEventListener('click', function () {
        readCounts();
        loadList(false);
    });

    document.addEventListener('visibilitychange', function () {
        if (document.hidden && stream) {
            stopCamera();
        }

        readCounts();
    });

    window.setInterval(readCounts, 15000);

    if (pick.value !== '') {
        choose();
    }
}());
