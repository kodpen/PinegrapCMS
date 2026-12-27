/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Site keeper's set-up (site_keeper.php): shows one step at a time,
 * fills and removes the duties' boxes, asks for the list of assistants again
 * once a test ended, and sends the duties to the keeper's assistant.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function () {
    'use strict';

    var root = document.querySelector('[data-ws-keeper-setup]');

    if (!root) {
        return;
    }

    var list = root.querySelector('[data-ws-keeper-duties]');
    var made = 0;

    var waiting = root.querySelector('[data-ws-keeper-waiting]');

    // An agent works out the plan: drawn again once it answered.
    if (waiting) {
        window.setInterval(function () {
            if (document.hidden) {
                return;
            }

            window.pgTokenFetch({ action: 'ws_site_keeper_question' }).then(function (answer) {
                if (answer && (answer.status === 'success') && (!answer.data.waits || (String(answer.data.id) !== waiting.getAttribute('data-ws-keeper-waiting')))) {
                    window.location.reload();
                }
            }, function () {});
        }, 15000);
    }

    // The step 3 is drawn by the server and has none of the rest.
    if (!list) {
        return;
    }

    function boxes() {
        return Array.prototype.slice.call(list.querySelectorAll('[data-ws-keeper-duty]'));
    }

    function textOf(box) {
        return box.querySelector('textarea');
    }

    function say(step, message, tone) {
        var place = root.querySelector('[data-ws-keeper-step="' + step + '"] [data-ws-keeper-says]');
        var line = document.createElement('div');

        line.className = tone ? 'alert ' + tone + ' small py-3 mb-0' : 'pg-text-2';
        line.textContent = message;
        place.replaceChildren.apply(place, message ? [line] : []);
    }

    function show(step) {
        root.querySelectorAll('[data-ws-keeper-step]').forEach(function (section) {
            section.hidden = (section.getAttribute('data-ws-keeper-step') !== step);
        });
        root.querySelectorAll('.pg-steps > li').forEach(function (item, at) {
            item.classList.toggle('is-done', at + 1 < Number(step));

            if (at + 1 === Number(step)) {
                item.setAttribute('aria-current', 'step');
            } else {
                item.removeAttribute('aria-current');
            }
        });

        held();

        var title = root.querySelector('[data-ws-keeper-step="' + step + '"] h2');

        title.focus({ preventScroll: true });
        root.scrollIntoView({ block: 'nearest' });
    }

    function full() {
        root.querySelector('[data-ws-keeper-own]').disabled = (boxes().length >= Number(list.getAttribute('data-max')));
    }

    function add(ready, label, text) {
        if (boxes().length >= Number(list.getAttribute('data-max'))) {
            return;
        }

        var box = root.querySelector('[data-ws-keeper-blank]').content.firstElementChild.cloneNode(true);
        var name = box.querySelector('label');
        var id = 'ws-keeper-duty-new-' + (++made);

        box.setAttribute('data-ready', ready);
        name.htmlFor = id;
        name.textContent = label || name.textContent;
        textOf(box).id = id;
        textOf(box).value = text;
        list.appendChild(box);
        full();
        textOf(box).focus();
    }

    function remove(box, focus) {
        var chip = root.querySelector('[data-ws-keeper-ready="' + box.getAttribute('data-ready') + '"]');

        box.remove();
        full();

        if (chip) {
            chip.setAttribute('aria-pressed', 'false');
        }
        if (focus) {
            (chip || root.querySelector('[data-ws-keeper-own]')).focus();
        }
    }

    function pick(chip) {
        var key = chip.getAttribute('data-ws-keeper-ready');
        var box = boxes().find(function (one) {
            return one.getAttribute('data-ready') === key;
        });

        if (!box) {
            add(key, chip.textContent, chip.getAttribute('data-text'));
            chip.setAttribute('aria-pressed', String(boxes().some(function (one) {
                return one.getAttribute('data-ready') === key;
            })));
        } else if (textOf(box).value === chip.getAttribute('data-text')) {
            remove(box, false);
        } else {
            // The person changed its words: only its own button removes it.
            textOf(box).focus();
        }
    }

    function chosen() {
        var radio = root.querySelector('[name="ws_keeper_assistant"]:checked');

        return radio ? radio.value : '';
    }

    // The ready duties the chosen assistant cannot do are named, not offered;
    // one that was picked for another assistant stays until its box is removed.
    function held() {
        var radio = root.querySelector('[name="ws_keeper_assistant"]:checked');
        var keys = ((radio && radio.getAttribute('data-cannot')) || '').split(' ');
        var line = root.querySelector('[data-ws-keeper-cannot]');
        var names = [];

        root.querySelectorAll('[data-ws-keeper-ready]').forEach(function (chip) {
            var not = keys.indexOf(chip.getAttribute('data-ws-keeper-ready')) !== -1;

            chip.disabled = not;

            if (not) {
                names.push(chip.textContent);
            }
        });
        line.hidden = !names.length;
        line.textContent = line.getAttribute('data-text').replace('{duties}', names.join(', '));

        return keys;
    }

    function ask(button) {
        var duties = boxes().map(function (box) {
            return { key: box.getAttribute('data-key'), ready: box.getAttribute('data-ready'), text: textOf(box).value };
        }).filter(function (duty) {
            return duty.text.trim() !== '';
        });

        var not = held();

        if (duties.some(function (duty) { return duty.ready && (not.indexOf(duty.ready) !== -1); })) {
            say('2', root.querySelector('[data-ws-keeper-cannot]').textContent, 'theme-danger');
            return;
        }

        if (!duties.length) {
            say('2', button.getAttribute('data-empty'), 'theme-danger');
            return;
        }

        function failed(message) {
            button.disabled = false;
            button.removeAttribute('aria-busy');
            say('2', message || button.getAttribute('data-lost'), 'theme-danger');
        }

        button.disabled = true;
        button.setAttribute('aria-busy', 'true');
        say('2', button.getAttribute('data-working'), '');
        window.pgTokenFetch({
            action: 'ws_site_keeper_ask',
            assistant: chosen(),
            duties: duties,
            quiet_start: document.getElementById('ws-keeper-quiet-start').value,
            quiet_end: document.getElementById('ws-keeper-quiet-end').value
        }).then(function (answer) {
            if (answer && (answer.status === 'success')) {
                window.location.assign(answer.data.url);
            } else {
                failed(answer && answer.message);
            }
        }, function () {
            failed('');
        });
    }

    root.addEventListener('click', function (event) {
        var button = event.target.closest('button');

        if (!button) {
            return;
        }

        if (button.hasAttribute('data-ws-keeper-go')) {
            if ((button.getAttribute('data-ws-keeper-go') === '1') || chosen()) {
                show(button.getAttribute('data-ws-keeper-go'));
            } else {
                say('1', button.getAttribute('data-none'), 'theme-danger');
            }
        } else if (button.hasAttribute('data-ws-keeper-ready')) {
            pick(button);
        } else if (button.hasAttribute('data-ws-keeper-own')) {
            add('', '', '');
        } else if (button.hasAttribute('data-ws-keeper-remove')) {
            remove(button.closest('[data-ws-keeper-duty]'), true);
        } else if (button.hasAttribute('data-ws-keeper-ask')) {
            ask(button);
        } else if (button.hasAttribute('data-ws-keeper-test')) {
            var place = document.getElementById(button.getAttribute('aria-controls'));
            var run = place.querySelector('[data-ws-model-test-do="run"]:not([disabled])');

            place.hidden = false;
            button.hidden = true;
            button.setAttribute('aria-expanded', 'true');

            if (run) {
                run.focus();
                run.click();
            }
        } else if (button.getAttribute('data-ws-model-test-do') === 'model') {
            // Its model is a field of its settings, which are not here.
            window.location.assign(button.closest('[data-settings]').getAttribute('data-settings'));
        }
    });

    // An assistant that passed its test moves to those that can be chosen; one
    // that failed keeps its card, which says why. The other tests of the page
    // go on, so the list is drawn again only when none runs.
    document.addEventListener('ws-model-test-done', function () {
        var place = root.querySelector('[data-ws-keeper-assistants]');

        if (place.querySelector('[data-ws-model-test-running]')) {
            return;
        }

        window.pgTokenFetch({ action: 'ws_site_keeper_assistants', assistant: chosen() }).then(function (answer) {
            var next = document.createElement('div');

            next.innerHTML = (answer && (answer.status === 'success')) ? answer.data.html : '';

            if (next.querySelectorAll('[name="ws_keeper_assistant"]').length > place.querySelectorAll('[name="ws_keeper_assistant"]').length) {
                place.innerHTML = next.innerHTML;
                say('1', '', '');
            }
        }, function () {});
    });

    full();
    held();
})();
