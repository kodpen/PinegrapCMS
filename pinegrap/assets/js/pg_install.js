/**
 * Pinegrap - Enterprise Website Platform
 *
 * The installer's frame (install/index.php, includes/install/): a field's
 * fault said under it (when it is left, and again on Continue), the
 * password's show/hide, the language tiles and the top bar's language menu
 * kept as one choice, and the quiet way to a backup on the Language step.
 * The steps themselves are driven by the page's own script, which sets
 * PGInstall.onLeave to check a field it knows.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function () {
    'use strict';

    var PGInstall = window.PGInstall = window.PGInstall || {};

    // Set by the page: called with a field's id when the field is left.
    PGInstall.onLeave = PGInstall.onLeave || null;

    // The control a fault marks: the field itself, or nothing for a value the
    // screen keeps in a hidden input (the language), whose line is enough.
    function control(field) {
        var element = document.getElementById(field);

        return (element && (element.type !== 'hidden')) ? element : null;
    }

    // Say (or clear, with '') one field's fault under it.
    PGInstall.showField = function (field, message) {
        var line = document.getElementById(field + '_error');
        var element = control(field);

        if (line) {
            line.textContent = message || '';
            line.hidden = !message;
        }

        if (element) {
            if (message) {
                element.setAttribute('aria-invalid', 'true');
            } else {
                element.removeAttribute('aria-invalid');
            }
        }
    };

    // Every problem of a step under its field, those without one at the top
    // of the step. Answers true when there was a problem.
    PGInstall.showProblems = function (panel, problems) {
        if (!panel) {
            return false;
        }

        var lines = panel.querySelectorAll('.pg-install-field .pg-field-error, #default_software_language_error');

        Array.prototype.forEach.call(lines, function (line) {
            line.textContent = '';
            line.hidden = true;
        });
        Array.prototype.forEach.call(panel.querySelectorAll('[aria-invalid]'), function (element) {
            element.removeAttribute('aria-invalid');
        });

        var alert = panel.querySelector('.pg-step-problem');

        if (alert) {
            alert.parentNode.removeChild(alert);
        }

        var general = [];

        (problems || []).forEach(function (problem) {
            if (problem.field && document.getElementById(problem.field + '_error')) {
                // the first fault of a field is the one said
                var line = document.getElementById(problem.field + '_error');

                if (line.hidden) {
                    PGInstall.showField(problem.field, problem.message);
                }
            } else {
                general.push(problem.message);
            }
        });

        if (general.length > 0) {
            alert = document.createElement('div');
            alert.className = 'pg-field-help pg-field-error pg-step-problem';
            alert.setAttribute('role', 'alert');
            alert.textContent = general.join(' ');

            var body = panel.querySelector('.pg-install-body') || panel;

            body.insertBefore(alert, body.firstChild);
        }

        return (problems || []).length > 0;
    };

    function onReady(callback) {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', callback);
        } else {
            callback();
        }
    }

    // One language for the tiles, the hidden field the form posts and the
    // top bar's menu; the page's script listens to the field's change.
    function chooseLanguage(code) {
        var field = document.getElementById('default_software_language');
        var tile = document.querySelector('input[name="pg_language_choice"][value="' + code + '"]');

        if (!field || !tile) {
            return;
        }

        tile.checked = true;

        var name = document.getElementById('pg_install_language_name');
        var label = tile.closest('.form-field');

        if (name && label && label.querySelector('strong')) {
            name.textContent = label.querySelector('strong').textContent;
        }

        Array.prototype.forEach.call(document.querySelectorAll('[data-pg-install-language]'), function (item) {
            if (item.getAttribute('data-pg-install-language') === code) {
                item.setAttribute('aria-current', 'true');
            } else {
                item.removeAttribute('aria-current');
            }
        });

        if (field.value !== code) {
            field.value = code;
            PGInstall.showField('default_software_language', '');

            if (window.jQuery) {
                window.jQuery(field).trigger('change');
            } else {
                field.dispatchEvent(new Event('change', { bubbles: true }));
            }
        }
    }

    // "Restore a backup instead" opens the backups; "Install a new site
    // instead" closes them and chooses the new site again.
    function toggleRestore(button) {
        var way = document.getElementById('pg_restore_way');

        if (!way) {
            return;
        }

        var open = way.classList.contains('d-none');

        way.classList.toggle('d-none', !open);
        button.setAttribute('aria-expanded', open ? 'true' : 'false');
        button.querySelector('span').textContent = button.getAttribute(open ? 'data-pg-open' : 'data-pg-closed');

        if (!open) {
            var card = document.getElementById('pg_source_new_site');

            if (card) {
                card.click();
            }
        }
    }

    onReady(function () {
        document.addEventListener('change', function (event) {
            if (event.target.matches('input[name="pg_language_choice"]') && event.target.checked) {
                chooseLanguage(event.target.value);
            }
        });

        document.addEventListener('click', function (event) {
            var item = event.target.closest('[data-pg-install-language]');

            if (item) {
                chooseLanguage(item.getAttribute('data-pg-install-language'));

                return;
            }

            var reveal = event.target.closest('[data-pg-reveal]');

            if (reveal) {
                var input = reveal.parentNode.querySelector('input');
                var shown = (input.type === 'password');
                var label = reveal.getAttribute(shown ? 'data-pg-hide' : 'data-pg-show');

                input.type = shown ? 'text' : 'password';
                reveal.setAttribute('aria-pressed', shown ? 'true' : 'false');
                reveal.setAttribute('aria-label', label);
                reveal.setAttribute('title', label);
                reveal.querySelector('.bi').className = 'bi ' + (shown ? 'bi-eye-slash' : 'bi-eye');

                return;
            }

            var restore = event.target.closest('#pg_restore_toggle');

            if (restore) {
                toggleRestore(restore);
            }
        });

        // A field is checked when it is left after a change, or when it
        // already says a fault, so the line goes as soon as it is right.
        var changed = {};

        document.addEventListener('input', function (event) {
            if (event.target.id) {
                changed[event.target.id] = true;
            }
        });

        document.addEventListener('focusout', function (event) {
            var field = event.target;

            if (!field.id || !field.closest || !field.closest('.pg-install-field') || (typeof PGInstall.onLeave !== 'function')) {
                return;
            }

            if (changed[field.id] || field.hasAttribute('aria-invalid')) {
                PGInstall.onLeave(field.id);
            }
        });
    });
})();
