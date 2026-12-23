/**
 * Pinegrap - Enterprise Website Platform
 *
 * Ticket check-in screen (event_check_in.php): the pick, the camera read
 * through the browser's own barcode reader (BarcodeDetector), the typed
 * code, the name search and the undo. Every action is a POST to the same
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
        refreshSearch();
    }

    // An open name search is read again, so its rows follow a check-in or
    // an undo made beside it.
    function refreshSearch() {
        if (search && (search.value.trim().length >= 2)) {
            runSearch();
        }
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
    function undo(ticketId, whose, button) {
        button.disabled = true;
        post('undo', { ticket_id: String(ticketId) }).then(function (data) {
            // The pill said "Checked in" or "Used" over "Check-in undone.".
            drawCard((data && data.undone) ? texts.undone : '!', data.message || texts.failed, whose, 'gray');
            undoButton.classList.add('d-none');
            lastTicketId = 0;
            showCounts(data);
            refreshSearch();
        }, function () {
            showHint(texts.failed);
        }).then(function () {
            button.disabled = false;
        });
    }

    function drawResults(list, more) {
        results.textContent = '';

        if (!list.length) {
            var none = document.createElement('p');

            none.className = 'pg-text-2 mb-0';
            none.textContent = texts.none;
            results.appendChild(none);

            return;
        }

        list.forEach(function (ticket) {
            var row = document.createElement('div');
            var main = document.createElement('div');
            var head = document.createElement('div');
            var name = document.createElement('span');
            var meta = document.createElement('div');

            row.className = 'pg-list-row';
            main.className = 'pg-list-row-main';
            head.className = 'pg-list-row-head pg-list-row-head-wrap';
            name.className = 'pg-list-row-title';
            meta.className = 'pg-list-row-text';
            name.textContent = ticket.name;
            meta.textContent = ticket.of + ' · ' + ticket.order;
            head.appendChild(name);

            if (ticket.state === 'used') {
                var pill = document.createElement('span');

                pill.className = 'pg-pill pg-tone-amber';
                pill.textContent = texts.checked_in;
                head.appendChild(pill);

                // A wrong check-in is found out later, when the right guest
                // comes: its row takes it back too.
                if (undoButton) {
                    var back = document.createElement('button');

                    back.type = 'button';
                    back.className = 'pg-button pg-button-ghost pg-button-sm';
                    back.textContent = texts.undo;
                    back.addEventListener('click', function () {
                        undo(ticket.id, ticket.name + ' · ' + ticket.of, back);
                    });
                    head.appendChild(back);
                }
            } else {
                var button = document.createElement('button');

                button.type = 'button';
                button.className = 'pg-button pg-button-quiet pg-button-sm';
                button.textContent = texts.check_in;
                button.addEventListener('click', function () {
                    button.disabled = true;
                    check('check_in', { ticket_id: String(ticket.id) }).then(function () {
                        button.disabled = false;
                    });
                });
                head.appendChild(button);
            }

            main.appendChild(head);
            main.appendChild(meta);
            row.appendChild(main);
            results.appendChild(row);
        });

        if (more) {
            var rest = document.createElement('p');

            rest.className = 'pg-text-2 mt-3 mb-0';
            rest.textContent = texts.more;
            results.appendChild(rest);
        }
    }

    function runSearch() {
        var q = search.value.trim();

        if (q.length < 2) {
            results.textContent = '';

            return;
        }

        var asked = pick.value;

        post('search', { q: q }).then(function (data) {
            if (pick.value !== asked) {
                return;
            }

            if (data && data.ok) {
                drawResults(data.results || [], data.more === true);
            }
        }, function () {
            showHint(texts.failed);
        });
    }

    function choose() {
        var chosen = pick.value !== '';

        // A ticket read under the last pick is read again under this one.
        lastCode = '';
        lastTicketId = 0;
        work.classList.toggle('d-none', !chosen);
        answer.classList.add('d-none');
        results.textContent = '';
        search.value = '';
        counts.textContent = '';

        if (!chosen) {
            stopCamera();

            return;
        }

        try {
            window.history.replaceState(null, '', window.location.pathname + '?pick=' + encodeURIComponent(pick.value));
        } catch (e) {
            // The address keeps its old pick.
        }

        readCounts();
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

            undo(lastTicketId, '', undoButton);
        });
    }

    search.addEventListener('input', function () {
        window.clearTimeout(searchTimer);
        searchTimer = window.setTimeout(runSearch, 300);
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
