/**
 * Pinegrap - Enterprise Website Platform
 *
 * The installer's frame (install/index.php, includes/install/): a field's
 * fault said under it (when it is left, and again on Continue), the
 * password's show/hide, the language tiles and the top bar's language menu
 * kept as one choice, the country of a new site (its names in the chosen
 * language, the line that says what the site starts with, the browser's time
 * zone), the quiet way to a backup on the Language step, and the Design step's purpose chips and search, which narrow the templates.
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
    // screen keeps in a hidden input (the language), whose line is enough. A
    // select drawn as the searchable one is reached through its button.
    function control(field) {
        var element = document.getElementById(field);

        if (element && element.pgComboboxToggle) {
            return element.pgComboboxToggle;
        }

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

    // The chosen language asked of the server: the page comes back in it, with
    // what was typed and the step that was open. Passwords stay behind; only
    // the names of those that held something go along, so the page can say to
    // type them again. A country goes along only when the person chose it.
    function switchLanguage(code) {
        var form = document.getElementById('install_form');
        var spoken = form ? form.getAttribute('data-pg-language') : '';

        if (!spoken || (spoken === code) || (window.pg_install_started === true)) {
            return;
        }

        var sent = document.createElement('form');
        var typed = [];
        var add = function (name, value) {
            var input = document.createElement('input');

            input.type = 'hidden';
            input.name = name;
            input.value = value;
            sent.appendChild(input);
        };

        Array.prototype.forEach.call(form.elements, function (element) {
            if (!element.name || element.disabled || /^(submit|button|file|fieldset)$/.test(element.type)) {
                return;
            }

            // a password that is shown is a text field, so its name decides
            if (/password/i.test(element.name)) {
                if (element.value) {
                    typed.push(element.name);
                }

                return;
            }

            if (((element.type === 'checkbox') || (element.type === 'radio')) && !element.checked) {
                return;
            }

            if ((element.name === 'install_country') && !countryChosen) {
                return;
            }

            add(element.name, element.value);
        });

        add('install_action', 'language');
        add('install_step', String(window.pg_install_step || 1));
        add('typed_passwords', typed.join(','));
        sent.method = 'post';
        sent.action = window.location.pathname;
        sent.hidden = true;
        document.body.appendChild(sent);
        sent.submit();
    }

    // The arrow keys pass over the tiles between two languages, so a tile
    // chosen from the keyboard waits a moment for the next key.
    var switching = null;

    function askLanguage(code, wait) {
        chooseLanguage(code);
        clearTimeout(switching);
        switching = setTimeout(function () { switchLanguage(code); }, wait);
    }

    // What the page holds about the countries (pg_install_country_page()).
    var countries = null;

    // Whether the person chose the country: another language then leaves it.
    var countryChosen = false;

    var COUNTRY_KEY = 'pg_install_country';

    // The time zone the browser is set to, '' when it does not say.
    function browserTimezone() {
        try {
            return Intl.DateTimeFormat().resolvedOptions().timeZone || '';
        } catch (error) {
            return '';
        }
    }

    // What a new site starts with in a country: the names of its currency (and its code) and
    // of the time zone's place, and the sentence that says it. A time zone the
    // server does not take gives the country's own, as the installation does.
    // Null for a country the page does not hold.
    PGInstall.countryLine = function (data, country, timezone) {
        var has = Object.prototype.hasOwnProperty;

        if (!data || !has.call(data.countries, country)) {
            return null;
        }

        var row = data.countries[country];
        var zone = has.call(data.places, timezone) ? timezone : row[1];
        var currency = data.currencies[row[0]];
        var place = has.call(data.places, zone) ? data.places[zone] : zone;

        return {
            currency: currency,
            code: row[0],
            place: place,
            sentence: data.sentences[row[2]].replace('{currency}', function () { return currency; }).replace('{place}', function () { return place; })
        };
    };

    // The country after another language is chosen: the one suggested for it,
    // or the present one when the person chose that. A language the page does
    // not hold changes nothing.
    PGInstall.countryFor = function (data, language, country, chosen) {
        return (chosen || !data.suggested[language]) ? country : data.suggested[language];
    };

    // The chosen country for the Summary: its name and what it brings.
    PGInstall.countryStart = function () {
        var select = document.getElementById('install_country');
        var start = select ? PGInstall.countryLine(countries, select.value, browserTimezone()) : null;

        if (start) {
            start.name = select.options[select.selectedIndex].text;
        }

        return start;
    };

    function showCountryLine() {
        var select = document.getElementById('install_country');
        var line = document.getElementById('pg_country_line');
        var start = PGInstall.countryLine(countries, select.value, browserTimezone());

        if (line && start && (line.textContent !== start.sentence)) {
            line.textContent = start.sentence;
        }
    }

    // The select's options in a language, in the order the server gave, with
    // $country chosen.
    function drawCountries(language, country) {
        var select = document.getElementById('install_country');
        var names = countries.names[language];

        if (names && (select.getAttribute('data-pg-language') !== language)) {
            select.textContent = '';
            names.forEach(function (pair) {
                select.appendChild(new Option(pair[1], pair[0]));
            });
            select.setAttribute('data-pg-language', language);
        }

        select.value = country;

        if (window.pgCombobox) {
            window.pgCombobox.refresh(select);
        }

        showCountryLine();
    }

    // The tab keeps the language and the country, so a reload before the form
    // was ever sent brings them back; the address is kept with them, as
    // another ?local= asks for another language.
    function keepCountry() {
        try {
            window.sessionStorage.setItem(COUNTRY_KEY, JSON.stringify({
                address: window.location.search,
                language: document.getElementById('default_software_language').value,
                country: document.getElementById('install_country').value,
                chosen: countryChosen
            }));
        } catch (error) {
            // no storage: the choice lasts as long as the page
        }
    }

    function keptCountry() {
        try {
            var kept = JSON.parse(window.sessionStorage.getItem(COUNTRY_KEY) || 'null');

            return (kept && (kept.address === window.location.search) && (kept.language === countries.language) && countries.names[kept.language] && countries.countries[kept.country]) ? kept : null;
        } catch (error) {
            return null;
        }
    }

    // The site is installed: the next one in this tab is asked anew.
    PGInstall.forgetCountry = function () {
        try {
            window.sessionStorage.removeItem(COUNTRY_KEY);
        } catch (error) {
            // nothing was kept
        }
    };

    // Called by the page once it listens to the language field.
    PGInstall.openCountry = function () {
        var select = document.getElementById('install_country');
        var holder = document.getElementById('pg_country_data');
        var field = document.getElementById('default_software_language');

        if (!select || !holder || !field) {
            return;
        }

        countries = JSON.parse(holder.textContent);
        countryChosen = countries.chosen;
        document.getElementById('install_timezone').value = browserTimezone();
        select.setAttribute('data-pg-language', countries.language);

        var country = countries.country;
        var kept = keptCountry();

        if (kept) {
            countryChosen = !!kept.chosen;
            country = kept.country;
        } else if (countryChosen) {
            keepCountry();
        }

        drawCountries(countries.language, country);

        // The panel's searchable select, where there is room for its list; a
        // phone keeps the browser's own.
        if (window.pgCombobox && window.matchMedia && window.matchMedia('(min-width: 576px)').matches) {
            select.setAttribute('data-pg-combobox', '');
            window.pgCombobox.init(select);

            // A fault the server found is marked on the button too, which is
            // drawn once Bootstrap's module has run.
            window.pgUI.ready(function () {
                var line = document.getElementById('install_country_error');

                if (line && !line.hidden) {
                    PGInstall.showField('install_country', line.textContent);
                }
            });
        }

        window.jQuery(field).on('change', function () {
            drawCountries(field.value, PGInstall.countryFor(countries, field.value, select.value, countryChosen));
            keepCountry();
        });

        select.addEventListener('change', function () {
            countryChosen = true;
            PGInstall.showField('install_country', '');
            showCountryLine();
            keepCountry();
        });
    };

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

            return;
        }

        // Opened: one backup row is chosen, the first that can be restored
        // unless one already is.
        if (!way.querySelector('.pg-install-backup.selected')) {
            var row = way.querySelector('.pg-install-backup:not(.disabled)');

            if (row) {
                row.click();
            } else {
                // No backup to restore: nothing is chosen, so Continue says so
                // instead of installing a new site.
                var holder = document.getElementById('pg_source_new_site');
                var folder = document.getElementById('install_from_folder');

                if (holder) {
                    holder.classList.remove('selected');
                }

                if (folder) {
                    folder.value = '';
                }

                var asked = document.getElementById('pg_country_row');

                if (asked) {
                    asked.classList.add('d-none');
                }
            }
        }
    }

    // A text as the template search compares it: lower case, i, I, ı and İ one
    // letter and the Turkish marks dropped, so "cicek" finds "Çiçek". The
    // panel's own fold (backend.src.js) is not loaded in the installer.
    function foldText(text) {
        return String(text).replace(/[\u0130\u0131I]/g, 'i').toLowerCase()
            .replace(/\u015f/g, 's').replace(/\u011f/g, 'g').replace(/\u00fc/g, 'u')
            .replace(/\u00f6/g, 'o').replace(/\u00e7/g, 'c');
    }

    // The Design step's tiles narrowed to the purpose pressed and the words
    // searched. A purpose no template is made for shows them all, and says
    // so. A chosen template the narrowing hides gives way to the first one
    // left, so the preview above shows a template in sight; "later" and the
    // classic sample site stay chosen.
    PGInstall.filterDesigns = function () {
        var tiles = document.querySelectorAll('#pg_design_tiles .pg-design-tile');
        var note = document.getElementById('pg_design_filter_note');
        var count = document.getElementById('pg_design_count');
        var search = document.getElementById('pg_design_search');
        var purpose = (document.getElementById('site_purpose') || {}).value || '';
        var query = search ? foldText(search.value.trim()) : '';
        var made = Array.prototype.some.call(tiles, function (tile) {
            return tile.getAttribute('data-purpose') === purpose;
        });
        var shown = [];

        Array.prototype.forEach.call(tiles, function (tile) {
            var text = foldText(tile.textContent + ' ' + (tile.getAttribute('data-description') || '') + ' ' + (tile.getAttribute('data-highlights') || ''));
            var show = ((purpose === '') || !made || (tile.getAttribute('data-purpose') === purpose)) && ((query === '') || (text.indexOf(query) !== -1));

            tile.classList.toggle('d-none', !show);

            if (show) {
                shown.push(tile);
            }
        });

        if (count) {
            count.textContent = String(shown.length);
        }

        if (note) {
            note.textContent = (shown.length === 0)
                ? note.getAttribute('data-pg-none')
                : (((purpose !== '') && !made) ? note.getAttribute('data-pg-all') : '');
        }

        var chosen = document.querySelector('#pg_design_tiles .pg-design-tile.selected');

        if (chosen && chosen.classList.contains('d-none') && (shown.length > 0)) {
            shown[0].click();
        }
    };

    // A purpose chip pressed is the answer; pressed again it is taken back.
    function choosePurpose(chip) {
        var field = document.getElementById('site_purpose');
        var purpose = (chip.getAttribute('aria-pressed') === 'true') ? '' : chip.getAttribute('data-pg-purpose');

        if (field) {
            field.value = purpose;
        }

        Array.prototype.forEach.call(document.querySelectorAll('[data-pg-purpose]'), function (other) {
            other.setAttribute('aria-pressed', (other.getAttribute('data-pg-purpose') === purpose) ? 'true' : 'false');
        });

        PGInstall.filterDesigns();
    }

    onReady(function () {
        if (document.getElementById('pg_design_tiles')) {
            PGInstall.filterDesigns();
        }

        document.addEventListener('input', function (event) {
            if (event.target.id === 'pg_design_search') {
                PGInstall.filterDesigns();
            }
        });

        var arrowed = false;

        document.addEventListener('keydown', function () {
            arrowed = true;
        }, true);
        document.addEventListener('pointerdown', function () {
            arrowed = false;
        }, true);

        document.addEventListener('change', function (event) {
            if (event.target.matches('input[name="pg_language_choice"]') && event.target.checked) {
                askLanguage(event.target.value, arrowed ? 900 : 0);
            }
        });

        document.addEventListener('click', function (event) {
            var item = event.target.closest('[data-pg-install-language]');

            if (item) {
                askLanguage(item.getAttribute('data-pg-install-language'), 0);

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

            var chip = event.target.closest('[data-pg-purpose]');

            if (chip) {
                choosePurpose(chip);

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

        // A field left by pressing a button is checked once the press is over:
        // its line going away moves the button up from under the pointer, and
        // the browser then sends no click.
        var pressing = false;
        var waiting = '';

        document.addEventListener('mousedown', function () {
            pressing = true;
        }, true);

        document.addEventListener('mouseup', function () {
            pressing = false;

            setTimeout(function () {
                var field = waiting;

                waiting = '';

                if (field) {
                    PGInstall.onLeave(field);
                }
            }, 0);
        }, true);

        document.addEventListener('focusout', function (event) {
            var field = event.target;

            // A searchable select is left by its button.
            if (field.id && /_combobox$/.test(field.id)) {
                field = document.getElementById(field.id.replace(/_combobox$/, '')) || field;
            }

            if (!field.id || !field.closest || !field.closest('.pg-install-field') || (typeof PGInstall.onLeave !== 'function')) {
                return;
            }

            if (!changed[field.id] && !(control(field.id) || field).hasAttribute('aria-invalid')) {
                return;
            }

            if (pressing) {
                waiting = field.id;
            } else {
                PGInstall.onLeave(field.id);
            }
        });
    });
})();
