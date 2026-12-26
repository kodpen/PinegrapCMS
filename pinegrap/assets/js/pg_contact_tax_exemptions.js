/**
 * Pinegrap - Enterprise Website Platform
 *
 * The "Tax exemption" part of Edit Contact (includes/fn/tax_exemption_card.php):
 * the dialog that adds a certificate, and End today and Remove on a row. Each
 * writes by itself and draws the list again, so what was typed in the
 * contact's own form stays.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    var card = document.getElementById('contact_tax_exemptions');
    var dialog = document.getElementById('tax_exemption_dialog');
    var form = dialog && dialog.querySelector('[data-pg-tax-exemption-form]');

    if (!card || !form) {
        return;
    }

    var rows = card.querySelector('[data-pg-tax-exemption-rows]');
    var country = form.elements.country;
    var state = form.elements.state;
    var submit = form.querySelector('[type="submit"]');
    var opener = card.querySelector('[data-bs-toggle="dialog"]');
    var states = null;
    var asking = false;

    function say(message, variant) {
        if (typeof window.pgToast === 'function') {
            window.pgToast({ message: message, variant: variant });
        }
    }

    // Posts to the screen; an answer that is not its JSON (the session ended,
    // the contact is gone) says the general line.
    function send(body) {
        return fetch('edit_contact.php', { method: 'POST', body: body, credentials: 'same-origin' }).then(function (response) {
            return response.json();
        }).then(function (answer) {
            if (answer.places) {
                return answer;
            }

            if (answer.ok) {
                rows.innerHTML = answer.html;
                say(answer.message, 'success');
            } else if (!Object.keys(answer.errors || {}).length) {
                say(form.getAttribute('data-error-text'), 'danger');
            }

            return answer;
        }).catch(function () {
            say(form.getAttribute('data-error-text'), 'danger');

            return { ok: false, errors: {} };
        });
    }

    function ask(action, id) {
        var body = new FormData();

        body.append('token', form.elements.token.value);
        body.append('id', form.elements.id.value);
        body.append('tax_exemption_action', action);
        body.append('tax_exemption_id', id);

        return send(body);
    }

    // The countries come with the first opening; until they are there a
    // certificate cannot be added, which would count everywhere. After a
    // failure the next opening asks again.
    function fillPlaces() {
        if (states || asking) {
            return;
        }

        asking = true;
        ask('places', '').then(function (answer) {
            asking = false;

            if (!answer.places) {
                return;
            }

            states = {};
            answer.places.forEach(function (one) {
                country.add(new Option(one[1], one[0]));
                states[one[0]] = one[2];
            });
            country.disabled = false;
            submit.disabled = false;

            if (dialog.open && !form.elements.certificate_number.value) {
                country.focus();
            }
        });
    }

    // The first option names the whole country, or everywhere without one; the
    // chosen country's states follow it.
    function drawStates() {
        var listed = (states || {})[country.value] || [];

        state.length = 1;
        state.options[0].text = (country.value === '') ? country.options[0].text : state.getAttribute('data-whole');
        listed.forEach(function (one) {
            state.add(new Option(one[1], one[0]));
        });
        state.value = '';
        state.disabled = !listed.length;
    }

    function drawErrors(errors) {
        var first = null;

        form.querySelectorAll('[data-pg-tax-exemption-error]').forEach(function (line) {
            var name = line.getAttribute('data-pg-tax-exemption-error');
            var field = form.elements[name];

            line.textContent = errors[name] || '';
            line.hidden = !errors[name];

            if (errors[name]) {
                field.setAttribute('aria-invalid', 'true');
                first = first || field;
            } else {
                field.removeAttribute('aria-invalid');
            }
        });

        if (first) {
            first.focus();
        }
    }

    opener.addEventListener('click', fillPlaces);
    country.addEventListener('change', drawStates);

    form.addEventListener('submit', function (event) {
        event.preventDefault();

        if (submit.disabled) {
            return;
        }

        submit.disabled = true;
        send(new FormData(form)).then(function (answer) {
            submit.disabled = false;
            drawErrors(answer.errors || {});

            if (answer.ok) {
                form.reset();
                drawStates();
                window.pgUI.dialog.hide(dialog);
            }
        });
    });

    function act(button) {
        button.disabled = true;
        ask(button.getAttribute('data-pg-tax-exemption'), button.getAttribute('data-id')).then(function (answer) {
            button.disabled = false;

            // The pressed button is gone with the old rows.
            if (answer.ok) {
                opener.focus();
            }
        });
    }

    rows.addEventListener('click', function (event) {
        var button = event.target.closest('[data-pg-tax-exemption]');

        if (!button) {
            return;
        }

        if (button.getAttribute('data-pg-tax-exemption') !== 'remove') {
            act(button);
            return;
        }

        window.pgConfirm({
            title: form.getAttribute('data-remove-title'),
            message: form.getAttribute('data-remove-text'),
            confirmText: form.getAttribute('data-remove-button'),
            look: 'a',
            afterClose: true
        }).then(function (yes) {
            if (yes) {
                act(button);
            }
        });
    });
}());
