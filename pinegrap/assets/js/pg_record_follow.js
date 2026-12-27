/**
 * Pinegrap - Enterprise Website Platform
 *
 * An open screen shows what an assistant has just changed.
 *
 * Whoever applied a change calls window.pgRecordsChanged(records) with the
 * records it wrote, each {kind, id} and gone: true for one that was deleted.
 * No value travels: the page tells its screens by the document's event
 * "pg-records-changed", the person's other tabs of this site hear the same
 * over a BroadcastChannel, and each screen reads its record again through its
 * own source, with the rights of who has it open. A tab in the background
 * reads once it is looked at. Nothing is asked of the server otherwise.
 *
 * A screen joins with one attribute, data-pg-records:
 *
 * - "product" on a list table (the source's 'records', list_table.php): the
 *   rows of those records are drawn again in place (Driver.prototype.again()).
 *   More than one kind: a space between them. A list whose row ids are made
 *   from the records' says how: "page*2 form*2+1".
 * - "product:12" on a form (pg_record_form_attributes()): its page is read
 *   once more and what differs from what the server drew before is written
 *   into the fields, by each field's own setter and with its events, so what
 *   the screen works out from them follows. The hidden values the form opened
 *   with follow too. An element marked data-pg-records-part="name" (a head,
 *   a card that only shows) is exchanged whole; a time told from now in it
 *   stands in an element marked data-pg-records-time.
 * - "booking" on a part that shows many records without being a list table
 *   (an agenda, a month), named by data-pg-records-view: the page is read
 *   once more and the part exchanged whole. The name says which view it is,
 *   so a page that opens on another month by now changes nothing.
 *
 * With something typed and not saved, or where the screen cannot follow in
 * place (a row more or less, a window it did not have), nothing is written:
 * a line above the form says so and offers "Reload".
 *
 * A screen that is no form of fields joins with the same attribute and an
 * object of its own on that element:
 *
 * - el.pgRecordsList = {again: function (ids, gone) {}} for a list that is
 *   not the list table (the Catalog Manager).
 * - el.pgRecordScreen = {typed: function () {}, follow: function (fresh) {},
 *   gone: function () {}} for an editor that draws one record from its own
 *   data (the offer editor): is something typed, take the values of the page
 *   as read again (false when it cannot, null when they are the same), leave
 *   no way to save.
 *
 * Without such an object a table takes its rows (tr[data-pg-id]) from the
 * page as read again, and any other element that shows one record by many
 * small forms (View Return) gets the line with "Reload".
 *
 * A form's own script may take over a field it draws itself:
 * form.pgRecordOwn = {"field name": function (freshForm) {}}, says of work it
 * keeps outside the fields with form.pgRecordTyped = function () {}, and
 * hears "pg-record-followed" on the form when the new values stand.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function () {
    'use strict';

    var EVENT = 'pg-records-changed';
    // Decisions that follow one another closely are one reading.
    var WAIT = 150;

    // ------------------------------------------------------ what is told

    // The records told, each once; gone wins over changed. Pure.
    function cleaned(records) {
        var found = {};

        (Array.isArray(records) ? records : []).forEach(function (one) {
            var kind = String((one && one.kind) || '');
            var id = parseInt(one && one.id, 10) || 0;

            if (/^[a-z][a-z_]{0,29}$/.test(kind) && (id > 0)) {
                found[kind + ':' + id] = { kind: kind, id: id, gone: !!one.gone || !!(found[kind + ':' + id] || {}).gone };
            }
        });

        return Object.keys(found).map(function (key) {
            return found[key];
        });
    }

    // What of the records an element shows: {ids, gone} of a list's kinds,
    // the ids as its rows have them, {id, gone} of a form's one record, null
    // when none is its. An element that names several records (a menu's
    // items) changed when one of them went, it is not gone itself. Pure.
    function mine(shows, records) {
        var kinds = String(shows || '').split(/\s+/).filter(Boolean);
        var several = (kinds.length > 1) && (kinds[0].indexOf(':') > 0);
        var own = [];

        records.forEach(function (one) {
            kinds.some(function (kind) {
                var made = /^([a-z_]+)\*(\d+)(?:\+(\d+))?$/.exec(kind);

                if ((kind !== one.kind) && (kind !== one.kind + ':' + one.id) && (!made || (made[1] !== one.kind))) {
                    return false;
                }
                own.push({ id: made ? (one.id * made[2]) + (+made[3] || 0) : one.id, gone: one.gone && !several });

                return true;
            });
        });

        if (!own.length) {
            return null;
        }

        return {
            ids: own.map(function (one) { return String(one.id); }),
            gone: own.filter(function (one) { return one.gone; }).map(function (one) { return String(one.id); })
        };
    }

    // The forms of this page that show one record.
    var forms = [];

    // ------------------------------------------------------- a form's fields

    // The boxes that are written one by one: not those of a part that is
    // exchanged whole, nor rows the screen's script draws from the data it
    // is given (data-pg-records-own), which given() compares.
    function controls(form) {
        return Array.prototype.filter.call(form.elements, function (el) {
            return /^(input|select|textarea)$/i.test(el.tagName) && !el.closest('[data-pg-records-part], [data-pg-records-own]') && !/^(submit|button|image|reset|file|password)$/.test(el.type)
                && (el.name || el.id) && (el.name !== 'token');
        });
    }

    // What the server drew into a box; nothing for a time told from now.
    function drawn(el) {
        if (el.hasAttribute('data-pg-records-time')) {
            return '';
        }
        if (el.options) {
            return Array.prototype.filter.call(el.options, function (option) {
                return option.defaultSelected;
            }).map(function (option) {
                return option.value;
            }).join('\n');
        }

        return /^(checkbox|radio)$/.test(el.type) ? (el.defaultChecked ? '1' : '') : el.defaultValue;
    }

    // The fields as the server drew them, each under a key of its own: its
    // name, a box's value with it, and which of several it is.
    function fields(form) {
        var count = {};
        var out = {};

        controls(form).forEach(function (el) {
            var key = (el.name || '#' + el.id) + (/^(checkbox|radio)$/.test(el.type) ? '=' + el.value : '');

            count[key] = (count[key] || 0) + 1;
            out[key + '~' + count[key]] = { el: el, name: el.name || '#' + el.id, was: drawn(el) };
        });

        return out;
    }

    // What the fresh page says otherwise than the first: the keys to write,
    // and the names of fields one of the two does not have. Pure.
    function differ(was, now) {
        var write = [];
        var apart = {};

        Object.keys(now).forEach(function (key) {
            if (!was[key]) {
                apart[now[key].name] = true;
            } else if (was[key].was !== now[key].was) {
                write.push(key);
            }
        });
        Object.keys(was).forEach(function (key) {
            if (!now[key]) {
                apart[was[key].name] = true;
            }
        });

        return { write: write, apart: Object.keys(apart) };
    }

    function editorOf(el) {
        return (window.CKEDITOR && window.CKEDITOR.instances && el.id) ? window.CKEDITOR.instances[el.id] : null;
    }

    function parts(root) {
        var out = {};

        Array.prototype.forEach.call(root.querySelectorAll('[data-pg-records-part]'), function (el) {
            out[el.getAttribute('data-pg-records-part')] = el;
        });

        return out;
    }

    // What an element says: its words, its boxes, its pictures and links,
    // and where it leads when it is a link itself.
    // Without a time told from now ("2 minutes ago"), which every reading
    // words anew, and without what the panel's scripts add (the mark of a
    // required box, a code editor with its row of buttons).
    function says(el) {
        var copy = el.cloneNode(true);

        Array.prototype.forEach.call(copy.querySelectorAll('[data-pg-records-time], .pg-required-marker, .pg-code-editor, .pg-code-field-tools, script'), function (one) {
            one.parentNode.removeChild(one);
        });

        return (el.id || '') + ':' + ((el.tagName === 'A') ? el.getAttribute('href') : '') + ':' + copy.textContent.replace(/\s+/g, '') + ':' + Array.prototype.map.call(copy.querySelectorAll('input, select, textarea, a[href], img[src]'), function (one) {
            if (/^(A|IMG)$/.test(one.tagName)) {
                return one.getAttribute('href') || one.getAttribute('src');
            }

            return (one.name && (one.name !== 'token')) ? one.name + '=' + drawn(one) : '';
        }).join('|');
    }

    // What a page's own scripts were given (a bundle's rows, a card's data):
    // a screen whose scripts would start with other data cannot follow, nor
    // one with a window that is new or says something else.
    function given(root) {
        return Array.prototype.map.call(root.querySelectorAll('script:not([src])'), function (one) {
            return one.closest('[data-pg-records-part]') ? '' : one.textContent;
        }).concat(Array.prototype.map.call(root.querySelectorAll('dialog[id]'), function (one) {
            return says(one);
        })).filter(Boolean);
    }

    function same(before, after) {
        return after.every(function (one) {
            return before.indexOf(one) >= 0;
        });
    }

    // ------------------------------------------------------------- a form

    function Form(form) {
        var self = this;

        this.form = form;
        this.root = form.closest('main') || form;
        this.was = fields(form);
        this.given = given(this.root);
        this.parts = {};
        // A form drawn again after a refused save holds what was typed.
        this.typed = form.hasAttribute('data-pg-records-typed');

        var drawnParts = parts(this.root);

        Object.keys(drawnParts).forEach(function (name) {
            self.parts[name] = says(drawnParts[name]);
        });
    }

    // Is there work of the person's in the form that was not saved, as the
    // question on leaving the page knows it (pg_form_keeper.js); a screen
    // that keeps some of it in its script answers for that. An open window
    // may hold some too.
    Form.prototype.dirty = function () {
        var root = this.root;

        // The form's own, and any other whose fields stand among its cards.
        return this.typed || Array.prototype.some.call(document.forms, function (form) {
            return Array.prototype.some.call(form.elements, function (el) { return root.contains(el); }) && window.pgFormKeeper.changed(form);
        }) || (!!this.form.pgRecordTyped && this.form.pgRecordTyped())
            || !!this.root.querySelector('dialog[open]');
    };

    // The line above the form; reload: with the button that does it.
    Form.prototype.line = function (text, reload) {
        var old = this.bar;
        var bar = document.createElement('div');
        var icon = document.createElement('i');
        var words = document.createElement('div');

        if (old && old.isConnected && (old.getAttribute('data-pg-records-line') === text)) {
            return;
        }

        bar.className = 'alert theme-warning d-flex align-items-center gap-3 pg-print-none';
        bar.setAttribute('role', 'alert');
        bar.setAttribute('data-pg-records-line', text);
        icon.className = 'bi bi-exclamation-circle';
        icon.setAttribute('aria-hidden', 'true');
        words.className = 'flex-grow-1';
        words.textContent = text;
        bar.appendChild(icon);
        bar.appendChild(words);

        if (reload) {
            var button = document.createElement('button');

            button.type = 'button';
            button.className = 'pg-button pg-button-ghost pg-button-sm';
            button.textContent = window.pgLang('Reload');
            button.addEventListener('click', function () {
                window.location.replace(window.location.pathname + window.location.search);
            });
            bar.appendChild(button);
        }

        if (old && old.isConnected) {
            old.parentNode.removeChild(old);
        }

        this.bar = bar;
        this.form.parentNode.insertBefore(bar, this.form);
    };

    Form.prototype.changed = function () {
        this.line(window.pgLang('This record has changed.'), true);
    };

    // The line of an earlier change no longer holds.
    Form.prototype.unline = function () {
        if (this.bar && this.bar.isConnected) {
            this.bar.parentNode.removeChild(this.bar);
        }
    };

    // There is nothing left to save into: no button and no Enter.
    // The page's other small forms (a status, an e-mail) go with it.
    Form.prototype.gone = function () {
        this.line(window.pgLang('This record was deleted or put in the Recycle Bin.'), false);
        Array.prototype.slice.call(this.form.elements || []).concat(Array.prototype.slice.call(this.root.querySelectorAll('button, input'))).forEach(function (el) {
            if ((el.type === 'submit') || (el.type === 'image')) {
                el.disabled = true;
                el.hidden = true;
                el.classList.add('d-none');
            }
        });
        // A save bar with nothing left in it.
        Array.prototype.forEach.call(this.root.querySelectorAll('nav.buttons'), function (bar) {
            bar.classList.toggle('d-none', !bar.querySelector('a, button:not([hidden])'));
        });
    };

    Form.prototype.again = function (gone) {
        var self = this;

        if (gone) {
            this.gone();

            return Promise.resolve();
        }

        if (this.dirty() || !window.pgAssistantFill || !window.pgAssistantFill.put) {
            this.changed();

            return Promise.resolve();
        }

        return page().then(function (fresh) {
            var form = fresh ? fresh.querySelector('form[data-pg-records="' + self.form.getAttribute('data-pg-records') + '"]') : null;

            // Typed while the page was read, or a screen of another kind
            // answered (the sign-in, a refusal).
            if (!form || self.dirty()) {
                self.changed();
                return;
            }

            return self.take(fresh, form);
        }).catch(function () {
            self.changed();
        });
    };

    Form.prototype.take = function (fresh, form) {
        var self = this;
        var root = form.closest('main') || form;
        var now = fields(form);
        var found = differ(this.was, now);
        var own = this.form.pgRecordOwn || {};
        var left = found.apart.filter(function (name) { return !own[name]; });
        var freshParts = parts(root);
        var liveParts = parts(this.root);
        var swap = Object.keys(freshParts).filter(function (name) {
            return self.parts[name] !== says(freshParts[name]);
        });
        var scripts = given(root);
        var ownNames = {};
        var shown = [];
        var hidden = [];
        var held = false;

        if (left.length || !same(this.given, scripts) || swap.some(function (name) { return !liveParts[name]; })) {
            this.changed();
            return;
        }

        found.apart.concat(found.write.map(function (key) { return now[key].name; })).forEach(function (name) {
            if (own[name]) {
                ownNames[name] = true;
            }
        });
        found.write.forEach(function (key) {
            var name = now[key].name;
            var box = now[key].el.closest('[data-pg-picker-field]');

            if (ownNames[name]) {
                return;
            }

            if (now[key].el.type !== 'hidden') {
                shown.push([self.was[key].el, now[key].el]);
            } else if (/_(was|opened)(\[\w*\])?$|^opened_values$/.test(name)) {
                hidden.push(key);
            } else if (box) {
                // The record a picker chose: written through its own box.
                shown.push([self.was[key].el.closest('[data-pg-picker-field]').querySelector('.pg-pfield-input'), box.querySelector('.pg-pfield-input')]);
            } else {
                // Any other hidden value may be one a script keeps by now.
                held = true;
            }
        });

        if (held) {
            this.changed();
            return;
        }

        if (!found.write.length && !swap.length && !Object.keys(ownNames).length) {
            return;
        }

        var let_go = window.pgAssistantFill.still();

        return shown.reduce(function (before, pair) {
            return before.then(function () {
                return window.pgAssistantFill.put(pair[0], pair[1]);
            }).then(function (why) {
                if (why) {
                    throw new Error(why);
                }
            });
        }, Promise.resolve()).then(function () {
            Object.keys(ownNames).forEach(function (name) {
                own[name](form);
            });
            // Last, so a save after a field that would not take its value
            // still knows what the form was opened with.
            hidden.forEach(function (key) {
                self.was[key].el.value = now[key].el.value;
            });
            swap.forEach(function (name) {
                self.exchange(liveParts[name], freshParts[name]);
                self.parts[name] = says(freshParts[name]);
            });
            document.title = fresh.title || document.title;

            // The scripts that answer a field's events run first.
            return new Promise(function (done) { window.setTimeout(done, 0); });
        }).then(function () {
            controls(self.form).forEach(function (el) {
                var editor = editorOf(el);

                if (editor) {
                    editor.resetDirty();
                }
            });
            found.write.forEach(function (key) {
                self.was[key].was = now[key].was;
            });
            // Fields the screen drew anew are the first ones from here on.
            Object.keys(ownNames).forEach(function (name) {
                var live = fields(self.form);

                [self.was, now, live].forEach(function (list, index) {
                    Object.keys(list).forEach(function (key) {
                        if (list[key].name !== name) {
                            return;
                        }
                        if (index === 0) {
                            delete self.was[key];
                        } else if ((index === 1) && live[key]) {
                            self.was[key] = { el: live[key].el, name: name, was: now[key].was };
                        }
                    });
                });
            });
            self.given = scripts;
            self.unline();
            window.pgFormKeeper.saved(self.form);
            // Those among its cards were drawn anew with them.
            swap.forEach(function (name) {
                Array.prototype.forEach.call(parts(self.root)[name].querySelectorAll('input, select, textarea'), function (el) {
                    if (el.form && (el.form !== self.form)) {
                        window.pgFormKeeper.saved(el.form);
                    }
                });
            });
            self.form.dispatchEvent(new CustomEvent('pg-record-followed'));
            window.pgAnnounce(window.pgLang('This record has changed. The screen shows the new values.'));
        }).then(let_go, function () {
            let_go();
            self.changed();
        });
    };

    // A part that only shows, exchanged whole; the focus stays in it.
    Form.prototype.exchange = function (old, fresh) {
        var node = document.importNode(fresh, true);
        var held = old.contains(document.activeElement);

        old.parentNode.replaceChild(node, old);

        if (window.pgInitInjected && window.jQuery) {
            window.pgInitInjected(window.jQuery(node));
        }

        if (held) {
            node.tabIndex = -1;
            node.focus({ preventScroll: true });
        }

        return node;
    };

    // ------------------------------------- an editor that draws its own data

    // The same line and the same rule as a form's, over the element's own
    // el.pgRecordScreen. An element without one cannot follow in place: it
    // only knows whether the page says something else than it did.
    function Editor(el) {
        var was = el.pgRecordScreen ? '' : says(el);

        this.form = el;
        this.root = el;
        this.own = el.pgRecordScreen || {
            typed: function () { return false; },
            follow: function (fresh) {
                var now = fresh.querySelector('[data-pg-records="' + el.getAttribute('data-pg-records') + '"]');

                return (now && (says(now) === was)) ? null : false;
            },
            gone: function () {}
        };
    }

    Editor.prototype.line = Form.prototype.line;
    Editor.prototype.changed = Form.prototype.changed;
    Editor.prototype.unline = Form.prototype.unline;
    Editor.prototype.gone = Form.prototype.gone;

    Editor.prototype.again = function (gone) {
        var self = this;

        if (gone) {
            this.gone();
            this.own.gone();

            return Promise.resolve();
        }
        if (this.own.typed()) {
            this.changed();

            return Promise.resolve();
        }

        return page().then(function (fresh) {
            var took = (fresh && !self.own.typed()) ? self.own.follow(fresh) : false;

            if (took === null) {
                return;
            }
            if (took === false) {
                self.changed();
                return;
            }

            self.unline();
            window.pgAnnounce(window.pgLang('This record has changed. The screen shows the new values.'));
        }).catch(function () {
            self.changed();
        });
    };

    function editor(el) {
        el.pgRecordEditor = el.pgRecordEditor || new Editor(el);

        return el.pgRecordEditor;
    }

    // A plain table: the rows of these records as the page draws them now. A
    // row the page no longer has (deleted, out of the filter) goes.
    function rowsAgain(table, ids) {
        var row = function (root, id) {
            return root.querySelector('tr[data-pg-id="' + id + '"]');
        };

        if (!ids.some(function (id) { return row(table, id); })) {
            return null;
        }

        return page().then(function (fresh) {
            var now = fresh && fresh.querySelector('main');

            ids.forEach(function (id) {
                var old = now ? row(table, id) : null;
                var next = old ? row(now, id) : null;

                if (next) {
                    old.parentNode.replaceChild(document.importNode(next, true), old);
                } else if (old) {
                    old.parentNode.removeChild(old);
                }
            });
        });
    }

    // -------------------------------------------------- the page, once more

    var reading = null;

    // This screen's own page as the server draws it now; one reading for
    // all that ask at once. Null when it did not come.
    function page() {
        reading = reading || window.fetch(window.location.pathname + window.location.search, {
            credentials: 'same-origin',
            cache: 'no-store'
        }).then(function (answer) {
            return (answer.ok && !answer.redirected) ? answer.text() : null;
        }).then(function (html) {
            return (html === null) ? null : new DOMParser().parseFromString(html, 'text/html');
        }).catch(function () {
            return null;
        }).then(function (fresh) {
            reading = null;

            return fresh;
        });

        return reading;
    }

    // ------------------------------------- a view that is no list table

    // An agenda or a month: nothing is typed in it, so it is exchanged whole.
    // It answers where a list table does.
    function view(el, said) {
        el.pgListTable = { again: function () {
            return page().then(function (fresh) {
                var now = fresh ? fresh.querySelector('[data-pg-records-view="' + el.getAttribute('data-pg-records-view') + '"]') : null;
                var next = now ? says(now) : said;

                if ((next === said) || !el.isConnected) {
                    return;
                }

                view(Form.prototype.exchange(el, now), next);
                window.pgAnnounce(window.pgLang('This record has changed. The screen shows the new values.'));
            });
        } };
    }

    // -------------------------------------------------------- who listens

    var waiting = [];
    var timer = 0;
    var channel = null;
    var run = Promise.resolve();

    function look() {
        var records = cleaned(waiting);

        waiting = [];

        // One after the other: a second change is read over the first.
        run = run.then(function () {
            return Promise.all(Array.prototype.map.call(document.querySelectorAll('[data-pg-records]'), function (el) {
                var own = mine(el.getAttribute('data-pg-records'), records);

                if (!own) {
                    return null;
                }
                if (el.pgListTable || el.pgRecordsList) {
                    return (el.pgListTable || el.pgRecordsList).again(own.ids, own.gone);
                }
                if (el.tagName === 'TABLE') {
                    return rowsAgain(el, own.ids);
                }

                var form = forms.filter(function (one) { return one.form === el; })[0];

                return ((form && !el.pgRecordScreen) ? form : editor(el)).again(own.gone.length > 0);
            }));
        }).catch(function () {});
    }

    function later() {
        window.clearTimeout(timer);

        if (waiting.length && !document.hidden) {
            timer = window.setTimeout(look, WAIT);
        }
    }

    function hear(records) {
        waiting = waiting.concat(cleaned(records));
        later();
    }

    window.pgRecordsChanged = function (records) {
        var told = cleaned(records);

        if (!told.length) {
            return;
        }

        document.dispatchEvent(new CustomEvent(EVENT, { detail: { records: told } }));

        if (channel) {
            channel.postMessage(told);
        }
    };

    // For a list printed whole (Driver.prototype.again()) and the tests.
    window.pgRecordFollow = { page: page, forms: forms, cleaned: cleaned, mine: mine, differ: differ };

    function start() {
        Array.prototype.forEach.call(document.querySelectorAll('[data-pg-records-view]'), function (el) {
            view(el, says(el));
        });
        Array.prototype.forEach.call(document.querySelectorAll('form[data-pg-records]'), function (form) {
            forms.push(new Form(form));
        });
        // What an element that is no form, table or list said at first.
        Array.prototype.forEach.call(document.querySelectorAll('[data-pg-records]:not(form):not(table):not(.pg-list-table)'), function (el) {
            if (!el.pgRecordsList && !forms.some(function (one) { return one.form === el; })) {
                editor(el);
            }
        });
        document.addEventListener(EVENT, function (event) {
            hear(event.detail && event.detail.records);
        });
        document.addEventListener('visibilitychange', later);

        // Another site of the same address, in another folder, has its own.
        if (window.BroadcastChannel) {
            channel = new window.BroadcastChannel('pg_records:' + (window.path || '/') + (window.software_directory || ''));
            channel.onmessage = function (event) {
                hear(event.data);
            };
        }

        if (!forms.length) {
            return;
        }

        // Values the browser put back over the page (Back, a reload) were
        // typed before.
        window.addEventListener('pageshow', function () {
            var entry = window.performance && window.performance.getEntriesByType ? window.performance.getEntriesByType('navigation')[0] : null;

            if (!entry || ((entry.type !== 'back_forward') && (entry.type !== 'reload'))) {
                return;
            }
            forms.forEach(function (one) {
                one.typed = one.typed || Object.keys(one.was).some(function (key) {
                    var el = one.was[key].el;

                    return /^(checkbox|radio)$/.test(el.type) ? (el.checked !== el.defaultChecked)
                        : (((el.type === 'text') || (el.type === 'textarea')) && !el.hasAttribute('inputmask') && !el.pgFieldKind && (el.value !== el.defaultValue));
                });
            });
        });
    }

    if (typeof document !== 'undefined') {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', start);
        } else {
            start();
        }
    }
}());
