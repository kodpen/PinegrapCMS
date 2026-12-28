/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Site keeper's set-up (site_keeper.php): shows one step at a time,
 * fills and removes the duties' boxes, asks for the list of assistants again
 * once a test ended, sends the duties to the keeper's assistant, and sends
 * what a person allows of its plan: the switches, never the plan. Once it
 * runs: its switch, its share, and a duty gone on with or removed.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function () {
    'use strict';

    var root = document.querySelector('[data-ws-keeper-setup], [data-ws-keeper-running]');

    if (!root) {
        return;
    }

    if (root.hasAttribute('data-ws-keeper-running')) {
        running();
        return;
    }

    // Asks the panel, with the button at rest until the answer: a page to go
    // to, what was done where the page stays, or why not.
    function send(button, says, body) {
        function rest() {
            button.disabled = false;
            button.removeAttribute('aria-busy');
        }

        function failed(answer) {
            rest();
            says((answer && answer.message) || (button.getAttribute('data-lost') || root.getAttribute('data-lost')), 'theme-danger', answer);
        }

        button.disabled = true;
        button.setAttribute('aria-busy', 'true');
        window.pgTokenFetch(body).then(function (answer) {
            if (answer && (answer.status === 'success') && answer.data.html) {
                root.innerHTML = answer.data.html;
                root.querySelector('h2').focus();
            } else if (answer && (answer.status === 'success') && answer.data.said) {
                rest();
                says(answer.data.said, 'theme-success');
            } else if (answer && (answer.status === 'success')) {
                window.location.assign(answer.data.url);
            } else {
                failed(answer);
            }
        }, function () {
            failed(null);
        });
    }

    function speak(place, message, tone) {
        var line = document.createElement('div');

        line.className = tone ? 'alert ' + tone + ' small py-3 mb-0' : 'pg-text-2';
        line.textContent = message;
        place.replaceChildren.apply(place, message ? [line] : []);
    }

    // A keeper at work: a press or the switch sends its act, a question first
    // where the control holds one; a refusal puts the switch back.
    function running() {
        function act(control) {
            var field = control.getAttribute('data-field');
            var says = function (message, tone) {
                if (control.type === 'checkbox') {
                    control.checked = !control.checked;
                }

                speak(root.querySelector('[data-ws-keeper-says]'), message, tone);
                root.scrollIntoView({ block: 'start' });
            };
            var body = { action: control.getAttribute('data-ws-keeper-do'), key: control.getAttribute('data-key') || '', on: control.checked === true };

            var form = control.closest('[data-ws-keeper-form]');

            if (field) {
                body.value = document.getElementById(field).value;
            }

            (form ? form.querySelectorAll('[name]') : []).forEach(function (one) {
                body[one.name] = one.value;
            });

            if (!control.hasAttribute('data-title')) {
                send(control, says, body);
                return;
            }

            window.pgConfirm({
                title: control.getAttribute('data-title'),
                message: control.getAttribute('data-message'),
                confirmText: control.getAttribute('data-confirm'),
                variant: control.getAttribute('data-variant'),
                afterClose: true
            }).then(function (yes) {
                if (yes) {
                    send(control, says, body);
                }
            });
        }

        root.addEventListener('click', function (event) {
            var button = event.target.closest('button[data-ws-keeper-do]');

            if (button) {
                act(button);
            }
        });
        root.addEventListener('change', function (event) {
            if (event.target.matches('input[data-ws-keeper-do]')) {
                act(event.target);
            } else if (event.target.name === 'every') {
                // A daily summary has no day of the week.
                root.querySelector('[data-ws-keeper-of="day"]').hidden = event.target.value === 'daily';
            }
        });
    }

    var plan = root.querySelector('[data-ws-keeper-allow]');

    if (plan) {
        permission();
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

    // The page that waits has no duties to draw.
    if (!list) {
        return;
    }

    // The step "Permission": the switches become what is taken from the plan
    // and what the person alone turns on.
    function permission() {
        var channel = document.getElementById('ws-keeper-report-channel');

        function duties() {
            return Array.prototype.slice.call(plan.querySelectorAll('[data-ws-keeper-may]'));
        }

        function follow() {
            duties().forEach(function (card) {
                card.querySelector('[data-ws-keeper-may-body]').hidden = !card.querySelector('[data-ws-keeper-duty-on]').checked;
            });

            if (channel) {
                plan.querySelector('[data-ws-keeper-public]').hidden = !channel.selectedOptions[0].hasAttribute('data-public');
            }
        }

        function taken() {
            var off = {};

            duties().forEach(function (card) {
                var key = card.getAttribute('data-ws-keeper-may');

                if (!card.querySelector('[data-ws-keeper-duty-on]').checked) {
                    off[key] = true;
                    return;
                }

                off[key] = { areas: {}, tier3: [] };
                card.querySelectorAll('[data-off]:not(:checked)').forEach(function (box) {
                    var kind = box.getAttribute('data-off');

                    if (kind === 'areas') {
                        off[key].areas[box.getAttribute('data-name')] = 'propose';
                    } else if (kind === 'tier3') {
                        off[key].tier3.push(box.getAttribute('data-name'));
                    } else {
                        off[key][kind] = true;
                    }
                });
            });

            return { duties: off };
        }

        plan.addEventListener('change', follow);
        follow();
        root.addEventListener('click', function (event) {
            var button = event.target.closest('[data-ws-keeper-start]');
            var says = function (message, tone, answer) {
                speak(root.querySelector('[data-ws-keeper-says]'), message, tone);

                if (answer && answer.mark) {
                    plan.setAttribute('data-mark', answer.mark);
                }
            };

            if (!button) {
                return;
            }

            var left = duties().filter(function (card) {
                return card.querySelector('[data-ws-keeper-duty-on]').checked;
            });

            if (!left.length) {
                says(button.getAttribute('data-none'), 'theme-danger');
                return;
            }

            says('', '');

            var trial = plan.querySelector('[data-ws-keeper-trial]');

            send(button, says, {
                action: 'ws_site_keeper_allow',
                mark: plan.getAttribute('data-mark'),
                off: taken(),
                on: left.filter(function (card) {
                    return card.querySelector('[data-on]:checked');
                }).map(function (card) {
                    return card.getAttribute('data-ws-keeper-may');
                }),
                trial: !!(trial && trial.checked),
                report_to: document.getElementById('ws-keeper-report-to').value,
                channel_id: channel.value
            });
        });
    }

    function boxes() {
        return Array.prototype.slice.call(list.querySelectorAll('[data-ws-keeper-duty]'));
    }

    function textOf(box) {
        return box.querySelector('textarea');
    }

    function say(step, message, tone) {
        speak(root.querySelector('[data-ws-keeper-step="' + step + '"] [data-ws-keeper-says]'), message, tone);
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

        // The ready duty that follows addresses has their list under its words.
        if (ready === 'news') {
            var sources = root.querySelector('[data-ws-keeper-sources-blank]').content.firstElementChild.cloneNode(true);

            box.appendChild(sources);
            number(sources.querySelector('[data-ws-keeper-source]'));
        }

        list.appendChild(box);
        full();
        (box.querySelector('[data-ws-keeper-source] input') || textOf(box)).focus();
    }

    // A row's fields and labels under an id of their own.
    function number(row) {
        var id = 'ws-keeper-source-new-' + (++made);
        var labels = row.querySelectorAll('label');
        var fields = row.querySelectorAll('input');

        fields[0].id = labels[0].htmlFor = id;
        fields[1].id = labels[1].htmlFor = id + '-pictures';
    }

    function sourceRows(part) {
        return Array.prototype.slice.call(part.querySelectorAll('[data-ws-keeper-source]'));
    }

    function sourceAdd(part) {
        var row = sourceRows(part)[0].cloneNode(true);

        row.querySelectorAll('input').forEach(function (field) {
            field.value = field.type === 'checkbox' ? 'on' : '';
            field.checked = false;
        });
        number(row);
        part.insertBefore(row, part.lastElementChild);
        sourceFull(part);
        row.querySelector('input').focus();
    }

    // The last row stays and is emptied, so there is always one to write in.
    function sourceRemove(row) {
        var part = row.closest('[data-ws-keeper-sources]');
        var rows = sourceRows(part);

        if (rows.length > 1) {
            row.remove();
        } else {
            row.querySelector('input').value = '';
            row.querySelector('[type="checkbox"]').checked = false;
        }

        sourceFull(part);
        part.querySelector('[data-ws-keeper-source] input').focus();
    }

    function sourceFull(part) {
        part.querySelector('[data-ws-keeper-source-add]').disabled = sourceRows(part).length >= Number(part.getAttribute('data-max'));
    }

    function sourcesOf(box) {
        var out = { sources: [], pictures: [] };

        box.querySelectorAll('[data-ws-keeper-source]').forEach(function (row) {
            var url = row.querySelector('input').value.trim();

            if (url) {
                out.sources.push(url);
            }
            if (url && row.querySelector('[type="checkbox"]').checked) {
                out.pictures.push(url);
            }
        });

        return out;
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
        } else if (!box.hasAttribute('data-kept') && (textOf(box).value === chip.getAttribute('data-text')) && !sourcesOf(box).sources.length) {
            remove(box, false);
        } else {
            // The person changed its words, or it is allowed already: only its
            // own button removes it.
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
            var of = sourcesOf(box);

            return { key: box.getAttribute('data-key'), ready: box.getAttribute('data-ready'), text: textOf(box).value, sources: of.sources, pictures: of.pictures };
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

        if (duties.some(function (duty) { return (duty.ready === 'news') && !duty.sources.length; })) {
            say('2', button.getAttribute('data-source'), 'theme-danger');
            return;
        }

        say('2', button.getAttribute('data-working'), '');
        send(button, function (message, tone) {
            say('2', message, tone);
        }, {
            action: 'ws_site_keeper_ask',
            assistant: chosen(),
            duties: duties,
            quiet_start: document.getElementById('ws-keeper-quiet-start').value,
            quiet_end: document.getElementById('ws-keeper-quiet-end').value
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
        } else if (button.hasAttribute('data-ws-keeper-source-add')) {
            sourceAdd(button.closest('[data-ws-keeper-sources]'));
        } else if (button.hasAttribute('data-ws-keeper-source-remove')) {
            sourceRemove(button.closest('[data-ws-keeper-source]'));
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
    root.querySelectorAll('[data-ws-keeper-sources]').forEach(sourceFull);
})();
