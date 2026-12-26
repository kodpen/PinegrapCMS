/**
 * Pinegrap - Enterprise Website Platform
 *
 * The one way a script writes a date (window.PGWsDates), on every panel
 * screen, in the Workspace, the designer, the picker, the image editor and
 * the prototype's comments:
 *
 * - text(): a moment in digits, in the site's date order and clock whatever
 *   the panel's language is, the browser's twin of pg_short_time_text()
 *   (includes/fn/core.php);
 * - words(): a day with its month or weekday in letters, in the panel's
 *   language and that language's own order. It never holds a clock: the
 *   time beside it is text(seconds, 'time').
 *
 * Both write in the zone the server's texts beside them use, read from
 * window.pgSiteDates (pg_site_dates(), includes/fn/core.php).
 *
 * Served minified inside the bundles that list it (includes/asset_lists/js/);
 * after editing run `php tools/build_js.php`.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    // What the page's server said of the site's dates; {} on a page that
    // printed nothing.
    function site() {
        return window.pgSiteDates || {};
    }

    // The date picker's settings where the page has them, else the site's.
    function picker() {
        return ((typeof datetimepicker_options === 'object') && datetimepicker_options) || site();
    }

    /**
     * A clock the server hands over as "HH:MM", on the site's clock: as it is
     * with 24 hours, "4:05 PM" with 12; "24:00", the day's end, is "12:00 AM".
     * The browser's twin of pg_form_output_time().
     *
     * @param {string} value
     * @param {string} [zone] the zone's name for the hour, written after it
     * @return {string} the value itself when it is no clock
     */
    function clock(value, zone) {
        var parts = /^(\d{1,2}):(\d{2})/.exec(value || '');
        var hour = parts ? parseInt(parts[1], 10) % 24 : 0;
        var after = (parts && zone && (typeof zone === 'string')) ? ' ' + zone : '';

        if (!parts || (String(picker().timeFormat || '').charAt(0) !== 'h')) {
            return (value || '') + after;
        }

        return ((hour % 12) || 12) + ':' + parts[2] + ((hour < 12) ? ' AM' : ' PM') + after;
    }

    // An Intl format in the zone given, else in the page's, else in the
    // browser's own; a zone or a language the browser does not know falls
    // back to its own.
    function format(lang, shape, zone) {
        var at = zone || site().zone || undefined;

        try {
            return new Intl.DateTimeFormat(lang, Object.assign({ timeZone: at }, shape));
        } catch (error) {
            try {
                return new Intl.DateTimeFormat(lang, shape);
            } catch (refused) {
                return new Intl.DateTimeFormat(undefined, shape);
            }
        }
    }

    /**
     * "12/24/2026 4:05 PM" with the month first and the 12-hour clock,
     * "24.12.2026 16:05" with the day first and the 24-hour clock. The order
     * and the clock are those the page's date picker was given
     * (get_date_picker_format()), else window.pgSiteDates; the day first and
     * 24 hours when the page has neither.
     *
     * @param {number} seconds since 1970
     * @param {string} [parts] date_and_time (default), date, day (no year),
     *                         day_and_time, time, or iso (YYYY-MM-DD, the
     *                         value of a date field)
     * @param {string} [zone]  a time zone; window.pgSiteDates' when none is
     *                         given, the browser's own when the browser does
     *                         not know it or the page names none
     * @return {string} '' with no moment
     */
    function text(seconds, parts, zone) {
        var monthFirst = String(picker().dateFormat || '').charAt(0) === 'm';
        var shape = { year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' };
        var moment = parseInt(seconds, 10) || 0;
        var at = {};
        var day;
        var date;
        var time;

        if (moment <= 0) {
            return '';
        }

        format('en-GB', shape, zone).formatToParts(new Date(moment * 1000)).forEach(function (part) {
            at[part.type] = part.value;
        });

        day = monthFirst ? at.month + '/' + at.day : at.day + '.' + at.month;
        date = day + (monthFirst ? '/' : '.') + at.year;
        time = clock(at.hour + ':' + at.minute);

        switch (parts) {
            case 'date': return date;
            case 'day': return day;
            case 'day_and_time': return day + ' ' + time;
            case 'time': return time;
            case 'iso': return at.year + '-' + at.month + '-' + at.day;
            default: return date + ' ' + time;
        }
    }

    /**
     * "24. Dezember 2026", "December 24, 2026": a day with letters in it, as
     * the language writes it.
     *
     * @param {number} seconds since 1970
     * @param {object} shape   Intl.DateTimeFormat options that hold only
     *                         weekday, day, month and year
     * @param {string} [zone]  as text()
     * @param {string} [lang]  the page's own language when none is given
     * @return {string} '' with no moment
     */
    function words(seconds, shape, zone, lang) {
        var moment = Number(seconds);

        if (!isFinite(moment)) {
            return '';
        }

        return format(lang || document.documentElement.lang || undefined, shape, zone).format(new Date(moment * 1000));
    }

    window.PGWsDates = { text: text, words: words, clock: clock };
})();
