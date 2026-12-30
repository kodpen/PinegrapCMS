/**
 * Pinegrap - Enterprise Website Platform
 *
 * The card typed into the payment service's own fields on the checkout page
 * (_eo_hosted_card_html() in includes/fn/widgets_express_order.php). The box
 * carries the driver's configuration; this script draws the service's fields
 * in it, puts it in the form's card section in place of the site's own card
 * inputs (which are switched off, so no card number is posted), and on
 * submit, while the card method is chosen, turns what the visitor entered
 * into the service's token, writes it into the hidden payment_token input
 * and submits the form again. Nothing else in the form changes.
 *
 * One adapter per service; the server only ever sees the token.
 *
 * Where the box offers BLIK beside the service's fields, choosing it shows
 * the six-digit code field instead and the form is posted with the code and
 * no token. The page the server answers with then waits while the visitor
 * approves the payment in the bank's app ([data-pg-payment-step]): Stripe.js
 * reads the payment until it is decided and the page goes to the checkout's
 * return address.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function () {
    'use strict';

    if (window.pgPaymentHosted) {
        return;
    }

    var CARD = 'Credit/Debit Card';

    // Whether the element stands on a dark part of the page: the nearest
    // colour mode around it, as Bootstrap reads it.
    function onDark(node) {
        var holder = node && node.closest ? node.closest('[data-bs-theme]') : null;

        return !!holder && (holder.getAttribute('data-bs-theme') === 'dark');
    }

    // Calls fn when the page's colour mode, kept on <html>, changes.
    function whenModeChanges(fn) {
        if (typeof window.MutationObserver === 'function' && document.documentElement) {
            new window.MutationObserver(fn).observe(document.documentElement, { attributes: true, attributeFilter: ['data-bs-theme'] });
        }
    }

    // One adapter per service. token() answers a promise of the token. When it
    // fails on something the visitor can put right, the adapter rejects with
    // visitorText: the service's own words, or '' when it gave none. Any other
    // failure is rejected as it came and its text is never shown.
    var adapters = {
        // Stripe's Payment Element in deferred mode: the PaymentIntent is
        // created on the server, for the order's own total, only when the
        // form is submitted; the page makes a ConfirmationToken.
        stripe: function (mount, client) {
            if (typeof window.Stripe !== 'function') {
                return null;
            }

            var stripe = window.Stripe(client.publishable_key, { locale: client.locale || 'auto' });
            var elements, payment;
            // Stripe draws its labels in a frame of its own, dark on nothing:
            // on a dark page they take Stripe's dark theme.
            var dark = onDark(mount);

            // Draws the fields for a client configuration of the server's.
            var draw = function (client) {
                // captureMethod and allowedPaymentMethodTypes mirror the
                // capture_method and payment_method_types the server creates the
                // intent with; Stripe refuses a confirmation when they differ.
                var options = {
                    mode: 'payment',
                    amount: client.amount,
                    currency: client.currency,
                    captureMethod: client.capture_method || 'automatic',
                    allowedPaymentMethodTypes: client.payment_method_types
                };

                // Nothing is charged today and the card is only saved: the server
                // makes a SetupIntent, which has no amount and no capture.
                if (client.mode === 'setup') {
                    options = {
                        mode: 'setup',
                        currency: client.currency,
                        allowedPaymentMethodTypes: client.payment_method_types
                    };
                }

                // An order with a recurring line keeps the card for its renewals:
                // the intent is created with the same setup_future_usage.
                if (client.setup_future_usage) {
                    options.setupFutureUsage = client.setup_future_usage;
                }

                if (dark) {
                    options.appearance = { theme: 'night' };
                }

                elements = stripe.elements(options);
                // The type list alone does not keep Link's wallet, and the bank
                // and Klarna choices it brings, out of the box: where the list
                // has no link, the shop's switch is off and the wallet is too.
                payment = (client.payment_method_types || []).indexOf('link') === -1
                    ? elements.create('payment', { wallets: { link: 'never' } })
                    : elements.create('payment');
                payment.mount(mount);
            };

            draw(client);

            // The visitor's theme switch, or their device's own change.
            whenModeChanges(function () {
                if (onDark(mount) !== dark) {
                    dark = !dark;
                    elements.update({ appearance: { theme: dark ? 'night' : 'stripe' } });
                }
            });

            return {
                // The page's total changed (hundredths). A form that takes a
                // payment cannot save a card alone, nor the other way round:
                // when the total reaches 0 or leaves it, the fields are drawn
                // again with the server's other configuration; per_hundred is
                // what 100.00 is in the service's own units.
                total: function (cents) {
                    var other = client.other;

                    if (!other || ((client.mode === 'setup') === (cents <= 0))) {
                        return;
                    }

                    delete client.other;
                    other.other = client;

                    if (other.per_hundred) {
                        other.amount = Math.max(1, Math.round(other.per_hundred * cents / 10000));
                    }

                    client = other;
                    payment.destroy();
                    draw(client);
                },
                token: function (billing) {
                    // Inside the promise, so that an error Stripe.js throws
                    // at once is a rejection too.
                    return new Promise(function (resolve) {
                        resolve(elements.submit());
                    }).then(function (result) {
                        if (result && result.error) {
                            throw result.error;
                        }

                        return stripe.createConfirmationToken({
                            elements: elements,
                            params: { payment_method_data: { billing_details: billing } }
                        });
                    }).then(function (result) {
                        if (!result || result.error || !result.confirmationToken) {
                            throw (result && result.error) ? result.error : new Error('');
                        }

                        return result.confirmationToken.id;
                    }).catch(function (error) {
                        // Stripe writes the messages of these two types for
                        // the buyer; the others are about the request, the
                        // shop's account or the connection.
                        if (error && ((error.type === 'card_error') || (error.type === 'validation_error'))) {
                            throw { visitorText: error.message || '' };
                        }

                        throw error;
                    });
                }
            };
        }
    };

    // The waiting page of a payment approved elsewhere (BLIK in the bank's
    // app): a countdown, Stripe.js waiting for the result, then the return
    // address, where the server reads the payment again. Without Stripe.js,
    // or when the wait runs long, the page goes there anyway.
    function waitStep(node) {
        var config;

        try {
            config = JSON.parse(node.getAttribute('data-pg-payment-step') || '{}');
        } catch (error) {
            return;
        }

        if (!config.return_url) {
            return;
        }

        var left = config.seconds || 60;
        var count = node.querySelector('.pg-payment-step-count');
        var gone = false;
        var go = function () {
            if (!gone) {
                gone = true;
                window.location.assign(config.return_url);
            }
        };
        var timer = window.setInterval(function () {
            left = Math.max(0, left - 1);

            if (count) {
                count.textContent = String(left);
            }

            if (left === 0) {
                window.clearInterval(timer);
            }
        }, 1000);

        window.setTimeout(go, ((config.seconds || 60) + 30) * 1000);

        if ((config.driver === 'stripe') && (typeof window.Stripe === 'function') && config.client_secret) {
            var stripe = window.Stripe(config.publishable_key, { locale: config.locale || 'auto' });

            stripe.handleNextAction({ clientSecret: config.client_secret }).then(go, go);
        } else {
            go();
        }
    }

    // '' while the checkout has the methods switched off: nothing is due.
    function chosenMethod(form) {
        var radio = form.querySelector('input[name="payment_method"]:checked');

        if (radio) {
            return radio.disabled ? '' : radio.value;
        }

        var single = form.querySelector('input[type="hidden"][name="payment_method"]');

        return (single && !single.disabled) ? single.value : '';
    }

    function value(form, name) {
        var input = form.querySelector('[name="' + name + '"]');

        return (input && typeof input.value === 'string') ? input.value.trim() : '';
    }

    // What the visitor typed in the billing fields, for the card's owner.
    function billing(form) {
        var details = {};
        var name = (value(form, 'billing_first_name') + ' ' + value(form, 'billing_last_name')).trim();
        var email = value(form, 'billing_email_address');
        var phone = value(form, 'billing_phone_number');

        if (name !== '') {
            details.name = name;
        }

        if (email !== '') {
            details.email = email;
        }

        if (phone !== '') {
            details.phone = phone;
        }

        return details;
    }

    var CARD_INPUTS = ['card_number', 'expiration', 'expiration_month', 'expiration_year', 'card_verification_number', 'cardholder'];

    function cardInputs(form) {
        var inputs = [];

        CARD_INPUTS.forEach(function (name) {
            form.querySelectorAll('input[name="' + name + '"], select[name="' + name + '"]').forEach(function (input) {
                inputs.push(input);
            });
        });

        return inputs;
    }

    // The card section of a layout that does not mark it (a custom layout
    // saved before the mark, the designer's Order Preview): the smallest
    // element holding every card input (the card row inside .credit_debit_card),
    // out of a table to the table's container, and only when it holds no
    // other field of the form. null when there is no such element: the box
    // then stays where it was printed.
    function unmarkedCardSection(form, inputs) {
        var holdsAll = function (node) {
            return inputs.every(function (input) {
                return node.contains(input);
            });
        };
        var node = inputs.length ? inputs[0].parentNode : null;

        while (node && (node !== form) && !holdsAll(node)) {
            node = node.parentNode;
        }

        while (node && (node !== form) && /^(TABLE|THEAD|TBODY|TFOOT|TR|TD|TH)$/.test(node.tagName)) {
            node = node.parentNode;
        }

        if (!node || (node === form) || !form.contains(node)) {
            return null;
        }

        var others = Array.prototype.filter.call(node.querySelectorAll('input[name], select[name], textarea[name]'), function (field) {
            return CARD_INPUTS.indexOf(field.getAttribute('name')) === -1;
        });

        return others.length ? null : node;
    }

    // The site's own card inputs are not the card: they are switched off (not
    // posted, not required) and their section shows only the service's box.
    // They stay in the page: the checkout's own script reads them.
    function takeCardSection(form, box) {
        var inputs = cardInputs(form);
        var section = form.querySelector('[data-pg-eo-cc-fields]') || unmarkedCardSection(form, inputs);

        inputs.forEach(function (input) {
            input.disabled = true;
            input.removeAttribute('required');
            input.removeAttribute('data-pg-cc-required');
        });

        if (!section || section.contains(box)) {
            return section;
        }

        Array.prototype.forEach.call(section.children, function (child) {
            child.style.display = 'none';
        });
        section.insertBefore(box, section.firstChild);

        return section;
    }

    function setUp(box) {
        var form = box.closest('form');

        if (!form || box.pgHostedReady) {
            return;
        }

        box.pgHostedReady = true;

        // One set of the service's fields per form.
        if (form.pgHosted) {
            box.parentNode.removeChild(box);
            return;
        }

        var config;

        try {
            config = JSON.parse(box.getAttribute('data-pg-payment-hosted') || '{}');
        } catch (error) {
            return;
        }

        var error = box.querySelector('.pg-eo-hosted-card-error');
        var token = form.querySelector('input[name="payment_token"]');
        var messages = config.messages || {};
        var adapter = adapters[config.driver];

        // Moved before the service draws its fields: a frame that is moved
        // later loads again and loses them.
        var section = takeCardSection(form, box);
        var instance = adapter ? adapter(box.querySelector('.pg-eo-hosted-card-element'), config.client || {}) : null;

        if (!instance || !token) {
            if (error) {
                error.textContent = messages.unavailable || '';
            }

            return;
        }

        var choice = box.querySelector('.pg-eo-hosted-choice');
        var code = box.querySelector('input[name="payment_blik_code"]');
        var state = { instance: instance, token: token, error: error, messages: messages, ready: false, busy: false, submitter: null, code: null };
        form.pgHosted = state;
        state.total = function (cents) {
            if (instance.total) {
                instance.total(cents);
            }
        };

        // BLIK beside the service's fields: its code field replaces them
        // while it is chosen, and only then is the code posted.
        if (choice && code) {
            var element = box.querySelector('.pg-eo-hosted-card-element');
            var codeBox = box.querySelector('.pg-eo-hosted-blik');
            var showChoice = function () {
                var checked = choice.querySelector('input[name="payment_hosted_choice"]:checked');
                var blik = !!checked && (checked.value === 'blik');

                state.code = blik ? code : null;
                code.disabled = !blik;
                code.required = blik;

                if (codeBox) {
                    codeBox.hidden = !blik;
                }

                if (element) {
                    element.style.display = blik ? 'none' : '';
                }

                if (error) {
                    error.textContent = '';
                }
            };

            choice.addEventListener('change', showChoice);
            showChoice();
        }

        // A box outside the card section follows the payment method itself.
        if (!section) {
            var sync = function () {
                box.style.display = (chosenMethod(form) === CARD) ? '' : 'none';
            };

            form.addEventListener('change', function (event) {
                if (event.target && event.target.name === 'payment_method') {
                    sync();
                }
            });
            sync();
        }

        // Browsers without SubmitEvent.submitter: the button last pressed.
        form.addEventListener('click', function (event) {
            var button = event.target && event.target.closest ? event.target.closest('button, input[type="submit"]') : null;

            if (button && button.form === form) {
                state.submitter = button;
            }
        }, true);
    }

    // Capture on the document runs before any listener on the form, so the
    // form's own submit handlers run once: on the second pass, with the token.
    document.addEventListener('submit', function (event) {
        var form = event.target;
        var state = form ? form.pgHosted : null;

        if (!state) {
            return;
        }

        if (chosenMethod(form) !== CARD) {
            state.token.value = '';
            return;
        }

        if (state.ready) {
            state.ready = false;
            return;
        }

        // BLIK: the code goes with the form; there is no token to make.
        if (state.code) {
            state.token.value = '';

            if (!/^[0-9]{6}$/.test(state.code.value.replace(/[\s-]+/g, ''))) {
                event.preventDefault();
                event.stopImmediatePropagation();

                if (state.error) {
                    state.error.textContent = state.messages.code || '';
                }

                state.code.focus();
            }

            return;
        }

        event.preventDefault();
        event.stopImmediatePropagation();

        if (state.busy) {
            return;
        }

        state.busy = true;
        state.token.value = '';

        if (state.error) {
            state.error.textContent = '';
        }

        var submitter = event.submitter || state.submitter;

        state.instance.token(billing(form)).then(function (id) {
            state.token.value = id;
            state.ready = true;
            state.busy = false;

            if (typeof form.requestSubmit === 'function') {
                form.requestSubmit(submitter && submitter.form === form ? submitter : undefined);
            } else if (submitter && typeof submitter.click === 'function') {
                submitter.click();
            } else {
                state.ready = false;
                form.submit();
            }
        }, function (reason) {
            state.busy = false;

            if (state.error) {
                state.error.textContent = (reason && typeof reason.visitorText === 'string')
                    ? (reason.visitorText || state.messages.invalid || '')
                    : (state.messages.unavailable || '');
            }
        });
    }, true);

    function setUpAll() {
        document.querySelectorAll('[data-pg-payment-hosted]').forEach(setUp);
        document.querySelectorAll('[data-pg-payment-step]').forEach(function (node) {
            if (!node.pgStepStarted) {
                node.pgStepStarted = true;
                waitStep(node);
            }
        });
    }

    window.pgPaymentHosted = { setUp: setUpAll };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', setUpAll);
    } else {
        setUpAll();
    }
})();
