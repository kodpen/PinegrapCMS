/**
 * Pinegrap - Enterprise Website Platform
 *
 * A file box of a site form refuses a file it does not take as soon as the
 * file is chosen: of another type, too large, or too large together with the
 * other files of the form. The reason stands under the box, a screen reader
 * says it, and the form is not sent until another file is chosen or the file
 * is removed. Help only: the server checks every file again, and without
 * this script the form works as it is.
 *
 * What a box takes is its data-pg-file-box (pg_file_box_data() in
 * includes/fn/file_box.php): types, max, total and the sentences, {file}
 * standing for the file's name. Listens on the document, so a box drawn
 * later (a cart drawn again) is checked too.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function () {
    'use strict';

    var BOX = 'input[type="file"][data-pg-file-box]';

    function rule(box) {
        try {
            return JSON.parse(box.getAttribute('data-pg-file-box')) || {};
        } catch (e) {
            return {};
        }
    }

    // Why one file is refused, '' when it is taken.
    function refusal(takes, file) {
        var says = takes.says || {};
        var types = takes.types || [];
        var dot = file.name.lastIndexOf('.');
        var type = dot < 0 ? '' : file.name.slice(dot + 1).toLowerCase();
        var why = '';

        if (types.length && types.indexOf(type) < 0) {
            why = ((type === 'heic' || type === 'heif') && says.heic) || says.type || '';
        } else if (takes.max > 0 && file.size > takes.max) {
            why = says.size || '';
        }

        return why.split('{file}').join(file.name);
    }

    function own(box) {
        return box.id ? box.id : 'pg-field-' + box.name.replace(/[^A-Za-z0-9_-]+/g, '-');
    }

    function described(box) {
        return (box.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean);
    }

    function describe(box, ids) {
        if (ids.length) {
            box.setAttribute('aria-describedby', ids.join(' '));
        } else {
            box.removeAttribute('aria-describedby');
        }
    }

    // The message a box names already: the server's, or the form's own check's.
    function said(box) {
        return described(box).map(function (id) {
            return document.getElementById(id);
        }).filter(function (el) {
            return el && el.classList.contains('invalid-feedback');
        })[0] || null;
    }

    // Before the line that says what the box takes, when that follows the box:
    // a theme's script may have put the box inside a button, where a text
    // would not be seen. Else after the box and a label right behind it, or
    // last in an input group, which puts it on a line of its own.
    /* @pg-site-output */
    function place(box, el) {
        var parent = box.parentElement;
        var next = box.nextElementSibling;
        var ids = described(box);
        var node = box;
        var i;

        for (i = 0; node && node !== box.form && i < 8; i++, node = node.parentElement) {
            if (node.nextElementSibling && ids.indexOf(node.nextElementSibling.id) >= 0) {
                node.insertAdjacentElement('afterend', el);
                return;
            }
        }

        if (parent && parent.classList.contains('input-group')) {
            parent.classList.add('has-validation');
            parent.appendChild(el);
        } else {
            (next && next.tagName === 'LABEL' ? next : box).insertAdjacentElement('afterend', el);
        }
    }

    function drop(el) {
        if (el && el.parentNode) {
            el.parentNode.removeChild(el);
        }
    }

    /* @pg-site-output */
    function show(box, why, takes) {
        var held = box.form && box.form.hasAttribute('novalidate');
        var text = said(box);
        var button = document.getElementById(own(box) + '-remove');

        // A form that checks its own fields holds itself back by this.
        if (held) {
            box.setCustomValidity(why);
        }

        if (!why) {
            if (box.pgFileRefused) {
                box.pgFileRefused = false;
                box.classList.remove('is-invalid');
                box.removeAttribute('aria-invalid');
                if (text) {
                    describe(box, described(box).filter(function (id) { return id !== text.id; }));
                    drop(text);
                }
                drop(button);
            }
            return;
        }

        if (!text) {
            text = document.createElement('div');
            text.id = own(box) + '-feedback';
            text.className = 'invalid-feedback d-block pg-inline-feedback';
            place(box, text);
            describe(box, described(box).concat(text.id));
        }
        // The same words are not written again: a screen reader would say them
        // a second time.
        text.setAttribute('role', 'alert');
        if (text.textContent !== why) {
            text.textContent = why;
        }

        if (!button) {
            button = document.createElement('button');
            button.type = 'button';
            button.id = own(box) + '-remove';
            button.className = 'btn btn-link btn-sm p-0 d-block pg-file-box-remove';
            button.textContent = (takes.says && takes.says.remove) || '';
            button.addEventListener('click', function () {
                box.value = '';
                box.dispatchEvent(new Event('change', { bubbles: true }));
                box.focus();
            });
            text.insertAdjacentElement('afterend', button);
        }

        box.pgFileRefused = true;
        box.classList.add('is-invalid');
        box.setAttribute('aria-invalid', 'true');
    }

    function boxes(form, box) {
        return Array.prototype.filter.call(form ? form.elements : [box], function (el) {
            return el.matches && el.matches(BOX);
        });
    }

    // Every box of the form: the files together may fit once one is gone.
    // Too large together is said at the box chosen last.
    function check(form, last) {
        var list = boxes(form, last);
        var sum = 0;
        var filled = null;
        var whys = list.map(function (box) {
            var takes = rule(box);
            var why = '';

            if (!box.disabled) {
                Array.prototype.forEach.call(box.files || [], function (file) {
                    why = why || refusal(takes, file);
                    sum += file.size;
                    filled = box;
                });
            }
            return why;
        });
        var at = last && last.files && last.files.length ? last : list.filter(function (box) { return box.pgFileTotal; })[0] || filled;

        list.forEach(function (box, i) {
            var takes = rule(box);

            box.pgFileTotal = false;
            if (box === at && !whys.some(Boolean) && takes.total > 0 && sum > takes.total) {
                whys[i] = (takes.says && takes.says.total) || '';
                box.pgFileTotal = true;
            }
            show(box, whys[i], takes);
        });
    }

    document.addEventListener('change', function (e) {
        if (e.target && e.target.matches && e.target.matches(BOX)) {
            check(e.target.form, e.target);
        }
    }, true);

    document.addEventListener('reset', function (e) {
        setTimeout(function () { check(e.target, null); }, 0);
    });

    // Before the form's own listeners and the line "It is being sent". A form
    // of the form widgets stops itself and lists its other fields too. The
    // cart's Update and Checkout carry formnovalidate, as a required field
    // must not hold them back, and send the file all the same: they wait.
    document.addEventListener('submit', function (e) {
        var form = e.target;
        var bad;

        if (!form || !form.elements || form.hasAttribute('data-pg-validated')) {
            return;
        }
        bad = boxes(form, null).filter(function (box) { return box.pgFileRefused && !box.disabled; })[0];
        if (bad) {
            e.preventDefault();
            e.stopImmediatePropagation();
            bad.focus();
        }
    }, true);

    // Back from the next page a browser may still hold the files.
    window.addEventListener('pageshow', function () {
        var seen = [];

        Array.prototype.forEach.call(document.querySelectorAll(BOX), function (box) {
            if (box.files && box.files.length && seen.indexOf(box.form) < 0) {
                seen.push(box.form);
                check(box.form, box);
            }
        });
    });
})();
