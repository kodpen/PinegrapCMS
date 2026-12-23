/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a moment written in digits, in the site's date order, clock
 * and time zone whatever the panel's language is: the browser's twin of
 * pg_short_time_text() (includes/fn/core.php). The other scripts of the
 * Workspace write their dates with window.PGWsDates.text().
 *
 * Served minified inside assets/js/workspace.min.js (pg_js_bundles(),
 * includes/fn/asset_lists.php); after editing run `php tools/build_js.php`.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    /**
     * "12/24/2026 4:05 PM" with the month first and the 12-hour clock,
     * "24.12.2026 16:05" with the day first and the 24-hour clock. The order
     * and the clock are those the page's date picker was given
     * (get_date_picker_format()); the day first and 24 hours when it has
     * none.
     *
     * @param {number} seconds since 1970
     * @param {string} [parts] date_and_time (default), date, day (no year),
     *                         day_and_time, time, or iso (YYYY-MM-DD, the
     *                         value of a date field)
     * @param {string} [zone]  the site's time zone; the browser's own when
     *                         none is given or the browser does not know it
     * @return {string} '' with no moment
     */
    function text(seconds, parts, zone) {
        var picker = ((typeof datetimepicker_options === 'object') && datetimepicker_options) || {};
        var monthFirst = String(picker.dateFormat || '').charAt(0) === 'm';
        var twelve = String(picker.timeFormat || '').charAt(0) === 'h';
        var shape = { year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' };
        var moment = parseInt(seconds, 10) || 0;
        var at = {};
        var format;
        var hour;
        var day;
        var date;
        var time;

        if (moment <= 0) {
            return '';
        }

        try {
            format = new Intl.DateTimeFormat('en-GB', Object.assign({ timeZone: zone || undefined }, shape));
        } catch (error) {
            format = new Intl.DateTimeFormat('en-GB', shape);
        }

        format.formatToParts(new Date(moment * 1000)).forEach(function (part) {
            at[part.type] = part.value;
        });

        hour = parseInt(at.hour, 10);
        day = monthFirst ? at.month + '/' + at.day : at.day + '.' + at.month;
        date = day + (monthFirst ? '/' : '.') + at.year;
        time = twelve
            ? ((hour % 12) || 12) + ':' + at.minute + ((hour < 12) ? ' AM' : ' PM')
            : at.hour + ':' + at.minute;

        switch (parts) {
            case 'date': return date;
            case 'day': return day;
            case 'day_and_time': return day + ' ' + time;
            case 'time': return time;
            case 'iso': return at.year + '-' + at.month + '-' + at.day;
            default: return date + ' ' + time;
        }
    }

    window.PGWsDates = { text: text };
})();
