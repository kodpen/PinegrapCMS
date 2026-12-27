/**
 * Pinegrap - Enterprise Website Platform
 *
 * The one date-and-time control: our own parse and format of the site's
 * date and time text, and a calendar on the vendored vanilla-calendar-pro
 * (assets/lib/vanilla-calendar-pro/index.js), with no jQuery and no
 * Bootstrap. The panel's hooks in pg_fields.js draw their fields with it.
 *
 * Values cross this file as ISO text ('2026-10-26', '17:00',
 * '2026-10-26 17:00'), parsed and formatted from the site date order, never
 * by Date() parsing: Date() takes 5/3/2026 as May on a day-first site.
 *
 *   pgDateTime.parseDate(text, order) / formatDate(iso, order)
 *   pgDateTime.parseTime(text) / formatTime(hhmm)
 *   pgDateTime.parseDateTime(text, order) / formatDateTime(iso, order)
 *   pgDateTime.order()                    'day_month' or 'month_day'
 *   pgDateTime.firstDay()                 the day the week starts on (0 is Sunday), null when its tag does not say
 *   pgDateTime.clockTime(hhmm)            '17:05' on the site's clock ('5:05 PM' with 12 hours)
 *   pgDateTime.timeMode()                 12 or 24, from the data-pg-calendar of its tag
 *   pgDateTime.site()                     true on a site page (pg_site_datetime_inject())
 *   pgDateTime.ready() / whenReady(fn)    the calendar library is loaded
 *   pgDateTime.themeOptions(theme)        the library's theme options for an ancestor theme
 *   pgDateTime.attach(box, options)       a calendar for the typed box `box`: a date, a
 *                                         date and time (the time row under the dates)
 *                                         or a time (the time row alone)
 *
 * The library is loaded once, by this file, from the data-pg-calendar-src
 * of its own tag: a settings card that brings the tags again runs this file
 * a second time, and the library itself has no such guard.
 *
 * On a site page (Bootstrap 5.3.8, no pgUI) the tags come from
 * pg_site_datetime_inject() with `site: true` in data-pg-calendar: the
 * calendar is styled by the library's own stylesheet and the Done button
 * takes the Bootstrap 5 classes of its `button`.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function (window, document) {
    'use strict';

    if (window.pgDateTime) {
        return;
    }

    function pad(n) {
        return ('0' + n).slice(-2);
    }

    // ------------------------------------------------------------ formats

    // 'month_day' or 'day_month': the site's own order, which this file's tag
    // carries on every screen (settings()). Without it, the format the page
    // printed with get_date_picker_format() ('m/d/yy' or 'd/m/yy') or in the
    // panel's head (window.pgSiteDates).
    function dateOrder() {
        var own = settings().dateOrder;
        if (own) {
            return own;
        }
        var f = window.date_picker_format
            || (window.datetimepicker_options && window.datetimepicker_options.dateFormat)
            || (window.pgSiteDates && window.pgSiteDates.dateFormat)
            || 'd/m/yy';
        return /^m/i.test(String(f)) ? 'month_day' : 'day_month';
    }

    function validDate(y, m, d) {
        if (m < 1 || m > 12 || d < 1) {
            return false;
        }
        var days = [31, (y % 4 === 0 && (y % 100 !== 0 || y % 400 === 0)) ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
        return d <= days[m - 1];
    }

    // Site text ('26/10/2026', '10/26/2026'; '-' and '.' are read as '/') to
    // '2026-10-26'; '' when it is not a whole, real date.
    function parseDate(text, order) {
        var p = String(text || '').trim().split(/[\/\-.]/);
        if (p.length !== 3 || !/^\d{4}$/.test(p[2]) || !/^\d{1,2}$/.test(p[0]) || !/^\d{1,2}$/.test(p[1])) {
            return '';
        }
        var y = parseInt(p[2], 10);
        var m = parseInt((order || dateOrder()) === 'month_day' ? p[0] : p[1], 10);
        var d = parseInt((order || dateOrder()) === 'month_day' ? p[1] : p[0], 10);
        return validDate(y, m, d) ? (p[2] + '-' + pad(m) + '-' + pad(d)) : '';
    }

    // '2026-10-26' to the site text without leading zeros, as the picker
    // writes it ('26/10/2026'); '' for anything else.
    function formatDate(iso, order) {
        var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(iso || ''));
        if (!m || !validDate(+m[1], +m[2], +m[3])) {
            return '';
        }
        var d = String(+m[3]), mo = String(+m[2]);
        return ((order || dateOrder()) === 'month_day' ? (mo + '/' + d) : (d + '/' + mo)) + '/' + m[1];
    }

    // '5:00 PM', '5 pm', '17:00' or '17:00:00' to '17:00'; '' otherwise.
    // 12 AM is midnight, 12 PM noon. The dotted '17.30' is read too, the
    // Turkish way of writing a time (as the dotted date is): refused, it
    // emptied a native time store and a text store posted it for the server
    // to refuse.
    function parseTime(text) {
        var m = /^(\d{1,2})(?:[:.](\d{2}))?(?:[:.]\d{2})?\s*([ap])?\.?\s*m?\.?$/i.exec(String(text || '').trim());
        if (!m || (!m[2] && !m[3])) {
            return '';
        }
        var h = parseInt(m[1], 10), min = m[2] ? parseInt(m[2], 10) : 0;
        if (min > 59) {
            return '';
        }
        if (m[3]) {
            if (h < 1 || h > 12) {
                return '';
            }
            h = (h % 12) + (m[3].toLowerCase() === 'p' ? 12 : 0);
        } else if (h > 23) {
            return '';
        }
        return pad(h) + ':' + pad(min);
    }

    // '17:00' to '5:00 PM', the picker's "h:mm TT".
    function formatTime(hhmm) {
        var m = /^(\d{1,2}):(\d{2})$/.exec(String(hhmm || ''));
        if (!m || +m[1] > 23 || +m[2] > 59) {
            return '';
        }
        var h = +m[1];
        return ((h % 12) || 12) + ':' + m[2] + ' ' + (h < 12 ? 'AM' : 'PM');
    }

    // '26/10/2026 5:00 PM' to '2026-10-26 17:00'; a date alone reads as
    // midnight. '' when either part is wrong.
    function parseDateTime(text, order) {
        var m = /^(\S+)(?:\s+(.+))?$/.exec(String(text || '').trim());
        if (!m) {
            return '';
        }
        var date = parseDate(m[1], order);
        var time = m[2] ? parseTime(m[2]) : '00:00';
        return (date && time) ? (date + ' ' + time) : '';
    }

    function formatDateTime(value, order) {
        var m = /^(\d{4}-\d{2}-\d{2})[ T](\d{1,2}:\d{2})/.exec(String(value || ''));
        if (!m) {
            return '';
        }
        var date = formatDate(m[1], order), time = formatTime(m[2]);
        return (date && time) ? (date + ' ' + time) : '';
    }

    // The first day a calendar for a typed field offers: parseDate() reads
    // four-digit years only.
    var FIRST_DAY = '1000-01-01';

    // The library's own last day. A later date, like one before FIRST_DAY,
    // throws in it ("Invalid time value") and leaves the calendar picking
    // nothing until the page is loaded again.
    var LAST_DAY = '2470-12-31';

    // The date a calendar is given to show: '' for one before FIRST_DAY or
    // after LAST_DAY (a typed 1/1/0999, a stored 31/12/9999 "no end"),
    // which the library cannot draw. ISO text compares as dates.
    function shownDate(iso) {
        var day = String(iso || '');
        return (day && day >= FIRST_DAY && day <= LAST_DAY) ? day : '';
    }

    // ------------------------------------------------------------ library

    var waiting = [], loading = false;

    function ready() {
        return !!(window.VanillaCalendarPro && window.VanillaCalendarPro.Calendar);
    }

    function flush() {
        waiting.splice(0).forEach(function (fn) { fn(); });
    }

    // The library's tag is added by this file once; fn runs when it has run.
    function whenReady(fn) {
        if (ready()) {
            fn();
            return;
        }
        waiting.push(fn);
        if (loading) {
            return;
        }
        var own = document.querySelector('script[data-pg-calendar-src]');
        var src = own ? own.getAttribute('data-pg-calendar-src') : '';
        var parent = document.head || document.body;
        if (!src || !parent) {
            return;
        }
        loading = true;
        var tag = document.createElement('script');
        tag.src = src;
        tag.addEventListener('load', function () {
            loading = false;
            if (ready()) {
                flush();
            }
        });
        parent.appendChild(tag);
    }

    // ------------------------------------------------------------ calendar

    // The theme the calendar takes comes only from its own ancestors: the
    // nearest data-bs-theme ('' with none).
    function themeOf(box) {
        var holder = box.closest ? box.closest('[data-bs-theme]') : null;
        return holder ? holder.getAttribute('data-bs-theme') : '';
    }

    // The library's theme options for an ancestor theme. With none the
    // calendar is light, as the page is: in its 'system' mode the library
    // reads document.querySelector(themeAttrDetect), the first element of
    // the page carrying the attribute (a dark footer), and follows the
    // system setting on a page that does not. An empty themeAttrDetect
    // keeps 'auto' on the system setting alone.
    function themeOptions(theme) {
        return {
            selectedTheme: theme === 'dark' ? 'dark' : (theme === 'auto' ? 'system' : 'light'),
            themeAttrDetect: ''
        };
    }

    // Gives a drawn calendar another ancestor theme in place: the library's
    // own stylesheet draws it from data-vc-theme on its box.
    function retheme(calendar, theme) {
        var main = calendar.context ? calendar.context.mainElement : null, picked = themeOptions(theme).selectedTheme;
        var shown = picked;
        if (picked === 'system') {
            // The system setting as it is now; a later update of the
            // calendar keeps following it (selectedTheme 'system').
            shown = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
        } else if (calendar.context && calendar.context.cleanupSystemTheme) {
            calendar.context.cleanupSystemTheme();
        }
        calendar.selectedTheme = picked;
        calendar.themeAttrDetect = '';
        if (main && main.dataset) {
            main.dataset.vcTheme = shown;
        }
    }

    // Calls fn whenever a data-bs-theme changes anywhere in the document
    // (the theme switcher writes it on <html>); returns the function that
    // stops it.
    function onThemeChange(fn) {
        var Observer = window.MutationObserver;
        if (!Observer || !document.documentElement) {
            return function () {};
        }
        var observer = new Observer(fn);
        observer.observe(document.documentElement, { attributes: true, subtree: true, attributeFilter: ['data-bs-theme'] });
        return function () {
            observer.disconnect();
        };
    }

    function syncTheme(box, cal) {
        var theme = themeOf(box);
        if (!cal || cal === box) {
            return;
        }
        if (theme) {
            cal.setAttribute('data-bs-theme', theme);
        } else {
            cal.removeAttribute('data-bs-theme');
        }
    }

    // The library hangs the popup off <body>, under an open <dialog> in the
    // top layer; it goes into the box's overlay host (pgUI.overlayHost(),
    // when the panel has it) and is placed under the box there, the host
    // being its containing block, or above the box (opensAbove()).
    function placeInHost(box, cal, hostOf) {
        var host = hostOf ? hostOf(box) : null;
        if (!cal || cal === box) {
            return;
        }
        if (!host || host === document.body) {
            placeOnPage(box, cal);
            return;
        }
        if (cal.parentNode !== host) {
            host.appendChild(cal);
        }
        var f = box.getBoundingClientRect(), h = host.getBoundingClientRect(), height = cal.offsetHeight || 0;
        var left = f.left - h.left - host.clientLeft + host.scrollLeft;
        // A field near the right edge of a narrow dialog: the calendar stays
        // inside it rather than being cut off.
        var right = host.scrollLeft + host.clientWidth - (cal.offsetWidth || 0);
        cal.style.top = ((opensAbove(f, height) ? f.top - height : f.bottom) - h.top - host.clientTop + host.scrollTop) + 'px';
        if (rightToLeft(box)) {
            // From the field's start, which is its right edge.
            left += f.width - (cal.offsetWidth || 0);
        }
        cal.style.left = Math.max(0, Math.min(left, right)) + 'px';
    }

    // The Bootstrap 5 modal or offcanvas holding the box (a designed page,
    // a site screen): both take focus back from anything outside them, so a
    // popup left under <body> lost its day click and its hour box. The
    // popup goes into it as into an overlay host; both are fixed, so the
    // popup is placed in their box.
    /* @pg-site-output */
    function trapOf(box) {
        return box.closest ? (box.closest('.modal') || box.closest('.offcanvas')) : null;
    }

    // Whether the field reads from right to left: its popup then opens from the
    // field's right edge.
    function rightToLeft(box) {
        return !!(window.getComputedStyle && window.getComputedStyle(box).direction === 'rtl');
    }

    // A popup on the page itself: the library put it under the box, in page
    // coordinates (the box's top plus the page's scroll, as its own offset
    // helper reads them); above the box when it opens there.
    function placeOnPage(box, cal) {
        var height = cal.offsetHeight || 0, f = height ? box.getBoundingClientRect() : null, root = document.documentElement;
        if (f && opensAbove(f, height, true)) {
            cal.style.top = (f.top + (window.pageYOffset || 0) - ((root && root.clientTop) || 0) - height) + 'px';
        }
    }

    // A calendar under a field near the bottom of the window would be cut
    // off: a dialog does not scroll the page, and the last field of a screen
    // (a store credit's last day) has no page left under it. It opens above
    // the field when it does not fit below and fits above, as the browser's
    // own picker does. When it fits on neither side, a dialog takes the
    // side with more room; on the page (`scrolls`) it stays below, where
    // the page scrolls to it: above, a tall popup over a field near the top
    // of a phone's page ran off the top of the page, its month and arrows
    // out of reach.
    function opensAbove(field, height, scrolls) {
        var view = window.innerHeight || (document.documentElement && document.documentElement.clientHeight) || 0;
        var below = view - field.bottom;
        if (!height || !view || below >= height) {
            return false;
        }
        return field.top >= height || (!scrolls && field.top > below);
    }

    function monthOf(iso) {
        var m = /^(\d{4})-(\d{2})-\d{2}$/.exec(String(iso || ''));
        return m ? { selectedYear: +m[1], selectedMonth: +m[2] - 1 } : {};
    }

    function assign(to, from) {
        for (var k in from) {
            if (Object.prototype.hasOwnProperty.call(from, k)) {
                to[k] = from[k];
            }
        }
        return to;
    }

    // ------------------------------------------------------------ clock

    // What pg_fields_script() printed on this file's tag (data-pg-calendar,
    // from pg_calendar_settings()): the site's date order, the day the week
    // starts on, the clock (12 or 24), the Done button's word, the calendar's
    // screen-reader names.
    var settingsCache = null;

    function settings() {
        if (settingsCache) {
            return settingsCache;
        }
        var own = document.querySelector('script[data-pg-calendar]'), read = null;
        try {
            read = own ? JSON.parse(own.getAttribute('data-pg-calendar')) : null;
        } catch (e) {
            read = null;
        }
        read = read || {};
        settingsCache = {
            site: read.site === true,
            button: read.button || 'btn btn-sm btn-solid theme-primary',
            dateOrder: (read.dateOrder === 'month_day' || read.dateOrder === 'day_month') ? read.dateOrder : '',
            firstDay: typeof read.firstDay === 'number' ? read.firstDay : null,
            timeMode: read.timeMode === 24 ? 24 : 12,
            done: read.done || 'Done',
            labels: read.labels || null
        };
        return settingsCache;
    }

    // '17:05' on the site's clock: '17:05' with the 24-hour clock, else
    // '5:05 PM'; '' for anything else.
    function clockTime(hhmm) {
        if (!/^\d{2}:\d{2}$/.test(String(hhmm || '')) || !formatTime(hhmm)) {
            return '';
        }
        return settings().timeMode === 24 ? hhmm : formatTime(hhmm);
    }

    // '17:05' in the form the library's time row takes: '17:05', or with
    // the 12-hour clock '05:05 PM' (its pattern refuses an hour without
    // its zero, and falls back to midnight).
    function libraryTime(hhmm, mode) {
        var m = /^(\d{2}):(\d{2})$/.exec(String(hhmm || '')) || [null, '00', '00'];
        if (mode === 24) {
            return m[1] + ':' + m[2];
        }
        var h = +m[1];
        return pad((h % 12) || 12) + ':' + m[2] + ' ' + (h < 12 ? 'AM' : 'PM');
    }

    function escapeText(text) {
        return String(text).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    // The library's own month layout with the time row under the dates, as
    // its default layout has it; the Done button after them, in the classes
    // the tag gives (a site page's Bootstrap 5.3.8 ones), else the panel's.
    function layout(mode) {
        var s = settings();
        var done = '<div class="pg-vc-actions"><button type="button" class="' + escapeText(s.button) + '" data-pg-vc-done>' + escapeText(s.done) + '</button></div>';
        if (mode === 'time') {
            return '<#ControlTime />' + done;
        }
        var nav = escapeText((s.labels && s.labels.navigation) || 'Calendar Navigation');
        return '<div class="vc-header" data-vc="header" role="group" aria-label="' + nav + '">'
            + '<#ArrowPrev [month] />'
            + '<div class="vc-header__content" data-vc-header="content" aria-live="polite" aria-atomic="true"><#Month /><#Year /></div>'
            + '<#ArrowNext [month] />'
            + '</div>'
            + '<div class="vc-wrapper" data-vc="wrapper"><#WeekNumbers />'
            + '<div class="vc-content" data-vc="content" role="grid"><#Week /><#Dates /><#DateRangeTooltip /></div>'
            + '</div>'
            + '<#ControlTime />' + done;
    }

    // The time the library's row shows, as '17:05'.
    function shownTime(self) {
        var c = self.context;
        return parseTime(c.selectedHours + ':' + c.selectedMinutes + (c.selectedKeeping ? ' ' + c.selectedKeeping : ''));
    }

    // Whether `node` is `root` or inside it.
    function within(root, node) {
        for (; node; node = node.parentNode) {
            if (node === root) {
                return true;
            }
        }
        return false;
    }

    // In a drawer (options.inline) the calendar is drawn in a wrapper after
    // the box, in the drawer's own flow: a popup would hang off the drawer's
    // scrolling body. The wrapper is hidden until the box gets focus, a
    // click or ArrowDown, as a popup opens, and hidden again by a date pick,
    // Done, Escape (focus back on the box) and focus leaving both the box
    // and the calendar. Returns { close(focusBack), off() }.
    function onDemand(box, wrap, cal) {
        var quiet = false, pressed = false;
        var open = function () {
            if (!quiet && wrap.hidden) {
                wrap.hidden = false;
                syncTheme(box, cal);
            }
        };
        var close = function (focusBack) {
            wrap.hidden = true;
            if (focusBack && box.focus) {
                // Focus coming back from the calendar does not open it again.
                quiet = true;
                try {
                    box.focus();
                } finally {
                    quiet = false;
                }
            }
        };
        var boxKeys = function (event) {
            if (event.key === 'ArrowDown' && !event.ctrlKey && !event.metaKey) {
                open();
            } else if (event.key === 'Escape' && !wrap.hidden) {
                // The drawer closes on Escape too; this one is the calendar's.
                event.preventDefault();
                event.stopPropagation();
                close(false);
            }
        };
        var calendarKeys = function (event) {
            if (event.key === 'Escape') {
                event.preventDefault();
                event.stopPropagation();
                close(true);
            }
        };
        // A press inside the calendar may leave no element focused (a
        // button in Safari, a day redrawn under the pointer); it keeps the
        // calendar open until the click is done.
        var press = function () {
            pressed = true;
            window.setTimeout(function () { pressed = false; }, 0);
        };
        var left = function (event) {
            var to = event.relatedTarget || null;
            if (to === box || within(wrap, to) || (!to && pressed)) {
                return;
            }
            close(false);
        };
        var bound = [[box, 'focus', open], [box, 'click', open], [box, 'keydown', boxKeys], [box, 'focusout', left],
            [wrap, 'keydown', calendarKeys], [wrap, 'pointerdown', press], [wrap, 'mousedown', press], [wrap, 'focusout', left]];
        bound.forEach(function (b) { b[0].addEventListener(b[1], b[2]); });
        return {
            close: close,
            off: function () {
                bound.forEach(function (b) { b[0].removeEventListener(b[1], b[2]); });
            }
        };
    }

    // The elements of `root` Tab stops on, in document order: focusable, in
    // the tab order, enabled, drawn and not inert.
    var TAB_STOPS = 'a[href], area[href], button, input, select, textarea, summary, iframe, [tabindex], [contenteditable]';

    function tabStops(root) {
        var list = root && root.querySelectorAll ? root.querySelectorAll(TAB_STOPS) : [];
        return Array.prototype.filter.call(list, function (el) {
            if (el.tabIndex < 0 || el.disabled || el.type === 'hidden' || (el.closest && el.closest('[inert]'))) {
                return false;
            }
            if (el.getClientRects && !el.getClientRects().length) {
                return false;
            }
            var style = window.getComputedStyle ? window.getComputedStyle(el) : null;
            return !style || style.visibility !== 'hidden';
        });
    }

    // The control Tab reaches after `box`, leaving out the calendar `skip`:
    // inside the open dialog holding the box (the page behind a modal one is
    // inert), else on the page; null when the box is the last one.
    function stopAfter(box, skip) {
        var scope = (box.closest && box.closest('dialog[open]')) || document.body, all = tabStops(scope);
        for (var i = 0; i < all.length; i++) {
            // 4: Node.DOCUMENT_POSITION_FOLLOWING
            if (all[i] !== box && !within(skip, all[i]) && (box.compareDocumentPosition(all[i]) & 4)) {
                return all[i];
            }
        }
        return null;
    }

    // A popup calendar hangs off <body>, or the dialog holding the box,
    // after everything else there, and the library takes Tab on the box into
    // it: from its last stop Tab ran off the end of the page, past the rest
    // of the form, and nothing closed it while focus was elsewhere. It is
    // kept between the box and the control after it:
    // - Tab on the box closes it and moves on; Shift+Tab leaves backwards
    //   and closes it too (focus leaving);
    // - ArrowDown (Alt+ArrowDown too) on the box opens it when shut; when it
    //   is open, the library's Up and Down go into it;
    // - Shift+Tab from its first stop goes back to the box; Tab from its last
    //   stop closes it and goes on to the control after the box;
    // - Escape closes it, focus back on the box, and goes no further: a
    //   dialog holding the box stays open;
    // - focus leaving both the box and the calendar for another element
    //   closes it, as does an opening that comes after focus moved on (the
    //   library opens on a timer after focus).
    // Left and Right on the box keep moving the text cursor. `state()` gives
    // { calendar, shown }. Returns { drawn(main), opened(), off() }: drawn()
    // binds the calendar once the library has made it, opened() runs on its
    // show.
    function popupKeys(box, state) {
        var main = null, bound = [];
        var stays = function (node) {
            return node === box || (!!main && within(main, node));
        };
        // Focus on <body> stays: a press on a blank spot of the calendar, a
        // day the library drew again, the window losing focus. A press on
        // the page is the library's own click outside.
        var movedOn = function () {
            var now = document.activeElement;
            return !!now && now !== document.body && !stays(now);
        };
        var hide = function () {
            var s = state();
            if (s.shown && s.calendar) {
                s.calendar.hide();
            }
        };
        var boxKeys = function (event) {
            var s = state(), bare = !event.altKey && !event.ctrlKey && !event.metaKey;
            if ((event.key === 'ArrowLeft' || event.key === 'ArrowRight') && bare) {
                event.stopImmediatePropagation();
            } else if (event.key === 'Tab' && !event.shiftKey && bare && s.shown) {
                event.stopImmediatePropagation();
                hide();
            } else if (event.key === 'ArrowDown' && !event.ctrlKey && !event.metaKey && !s.shown && s.calendar) {
                event.preventDefault();
                event.stopImmediatePropagation();
                s.calendar.show();
            } else if (event.key === 'Escape' && s.shown) {
                event.preventDefault();
                event.stopPropagation();
                hide();
            }
        };
        var calendarKeys = function (event) {
            if (event.key === 'Escape') {
                if (state().shown) {
                    event.preventDefault();
                    event.stopPropagation();
                    // The library puts focus back on the box.
                    hide();
                }
                return;
            }
            if (event.key !== 'Tab' || event.altKey || event.ctrlKey || event.metaKey) {
                return;
            }
            var all = tabStops(main), at = all.indexOf(event.target);
            if (event.shiftKey && at <= 0) {
                event.preventDefault();
                box.focus();
            } else if (!event.shiftKey && at === all.length - 1) {
                event.preventDefault();
                var after = stopAfter(box, main);
                hide();
                (after || box).focus();
            }
        };
        var left = function (event) {
            var to = event.relatedTarget || null;
            if (!state().shown || stays(to)) {
                return;
            }
            if (to) {
                hide();
                return;
            }
            // Focus to nothing: read where it went once the library is done.
            window.setTimeout(function () {
                if (movedOn()) {
                    hide();
                }
            }, 0);
        };
        var bind = function (el, type, fn) {
            el.addEventListener(type, fn);
            bound.push([el, type, fn]);
        };
        bind(box, 'keydown', boxKeys);
        bind(box, 'focusout', left);
        return {
            drawn: function (el) {
                if (main) {
                    return;
                }
                main = el;
                bind(main, 'keydown', calendarKeys);
                bind(main, 'focusout', left);
            },
            // The library calls onShow last, its own setup done.
            opened: function () {
                if (movedOn()) {
                    hide();
                }
            },
            off: function () {
                bound.forEach(function (b) { b[0].removeEventListener(b[1], b[2]); });
                bound = [];
            }
        };
    }

    // On a phone the tap that opened the popup also raised the on-screen
    // keyboard, which covered the calendar. The box asks for no keyboard
    // when a finger opens it; the next tap, on the box in use with its
    // calendar open, asks for it, to type or clear the date. A mouse or a pen
    // leaves the box as its markup has it. Returns the function that stops it.
    function quietKeyboard(box, isShown) {
        var own = box.getAttribute('inputmode');
        var ask = function (mode) {
            if (mode === null) {
                box.removeAttribute('inputmode');
            } else {
                box.setAttribute('inputmode', mode);
            }
        };
        var press = function (event) {
            var typing = document.activeElement === box && isShown();
            ask(event.pointerType === 'touch' && !typing ? 'none' : own);
        };
        box.addEventListener('pointerdown', press);
        return function () {
            box.removeEventListener('pointerdown', press);
            ask(own);
        };
    }

    // The time row's Hour and Minute boxes of a calendar drawn inside a
    // <form> (a drawer, Bundle settings' Publish time) belonged to it: Enter
    // there, which takes the typed number, submitted the whole form half
    // edited, and the form posted 'hour' and 'minute'. A box focused is
    // taken out of the form (a form attribute naming no form); Enter still
    // fires its change.
    function outOfForm(event) {
        var input = event.target;
        if (input && input.form && input.closest && input.closest('[data-vc-time-input]')) {
            input.setAttribute('form', 'pg-vc-no-form');
        }
    }

    // A calendar for the typed box `box`, as a popup under it, or in a
    // drawer drawn after it and opened on demand (options.inline, onDemand()).
    //   options.mode           'date' (the default), 'datetime' (the time row
    //                          under the dates) or 'time' (the time row only)
    //   options.iso            the date it shows ('' for none)
    //   options.time           the time it shows ('17:05'; midnight without)
    //   options.locale         month and day names ('tr', 'en')
    //   options.firstWeekday   0 Sunday, 1 Monday
    //   options.dateMin / dateMax  '2026-01-01': no day before / after it
    //   options.onPick(iso, hhmm)  a day was clicked or the time moved: the
    //                          shown date ('' for none) and time ('' in date mode)
    //   options.host(box)      the element the popup goes into
    // A date closes a date calendar; with a time row it stays open for it
    // and closes with Done, Escape or a click (focus) outside. Returns
    // { calendar, set(iso, hhmm), bound(first, last), destroy() }; bound()
    // gives the calendar another first and last day; set() moves the
    // calendar to a date and time without drawing it again.
    function attach(box, options) {
        var o = options || {}, mode = o.mode || 'date', inline = !!o.inline, target = box, wrap = null, offs = [], demand = null, popup = null;
        var iso = shownDate(o.iso);
        // The calendar takes over the element it is drawn in, classes
        // included, so it gets a box of its own inside ours.
        if (inline) {
            wrap = document.createElement('div');
            wrap.className = 'pg-date-inline';
            wrap.hidden = true;
            target = document.createElement('div');
            wrap.appendChild(target);
            box.parentNode.insertBefore(wrap, box.nextSibling);
            demand = onDemand(box, wrap, target);
            offs.push(demand.off);
        }
        var theme = themeOf(box), shown = false, calendar = null, timeMode = settings().timeMode;
        var hostOf = function (b) {
            return (o.host && o.host(b)) || trapOf(b);
        };
        var place = function () {
            window.setTimeout(function () {
                if (shown && calendar) {
                    placeInHost(box, calendar.context.mainElement, hostOf);
                }
            }, 0);
        };
        var pick = function (self, time) {
            var dates = self.context.selectedDates || [];
            if (o.onPick) {
                o.onPick(mode === 'time' ? '' : (dates.length ? dates[0] : ''), time);
            }
        };
        var dressed = function (main) {
            syncTheme(box, main);
            if (mode === 'time' && main && main !== box && main.classList) {
                main.classList.add('pg-vc-time-only');
            }
        };
        var calendarOptions = {
            inputMode: !inline,
            positionToInput: rightToLeft(box) ? 'right' : 'left',
            locale: o.locale || 'en',
            firstWeekday: o.firstWeekday || 0,
            selectionDatesMode: 'single',
            selectedDates: iso ? [iso] : [],
            // A second click on the chosen day keeps it, as jQuery UI did.
            enableDateToggle: false,
            onInit: function (self) {
                var main = self.context.mainElement;
                dressed(main);
                if (popup && main && main !== box) {
                    popup.drawn(main);
                }
                if (mode !== 'date' && main && main !== box) {
                    main.addEventListener('focusin', outOfForm);
                }
                // Done is ours: the library has no such button.
                if (mode !== 'date' && main && main !== box) {
                    main.addEventListener('click', function (event) {
                        if (event.target && event.target.closest && event.target.closest('[data-pg-vc-done]')) {
                            if (demand) {
                                demand.close(true);
                            } else {
                                self.hide();
                            }
                        }
                    });
                }
            },
            onShow: function (self) {
                shown = true;
                // A theme changed since the last show (the theme switcher)
                // is drawn now, without a redraw of the open popup.
                var now = themeOf(box);
                if (now !== theme) {
                    theme = now;
                    retheme(self, now);
                }
                dressed(self.context.mainElement);
                placeInHost(box, self.context.mainElement, hostOf);
                window.addEventListener('resize', place);
                if (popup) {
                    popup.opened();
                }
            },
            onHide: function () {
                shown = false;
                window.removeEventListener('resize', place);
            },
            onClickDate: function (self) {
                pick(self, mode === 'date' ? '' : shownTime(self));
                // A date closes a date calendar; focus goes back to the box.
                if (mode === 'date' && (self.context.selectedDates || []).length) {
                    if (demand) {
                        demand.close(true);
                    } else {
                        self.hide();
                    }
                }
            }
        };
        if (settings().labels) {
            calendarOptions.labels = settings().labels;
        }
        // The library's own first day is 1970-01-01 and draws every earlier
        // day disabled (a birth date); with no min of the field's own the
        // calendar reaches as far back as a typed four-digit year does.
        calendarOptions.dateMin = o.dateMin || FIRST_DAY;
        if (o.dateMax) {
            calendarOptions.dateMax = o.dateMax;
        }
        if (mode !== 'date') {
            calendarOptions.selectionTimeMode = timeMode;
            calendarOptions.selectedTime = libraryTime(o.time, timeMode);
            calendarOptions.layouts = { default: layout(mode) };
            calendarOptions.onChangeTime = function (self, event, isError) {
                if (!isError) {
                    pick(self, shownTime(self));
                }
            };
        }
        assign(calendarOptions, themeOptions(theme));
        assign(calendarOptions, monthOf(iso));
        // Bound before the library's own listeners on the box, so its keys
        // run first (popupKeys()).
        if (!inline) {
            popup = popupKeys(box, function () { return { calendar: calendar, shown: shown }; });
            offs.push(popup.off);
            offs.push(quietKeyboard(box, function () { return shown; }));
        }
        calendar = new window.VanillaCalendarPro.Calendar(target, calendarOptions);
        calendar.init();
        return {
            calendar: calendar,
            set: function (value, hhmm) {
                var day = shownDate(value);
                var next = mode === 'time' ? {} : assign({ selectedDates: day ? [day] : [] }, monthOf(day));
                if (mode !== 'date') {
                    next.selectedTime = libraryTime(hhmm, timeMode);
                }
                calendar.set(next);
            },
            bound: function (first, last) {
                calendar.set({ dateMin: shownDate(first) || FIRST_DAY, dateMax: shownDate(last) || LAST_DAY });
            },
            destroy: function () {
                offs.forEach(function (off) { off(); });
                window.removeEventListener('resize', place);
                // Destroying puts a copy of the box as it was at creation in
                // its place; the box itself, with its value and listeners,
                // goes back.
                var parent = box.parentNode, index = parent ? Array.prototype.indexOf.call(parent.childNodes, box) : -1;
                calendar.destroy();
                if (!inline && parent && box.parentNode !== parent && parent.childNodes[index]) {
                    parent.replaceChild(box, parent.childNodes[index]);
                }
                if (wrap && wrap.parentNode) {
                    wrap.parentNode.removeChild(wrap);
                }
            }
        };
    }

    // A month calendar drawn open in `el`, where only the days given can be
    // picked (the booking widget's free days).
    //   options.month          'YYYY-MM' it opens on
    //   options.days           ['2026-11-04', …] the days that can be picked
    //   options.locale, options.firstWeekday, options.dateMin, options.dateMax
    //   options.onPick(iso)    a day was clicked
    //   options.onMonth(month) another month is shown ('YYYY-MM')
    // Returns { calendar, days(list), destroy() }; days() swaps the days that
    // can be picked and keeps the month shown and a picked day still free.
    function month(el, options) {
        var o = options || {}, target = document.createElement('div'), theme = themeOf(el), calendar = null, stop = null;
        el.appendChild(target);
        var shownMonth = function (self) {
            return self.context.selectedYear + '-' + pad(self.context.selectedMonth + 1);
        };
        var moved = function (self) {
            if (o.onMonth) {
                o.onMonth(shownMonth(self));
            }
        };
        var calendarOptions = {
            locale: o.locale || 'en',
            firstWeekday: o.firstWeekday || 0,
            selectionDatesMode: 'single',
            enableDateToggle: false,
            disableAllDates: true,
            enableDates: o.days || [],
            // Without it the library takes the first and last day that can be
            // picked as the calendar's ends and hides the arrows, so a month
            // given its free days one at a time could never be left.
            displayDisabledDates: true,
            onInit: function (self) {
                syncTheme(el, self.context.mainElement);
            },
            onClickDate: function (self) {
                var dates = self.context.selectedDates || [];
                if (dates.length && o.onPick) {
                    o.onPick(dates[0]);
                }
            },
            onClickArrow: moved,
            onClickMonth: moved,
            onClickYear: moved
        };
        if (settings().labels) {
            calendarOptions.labels = settings().labels;
        }
        if (o.dateMin) {
            calendarOptions.dateMin = o.dateMin;
        }
        if (o.dateMax) {
            calendarOptions.dateMax = o.dateMax;
        }
        assign(calendarOptions, themeOptions(theme));
        assign(calendarOptions, monthOf(o.month ? o.month + '-01' : ''));
        calendar = new window.VanillaCalendarPro.Calendar(target, calendarOptions);
        calendar.init();
        // A theme changed while the month is shown (the theme switcher)
        // redraws it in the new theme, on the month shown.
        stop = onThemeChange(function () {
            var now = themeOf(el);
            if (now === theme) {
                return;
            }
            theme = now;
            calendar.set(assign({
                selectedYear: calendar.context.selectedYear,
                selectedMonth: calendar.context.selectedMonth
            }, themeOptions(now)));
            syncTheme(el, calendar.context.mainElement);
        });
        return {
            calendar: calendar,
            days: function (list) {
                var free = list || [];
                calendar.set({
                    enableDates: free,
                    selectedDates: (calendar.context.selectedDates || []).filter(function (iso) {
                        return free.indexOf(iso) !== -1;
                    }),
                    disableAllDates: true,
                    selectedYear: calendar.context.selectedYear,
                    selectedMonth: calendar.context.selectedMonth
                });
            },
            destroy: function () {
                stop();
                calendar.destroy();
                if (target.parentNode) {
                    target.parentNode.removeChild(target);
                }
            }
        };
    }

    window.pgDateTime = {
        month: month,
        themeOptions: themeOptions,
        order: dateOrder,
        parseDate: parseDate,
        formatDate: formatDate,
        parseTime: parseTime,
        formatTime: formatTime,
        parseDateTime: parseDateTime,
        formatDateTime: formatDateTime,
        clockTime: clockTime,
        firstDay: function () { return settings().firstDay; },
        timeMode: function () { return settings().timeMode; },
        site: function () { return settings().site; },
        ready: ready,
        whenReady: whenReady,
        attach: attach
    };
})(window, document);
