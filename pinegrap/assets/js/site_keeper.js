/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Site keeper's set-up (site_keeper.php): shows one step at a time,
 * fills and removes the duties' boxes, asks for the list of assistants again
 * once a test ended, sends the duties to the keeper's assistant, and sends
 * what a person allows of its plan: the switches, never the plan. Once it
 * runs: its switch, its share, a duty started, told, gone on with or removed.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function () {
    'use strict';

    var root = document.querySelector('[data-ws-keeper-setup], [data-ws-keeper-running]');
    var left = document.querySelector('[data-ws-keeper-left]');

    if (left) {
        removed(left);
    }

    if (!root) {
        return;
    }

    if (root.hasAttribute('data-ws-keeper-running')) {
        running();
        return;
    }

    // What a removed keeper left: read as its fold opens, on every state of
    // the screen.
    function removed(card) {
        function says(message, tone) {
            speak(card.querySelector('[data-ws-keeper-left-says]'), message, tone);
        }

        function ask(body, button, done) {
            if (button) {
                button.disabled = true;
            }

            window.pgTokenFetch(body).then(function (answer) {
                if (button) {
                    button.disabled = false;
                }

                if (answer && (answer.status === 'success')) {
                    done(answer.data);
                } else {
                    says((answer && answer.message) || card.getAttribute('data-lost'), 'theme-danger');
                }
            }, function () {
                if (button) {
                    button.disabled = false;
                }

                says(card.getAttribute('data-lost'), 'theme-danger');
            });
        }

        // The file comes as text and is handed over as one.
        function file(data) {
            var link = document.createElement('a');

            link.href = window.URL.createObjectURL(new window.Blob([data.text], { type: 'text/plain;charset=utf-8' }));
            link.download = data.name;
            document.body.appendChild(link);
            link.click();
            link.remove();
            window.setTimeout(function () {
                window.URL.revokeObjectURL(link.href);
            }, 1000);
        }

        card.addEventListener('toggle', function (event) {
            var one = event.target;

            if (one.open && one.matches('[data-ws-keeper-left-one]') && !one.hasAttribute('data-read')) {
                ask({ action: 'ws_site_keeper_left', key: one.getAttribute('data-ws-keeper-left-one') }, null, function (data) {
                    one.setAttribute('data-read', '');
                    one.querySelector('[data-ws-keeper-left-body]').innerHTML = data.html;
                });
            }
        }, true);

        card.addEventListener('click', function (event) {
            var button = event.target.closest('button');
            var one = button && button.closest('[data-ws-keeper-left-one]');
            var body;

            if (!one) {
                return;
            }

            body = { key: one.getAttribute('data-ws-keeper-left-one') };

            if (button.hasAttribute('data-ws-keeper-left-runs')) {
                body.action = 'ws_site_keeper_left_runs';
                body.before = button.getAttribute('data-ws-keeper-left-runs');
                ask(body, button, function (data) {
                    var next = document.createElement('div');
                    var first;

                    next.innerHTML = data.html;
                    first = next.querySelector('summary');
                    button.closest('[data-ws-keeper-left-older]').replaceWith.apply(button.closest('[data-ws-keeper-left-older]'), Array.prototype.slice.call(next.childNodes));

                    if (first) {
                        first.focus();
                    }
                });
            } else if (button.hasAttribute('data-ws-keeper-left-do')) {
                body.action = button.getAttribute('data-ws-keeper-left-do');
                ask(body, button, function (data) {
                    if (data.url) {
                        window.location.assign(data.url);
                    } else {
                        file(data);
                    }
                });
            }
        });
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
            if (answer && (answer.status === 'success') && answer.data.part) {
                part(answer.data);
            } else if (answer && (answer.status === 'success') && answer.data.html) {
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

    // One card of a running keeper drawn anew, its folds open as they were.
    function part(data) {
        var card = root.querySelector('[data-ws-keeper-part="' + data.part + '"]');
        var open = Array.prototype.map.call(card.querySelectorAll('details[open]'), function (one) {
            return one.id;
        });
        var next = document.createElement('div');

        next.innerHTML = data.html;
        next = next.firstElementChild;
        next.querySelectorAll('details').forEach(function (one) {
            one.open = open.indexOf(one.id) !== -1;
        });
        card.replaceWith(next);
        next.querySelector('h2').focus({ preventScroll: true });
        speak(root.querySelector('[data-ws-keeper-says]'), data.said, 'theme-success');
    }

    function speak(place, message, tone) {
        var line = document.createElement('div');

        line.className = tone ? 'alert ' + tone + ' small py-3 mb-0' : 'pg-text-2';
        line.textContent = message;
        place.replaceChildren.apply(place, message ? [line] : []);
    }

    // The list of runs: a run is read as it is opened first, and again after
    // an act on it.
    function runs() {
        var list = root.querySelector('[data-ws-keeper-run-list]');
        var of = root.querySelector('[data-ws-keeper-runs-of]');
        var asked = 0;

        function told(message, tone) {
            speak(root.querySelector('[data-ws-keeper-says]'), message, tone);
        }

        // Beside the button that was pressed: the page's own line can be far
        // above what is on the screen.
        function answered(fold, message, tone) {
            var place = fold.querySelector('[data-ws-keeper-run-says]');

            speak(place, message, tone);
            place.scrollIntoView({ block: 'nearest' });
        }

        function read(fold, body, button) {
            var place = fold.querySelector('[data-ws-keeper-run-body]');
            var state;

            body.key = fold.getAttribute('data-ws-keeper-run');
            fold.setAttribute('data-reads', '');

            if (button) {
                button.disabled = true;
                speak(fold.querySelector('[data-ws-keeper-run-says]'), '', '');
            }

            window.pgTokenFetch(body).then(function (answer) {
                var fine = answer && (answer.status === 'success');

                fold.removeAttribute('data-reads');

                if (fine) {
                    place.innerHTML = answer.data.html;
                    fold.setAttribute('data-read', '');

                    // An undo changes what the row says of the run.
                    state = fold.querySelector('[data-ws-keeper-run-state]');
                    state.textContent = answer.data.state.label;
                    state.className = 'pg-pill pg-tone-' + answer.data.state.tone;
                } else if (button) {
                    button.disabled = false;
                } else {
                    speak(place, (answer && answer.message) || root.getAttribute('data-lost'), 'theme-danger');
                }

                if (button) {
                    // Refused, the same button is pressed again; else it is gone.
                    (fine ? fold.querySelector('summary') : button).focus({ preventScroll: true });
                    answered(fold, fine ? answer.data.said : ((answer && answer.message) || root.getAttribute('data-lost')), fine ? 'theme-success' : 'theme-danger');
                }
            }, function () {
                fold.removeAttribute('data-reads');

                if (button) {
                    button.disabled = false;
                    button.focus({ preventScroll: true });
                    answered(fold, root.getAttribute('data-lost'), 'theme-danger');
                } else {
                    speak(place, root.getAttribute('data-lost'), 'theme-danger');
                }
            });
        }

        function more(before, older) {
            var mine = ++asked;

            window.pgTokenFetch({ action: 'ws_site_keeper_runs', duty: of ? of.value : '', before: before }).then(function (answer) {
                var next = document.createElement('div');
                var first;

                if (mine !== asked) {
                    return;
                }

                if (!answer || (answer.status !== 'success')) {
                    told((answer && answer.message) || root.getAttribute('data-lost'), 'theme-danger');
                    return;
                }

                next.innerHTML = answer.data.html;
                first = next.querySelector('summary');

                if (older) {
                    older.remove();
                } else {
                    list.replaceChildren();
                }

                list.append.apply(list, Array.prototype.slice.call(next.childNodes));

                if (older && first) {
                    first.focus();
                }
            }, function () {
                told(root.getAttribute('data-lost'), 'theme-danger');
            });
        }

        // A fold tells its opening to itself alone.
        list.addEventListener('toggle', function (event) {
            if (event.target.open && event.target.matches('[data-ws-keeper-run]') && !event.target.hasAttribute('data-read') && !event.target.hasAttribute('data-reads')) {
                read(event.target, { action: 'ws_site_keeper_run' });
            }
        }, true);

        // The one a card's link leads to stands open already.
        list.querySelectorAll('[data-ws-keeper-run][open]:not([data-read])').forEach(function (fold) {
            read(fold, { action: 'ws_site_keeper_run' });
            fold.scrollIntoView({ block: 'center' });
        });

        list.addEventListener('click', function (event) {
            var older = event.target.closest('[data-ws-keeper-runs]');
            var undo = event.target.closest('[data-assist-undo-run]');
            var why = event.target.closest('[data-ws-keeper-run-why]');
            var judge = event.target.closest('[data-ws-keeper-run-judge]');

            if (older) {
                more(older.getAttribute('data-ws-keeper-runs'), older.closest('[data-ws-keeper-older]'));
            } else if (undo) {
                window.pgConfirm({ title: list.getAttribute('data-undo-title'), message: list.getAttribute('data-undo-message'), confirmText: undo.textContent.trim(), variant: 'danger', afterClose: true }).then(function (yes) {
                    if (yes) {
                        read(undo.closest('details'), { action: 'ws_site_keeper_run_undo' }, undo);
                    }
                });
            } else if (why) {
                read(why.closest('details'), { action: 'ws_site_keeper_run_why', value: why.closest('div').querySelector('input').value }, why);
            } else if (judge) {
                read(judge.closest('details'), { action: 'ws_site_keeper_run_judge', good: judge.getAttribute('data-ws-keeper-run-judge') === '1', value: judge.closest('.ws-keeper-judge').querySelector('input').value }, judge);
            }
        });

        if (of) {
            of.addEventListener('change', function () {
                more(0, null);
            });
        }
    }

    // The mark of one press: pressed again after a lost connection the same
    // order finds the run it made, another order starts its own.
    function once(control, body) {
        var said = JSON.stringify(body);

        if (control.getAttribute('data-said') !== said) {
            control.setAttribute('data-said', said);
            control.setAttribute('data-token', Array.prototype.map.call(window.crypto.getRandomValues(new Uint8Array(16)), function (one) {
                return ('0' + one.toString(16)).slice(-2);
            }).join(''));
        }

        return control.getAttribute('data-token');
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

                // Done: the next press is an order of its own.
                if (tone === 'theme-success') {
                    control.removeAttribute('data-said');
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

            if (control.hasAttribute('data-once')) {
                // start_token, not token: pgTokenFetch() sends the CSRF token as token.
                body.start_token = once(control, body);
            }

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
        runs();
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

    gives();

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

            // A duty that is off needs no page to copy.
            plan.querySelectorAll('[data-ws-keeper-page]').forEach(function (row) {
                row.hidden = !plan.querySelector('[data-ws-keeper-may="' + row.getAttribute('data-ws-keeper-page') + '"] [data-ws-keeper-duty-on]').checked;
            });
            plan.querySelectorAll('[data-ws-keeper-pages]').forEach(function (group) {
                group.hidden = !group.querySelector('[data-ws-keeper-page]:not([hidden])');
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

                off[key] = { areas: {}, tier3: [], alone: [], touch: [], services: [] };

                card.querySelectorAll('[data-service]:not(:checked)').forEach(function (box) {
                    off[key].services.push(box.getAttribute('data-service'));
                });

                // One a person had taken off and turns on again.
                card.querySelectorAll('[data-touch]:checked').forEach(function (box) {
                    if (!box.defaultChecked) {
                        off[key].touch.push(box.getAttribute('data-touch'));
                    }
                });

                // The person's own figure, sent beside what is taken and as
                // written: a Number is rounded once it is over 2^53.
                if (card.querySelector('[data-ws-keeper-day]')) {
                    off[key].publish_day = card.querySelector('[data-ws-keeper-day]').value;
                }

                card.querySelectorAll('[data-off]:not(:checked)').forEach(function (box) {
                    var kind = box.getAttribute('data-off');

                    if (kind === 'areas') {
                        off[key].areas[box.getAttribute('data-name')] = 'propose';
                    } else if (kind === 'tier3') {
                        off[key].tier3.push(box.getAttribute('data-name'));
                    } else if (kind === 'alone') {
                        off[key].alone.push(box.getAttribute('data-name'));
                    } else {
                        off[key][kind] = true;
                    }
                });
            });

            return { duties: off, emergency: emergency(false) };
        }

        // The emergency steps whose switch is on, or off.
        function emergency(on) {
            return Array.prototype.slice.call(plan.querySelectorAll('[data-ws-keeper-emergency]')).filter(function (box) {
                return box.checked === on;
            }).map(function (box) {
                return box.getAttribute('data-ws-keeper-emergency');
            });
        }

        // The page new pages are copies of and their folder, by duty.
        function pages() {
            var chosen = {};

            plan.querySelectorAll('[data-ws-keeper-page]').forEach(function (row) {
                var parts = chosen[row.getAttribute('data-ws-keeper-page')] = {};

                row.querySelectorAll('[data-page-part]').forEach(function (select) {
                    parts[select.getAttribute('data-page-part')] = Number(select.value);
                });
            });

            return chosen;
        }

        // What only a person gives: a duty's own switch, and the lines of "Do
        // not touch" they turned off, and the connected services they ticked, by its
        // key; and the emergency steps they turned on.
        function given(cards) {
            var on = { touch: {}, services: {} };

            cards.forEach(function (card, at) {
                var key = card.getAttribute('data-ws-keeper-may');

                if (card.querySelector('[data-on]:checked')) {
                    on[at] = key;
                }

                on.services[key] = Array.prototype.map.call(card.querySelectorAll('[data-service]:checked'), function (box) {
                    return box.getAttribute('data-service');
                });

                on.touch[key] = Array.prototype.map.call(card.querySelectorAll('[data-touch]:not(:checked)'), function (box) {
                    return box.getAttribute('data-touch');
                });
            });

            emergency(true).forEach(function (code) {
                on['emergency:' + code] = 'emergency:' + code;
            });

            return on;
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
                on: given(left),
                pages: pages(),
                trial: !!(trial && trial.checked),
                alone: plan.hasAttribute('data-alone'),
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

        // Another assistant may have been chosen on the step before.
        full();
        held();

        var title = root.querySelector('[data-ws-keeper-step="' + step + '"] h2');

        title.focus({ preventScroll: true });
        root.scrollIntoView({ block: 'nearest' });
    }

    function full() {
        var ready = boxes().map(function (box) {
            return box.getAttribute('data-ready');
        });

        root.querySelector('[data-ws-keeper-own]').disabled = (ready.length >= Number(list.getAttribute('data-max')));

        // What a duty may not read is said once it is picked.
        lacks(ready, chosen());

        marked();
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
            box.appendChild(root.querySelector('[data-ws-keeper-sources-blank]').content.cloneNode(true));
            number(box.querySelector('[data-ws-keeper-source]'));
            box.querySelectorAll('[data-ws-keeper-ending] input').forEach(function (one) {
                one.name = 'ws-keeper-ending-new-' + made;
            });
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

    function endings(box) {
        return Array.prototype.slice.call(box.querySelectorAll('[data-ws-keeper-ending] input'));
    }

    // The chosen ending takes the other one's place in the duty's words, or
    // stands after them where the person wrote an ending of their own.
    function endWith(box, radio) {
        var words = textOf(box);
        var old = endings(box).map(function (one) {
            return one.getAttribute('data-text');
        }).find(function (text) {
            return words.value.indexOf(text) !== -1;
        });
        var next = radio.getAttribute('data-text');

        words.value = old ? words.value.split(old).join(next) : (words.value.trim() + ' ' + next).trim();
    }

    // Words written by hand show the ending they hold, or none.
    function endingShown(box) {
        endings(box).forEach(function (one) {
            one.checked = textOf(box).value.indexOf(one.getAttribute('data-text')) !== -1;
        });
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

    // A duty of the removed keeper comes with its box as it stood, its old key
    // in it.
    function again(chip) {
        var key = chip.getAttribute('data-ws-keeper-again');
        var box = boxes().find(function (one) {
            return one.getAttribute('data-key') === key;
        });
        var made = document.getElementById('ws-keeper-again-' + key).content.firstElementChild;

        if (box && !box.hasAttribute('data-kept') && (textOf(box).value === textOf(made).defaultValue)) {
            box.remove();
            full();
        } else if (box) {
            textOf(box).focus();
        } else if (boxes().length < Number(list.getAttribute('data-max'))) {
            box = made.cloneNode(true);
            list.appendChild(box);
            full();
            textOf(box).focus();
        }
    }

    // The chips say which boxes are there: by the ready duty, and one of the
    // removed keeper by its key.
    function marked() {
        [['data-ws-keeper-ready', 'data-ready'], ['data-ws-keeper-again', 'data-key']].forEach(function (of) {
            var there = boxes().map(function (box) {
                return box.getAttribute(of[1]);
            });

            root.querySelectorAll('[' + of[0] + ']').forEach(function (chip) {
                chip.setAttribute('aria-pressed', String(there.indexOf(chip.getAttribute(of[0])) !== -1));
            });
        });
    }

    function chosen() {
        var radio = root.querySelector('[name="ws_keeper_assistant"]:checked');

        return radio ? radio.value : '';
    }

    // The lines of what these duties cannot read with this assistant.
    function lacks(ready, assistant) {
        root.querySelectorAll('[data-ws-keeper-lacks]').forEach(function (one) {
            one.hidden = (ready.indexOf(one.getAttribute('data-ws-keeper-lacks')) === -1)
                || (one.getAttribute('data-assistants').split(' ').indexOf(assistant) === -1);
        });
    }

    // "Give the permission" of such a line, after a yes; the lines come back
    // as they are then.
    function gives() {
        root.addEventListener('click', function (event) {
            var button = event.target.closest('[data-ws-keeper-give]');

            if (!button) {
                return;
            }

            window.pgConfirm({ title: button.getAttribute('data-title'), message: button.getAttribute('data-message'), confirmText: button.textContent.trim(), variant: 'primary', afterClose: true }).then(function (yes) {
                if (!yes) {
                    return;
                }

                var place = button.closest('[data-ws-keeper-lacks-of]');
                var failed = function (message) {
                    button.disabled = false;
                    speak(button.closest('[data-ws-keeper-lacks]').querySelector('[data-ws-keeper-give-says]'), message || button.getAttribute('data-failed'), 'theme-danger');
                };

                button.disabled = true;
                window.pgTokenFetch({ action: 'assistant_permission_give', duty: button.getAttribute('data-ws-keeper-give'), assistant: button.getAttribute('data-assistant'), app: button.getAttribute('data-app') }).then(function (answer) {
                    if (!answer || (answer.status !== 'success')) {
                        failed(answer && answer.message);
                        return;
                    }

                    place.innerHTML = answer.data.html;

                    if (place.hasAttribute('data-assistant')) {
                        lacks(place.getAttribute('data-ws-keeper-lacks-of').split(' '), place.getAttribute('data-assistant'));
                    } else {
                        full();
                    }
                }, function () {
                    failed('');
                });
            });
        });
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
        root.querySelectorAll('[data-ws-keeper-again]').forEach(function (chip) {
            chip.disabled = (chip.getAttribute('data-ready') !== '') && (keys.indexOf(chip.getAttribute('data-ready')) !== -1);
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
        } else if (button.hasAttribute('data-ws-keeper-again')) {
            again(button);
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

    root.addEventListener('change', function (event) {
        if (event.target.closest('[data-ws-keeper-ending]')) {
            endWith(event.target.closest('[data-ws-keeper-duty]'), event.target);
        }
    });

    root.addEventListener('input', function (event) {
        if (event.target.matches('[data-ws-keeper-duty] textarea')) {
            endingShown(event.target.closest('[data-ws-keeper-duty]'));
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
