/**
 * Pinegrap - Enterprise Website Platform
 *
 * The window "Move to another date" (includes/fn/event_ticket_move_html.php)
 * of View Order and Ticket check-in. The server draws what stands in it
 * (move_event_ticket.php); this script opens it for a [data-pg-ticket-move]
 * button, loads the dates again for another day and sends the move once.
 * When it closes after a move the page hears "pg:ticket-moved"; one that does
 * not take the event (preventDefault()) is loaded again.
 *
 * Loaded with a plain <script src>; no .min twin.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    var box = document.getElementById('pg_ticket_move');

    if (!box) {
        return;
    }

    var URL_OF = 'move_event_ticket.php';
    var item = '';
    var view = '';
    var asked = 0;
    var sending = false;
    var moved = false;

    function part(name) {
        return box.querySelector('[data-tm-' + name + ']');
    }

    function chosen() {
        return box.querySelector('[data-tm-date]:checked');
    }

    function show(next, html) {
        view = next;

        if (html !== undefined) {
            part('body').innerHTML = html;

            if (window.pgFields) {
                window.pgFields.init(part('body'));
            }
        }

        box.querySelectorAll('[data-tm-views]').forEach(function (button) {
            button.hidden = button.getAttribute('data-tm-views').split(' ').indexOf(view) === -1;
            button.disabled = (button.getAttribute('data-tm-action') === 'move') && !chosen();
        });
    }

    function fail(text) {
        var line = part('error');
        line.textContent = text || '';
        line.hidden = !text;

        if (text) {
            line.scrollIntoView({ block: 'nearest' });
        }
    }

    // Settles with the answer; rejects with the server's sentence, or with
    // the lost connection's when no answer came.
    function ask(url, options) {
        return fetch(url, Object.assign({ credentials: 'same-origin' }, options)).then(function (response) {
            return response.json();
        }).catch(function () {
            return { error: box.getAttribute('data-lost') };
        }).then(function (answer) {
            if (answer.error) {
                throw answer;
            }

            return answer;
        });
    }

    function open(id) {
        var number = ++asked;

        item = id;
        moved = false;
        fail('');
        show('wait', '<p class="pg-text-2 mb-0" role="status"></p>');
        part('body').firstChild.textContent = box.getAttribute('data-loading');
        window.pgUI.dialog.show(box);

        ask(URL_OF + '?item=' + encodeURIComponent(item)).then(function (answer) {
            if (number === asked) {
                show(answer.view, answer.html);
            }
        }, function (error) {
            if (number === asked) {
                show('wait', '');
                fail(error.error);
            }
        });
    }

    // The list alone, for another first day or for later dates. The date that
    // was picked stays picked while it is still listed.
    function dates(limit) {
        var number = ++asked;
        var picked = chosen() ? chosen().value : '';
        var scrolled = limit ? part('dates').firstChild.scrollTop : 0;

        part('dates').setAttribute('aria-busy', 'true');
        ask(URL_OF + '?part=dates&item=' + encodeURIComponent(item) + '&from=' + encodeURIComponent(part('from').value) + '&limit=' + encodeURIComponent(limit || '')).then(function (answer) {
            if (number !== asked) {
                return;
            }

            if (answer.view !== 'pick') {
                show(answer.view, answer.html);
                return;
            }

            part('dates').innerHTML = answer.html;
            part('dates').removeAttribute('aria-busy');
            part('dates').firstChild.scrollTop = scrolled;
            box.querySelectorAll('[data-tm-date]').forEach(function (date) {
                date.checked = date.value === picked;
            });
            show('pick');
        }, function (error) {
            if (number === asked) {
                part('dates').removeAttribute('aria-busy');
                fail(error.error);
            }
        });
    }

    function move(button) {
        var body = new FormData();
        var date = chosen();

        if (sending || !date) {
            return;
        }

        sending = true;
        asked++;
        button.disabled = true;
        fail('');
        body.append('token', window.software_token || box.getAttribute('data-token'));
        body.append('item', item);
        body.append('was', part('was').value);
        body.append('to', date.value);
        body.append('tell', part('tell').checked ? '1' : '0');

        ask(URL_OF, { method: 'POST', body: body }).then(function (answer) {
            sending = false;
            moved = true;
            show(answer.view, answer.html);
        }, function (error) {
            sending = false;
            button.disabled = false;
            fail(error.error);

            // The list is behind what others did meanwhile.
            if ((error.refused === 'full') || (error.refused === 'date')) {
                dates(0);
            }
        });
    }

    function leave() {
        if (sending) {
            return;
        }

        asked++;
        window.pgUI.dialog.hide(box);

        if (moved && box.dispatchEvent(new CustomEvent('pg:ticket-moved', { bubbles: true, cancelable: true }))) {
            window.location.reload();
        }
    }

    document.addEventListener('click', function (event) {
        var opener = event.target.closest ? event.target.closest('[data-pg-ticket-move]') : null;

        if (opener) {
            open(opener.getAttribute('data-pg-ticket-move'));
        }
    });

    box.addEventListener('click', function (event) {
        var button = event.target.closest('[data-tm-action]');

        if (!button || button.disabled) {
            return;
        }

        switch (button.getAttribute('data-tm-action')) {
            case 'leave':
                leave();
                break;
            case 'later':
                dates(button.getAttribute('data-tm-limit'));
                break;
            case 'move':
                move(button);
                break;
        }
    });

    box.addEventListener('change', function (event) {
        if (event.target.matches('[data-tm-from]')) {
            fail('');
            dates(0);
        } else if (event.target.matches('[data-tm-date]')) {
            show('pick');
        }
    });

    box.addEventListener('cancel', function (event) {
        event.preventDefault();
        leave();
    });
})();
