/**
 * Pinegrap - Enterprise Website Platform
 *
 * The booking widget on a site page (includes/fn/widgets_booking.php): the
 * visitor picks a service, a staff member or "anyone", a free day on the
 * month calendar of pg_datetime.js, then a time, which booking_slots.php
 * holds for them while they give their details; the confirm request books
 * it, or sends them back to the times when it was taken, the hold ran out or
 * another tab holds a different time since.
 * A service with a deposit answers the details with its payment, drawn in
 * the details step in place of the form; paying posts that form to
 * booking_slots.php, which ends on this page again with the
 * #pg-booking-payment fragment, and the widget asks how the payment went. A
 * mark in the browser's storage makes it ask on a plain opening too, while
 * the time of an unpaid deposit is held.
 * A field a design adds to the details form (ownAnswers()) goes with them and
 * is kept in the booking's notes.
 * The held time and the closing words are seen once, in the part that shows
 * them (sayIn()); the status line says the rest.
 * The widget's parts are found by the attributes their
 * bindings gave them (data-pg-booking-part, data-pg-booking-action), never
 * by a class, so a designer may style and move them freely.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function (window, document) {
    'use strict';

    var STEPS = ['step_service', 'step_staff', 'step_when', 'step_details', 'step_done'];
    var FIELDS = ['name', 'email', 'phone', 'notes', 'consent'];
    var WAITING = 'pg_booking_payment';
    // The rules of Bootstrap's visually-hidden, for a site without its CSS.
    var UNSEEN = 'position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0';
    // How long the hidden words stay, in milliseconds: read out by then, and
    // gone for a reader who walks the page.
    var HEARD = 6000;

    function pad(n) {
        return (n < 10 ? '0' : '') + n;
    }

    // The date (YYYY-MM-DD) in a zone at a moment: the free days are the
    // site's, so the calendar opens on the site's today, not the visitor's.
    // The visitor's own date where the browser cannot read the zone.
    function zoneToday(zone, now) {
        try {
            var out = {};
            new Intl.DateTimeFormat('en-US', { timeZone: zone, year: 'numeric', month: '2-digit', day: '2-digit' }).formatToParts(now).forEach(function (part) {
                out[part.type] = part.value;
            });
            if (/^\d{4}$/.test(out.year) && /^\d{2}$/.test(out.month) && /^\d{2}$/.test(out.day)) {
                return out.year + '-' + out.month + '-' + out.day;
            }
        } catch (e) {
            // An unknown zone or no Intl: the visitor's date below.
        }
        return now.getFullYear() + '-' + pad(now.getMonth() + 1) + '-' + pad(now.getDate());
    }

    // The day the month starts on, as the page's date fields have it: the
    // picker options the site loader printed (get_date_picker_format(), the
    // language's own first day); without them Monday in Turkish only.
    function firstWeekday(lang) {
        var o = window.datetimepicker_options;
        if (o && o.firstDay !== undefined) {
            return +o.firstDay || 0;
        }
        return lang === 'tr' ? 1 : 0;
    }

    // Whether a cookie written here can be read back: the hold is kept in the
    // session. navigator.cookieEnabled is no answer: Chromium says true with
    // every cookie blocked, and in a frame of another site.
    function keepsCookies() {
        try {
            document.cookie = 'pg_cookie_test=1; path=/; SameSite=Lax';
            var kept = /(?:^|; )pg_cookie_test=1/.test(document.cookie);
            document.cookie = 'pg_cookie_test=; path=/; max-age=0; SameSite=Lax';
            return kept;
        } catch (e) {
            return false;
        }
    }

    function readSettings(root) {
        try {
            return JSON.parse(root.getAttribute('data-pg-booking')) || null;
        } catch (e) {
            return null;
        }
    }

    // The payment this browser waits with (service, staff, start, until in
    // milliseconds), or null: the page is the same for everyone and cannot
    // know. A mark whose time ran out is taken away.
    function waiting() {
        try {
            var kept = window.localStorage.getItem(WAITING), mark = kept ? JSON.parse(kept) : null;
            if (mark && mark.until > Date.now()) {
                return mark;
            }
            if (kept) {
                window.localStorage.removeItem(WAITING);
            }
        } catch (e) {
            // No storage, or not a mark: nothing waits.
        }
        return null;
    }

    // Takes the mark away; with held, only when it is that time's: another tab
    // may wait with a payment of its own.
    function endWaiting(held) {
        var mark = waiting();
        if (mark && (!held || (mark.service === held.service && mark.staff === held.staff && mark.start === held.start))) {
            window.localStorage.removeItem(WAITING);
        }
    }

    function fill(text, values) {
        return String(text || '').replace(/\{(\w+)\}/g, function (all, key) {
            return Object.prototype.hasOwnProperty.call(values, key) ? values[key] : all;
        });
    }

    // The answers of the fields a design adds to the details form beside the
    // five the widget knows (an animal's name, a number plate): what stands on
    // the field's label and what was answered, in the form's order. The boxes
    // ticked under one name are one answer. A chosen file cannot go with the
    // details, so its name goes with the word that it was not sent.
    function ownAnswers(form) {
        var list = [], ticked = {};
        Array.prototype.forEach.call(form.elements, function (el) {
            var type = String(el.type || '').toLowerCase(), group = type === 'checkbox' || type === 'radio';
            if (!el.name || el.disabled || FIELDS.indexOf(el.name) !== -1 || /^(hidden|password|submit|button|reset|image|fieldset)$/.test(type) || (group && !el.checked)) {
                return;
            }
            var own = el.labels && el.labels[0] ? el.labels[0].textContent : '', value = '', file = false;
            var box = group && el.closest ? el.closest('fieldset') : null;
            var legend = box && box.querySelector('legend') ? box.querySelector('legend').textContent : '';
            if (type === 'file') {
                file = true;
                value = Array.prototype.map.call(el.files || [], function (one) { return one.name; }).join(', ');
            } else if (group) {
                value = el.value !== 'on' && (legend || type === 'radio') ? el.value : (legend ? own : '\u2713');
            } else if (el.options) {
                value = Array.prototype.filter.call(el.options, function (one) { return one.selected && one.value !== ''; }).map(function (one) { return one.text; }).join(', ');
            } else {
                value = el.value;
            }
            value = String(value || '').trim();
            if (value === '') {
                return;
            }
            if (group && Object.prototype.hasOwnProperty.call(ticked, el.name) && legend) {
                ticked[el.name].value += ', ' + value;
                return;
            }
            var label = String(legend || (type === 'radio' ? '' : own) || el.getAttribute('aria-label') || el.placeholder || el.name).replace(/\s+/g, ' ').replace(/[\s*:]+$/, '').trim();
            var answer = { label: (label || el.name).slice(0, 100), value: value.slice(0, 1000) };
            if (file) {
                answer.file = true;
            }
            if (group) {
                ticked[el.name] = answer;
            }
            list.push(answer);
        });
        return list.slice(0, 30);
    }

    function Widget(root, settings) {
        this.root = root;
        this.s = settings;
        this.w = settings.words || {};
        this.state = { service: 0, staff: 0, day: '', month: '', path: ['step_service'] };
        this.calendar = null;
        this.lang = String(document.documentElement.lang || 'en').slice(0, 2).toLowerCase();
        this.request = 0;
        this.monthRequest = 0;
        this.holdRequest = 0;
        this.holding = null;
        this.voice = null;
        this.voiced = 0;
    }

    Widget.prototype.part = function (name) {
        return this.root.querySelector('[data-pg-booking-part="' + name + '"]');
    };

    Widget.prototype.say = function (text) {
        var status = this.part('status');
        if (status) {
            status.textContent = text || '';
        }
        this.whisper('');
    };

    // Words for a screen reader alone, in a live region that must stand on
    // the page before they come.
    Widget.prototype.whisper = function (text) {
        var voice = this.voice;
        if (!voice) {
            return;
        }
        window.clearTimeout(this.voiced);
        voice.textContent = text;
        if (text) {
            this.voiced = window.setTimeout(function () {
                voice.textContent = '';
            }, HEARD);
        }
    };

    // Says what a part of the step shown has just been filled with: seen in
    // the part, so only read out here. The status line shows it when a design
    // left the part out or put it where this step does not show it. A widget
    // that is itself out of sight (a closed tab) tells nothing of its parts.
    Widget.prototype.sayIn = function (part, text) {
        if (part && (part.getClientRects().length || !this.root.getClientRects().length)) {
            this.say('');
            this.whisper(text);
        } else {
            this.say(text);
        }
    };

    // Empties the parts of a time or a booking that is over: a design may
    // show them outside their steps.
    Widget.prototype.forget = function () {
        var summary = this.part('summary'), done = this.part('done'), link = this.root.querySelector('[data-pg-booking-manage]');
        if (summary) {
            summary.textContent = '';
            summary.hidden = true;
        }
        // Ahead of the words: emptying them takes the link out of its place.
        if (link) {
            link.parentNode.removeChild(link);
        }
        if (done) {
            done.textContent = '';
        }
    };

    // say() for a refusal: the status line stands under the times, off the
    // screen on a phone, so it is brought into view.
    Widget.prototype.tell = function (text) {
        var status = this.part('status');
        this.say(text);
        if (status && status.scrollIntoView) {
            status.scrollIntoView({ block: 'nearest' });
        }
    };

    // focus false draws the step without moving the focus: the first step
    // on page load, so the page does not scroll to the widget. still true
    // moves the focus but leaves the scrolling to tell().
    Widget.prototype.show = function (step, focus, still) {
        var self = this;
        STEPS.forEach(function (name) {
            var el = self.part(name);
            if (el) {
                el.hidden = (name !== step);
            }
        });
        var shown = this.part(step);
        var heading = shown && shown.querySelector('h1, h2, h3, h4, h5, h6');
        if (heading && focus !== false) {
            if (!heading.hasAttribute('tabindex')) {
                heading.setAttribute('tabindex', '-1');
            }
            heading.focus({ preventScroll: !!still });
        }
    };

    Widget.prototype.go = function (step) {
        this.state.path.push(step);
        this.say('');
        this.show(step);
    };

    Widget.prototype.back = function () {
        var path = this.state.path;
        // The details on their way book the time: leaving them now would
        // offer the times again beside a booking already made.
        if (path.length < 2 || this.sending) {
            return;
        }
        this.request++;
        this.dropHold();
        var left = path.pop();
        if (left === 'step_details') {
            this.unpay();
            this.release(this.state.held);
            this.state.held = null;
            this.forget();
        }
        this.say('');
        this.show(path[path.length - 1]);
        // The list was read before the time was held: one given back since
        // (the hold this one replaced) is free again.
        if (left === 'step_details' && this.state.day && path[path.length - 1] === 'step_when') {
            this.loadMonth(this.state.month, true);
            this.pickDay(this.state.day);
        }
    };

    // Gives a time back. The request names it: the session keeps the last hold
    // only, and another tab may have taken a different time since.
    Widget.prototype.release = function (held) {
        if (held) {
            endWaiting(held);
            this.post({ action: 'release', service: held.service, staff: held.staff, start: held.start }).then(null, function () {});
        }
    };

    Widget.prototype.post = function (body) {
        return window.fetch(this.s.url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
            body: JSON.stringify(body)
        }).then(function (response) {
            return response.json().catch(function () {
                return { ok: false };
            });
        });
    };

    Widget.prototype.button = function (text, onClick, pressed) {
        var b = document.createElement('button');
        b.type = 'button';
        b.className = 'btn btn-outline-primary';
        b.textContent = text;
        if (pressed !== undefined) {
            b.setAttribute('aria-pressed', pressed ? 'true' : 'false');
        }
        b.addEventListener('click', onClick);
        return b;
    };

    Widget.prototype.pickService = function (id) {
        var self = this, staff = (this.s.staff && this.s.staff[String(id)]) || [];
        this.state.service = id;
        if (!staff.length) {
            return;
        }
        this.forget();
        if (staff.length === 1 || !this.part('step_staff')) {
            this.state.staff = staff.length === 1 ? staff[0].id : 0;
            this.openWhen();
            return;
        }
        var list = this.part('staff');
        if (list) {
            list.innerHTML = '';
            list.setAttribute('role', 'group');
            var choose = function (staffId) {
                return function () {
                    self.state.staff = staffId;
                    self.openWhen();
                };
            };
            list.appendChild(this.button(this.w.anyone, choose(0)));
            staff.forEach(function (person) {
                list.appendChild(self.button(person.name, choose(person.id)));
            });
        }
        this.go('step_staff');
    };

    Widget.prototype.openWhen = function () {
        var self = this, today = zoneToday(this.s.zone, new Date()), month = today.slice(0, 7);
        this.state.day = '';
        this.state.month = month;
        this.request++;
        this.dropHold();
        this.clearTimes();
        this.go('step_when');
        var mount = this.part('calendar');
        if (!mount || !window.pgDateTime) {
            return;
        }
        window.pgDateTime.whenReady(function () {
            if (self.calendar) {
                self.calendar.destroy();
            }
            self.calendar = window.pgDateTime.month(mount, {
                month: month,
                days: [],
                locale: self.lang,
                firstWeekday: firstWeekday(self.lang),
                dateMin: today,
                onPick: function (iso) {
                    self.pickDay(iso);
                },
                onMonth: function (shown) {
                    self.loadMonth(shown);
                }
            });
            self.loadMonth(month);
        });
    };

    // quiet: the status line is left to the day's times read at the same
    // time; the month and the day have tickets of their own.
    Widget.prototype.loadMonth = function (month, quiet) {
        var self = this, ticket = ++this.monthRequest;
        this.state.month = month;
        if (!quiet) {
            this.say(this.w.loading);
        }
        this.post({ action: 'month', service: this.state.service, staff: this.state.staff, month: month }).then(function (answer) {
            if (ticket !== self.monthRequest) {
                return;
            }
            var days = (answer && answer.ok && answer.days) || [];
            if (self.calendar) {
                self.calendar.days(days);
            }
            if (quiet && answer && answer.ok) {
                return;
            }
            self.say(answer && answer.ok ? (days.length ? '' : self.w.noDays) : (answer.message || self.w.failed));
        }, function () {
            if (ticket === self.monthRequest) {
                self.say(self.w.failed);
            }
        });
    };

    Widget.prototype.dayLabel = function (iso) {
        try {
            return new Intl.DateTimeFormat(this.lang, { dateStyle: 'full', timeZone: 'UTC' }).format(new Date(iso + 'T12:00:00Z'));
        } catch (e) {
            return iso;
        }
    };

    // A day and its time's label with the site's zone, which the label is
    // written in and the visitor's may not be.
    Widget.prototype.whenText = function (day, label) {
        return this.dayLabel(day) + ' ' + label + (this.s.zone ? ' (' + this.s.zone + ')' : '');
    };

    Widget.prototype.clearTimes = function () {
        var list = this.part('times');
        if (list) {
            list.innerHTML = '';
        }
    };

    // The focus on the list of times before it is emptied and read again: the
    // pressed button leaves it, and the focus would fall to the top of the
    // page. A visitor who has moved on meanwhile is left there.
    Widget.prototype.focusTimes = function () {
        var list = this.part('times'), active = document.activeElement;
        if (list && (!active || active === document.body || list.contains(active))) {
            list.setAttribute('tabindex', '-1');
            list.focus({ preventScroll: true });
        }
    };

    // The times cannot be pressed while one of them is being held.
    Widget.prototype.lockTimes = function (locked) {
        var list = this.part('times');
        Array.prototype.forEach.call(list ? list.querySelectorAll('button') : [], function (b) {
            b.disabled = locked;
        });
    };

    // Leaves a hold whose answer has not come: the answer opens nothing any
    // more, and the time is given back after it (the requests of a session
    // run in the order they were sent).
    Widget.prototype.dropHold = function () {
        if (!this.holding) {
            return;
        }
        this.holdRequest++;
        this.lockTimes(false);
        this.release(this.holding);
        this.holding = null;
    };

    // note: a sentence said before the day's times (why they were read again).
    // The times of the day before leave the list at once: pressed now, they
    // would be held under the new day's name.
    Widget.prototype.pickDay = function (iso, note) {
        var self = this, ticket = ++this.request, list = this.part('times');
        this.dropHold();
        this.state.day = iso;
        this.clearTimes();
        this.say(this.w.loading);
        this.post({ action: 'day', service: this.state.service, staff: this.state.staff, day: iso }).then(function (answer) {
            if (ticket !== self.request || !list) {
                return;
            }
            var times = (answer && answer.ok && answer.times) || [];
            list.innerHTML = '';
            list.setAttribute('role', 'group');
            list.setAttribute('aria-label', fill(self.w.times, { day: self.dayLabel(iso) }));
            times.forEach(function (time) {
                list.appendChild(self.button(time.label, function () {
                    self.hold(time);
                }));
            });
            self[note ? 'tell' : 'say']((note ? note + ' ' : '') + (answer && answer.ok ? (times.length ? fill(self.w.times, { day: self.dayLabel(iso) }) + '. ' + fill(self.w.zoneNote, { zone: self.s.zone }) : self.w.noTimes) : (answer.message || self.w.failed)));
        }, function () {
            if (ticket === self.request) {
                self[note ? 'tell' : 'say'](self.w.failed);
            }
        });
    };

    Widget.prototype.hold = function (time) {
        var self = this, ticket, day = this.state.day, pressed = document.activeElement;
        if (this.holding) {
            return;
        }
        ticket = ++this.holdRequest;
        this.holding = { service: this.state.service, staff: time.staff, start: time.start };
        this.lockTimes(true);
        this.say(this.w.loading);
        // Whether the answer is still waited for; the times are free again.
        var ended = function () {
            if (ticket !== self.holdRequest) {
                return false;
            }
            self.holding = null;
            self.lockTimes(false);
            return true;
        };
        var refused = function (text) {
            self.tell(text);
            // A button loses the focus while it is disabled.
            if (pressed && pressed.focus && document.activeElement === document.body) {
                pressed.focus({ preventScroll: true });
            }
        };
        var body = { action: 'hold', service: this.state.service, staff: time.staff, start: time.start };
        if (!keepsCookies()) {
            body.cookies = false;
        }
        // A new hold gives back the one before, with its payment.
        endWaiting();
        this.post(body).then(function (answer) {
            if (!ended()) {
                return;
            }
            if (answer && answer.ok && answer.hold) {
                self.state.held = { service: body.service, start: time.start, staff: time.staff, until: answer.hold.until,
                    when: self.whenText(day, answer.hold.label) };
                self.prefill(answer.visitor || {});
                var text = fill(self.w.held, { time: self.state.held.when, minutes: self.s.hold });
                var summary = self.part('summary');
                if (summary) {
                    summary.textContent = text;
                    summary.hidden = false;
                }
                self.go('step_details');
                self.sayIn(summary, text);
                return;
            }
            if (answer && answer.error === 'taken') {
                self.focusTimes();
                self.loadMonth(self.state.month, true);
                self.pickDay(day, answer.message || self.w.taken);
                return;
            }
            refused((answer && answer.message) || self.w.failed);
        }, function () {
            if (ended()) {
                refused(self.w.failed);
            }
        });
    };

    Widget.prototype.field = function (name) {
        var form = this.part('form');
        return form && form.elements ? form.elements.namedItem(name) : null;
    };

    // A signed-in visitor's details go into the boxes still empty.
    Widget.prototype.prefill = function (visitor) {
        var self = this;
        ['name', 'email', 'phone'].forEach(function (name) {
            var el = self.field(name);
            if (el && !el.value && visitor[name]) {
                el.value = visitor[name];
            }
        });
    };

    // What the page was opened about (?about=, the title of the home, room or
    // car whose page linked here): the notes box starts with it, so staff
    // read what the appointment is for. The visitor may change it.
    Widget.prototype.about = function () {
        var el = this.field('notes'), text = '';
        if (!el || el.value || !window.URLSearchParams) {
            return;
        }
        try {
            text = new window.URLSearchParams(window.location.search).get('about') || '';
        } catch (e) {
            return;
        }
        text = text.replace(/[\u0000-\u001f\u007f]+/g, ' ').trim().slice(0, 200);
        if (text) {
            // The default too: the form's reset brings it back.
            el.defaultValue = text;
            el.value = text;
        }
    };

    Widget.prototype.mark = function (errors) {
        var self = this, first = null;
        FIELDS.forEach(function (name) {
            var el = self.field(name);
            if (!el || !el.setAttribute) {
                return;
            }
            var bad = Object.prototype.hasOwnProperty.call(errors, name);
            el.setAttribute('aria-invalid', bad ? 'true' : 'false');
            el.classList.toggle('is-invalid', bad);
            if (bad && !first) {
                first = el;
            }
        });
        return first;
    };

    // Back to the times of the held day, which are read again: the time
    // was taken by someone else, the hold ran out or another tab holds a
    // different time.
    Widget.prototype.lost = function (message) {
        var path = this.state.path;
        while (path.length > 1 && path[path.length - 1] !== 'step_when') {
            path.pop();
        }
        this.state.held = null;
        this.unpay();
        this.forget();
        this.show('step_when', true, true);
        this.loadMonth(this.state.month, true);
        this.pickDay(this.state.day, message);
    };

    // The closing words, the booking's day and hour (when, '' without one)
    // and, under them, the link that changes the booking: only the answer that
    // made it carries one, so nothing here keeps it.
    Widget.prototype.close = function (answer, when) {
        var done = this.part('done'), manage = answer.manage, text = answer.message || '';
        this.forget();
        if (done) {
            done.textContent = text + (when ? ' ' : '');
            if (when) {
                var time = document.createElement('span');
                time.className = 'd-block mt-2';
                time.textContent = when;
                done.appendChild(time);
            }
        }
        this.sayIn(done, text + (when ? ' ' + when : ''));
        // A design may have left the closing words out.
        var place = done || this.part('step_done') || this.part('status');
        if (place && manage && manage.url) {
            var link = document.createElement('a');
            link.className = 'alert-link d-block mt-2';
            link.setAttribute('data-pg-booking-manage', '');
            link.href = manage.url;
            link.textContent = manage.label;
            place.appendChild(link);
        }
    };

    Widget.prototype.confirm = function () {
        var self = this, form = this.part('form');
        if (!form || this.sending) {
            return;
        }
        if (form.checkValidity && !form.checkValidity()) {
            if (form.reportValidity) {
                form.reportValidity();
            }
            return;
        }
        var body = { action: 'confirm', page: window.location.pathname + window.location.search };
        // The time these details are for: only this one is booked, whatever
        // another tab holds since, and sent again after a lost answer they
        // get the booking the first one made.
        if (this.state.held) {
            body.service = this.state.held.service;
            body.staff = this.state.held.staff;
            body.start = this.state.held.start;
        }
        FIELDS.forEach(function (name) {
            var el = self.field(name);
            if (el) {
                body[name] = name === 'consent' ? !!el.checked : String(el.value || '');
            }
        });
        var answers = ownAnswers(form);
        if (answers.length) {
            body.answers = answers;
        }
        var submit = form.querySelector('[type="submit"]');
        this.sending = true;
        if (submit) {
            submit.disabled = true;
        }
        this.say(this.w.sending);
        var finish = function () {
            self.sending = false;
            if (submit) {
                submit.disabled = false;
            }
        };
        this.post(body).then(function (answer) {
            finish();
            answer = answer || {};
            if (answer.ok && answer.status === 'pay') {
                self.mark({});
                self.wait();
                self.pay((answer.pay && answer.pay.html) || '');
                return;
            }
            if (answer.ok) {
                self.mark({});
                var when = self.state.held ? self.state.held.when : '';
                form.reset();
                self.state.path = ['step_done'];
                self.state.held = null;
                self.show('step_done');
                self.close(answer, when);
                return;
            }
            if (answer.error === 'invalid') {
                var errors = answer.fields || {}, first = self.mark(errors), list = [];
                Object.keys(errors).forEach(function (key) {
                    list.push(errors[key]);
                });
                self.say((answer.message || self.w.check) + ' ' + list.join(' '));
                if (first) {
                    first.focus();
                }
                return;
            }
            if (answer.error === 'taken' || answer.error === 'expired' || answer.error === 'other_window') {
                self.lost(answer.message || self.w.taken);
                return;
            }
            self.say(answer.message || self.w.failed);
        }, function () {
            finish();
            self.say(self.w.failed);
        });
    };

    // The deposit's payment in the details step, in place of the form. Its
    // scripts (the card service's and the site's card box) are loaded in
    // order; innerHTML alone would not run them. still leaves the focus where
    // it is.
    Widget.prototype.pay = function (html, still) {
        var form = this.part('form'), step = this.part('step_details');
        if (!step) {
            return;
        }
        this.unpay();
        var box = document.createElement('div');
        box.setAttribute('data-pg-booking-paybox', '');
        box.innerHTML = html;
        if (form) {
            form.hidden = true;
            form.parentNode.insertBefore(box, form.nextSibling);
        } else {
            step.appendChild(box);
        }
        var scripts = Array.prototype.slice.call(box.querySelectorAll('script'));
        var hosted = function () {
            if (window.pgPaymentHosted) {
                window.pgPaymentHosted.setUp();
            }
        };
        scripts.forEach(function (old, index) {
            var script = document.createElement('script');
            if (old.src) {
                script.src = old.src;
                script.async = false;
            } else {
                script.text = old.text;
            }
            if (index === scripts.length - 1) {
                script.addEventListener('load', hosted);
            }
            old.parentNode.replaceChild(script, old);
        });
        if (!scripts.length) {
            hosted();
        }
        this.say('');
        var first = box.querySelector('input:not([type="hidden"]), button');
        if (first && !still) {
            first.focus();
        }
    };

    // Marks the browser: the payment of the held time is open for the minutes
    // of a hold, which the details and every Pay begin anew.
    Widget.prototype.wait = function () {
        var held = this.state.held, minutes = +this.s.hold || 0;
        if (!held || !minutes) {
            return;
        }
        try {
            window.localStorage.setItem(WAITING, JSON.stringify({ service: held.service, staff: held.staff, start: held.start, until: Date.now() + minutes * 60000 }));
        } catch (e) {
            // No storage: the payment opens again only from the way back.
        }
    };

    Widget.prototype.unpay = function () {
        var box = this.root.querySelector('[data-pg-booking-paybox]'), form = this.part('form');
        if (box) {
            box.parentNode.removeChild(box);
        }
        if (form) {
            form.hidden = false;
        }
    };

    // Back on the page after paying: the payment still open (refused, or
    // paid elsewhere and not yet confirmed), the booking made, the time lost, or
    // a payment refused because another tab picked a different time since.
    // plain: the page was opened at its own address with a payment waiting.
    // The visitor did not ask for it, so the focus and the page stay where they
    // are, and a time picked before the answer comes wins.
    Widget.prototype.resume = function (plain) {
        var self = this;
        this.post(plain ? { action: 'payment', waiting: true } : { action: 'payment' }).then(function (answer) {
            answer = answer || {};
            if (plain && (self.holding || self.state.held)) {
                return;
            }
            if (answer.state === 'done' || answer.state === 'expired' || answer.state === 'none') {
                endWaiting();
            }
            if (plain && (answer.state === 'open' || answer.state === 'done')) {
                // The days and times asked for meanwhile say nothing over it.
                self.request++;
                self.monthRequest++;
            }
            // A payment still open stays in the address: it may ask for the
            // page to be loaded again, which then asks for its state again.
            if (!plain && answer.state && answer.state !== 'open' && window.history && window.history.replaceState) {
                window.history.replaceState(null, '', window.location.pathname + window.location.search);
            }
            if (answer.state === 'open') {
                self.state.path = ['step_service', 'step_details'];
                self.state.held = answer.hold || null;
                var when = answer.when ? self.whenText(answer.when.day, answer.when.label) : '';
                var summary = self.part('summary');
                if (summary) {
                    summary.textContent = when;
                    summary.hidden = when === '';
                }
                self.show('step_details', !plain);
                self.pay((answer.pay && answer.pay.html) || '', plain);
            } else if (answer.state === 'done') {
                self.state.path = ['step_done'];
                self.show('step_done', !plain);
                self.close(answer, answer.when ? self.whenText(answer.when.day, answer.when.label) : '');
            } else if (answer.state === 'expired' || answer.state === 'other_window') {
                self[plain ? 'say' : 'tell'](answer.message || self.w.taken);
            }
        }, function () {
            if (!plain) {
                self.say(self.w.failed);
            }
        });
    };

    Widget.prototype.start = function () {
        var self = this, status = this.part('status');
        if (status) {
            status.setAttribute('role', 'status');
            status.setAttribute('aria-live', 'polite');
        }
        this.voice = document.createElement('div');
        this.voice.className = 'visually-hidden';
        this.voice.style.cssText = UNSEEN;
        this.voice.setAttribute('role', 'status');
        this.voice.setAttribute('aria-live', 'polite');
        this.voice.setAttribute('data-pg-booking-voice', '');
        this.root.appendChild(this.voice);
        this.show('step_service', false);
        this.about();
        var back = window.location.hash === '#pg-booking-payment', mark = back ? null : waiting();
        // On a plain opening only the widget that offers the service asks.
        if ((back || (mark && this.s.staff && this.s.staff[String(mark.service)])) && !document.querySelector('[data-pg-booking-resumed]')) {
            this.root.setAttribute('data-pg-booking-resumed', '');
            this.resume(!back);
        }
        this.root.addEventListener('submit', function (event) {
            var form = self.part('form');
            if (form && event.target === form) {
                event.preventDefault();
                self.confirm();
            } else if (event.target && event.target.hasAttribute && event.target.hasAttribute('data-pg-booking-pay')) {
                self.wait();
            }
        });
        this.root.addEventListener('click', function (event) {
            var target = event.target && event.target.closest ? event.target.closest('[data-pg-booking-action]') : null;
            if (!target || !self.root.contains(target)) {
                return;
            }
            event.preventDefault();
            var action = target.getAttribute('data-pg-booking-action');
            if (action === 'service') {
                self.pickService(parseInt(target.getAttribute('data-pg-booking-service'), 10) || 0);
            } else if (action === 'back') {
                self.back();
            }
        });
    };

    function init() {
        var roots = document.querySelectorAll('[data-pg-booking]');
        Array.prototype.forEach.call(roots, function (root) {
            var settings = readSettings(root);
            if (settings && settings.url && !root.pgBooking) {
                root.pgBooking = new Widget(root, settings);
                root.pgBooking.start();
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})(window, document);
