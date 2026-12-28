/**
 * Pinegrap - Enterprise Website Platform
 *
 * The window "Close this day" of the Calendars screen
 * (includes/fn/calendar_day_close_html.php). The server draws what stands in
 * it (close_calendar_day.php); this script opens it, sends the ticked dates
 * and asks for one slice of the work after the other until the day is closed.
 * A lost answer is asked for again: the server knows how far it is.
 *
 * Loaded with a plain <script src> on calendars.php; no .min twin.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    var box = document.getElementById('pg_day_close');

    if (!box) {
        return;
    }

    var URL_OF = 'close_calendar_day.php';
    var TRIES = 4;
    var day = '';
    var view = '';
    var running = false;
    var stopped = false;
    var worked = false;
    var asked = 0;
    var lookTimer = 0;

    function part(name) {
        return box.querySelector('[data-dc-' + name + ']');
    }

    function show(next, html) {
        view = next;

        if (html !== undefined) {
            part('body').innerHTML = html;
        }

        box.querySelectorAll('[data-dc-views]').forEach(function (button) {
            button.hidden = button.getAttribute('data-dc-views').split(' ').indexOf(view) === -1;
            button.disabled = false;
        });
        // The cross stays away while dates go: "Stop" ends it after a slice.
        box.querySelector('.btn-close').hidden = (view === 'run');
    }

    function fail(text) {
        var line = part('error');
        line.textContent = text || '';
        line.hidden = !text;
    }

    function ticked() {
        return Array.prototype.slice.call(box.querySelectorAll('[data-dc-date]:checked')).map(function (tick) {
            return tick.value;
        });
    }

    // Settles with the answer; rejects with the server's sentence, or with
    // none when no answer came.
    function ask(action, dates) {
        var options = {credentials: 'same-origin'};
        var url = URL_OF + '?day=' + encodeURIComponent(day) + '&calendar_id=' + encodeURIComponent(box.getAttribute('data-calendar'));

        if (action !== 'show') {
            var form = new FormData();
            form.append('token', box.getAttribute('data-token'));
            form.append('day', day);
            form.append('calendar_id', box.getAttribute('data-calendar'));
            form.append('action', action);
            (dates || []).forEach(function (key) {
                form.append('dates[]', key);
            });
            options.method = 'POST';
            options.body = form;
            url = URL_OF;
        }

        return fetch(url, options).then(function (response) {
            return response.json().then(function (answer) {
                if (answer.error) {
                    throw {text: answer.error, final: response.status < 500};
                }

                return answer;
            });
        });
    }

    function open(date) {
        var number = ++asked;
        day = date;
        fail('');
        part('day').textContent = '';
        show('wait', '<p class="pg-text-2 mb-0" role="status"></p>');
        part('body').firstChild.textContent = box.getAttribute('data-loading');
        window.pgUI.dialog.show(box);

        ask('show').then(function (answer) {
            if (number === asked) {
                part('day').textContent = answer.day;
                show(answer.view, answer.html);
            }
        }, function (error) {
            if (number === asked) {
                show('wait', '');
                fail((error && error.text) || box.getAttribute('data-lost'));
            }
        });
    }

    // What closing the ticked dates does, after a tick changed.
    function look() {
        var number = ++asked;
        var dates = ticked();
        var all = part('all');
        var start = box.querySelector('[data-dc-action="start"]');
        var ticks = box.querySelectorAll('[data-dc-date]').length;

        if (all) {
            all.checked = dates.length === ticks;
            all.indeterminate = (dates.length > 0) && (dates.length < ticks);
        }

        start.disabled = true;
        clearTimeout(lookTimer);
        lookTimer = setTimeout(function () {
            ask('look', dates).then(function (answer) {
                if ((number === asked) && (view === 'pick')) {
                    fail('');
                    part('look').innerHTML = answer.html;
                    start.disabled = !dates.length;
                }
            }, function (error) {
                if ((number === asked) && (view === 'pick')) {
                    fail((error && error.text) || box.getAttribute('data-lost'));
                }
            });
        }, 250);
    }

    function draw(answer) {
        if ((view !== 'run') || !part('bar')) {
            show('run', answer.html);
            return;
        }

        var bar = part('bar');
        part('text').textContent = answer.progress.text;
        bar.setAttribute('aria-valuenow', answer.progress.percent);
        bar.firstChild.style.width = answer.progress.percent + '%';
    }

    // One request after the other. A failed one is asked for again a few
    // times, later each time; a start asked for twice joins the first.
    function work(action, dates, failed) {
        running = true;
        worked = true;

        ask(action, dates).then(function (answer) {
            if (answer.view === 'busy') {
                setTimeout(function () {
                    next(action, dates, 0);
                }, 1500);
                return;
            }

            fail('');

            if (answer.view === 'run') {
                draw(answer);
                next('step', null, 0);
                return;
            }

            running = false;
            show(answer.view, answer.html);
        }, function (error) {
            if ((error && error.final) || (failed + 1 >= TRIES)) {
                rest((error && error.text) || box.getAttribute('data-lost'));
                return;
            }

            setTimeout(function () {
                next(action, dates, failed + 1);
            }, 1000 * Math.pow(2, failed));
        });
    }

    function next(action, dates, failed) {
        if (stopped) {
            rest('');
            return;
        }

        work(action, dates, failed);
    }

    // The work rests: the window shows what is still open.
    function rest(text) {
        running = false;
        stopped = false;

        ask('show').then(function (answer) {
            show(answer.view, answer.html);
            fail(text);
        }, function () {
            show('open', '');
            fail(text || box.getAttribute('data-lost'));
        });
    }

    function leave() {
        if (running) {
            return;
        }

        window.pgUI.dialog.hide(box);

        if (worked) {
            window.location.reload();
        }
    }

    document.addEventListener('click', function (event) {
        var opener = event.target.closest ? event.target.closest('[data-pg-day-close]') : null;

        if (opener) {
            open(opener.getAttribute('data-pg-day-close'));
        }
    });

    box.addEventListener('click', function (event) {
        var button = event.target.closest('[data-dc-action]');

        if (!button || button.disabled) {
            return;
        }

        switch (button.getAttribute('data-dc-action')) {
            case 'leave':
                leave();
                break;
            case 'start':
                var dates = ticked();
                button.disabled = true;
                stopped = false;
                asked++;
                work('start', dates, 0);
                break;
            case 'go':
                button.disabled = true;
                stopped = false;
                work('step', null, 0);
                break;
            case 'stop':
                button.disabled = true;
                stopped = true;
                break;
            case 'finish':
                button.disabled = true;
                worked = true;
                ask('finish').then(leave, function (error) {
                    button.disabled = false;
                    fail((error && error.text) || box.getAttribute('data-lost'));
                });
                break;
        }
    });

    box.addEventListener('change', function (event) {
        if (event.target.matches('[data-dc-all]')) {
            box.querySelectorAll('[data-dc-date]').forEach(function (tick) {
                tick.checked = event.target.checked;
            });
            look();
        } else if (event.target.matches('[data-dc-date]')) {
            look();
        } else if (event.target.matches('[data-dc-language]')) {
            box.querySelectorAll('[data-dc-sample]').forEach(function (pane) {
                pane.hidden = pane.getAttribute('data-dc-sample') !== event.target.value;
            });
        }
    });

    // Escape never leaves the work half done unseen.
    box.addEventListener('cancel', function (event) {
        event.preventDefault();
        leave();
    });

    window.addEventListener('beforeunload', function (event) {
        if (running) {
            event.preventDefault();
            event.returnValue = '';
        }
    });
})();
