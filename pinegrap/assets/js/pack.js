/**
 * Pinegrap - Enterprise Website Platform
 *
 * Orders › Pack (pack.php): the scan field kept in focus, read from a
 * scanner (it types the code and Enter), by hand, or through the browser's
 * own barcode reader (BarcodeDetector) on a phone's camera. Without an
 * address open a code finds its order; with one each code counts one unit
 * of a line. A refused scan turns the field's row red for two seconds with
 * the reason and a low tone; a checked pack turns the screen to "Packed"
 * with what followed and "Next order" in focus; "Short…" opens the drawer
 * that closes it short. Texts come from the page (data-texts) and are
 * written with textContent only.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function () {
    'use strict';

    var root = document.getElementById('pack');

    if (!root) {
        return;
    }

    var texts = {};

    try {
        texts = JSON.parse(root.getAttribute('data-texts') || '{}');
    } catch (e) {
        texts = {};
    }

    var shipTo = root.getAttribute('data-ship-to') || '0';
    var drawn = root.getAttribute('data-drawn') || '';
    var form = root.querySelector('[data-pg-pack-scan]');
    var input = document.getElementById('pack_code');
    var answer = document.getElementById('pack_answer');
    var busy = false;
    var waiting = [];
    var refusedTimer = null;
    var audio = null;

    function post(data) {
        var body = new URLSearchParams();

        Object.keys(data).forEach(function (key) {
            body.append(key, data[key]);
        });

        // Read as it leaves: the page's keeper (pg_token_retry.js) renews a
        // token that ran out while the screen was left open and sends again.
        return window.pgPanelToken.ask(function () {
            body.set('token', window.software_token);

            return fetch('pack.php', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: body.toString()
            }).then(function (response) {
                return response.json();
            });
        });
    }

    // A short low tone for a refused scan; silent where audio is blocked.
    function tone() {
        try {
            audio = audio || new (window.AudioContext || window.webkitAudioContext)();

            var oscillator = audio.createOscillator();
            var gain = audio.createGain();

            oscillator.type = 'square';
            oscillator.frequency.value = 220;
            gain.gain.value = 0.08;
            oscillator.connect(gain);
            gain.connect(audio.destination);
            oscillator.start();
            oscillator.stop(audio.currentTime + 0.25);
        } catch (e) {
            // No sound; the red row still says it.
        }
    }

    function say(text, refused) {
        if (!answer) {
            return;
        }

        answer.textContent = text;
        form.classList.toggle('is-refused', !!refused);
        clearTimeout(refusedTimer);

        if (refused) {
            tone();
            refusedTimer = setTimeout(function () {
                form.classList.remove('is-refused');
            }, 2000);
        }
    }

    function focusField() {
        if (input && document.activeElement !== input) {
            input.focus();
        }
    }

    // A line with all of its units that are here turns green and sinks below
    // the lines still waiting; what is not in the shop is told beside it.
    function countLine(index, scanned, here, state) {
        var list = root.querySelector('[data-pg-pack-lines]');
        var line = list ? list.querySelector('[data-pg-pack-line="' + index + '"]') : null;

        if (!line) {
            return;
        }

        line.querySelector('[data-pg-pack-scanned]').textContent = String(scanned);

        line.querySelector('[data-pg-pack-of]').textContent = String(here);
        line.setAttribute('data-pg-pack-here', String(here));

        var pill = line.querySelector('[data-pg-pack-state]');

        if (pill) {
            pill.textContent = state;
            pill.classList.toggle('d-none', state === '');
        }

        if (scanned >= here) {
            line.classList.add('is-full');
            list.appendChild(line);
        }
    }

    // A closed pack: its pill (Packed, or Short), what followed as rows,
    // and "Next order" in focus. What the buyer wrote stays under it: a
    // parcel of one product closes before its card is written.
    function drawDone(rows, short) {
        var card = document.createElement('div');
        var pill = document.createElement('span');
        var list = document.createElement('ul');
        var next = document.createElement('a');
        var notes = root.querySelectorAll('[data-pg-pack-note]');
        var lines = document.createElement('ul');

        stopCamera();
        card.className = 'pg-card pg-look-pad';
        pill.className = 'pg-pill ' + (short ? 'pg-tone-rose' : 'pg-tone-teal');
        pill.textContent = short ? texts.short : texts.packed;
        card.appendChild(pill);
        list.className = 'pg-pack-done';

        rows.forEach(function (row) {
            var item = document.createElement('li');
            var mark = document.createElement('span');
            var text = document.createElement('span');

            mark.className = 'bi ' + (row.tone === 'teal' ? 'bi-check-circle pg-pack-ok' : 'bi-exclamation-triangle pg-pack-warn');
            mark.setAttribute('aria-hidden', 'true');
            text.textContent = row.text;
            item.appendChild(mark);
            item.appendChild(text);

            if (row.url) {
                var link = document.createElement('a');

                link.href = row.url;
                link.target = '_blank';
                link.rel = 'noopener';
                link.textContent = texts.print;
                item.appendChild(link);
                // Opened for printing; a blocked pop-up leaves the link.
                window.open(row.url, '_blank', 'noopener');
            }

            list.appendChild(item);
        });

        card.appendChild(list);
        next.className = 'pg-button pg-button-fill';
        next.href = 'pack.php';
        next.textContent = texts.next;
        card.appendChild(next);

        root.textContent = '';
        root.appendChild(card);
        lines.className = 'pg-pack-lines';

        Array.prototype.forEach.call(notes, function (note) {
            (note.tagName === 'LI' ? lines : root).appendChild(note);
        });

        if (notes.length) {
            card.classList.add('mb-4');
            root.appendChild(lines);
        }

        next.focus();
    }

    function drawChoices(choices) {
        var box = root.querySelector('[data-pg-pack-choices]');

        if (!box) {
            return;
        }

        box.textContent = '';

        choices.forEach(function (choice) {
            var link = document.createElement('a');

            link.className = 'pg-button pg-button-quiet';
            link.href = choice.url;
            link.textContent = choice.label;
            box.appendChild(link);
        });
    }

    // "Close the pack" stands in for "Short…" while only units that are not in
    // the shop are missing.
    function offerClose(offered) {
        var close = root.querySelector('[data-pg-pack-close]');
        var short = root.querySelector('[data-pg-pack-short-open]');

        if (close) {
            close.classList.toggle('d-none', !offered);
        }

        if (short) {
            short.classList.toggle('d-none', !!close && !!offered);
        }
    }

    // The codes still to send once an answer came: none when the screen
    // moves on (an order found, a pack closed, a reload), else those read
    // meanwhile, in the order they were read.
    function afterAnswer(queue, data, scanning) {
        if (data && (data.reload || (data.ok && (data.done || !scanning)))) {
            return [];
        }

        return queue;
    }

    // Each code empties the field, so a scanner's next code never lands
    // behind it; one read while the last is answered waits its turn.
    function read(code) {
        code = String(code || '').trim();
        input.value = '';

        if (!code) {
            return;
        }

        if (busy) {
            waiting.push(code);

            return;
        }

        busy = true;

        var scanning = shipTo !== '0';

        post(scanning ? { request: 'scan', ship_to: shipTo, code: code, drawn: drawn } : { request: 'find', code: code }).then(function (data) {
            busy = false;
            waiting = afterAnswer(waiting, data, scanning);

            if (waiting.length) {
                setTimeout(function () {
                    read(waiting.shift());
                }, 0);
            }

            if (!data || !data.ok) {
                if (data && data.reload) {
                    if (data.url) {
                        window.location.href = data.url;
                    } else {
                        window.location.reload();
                    }

                    return;
                }

                say((data && data.message) || texts.failed, true);

                return;
            }

            if (!scanning) {
                if (data.url) {
                    window.location.href = data.url;

                    return;
                }

                drawChoices(data.choices || []);

                return;
            }

            if (data.good) {
                countLine(data.line, data.scanned, data.here, data.state);
            }

            var count = root.querySelector('[data-pg-pack-count]');

            if (count) {
                count.textContent = data.count;
            }

            var waits = root.querySelector('[data-pg-pack-waits]');

            if (waits) {
                waits.textContent = data.waits;
            }

            offerClose(data.close);

            if (data.done) {
                drawDone(data.done);

                return;
            }

            say(data.text, !data.good);
        }).catch(function () {
            busy = false;
            waiting = [];
            say(texts.failed, true);
        });
    }

    // Whether a camera frame's code is read: another code at once, the same
    // code only after it left the view for half a second, so a product held
    // in front of the camera counts one unit however long it stays, and a
    // frame or two missed while it is held is no new unit.
    function cameraRead(state, code, now) {
        if (!code) {
            if (state.code && !state.goneAt) {
                state.goneAt = now;
            }

            return false;
        }

        var again = code === state.code && state.goneAt && now - state.goneAt >= 500;
        var fresh = code !== state.code || again;

        state.code = code;
        state.goneAt = 0;

        return !!fresh;
    }

    // The camera: the browser's own barcode reader, read a frame at a time.
    var cameraButton = root.querySelector('[data-pg-pack-camera]');
    var video = root.querySelector('.pg-pack-video');
    var detector = null;
    var stream = null;
    var reading = false;
    var seen = { code: '', goneAt: 0 };

    function stopCamera() {
        reading = false;
        seen = { code: '', goneAt: 0 };

        if (stream) {
            stream.getTracks().forEach(function (track) {
                track.stop();
            });
            stream = null;
        }

        if (video) {
            video.classList.add('d-none');
        }

        if (cameraButton) {
            cameraButton.setAttribute('aria-label', texts.scan);
            cameraButton.classList.remove('is-active');
        }
    }

    function readFrame() {
        if (!reading) {
            return;
        }

        detector.detect(video).then(function (codes) {
            var code = codes.length ? String(codes[0].rawValue || '') : '';

            if (cameraRead(seen, code, Date.now())) {
                read(code);
            }
        }).catch(function () {
            // A frame the reader could not take; the next one is tried.
        }).then(function () {
            if (reading) {
                setTimeout(readFrame, 250);
            }
        });
    }

    function startCamera() {
        if (!('BarcodeDetector' in window) || !navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            say(texts.no_reader, false);
            focusField();

            return;
        }

        var wanted = ['code_128', 'ean_13', 'ean_8', 'upc_a', 'upc_e', 'code_39', 'qr_code'];

        Promise.resolve(window.BarcodeDetector.getSupportedFormats ? window.BarcodeDetector.getSupportedFormats() : wanted).then(function (formats) {
            var usable = wanted.filter(function (format) {
                return formats.indexOf(format) !== -1;
            });

            if (!usable.length) {
                throw new Error('reader');
            }

            detector = new window.BarcodeDetector({ formats: usable });

            return navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false });
        }).then(function (media) {
            stream = media;
            video.srcObject = media;
            video.classList.remove('d-none');
            cameraButton.setAttribute('aria-label', texts.stop);
            cameraButton.classList.add('is-active');
            say(texts.aim, false);

            return video.play();
        }).then(function () {
            reading = true;
            readFrame();
        }).catch(function (error) {
            stopCamera();
            say(error && error.message === 'reader' ? texts.no_reader : texts.no_camera, false);
        });
    }

    if (form && input) {
        form.addEventListener('submit', function (event) {
            event.preventDefault();
            read(input.value);
        });

        // The field keeps the focus, so a scanner's keys always land in it;
        // the address list, a link and the buttons may take it for a moment.
        input.addEventListener('blur', function () {
            setTimeout(function () {
                var active = document.activeElement;

                if (!active || active === document.body) {
                    focusField();
                }
            }, 0);
        });

        focusField();
    }

    if (cameraButton && video) {
        cameraButton.addEventListener('click', function () {
            if (stream) {
                stopCamera();
                focusField();
            } else {
                startCamera();
            }
        });
    }

    // "Short…": the drawer lists the lines not full with what they miss
    // now, as the cards show it, and closes the pack short.
    var phone = window.matchMedia('(max-width: 575.98px)');
    var shortDrawer = document.getElementById('pack_short');
    var shortOpen = root.querySelector('[data-pg-pack-short-open]');

    if (shortDrawer && shortOpen && window.pgUI) {
        shortOpen.addEventListener('click', function () {
            Array.prototype.forEach.call(shortDrawer.querySelectorAll('[data-pg-pack-short-line]'), function (row) {
                var card = root.querySelector('[data-pg-pack-line="' + row.getAttribute('data-pg-pack-short-line') + '"]');
                var left = 0;

                if (card) {
                    left = parseInt(card.getAttribute('data-pg-pack-want'), 10) - parseInt(card.querySelector('[data-pg-pack-scanned]').textContent, 10);
                }

                left = Math.max(0, left || 0);
                row.classList.toggle('d-none', left === 0);
                row.querySelector('[data-pg-pack-short-left]').textContent = String(texts.missing).replace('{var:1}', String(left));

                var state = row.querySelector('[data-pg-pack-short-state]');
                var pill = card ? card.querySelector('[data-pg-pack-state]') : null;

                if (state && pill) {
                    state.textContent = pill.textContent;
                }
            });
            shortDrawer.classList.toggle('drawer-end', !phone.matches);
            shortDrawer.classList.toggle('drawer-bottom', phone.matches);
            window.pgUI.drawer.show(shortDrawer);
        });

        window.pgUI.drawer.on(shortDrawer, 'hidden', function () {
            focusField();
        });

        shortDrawer.querySelector('[data-pg-pack-short]').addEventListener('submit', function (event) {
            event.preventDefault();

            if (busy) {
                return;
            }

            var submit = event.target.querySelector('[type="submit"]');
            var data = { request: 'short', ship_to: shipTo };

            new FormData(event.target).forEach(function (value, key) {
                data[key] = value;
            });
            busy = true;
            submit.disabled = true;
            post(data).then(function (answer) {
                busy = false;
                submit.disabled = false;

                // The drawer closes before the screen changes under it.
                return Promise.resolve(window.pgUI.drawer.hide(shortDrawer)).then(function () {
                    if (answer && answer.ok) {
                        drawDone(answer.done || [], !answer.packed);
                        return;
                    }

                    if (answer && answer.reload) {
                        window.location.reload();
                        return;
                    }

                    say((answer && answer.message) || texts.failed, true);
                });
            }).catch(function () {
                busy = false;
                submit.disabled = false;
                say(texts.failed, true);
            });
        });
    }

    var closePack = root.querySelector('[data-pg-pack-close]');

    if (closePack) {
        closePack.addEventListener('click', function () {
            if (busy) {
                return;
            }

            busy = true;
            closePack.disabled = true;
            post({ request: 'short', ship_to: shipTo }).then(function (answer) {
                busy = false;
                closePack.disabled = false;

                if (answer && answer.ok) {
                    drawDone(answer.done || [], !answer.packed);
                    return;
                }

                if (answer && answer.reload) {
                    window.location.reload();
                    return;
                }

                say((answer && answer.message) || texts.failed, true);
            }).catch(function () {
                busy = false;
                closePack.disabled = false;
                say(texts.failed, true);
            });
        });
    }

    // "Finish the pack": a pack closed short opens again for its missing
    // units; one that misses nothing since a refund closes as packed.
    var reopen = root.querySelector('[data-pg-pack-reopen]');

    if (reopen) {
        reopen.addEventListener('click', function () {
            reopen.disabled = true;
            post({ request: 'reopen', ship_to: shipTo }).then(function (answer) {
                if (answer && answer.ok && answer.done) {
                    drawDone(answer.done);
                    return;
                }

                if (answer && answer.ok && answer.url) {
                    window.location.href = answer.url;
                    return;
                }

                reopen.disabled = false;
                window.alert((answer && answer.message) || texts.failed);
            }).catch(function () {
                reopen.disabled = false;
                window.alert(texts.failed);
            });
        });
    }

    var pick = root.querySelector('[data-pg-pack-pick]');

    if (pick) {
        pick.addEventListener('change', function () {
            if (/^\d+$/.test(pick.value)) {
                window.location.href = 'pack.php?ship_to=' + pick.value;
            }
        });
    }
}());
