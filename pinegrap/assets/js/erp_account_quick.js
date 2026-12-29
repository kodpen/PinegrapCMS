/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the "New account" dialog of the document screens.
 *
 * A link carrying data-erp-account-quick opens the dialog that
 * erp_account_quick_modal() prints; the account is opened by
 * erp_account_quick.php and lands, picked, in the select or the picker field
 * (its posted hidden input) the link names in data-target. data-kind says whether a customer or a supplier is opened;
 * "auto" reads the screen's #direction (a purchase, or a cheque given, opens
 * a supplier). The link keeps its href, so a middle or modified click still
 * opens the full account form.
 *
 * Loaded with a plain <script src> by the dialog's markup; no .min twin.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    var modal = document.getElementById('erp_account_quick_modal');
    if (!modal) {
        return;
    }

    var form = modal.querySelector('form');
    var go = form.querySelector('[data-erp-quick-go]');
    var formError = form.querySelector('[data-erp-quick-error="_form"]');
    var target = null;
    var busy = false;

    // One request of the window, to its JSON answer. The token is read as it
    // leaves: the page's keeper (pg_token_retry.js) renews one that ran out
    // while the screen was left open and sends again.
    function post(url, body) {
        return window.pgPanelToken.ask(function () {
            body.set('token', window.software_token);

            return fetch(url, {
                method: 'POST',
                body: body,
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
            }).then(function (response) {
                return response.json();
            });
        });
    }

    function kindFor(trigger) {
        var kind = trigger.getAttribute('data-kind') || 'auto';
        if (kind === 'customer' || kind === 'supplier') {
            return kind;
        }
        var direction = document.getElementById('direction');
        var value = direction ? direction.value : '';
        return (value === 'purchase' || value === 'given') ? 'supplier' : 'customer';
    }

    // Query beside the tax number: GİB's answer through the e-document
    // provider (erp_taxpayer_lookup.php). The registered name goes into an
    // empty name field; a different name already typed is only replaced on
    // request. A ten-digit number whose name came from GİB is a company.
    var lookup = form.querySelector('[data-erp-quick-lookup]');
    var answerLine = form.querySelector('[data-erp-quick-answer]');

    function clearAnswer() {
        if (answerLine) {
            answerLine.textContent = '';
            answerLine.classList.remove('fg-danger');
        }
    }

    function takeName(name, number) {
        form.elements.title.value = name;
        form.elements.title.classList.remove('is-invalid');
        if (number.length === 10) {
            form.querySelector('input[name="is_person"][value="0"]').checked = true;
        }
        answerLine.appendChild(document.createTextNode(' ' + modal.getAttribute('data-text-filled')));
    }

    // The digits of the number the answer on screen is about.
    var asked = null;

    function digits() {
        return String(form.elements.tax_number.value || '').replace(/\D/g, '');
    }

    if (lookup && answerLine) {
        // A different number typed after the question: the answer and its
        // offer of the registered name were about the old one.
        form.elements.tax_number.addEventListener('input', function () {
            if (asked !== null && asked !== digits()) {
                asked = null;
                clearAnswer();
            }
        });

        lookup.addEventListener('click', function () {
            var number = digits();
            asked = number;
            var body = new FormData();
            body.append('tax_number', form.elements.tax_number.value || '');
            body.append('account_id', '0');
            lookup.disabled = true;
            clearAnswer();
            answerLine.textContent = modal.getAttribute('data-text-busy') + '…';

            post(modal.getAttribute('data-lookup-url'), body)
                .catch(function () {
                    return null;
                })
                .then(function (data) {
                    lookup.disabled = false;
                    // The number was changed while GİB was being asked.
                    if (asked !== digits()) {
                        return;
                    }
                    if (!data || !data.ok) {
                        answerLine.textContent = (data && data.message) ? data.message : modal.getAttribute('data-text-lookup-failed');
                        answerLine.classList.add('fg-danger');
                        return;
                    }
                    answerLine.textContent = data.message;
                    var name = String(data.title || '').trim();
                    var typed = String(form.elements.title.value || '').trim();
                    if (!name || typed === name) {
                        return;
                    }
                    if (typed === '') {
                        takeName(name, number);
                        return;
                    }
                    var use = document.createElement('button');
                    use.type = 'button';
                    use.className = 'btn btn-sm btn-outline theme-primary ms-3 my-1 no-submit';
                    use.textContent = modal.getAttribute('data-text-use');
                    use.addEventListener('click', function () {
                        use.remove();
                        takeName(name, number);
                    });
                    answerLine.appendChild(use);
                });
        });
    }

    function clearErrors() {
        form.querySelectorAll('.is-invalid').forEach(function (node) {
            node.classList.remove('is-invalid');
        });
        form.querySelectorAll('[data-erp-quick-error]').forEach(function (node) {
            node.textContent = '';
            node.classList.remove('d-block');
        });
        formError.classList.add('d-none');
    }

    function showFormError(message) {
        formError.textContent = message || modal.getAttribute('data-text-failed');
        formError.classList.remove('d-none');
    }

    function isPicker(node) {
        return !!(node.closest('[data-pg-picker-field]') && window.pgPicker && window.pgPicker.set);
    }

    // The key of one opened window (includes/fn/form_saved_once.php): the same
    // window sent again after a lost answer gets the account it opened.
    function newKey() {
        if (!window.crypto || !window.crypto.getRandomValues) {
            return '';
        }

        return Array.prototype.map.call(window.crypto.getRandomValues(new Uint8Array(16)), function (byte) {
            return ('0' + byte.toString(16)).slice(-2);
        }).join('');
    }

    function open(trigger) {
        var selector = trigger.getAttribute('data-target') || '';
        var select = selector ? document.querySelector(selector) : null;
        if (!select || (select.tagName !== 'SELECT' && !isPicker(select)) || !window.pgUI || !window.fetch || !window.FormData) {
            return false;
        }
        target = select;
        form.reset();
        clearErrors();
        clearAnswer();
        var kind = kindFor(trigger);
        form.elements.kind.value = kind;
        form.elements.saved_once_key.value = newKey();
        // A supplier is usually a firm; a person is the usual buyer.
        form.querySelector('input[name="is_person"][value="' + (kind === 'supplier' ? '0' : '1') + '"]').checked = true;
        pgUI.dialog.show(modal);
        return true;
    }

    // On the window in the capture phase, so the click is claimed before the
    // loading curtain (a capture listener on the document) reads it as a
    // navigation.
    window.addEventListener('click', function (event) {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }
        var trigger = (event.target && event.target.closest) ? event.target.closest('[data-erp-account-quick]') : null;
        if (trigger && open(trigger)) {
            event.preventDefault();
        }
    }, true);

    pgUI.dialog.on(modal, 'shown', function () {
        form.elements.title.focus();
    });

    function pick(answer) {
        var id = String(parseInt(answer.id, 10));
        if (isPicker(target)) {
            window.pgPicker.set(target, { value: id, text: String(answer.title || ''), type: 'erp_account', detail: '#' + id });
            return;
        }
        var option = null;
        for (var i = 0; i < target.options.length; i++) {
            if (target.options[i].value === id) {
                option = target.options[i];
                break;
            }
        }
        if (!option) {
            option = document.createElement('option');
            option.value = id;
            option.textContent = String(answer.title || '');
            target.appendChild(option);
        }
        target.value = id;
        // The combobox draws its items from the options once: drawn again,
        // it shows the new account as chosen. The native change reaches the
        // invoice editor, which refreshes the zone rates.
        if (window.pgCombobox) {
            window.pgCombobox.refresh(target);
        }
        target.dispatchEvent(new Event('change', { bubbles: true }));
    }

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        if (busy || !target) {
            return;
        }
        clearErrors();

        var body = new FormData(form);
        busy = true;
        go.disabled = true;

        post(modal.getAttribute('data-url'), body)
            .catch(function () {
                return null;
            })
            .then(function (answer) {
                busy = false;
                go.disabled = false;

                if (!answer) {
                    showFormError('');
                    return;
                }

                if (answer.ok) {
                    pick(answer);
                    pgUI.dialog.hide(modal);
                    if (typeof window.pgToast === 'function' && answer.message) {
                        window.pgToast({ message: answer.message, variant: 'success' });
                    }
                    return;
                }

                var errors = answer.field_errors || {};
                var first = null;
                Object.keys(errors).forEach(function (field) {
                    var input = form.elements[field];
                    var feedback = form.querySelector('[data-erp-quick-error="' + field + '"]');
                    if (input && input.classList) {
                        input.classList.add('is-invalid');
                        first = first || input;
                    }
                    if (feedback) {
                        feedback.textContent = errors[field];
                        // The tax number's message sits after the lookup
                        // group, out of reach of the .is-invalid ~ rule.
                        feedback.classList.add('d-block');
                    }
                });

                if (first) {
                    first.focus();
                } else {
                    showFormError(answer.message);
                }
            });
    });
})();
