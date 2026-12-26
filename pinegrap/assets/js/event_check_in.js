/**
 * Pinegrap - Enterprise Website Platform
 *
 * Ticket check-in screen (event_check_in.php): the pick, the camera read
 * through the scanner (PgQrScan, pg_qr_scan.js), the typed code, the guest
 * list with its filter and search, and the undo. Every action is a POST to
 * the same page, answered in JSON; texts come from the page (data-texts) and
 * are written with textContent only.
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
    var member = document.getElementById('check_in_member');
    var moreButton = document.getElementById('check_in_more');
    var reloadButton = document.getElementById('check_in_reload');
    var csvLink = document.getElementById('check_in_csv');
    var excelLink = document.getElementById('check_in_excel');
    var entriesCard = document.getElementById('check_in_entries_card');
    var entriesBox = document.getElementById('check_in_entries');
    var entriesList = document.getElementById('check_in_entries_list');
    var dayOver = document.getElementById('check_in_day_over');
    var dayOpen = document.getElementById('check_in_day_open');
    var filters = {};

    ['all', 'not_in', 'in'].forEach(function (value) {
        filters[value] = document.getElementById('check_in_show_' + value);
    });

    var busy = false;
    var lastTicketId = 0;
    var searchTimer = 0;
    var countsDrawn = 0;
    var entriesAt = -1;
    var newDay = null;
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

            if (data && (data.code === 'day') && (body.get('pick') === pick.value)) {
                showDayOver(data);
            }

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
            drawEntries(data.counts.entries || [], data.counts.at);

            if (data.counts.day) {
                offerDay(data.counts.day, data.counts.day_text);
            }
        }
    }

    // The day's entries, how many of each came. The strip goes to the entry
    // of now when that changes, and stays where the helper moved it between.
    function drawEntries(entries, at) {
        var moved = at !== entriesAt;
        var now = null;

        entriesCard.classList.toggle('d-none', !entries.length);
        entriesList.textContent = '';
        entriesAt = entries.length ? at : -1;

        entries.forEach(function (entry, i) {
            var item = make('li', 'pg-card-inner flex-shrink-0 px-3 py-2');
            var value = make('div', 'pg-figure-value', String(entry.in));

            if (entry.hour) {
                item.appendChild(make('div', 'pg-figure-label', entry.hour));
            }

            value.setAttribute('aria-hidden', 'true');
            value.appendChild(make('small', '', ' / ' + entry.sold));
            item.appendChild(value);
            item.appendChild(make('span', 'visually-hidden', texts.entry_in.replace('{var:1}', entry.in).replace('{var:2}', entry.sold)));

            if (entry.title) {
                item.appendChild(make('div', 'pg-figure-note text-truncate', entry.title));
            }

            if (i === at) {
                item.setAttribute('aria-current', 'time');
                item.classList.add('pg-chosen');
                now = item;
            }

            entriesList.appendChild(item);
        });

        // Only once every entry stands: until then the last one is as far as the box can go.
        if (now && moved) {
            entriesBox.scrollLeft = now.offsetLeft - entriesList.offsetLeft;
        }
    }

    // The page was left open past the end of its day: nothing more is
    // checked in under it, and the new day is one press away.
    function showDayOver(data) {
        scanner.stop();
        work.classList.add('d-none');
        counts.textContent = '';
        offerDay(data.day, data.message);
    }

    function offerDay(day, message) {
        newDay = day || null;
        document.getElementById('check_in_day_over_text').textContent = message;
        dayOpen.classList.toggle('d-none', !newDay);
        dayOver.classList.remove('d-none');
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
    function drawCard(state, title, detail, tone, awaiting, timing) {
        var pill = document.getElementById('check_in_answer_pill');
        var timingPill = document.getElementById('check_in_answer_timing');
        var awaitingPill = document.getElementById('check_in_answer_awaiting');

        ['gray', 'teal', 'amber', 'rose'].forEach(function (name) {
            answer.classList.toggle('pg-tone-' + name, name === tone);
        });
        pill.className = 'pg-pill pg-tone-' + tone;
        pill.textContent = state;
        timingPill.textContent = timing || '';
        timingPill.classList.toggle('d-none', !timing);
        awaitingPill.textContent = awaiting || '';
        awaitingPill.classList.toggle('d-none', !awaiting);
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

        drawCard(text.pill || '', text.title || '', text.detail || '', text.tone || 'gray', text.awaiting, text.timing);

        lastTicketId = (data.ticket && data.ticket.state === 'used') ? data.ticket.id : 0;

        // No answer, or a write that failed, asks for the ticket again: the
        // camera reads it after one second though it never left the view,
        // and not every frame while the connection is down.
        if (!data.text || (data.answer === 'failed')) {
            scanner.again(1000);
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

    // The button and the line under the camera follow the scanner.
    function followCamera(state, reason) {
        cameraButton.querySelector('.pg-btn-label').textContent = (state === 'off') ? texts.scan : texts.stop;
        showHint((state === 'on') ? texts.aim : ((state === 'opening') ? texts.loading : (texts.camera || {})[reason]));

        // The typed code is the way then.
        if (reason) {
            focusCode();
        }
    }

    // The tickets page shows every code of an order: which of them this
    // guest came with is theirs to show. The answer of a ticket read just
    // now stays while the next one slides into view.
    function showSeveral(codes, beside) {
        if (!codes.length) {
            showHint(texts.aim);

            return;
        }

        if (hint.textContent !== texts.several) {
            showHint(texts.several);
        }

        if (!busy && !beside) {
            showNote(texts.undone, texts.several, texts.several_help, 'amber');
        }
    }

    var scanner = window.PgQrScan.on(video, {
        code: codeFrom,
        found: function (code) {
            if (busy) {
                return false;
            }

            check('scan', { code: code });

            return true;
        },
        several: showSeveral,
        state: followCamera
    });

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
        // Together, so that two of them wrap under the name side by side.
        var marks = make('span', 'd-flex flex-wrap gap-1');

        drawn.row = row;
        drawn.button = null;
        head.appendChild(make('span', 'pg-list-row-title', row.name));

        if (problem) {
            marks.appendChild(make('span', 'pg-pill pg-tone-rose', '!'));
        } else if (row.pill) {
            marks.appendChild(make('span', 'pg-pill pg-tone-' + row.tone, row.pill));
        }

        // The order's payment has not come: a mark beside the guest, which
        // changes nothing about the row's button.
        if (row.awaiting) {
            marks.appendChild(make('span', 'pg-pill pg-tone-gray', row.awaiting));
        }

        if (marks.children.length) {
            head.appendChild(marks);
        }

        main.appendChild(head);

        // Whole lines, not .pg-list-row-text: that one cuts the text off after
        // two lines, and on a phone the name of who let the guest in went
        // with the rest.
        [row.entry, row.of, row.came, row.note, problem].forEach(function (text) {
            if (text) {
                main.appendChild(make('div', 'pg-text-2 text-break', text));
            }
        });

        // The whole reservation goes (pg_ticket_move.js): also from a date
        // that was taken off the calendar, whose guests need another one.
        if (row.move) {
            var mover = make('button', 'pg-button pg-button-ghost pg-button-sm mt-2 pg-print-none', '');
            var icon = make('span', 'bi bi-calendar-event', '');

            icon.setAttribute('aria-hidden', 'true');
            mover.type = 'button';
            mover.setAttribute('data-pg-ticket-move', row.line);
            mover.setAttribute('aria-label', texts.move + ': ' + row.name + ', ' + row.of);
            mover.appendChild(icon);
            mover.appendChild(make('span', '', texts.move));
            main.appendChild(mover);
        }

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
                other.move = row.move && (other.state === 'valid');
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

                said.textContent = [now.row.name, problem || now.row.pill || texts.undone, problem ? '' : now.row.note, now.row.awaiting].filter(Boolean).join(', ');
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

    // Whoever holds the typed text as their member number: a card under the
    // guests, which are the first answer, and nothing to press on it. The
    // box around it stays on the page, so that a screen reader reads it out.
    function drawMember(found) {
        member.textContent = '';

        if (!found) {
            return;
        }

        var card = make('div', 'pg-card-inner mt-3');

        if (found.note) {
            card.appendChild(make('div', 'pg-card-inner-row pg-text-2', found.note));
        }

        found.rows.forEach(function (row) {
            var line = make('div', 'pg-card-inner-row');
            var text = make('div', 'flex-grow-1');

            text.appendChild(make('div', 'pg-list-row-title', row.name));
            text.appendChild(make('div', 'pg-text-2' + (row.ended ? ' fg-danger' : ''), row.end));
            line.appendChild(text);
            line.appendChild(make('span', 'pg-pill flex-shrink-0 pg-tone-' + row.tone, row.pill));
            card.appendChild(line);
        });

        member.appendChild(make('h3', 'pg-field-label mt-5 mb-0', found.title));
        member.appendChild(card);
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
                drawMember(data.member);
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
        drawMember(null);
        moreButton.classList.add('d-none');
    }

    function choose() {
        var chosen = pick.value !== '';

        // A ticket read under the last pick is read again under this one.
        scanner.forget();
        lastTicketId = 0;
        work.classList.toggle('d-none', !chosen);
        answer.classList.add('d-none');
        clearList();
        listAsked++;
        search.value = '';
        counts.textContent = '';
        dayOver.classList.add('d-none');
        drawEntries([], -1);

        if (!chosen) {
            scanner.stop();

            return;
        }

        readCounts();
        loadList(false);
    }

    pick.addEventListener('change', choose);

    dayOpen.addEventListener('click', function () {
        var option = pick.options[pick.selectedIndex];

        option.value = newDay.value;
        option.textContent = newDay.label + ' — ' + newDay.detail;
        choose();
        pick.focus();
    });

    cameraButton.addEventListener('click', function () {
        if (scanner.wanted()) {
            scanner.stop();
        } else {
            scanner.start();
            work.scrollIntoView({ block: 'start' });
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

    // A reservation went to another date: its guests leave this list.
    document.addEventListener('pg:ticket-moved', function (event) {
        event.preventDefault();
        readCounts();
        loadList(false);
    });

    document.addEventListener('visibilitychange', readCounts);

    window.setInterval(readCounts, 15000);

    if (pick.value !== '') {
        choose();
    }
}());
